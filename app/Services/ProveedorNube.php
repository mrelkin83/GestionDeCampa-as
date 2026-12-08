<?php

declare(strict_types=1);

namespace App\Services;

use Anthropic\Bedrock\Client as BedrockClient;
use Anthropic\Bedrock\MantleClient;
use Anthropic\Client;
use Anthropic\Vertex\Client as VertexClient;
use App\Services\E14\TokenGoogleConTimeout;
use Google\Auth\Credentials\ServiceAccountCredentials;
use Throwable;

/**
 * Claude en la nube de terceros: Amazon Bedrock y Google Cloud Vertex AI.
 *
 * Reune lo que no depende de la base ni de la red: validacion estricta de la region
 * (el host de la peticion se arma con ella, asi que es la defensa contra SSRF; en estos
 * formatos NO hay URL base libre), validacion y normalizacion de las credenciales,
 * capacidades por formato, construccion del cliente del SDK y saneado de mensajes de
 * error (jamas deben llevar firmas, tokens ni claves).
 *
 * Capacidades (fuente: referencia oficial claude-api, shared/platform-availability.md):
 *   - Salida estructurada y esfuerzo (output_config): Si en Bedrock y en Vertex.
 *   - Respaldo del servidor (fallbacks, beta server-side-fallback): NO en Bedrock ni en
 *     Vertex (solo API oficial de Anthropic). Se desactiva siempre para estos formatos.
 *   - Saldo: no existe consulta de saldo; el gasto se ve en la consola de AWS / Google Cloud.
 *   - API de modelos (listar): no disponible; la lista de modelos es fija.
 */
final class ProveedorNube
{
    public const BEDROCK = 'bedrock';
    public const VERTEX = 'vertex';
    public const FORMATOS = [self::BEDROCK, self::VERTEX];

    /** Id del modelo en Amazon Bedrock (prefijo anthropic.; los perfiles de inferencia anteponen us. o global.). */
    public const MODELO_BEDROCK = 'anthropic.claude-sonnet-5-5';

    /** Id del modelo en Vertex AI. */
    public const MODELO_VERTEX = 'claude-sonnet-5-5';

    public const REGION_BEDROCK = 'us-east-1';
    public const REGION_VERTEX = 'global';

    /** 'mantle' = bedrock-mantle.{region}.api.aws/anthropic (Messages API nativa); 'runtime' = bedrock-runtime (InvokeModel). */
    public const VARIANTES = ['mantle', 'runtime'];
    public const VARIANTE_DEFECTO = 'mantle';

    public const SCOPE_GOOGLE = 'https://www.googleapis.com/auth/cloud-platform';
    public const TOKEN_URI_GOOGLE = 'https://oauth2.googleapis.com/token';

    public static function esNube(string $formato): bool
    {
        return in_array($formato, self::FORMATOS, true);
    }

    public static function etiquetaFormato(string $formato): string
    {
        return match ($formato) {
            self::BEDROCK => 'Amazon Bedrock',
            self::VERTEX => 'Google Vertex AI',
            default => 'Anthropic',
        };
    }

    public static function modeloDefecto(string $formato): string
    {
        return $formato === self::BEDROCK ? self::MODELO_BEDROCK : self::MODELO_VERTEX;
    }

    public static function regionDefecto(string $formato): string
    {
        return $formato === self::BEDROCK ? self::REGION_BEDROCK : self::REGION_VERTEX;
    }

    /**
     * Capacidades fijas por formato.
     *
     * @return array{soporta_fallback: bool, soporta_output_config: bool, soporta_saldo: bool}
     */
    public static function capacidades(string $formato): array
    {
        return ['soporta_fallback' => false, 'soporta_output_config' => true, 'soporta_saldo' => false];
    }

    /**
     * Modelos conocidos (lista fija: ni Bedrock ni Vertex tienen API de modelos para listar).
     *
     * @return list<array{id: string, nombre: string}>
     */
    public static function modelosConocidos(string $formato): array
    {
        if ($formato === self::VERTEX) {
            return [['id' => self::MODELO_VERTEX, 'nombre' => 'Claude Sonnet 5.5 (Vertex AI)']];
        }

        return [
            ['id' => self::MODELO_BEDROCK, 'nombre' => 'Claude Sonnet 5.5 (Bedrock)'],
            ['id' => 'us.' . self::MODELO_BEDROCK, 'nombre' => 'Claude Sonnet 5.5 (perfil de inferencia US)'],
            ['id' => 'global.' . self::MODELO_BEDROCK, 'nombre' => 'Claude Sonnet 5.5 (perfil de inferencia global)'],
        ];
    }

    // -----------------------------------------------------------------
    // Validaciones
    // -----------------------------------------------------------------

    /**
     * Region valida del formato. El host de la peticion se arma con ella: el patron es estricto
     * (solo letras minusculas, digitos y guiones) para que nunca pueda colar un host ajeno.
     *
     * @throws ProveedorIaException
     */
    public static function validarRegion(string $formato, ?string $region): string
    {
        $region = trim((string) $region);

        if ($region === '') {
            $region = self::regionDefecto($formato);
        }

        $ok = strlen($region) <= 40 && match ($formato) {
            self::BEDROCK => preg_match('/^[a-z]{2}(?:-[a-z]+)+-\d{1,2}$/', $region) === 1,
            self::VERTEX => $region === 'global' || $region === 'us' || $region === 'eu'
                || preg_match('/^[a-z]+-[a-z]+\d{1,2}$/', $region) === 1,
            default => false,
        };

        if (!$ok) {
            throw new ProveedorIaException(
                $formato === self::BEDROCK
                    ? 'La region de AWS no es valida (ejemplo: us-east-1).'
                    : 'La region de Google Cloud no es valida (ejemplos: global, us-east5, europe-west1).',
                422
            );
        }

        return $region;
    }

    /** @throws ProveedorIaException */
    public static function validarProyecto(?string $proyecto): string
    {
        $proyecto = trim((string) $proyecto);

        if (preg_match('/^[a-z][a-z0-9-]{4,28}[a-z0-9]$/', $proyecto) !== 1) {
            throw new ProveedorIaException('El id del proyecto de Google Cloud no es valido (6 a 30 caracteres: minusculas, digitos y guiones).', 422);
        }

        return $proyecto;
    }

    /** @throws ProveedorIaException */
    public static function validarVariante(?string $variante): string
    {
        $variante = strtolower(trim((string) $variante));

        if ($variante === '') {
            return self::VARIANTE_DEFECTO;
        }

        if (!in_array($variante, self::VARIANTES, true)) {
            throw new ProveedorIaException('El endpoint de Bedrock debe ser mantle o runtime.', 422);
        }

        return $variante;
    }

    /**
     * Endpoint oficial derivado de la region (el que usa el SDK). Solo informativo: se guarda en base_url.
     * La region debe estar ya validada.
     */
    public static function endpoint(string $formato, string $region, ?string $variante = null): string
    {
        if ($formato === self::VERTEX) {
            return match ($region) {
                'global' => 'https://aiplatform.googleapis.com/v1',
                'us' => 'https://aiplatform.us.rep.googleapis.com/v1',
                'eu' => 'https://aiplatform.eu.rep.googleapis.com/v1',
                default => 'https://' . $region . '-aiplatform.googleapis.com/v1',
            };
        }

        return ($variante ?? self::VARIANTE_DEFECTO) === 'runtime'
            ? 'https://bedrock-runtime.' . $region . '.amazonaws.com'
            : 'https://bedrock-mantle.' . $region . '.api.aws/anthropic';
    }

    /**
     * Credenciales de Bedrock validadas.
     *
     * @return array{access_key_id: string, secret_access_key: string, session_token: string|null}
     * @throws ProveedorIaException
     */
    public static function credencialesBedrock(string $accessKeyId, string $secretAccessKey, ?string $sessionToken): array
    {
        $accessKeyId = trim($accessKeyId);
        $secretAccessKey = trim($secretAccessKey);
        $sessionToken = $sessionToken === null || trim($sessionToken) === '' ? null : trim($sessionToken);

        if (preg_match('/^[A-Z0-9]{16,128}$/', $accessKeyId) !== 1) {
            throw new ProveedorIaException('El Access Key ID de AWS no es valido (letras mayusculas y digitos, 16 a 128).', 422);
        }

        if (preg_match('#^[A-Za-z0-9/+=]{20,128}$#', $secretAccessKey) !== 1) {
            throw new ProveedorIaException('El Secret Access Key de AWS no es valido.', 422);
        }

        if ($sessionToken !== null && preg_match('/^[\x21-\x7e]{16,4096}$/', $sessionToken) !== 1) {
            throw new ProveedorIaException('El Session Token de AWS no es valido.', 422);
        }

        return ['access_key_id' => $accessKeyId, 'secret_access_key' => $secretAccessKey, 'session_token' => $sessionToken];
    }

    /**
     * Valida el JSON de una cuenta de servicio de Google Cloud y deja solo lo necesario. El token_uri
     * se fija al oficial: el JSON lo trae y un valor ajeno mandaria la llave privada firmada a otro host.
     *
     * @return array{cuenta: array<string, string>, client_email: string, project_id: string|null}
     * @throws ProveedorIaException
     */
    public static function cuentaServicio(string $json): array
    {
        $datos = json_decode(trim($json), true);

        if (!is_array($datos) || ($datos['type'] ?? '') !== 'service_account') {
            throw new ProveedorIaException('El JSON no es de una cuenta de servicio de Google Cloud (falta "type": "service_account").', 422);
        }

        $email = (string) ($datos['client_email'] ?? '');
        $llave = (string) ($datos['private_key'] ?? '');

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false || strlen($email) > 150) {
            throw new ProveedorIaException('El JSON de la cuenta de servicio no trae un client_email valido.', 422);
        }

        if (!str_contains($llave, 'PRIVATE KEY') || @openssl_pkey_get_private($llave) === false) {
            throw new ProveedorIaException('El JSON de la cuenta de servicio no trae una private_key valida.', 422);
        }

        $cuenta = [
            'type' => 'service_account',
            'client_email' => $email,
            'private_key' => $llave,
            'token_uri' => self::TOKEN_URI_GOOGLE,
        ];

        foreach (['project_id', 'private_key_id', 'client_id'] as $campo) {
            if (isset($datos[$campo]) && is_scalar($datos[$campo])) {
                $cuenta[$campo] = (string) $datos[$campo];
            }
        }

        $proyecto = $cuenta['project_id'] ?? null;

        return ['cuenta' => $cuenta, 'client_email' => $email, 'project_id' => $proyecto !== '' ? $proyecto : null];
    }

    /** Texto no secreto para mostrar (ultimos 4 del access key id). */
    public static function etiquetaBedrock(string $accessKeyId): string
    {
        return 'AWS …' . substr($accessKeyId, -4);
    }

    /**
     * Problemas de configuracion de una configuracion efectiva de bedrock/vertex (sin red).
     *
     * @param array<string, mixed> $cfg
     * @return list<string>
     */
    public static function problemas(array $cfg): array
    {
        $formato = (string) ($cfg['formato'] ?? '');
        $problemas = [];

        try {
            self::validarRegion($formato, (string) ($cfg['region'] ?? ''));
        } catch (ProveedorIaException $e) {
            $problemas[] = $e->getMessage();
        }

        $cred = $cfg['credenciales'] ?? null;

        if ($formato === self::BEDROCK) {
            if (!is_array($cred) || ($cred['access_key_id'] ?? '') === '' || ($cred['secret_access_key'] ?? '') === '') {
                $problemas[] = 'Faltan las credenciales de AWS (Access Key ID y Secret Access Key).';
            }

            if (!class_exists(\Aws\Credentials\Credentials::class)) {
                $problemas[] = 'Falta el paquete aws/aws-sdk-php: ejecute "composer install".';
            }
        } elseif ($formato === self::VERTEX) {
            if (!is_array($cred) || !is_array($cred['cuenta_servicio'] ?? null)) {
                $problemas[] = 'Falta el JSON de la cuenta de servicio de Google Cloud.';
            }

            try {
                self::validarProyecto((string) ($cfg['proyecto'] ?? ''));
            } catch (ProveedorIaException $e) {
                $problemas[] = $e->getMessage();
            }

            if (!interface_exists(\Google\Auth\FetchAuthTokenInterface::class)) {
                $problemas[] = 'Falta el paquete google/auth: ejecute "composer install".';
            }
        }

        if (trim((string) ($cfg['modelo_e14'] ?? '')) === '') {
            $problemas[] = 'Falta el modelo.';
        }

        return $problemas;
    }

    // -----------------------------------------------------------------
    // Cliente del SDK
    // -----------------------------------------------------------------

    /**
     * Cliente del SDK para bedrock o vertex. Todo el host sale de la region validada: se pasa
     * baseUrl explicito para que ninguna variable de entorno (ANTHROPIC_*_BASE_URL) lo cambie.
     *
     * @param array<string, mixed> $cred credenciales descifradas
     * @param array<string, mixed> $opciones requestOptions del SDK (timeout, maxRetries, transporter)
     * @param object|null $credencialesGoogle (pruebas) FetchAuthTokenInterface que reemplaza a la cuenta de servicio
     * @throws ProveedorIaException
     */
    public static function crearCliente(
        string $formato,
        string $region,
        ?string $proyecto,
        ?string $variante,
        array $cred,
        array $opciones,
        ?object $credencialesGoogle = null
    ): Client|MantleClient {
        $region = self::validarRegion($formato, $region);

        if ($formato === self::BEDROCK) {
            $variante = self::validarVariante($variante);
            $id = (string) ($cred['access_key_id'] ?? '');
            $secreto = (string) ($cred['secret_access_key'] ?? '');
            $token = ($cred['session_token'] ?? null) === null || $cred['session_token'] === '' ? null : (string) $cred['session_token'];

            if ($id === '' || $secreto === '') {
                throw new ProveedorIaException('Faltan las credenciales de AWS.', 422);
            }

            if (!class_exists(\Aws\Credentials\Credentials::class)) {
                throw new ProveedorIaException('Falta el paquete aws/aws-sdk-php: ejecute "composer install".', 500);
            }

            $baseUrl = self::endpoint($formato, $region, $variante);

            if ($variante === 'runtime') {
                return BedrockClient::withCredentials($id, $secreto, $region, $token, $baseUrl, $opciones);
            }

            return new MantleClient(
                awsAccessKey: $id,
                awsSecretAccessKey: $secreto,
                awsSessionToken: $token,
                awsRegion: $region,
                baseUrl: $baseUrl,
                requestOptions: $opciones
            );
        }

        if ($formato === self::VERTEX) {
            $proyecto = self::validarProyecto($proyecto);

            if (!interface_exists(\Google\Auth\FetchAuthTokenInterface::class)) {
                throw new ProveedorIaException('Falta el paquete google/auth: ejecute "composer install".', 500);
            }

            if ($credencialesGoogle === null) {
                $cuenta = $cred['cuenta_servicio'] ?? null;

                if (!is_array($cuenta)) {
                    throw new ProveedorIaException('Falta el JSON de la cuenta de servicio de Google Cloud.', 422);
                }

                $cuenta['token_uri'] = self::TOKEN_URI_GOOGLE;

                try {
                    $credencialesGoogle = new TokenGoogleConTimeout(new ServiceAccountCredentials(self::SCOPE_GOOGLE, $cuenta));
                } catch (Throwable $e) {
                    throw new ProveedorIaException('La cuenta de servicio de Google Cloud no es valida.', 422, $e);
                }
            }

            /** @var \Google\Auth\FetchAuthTokenInterface $credencialesGoogle */
            return VertexClient::withCredentials(
                $credencialesGoogle,
                region: $region,
                projectId: $proyecto,
                baseUrl: self::endpoint($formato, $region),
                requestOptions: $opciones
            );
        }

        throw new ProveedorIaException('Formato de nube desconocido.', 422);
    }

    // -----------------------------------------------------------------
    // Saneado y precios
    // -----------------------------------------------------------------

    /**
     * Quita de un mensaje de error todo lo que parezca un secreto: los valores conocidos, firmas
     * SigV4, cabeceras Authorization, tokens de Google y llaves privadas PEM.
     *
     * @param list<string> $secretos valores exactos a ocultar
     */
    public static function sanearError(string $texto, array $secretos = []): string
    {
        foreach ($secretos as $s) {
            if (strlen($s) >= 6) {
                $texto = str_replace($s, '[oculto]', $texto);
            }
        }

        $patrones = [
            '/-----BEGIN [A-Z ]*PRIVATE KEY-----.*?(?:-----END [A-Z ]*PRIVATE KEY-----|$)/s' => '[llave oculta]',
            '/\b(?:AKIA|ASIA|AIDA|AROA)[A-Z0-9]{12,}\b/' => '[access key oculto]',
            '/Signature=[0-9a-fA-F]{16,}/' => 'Signature=[oculto]',
            '/(Authorization["\']?\s*[:=]\s*["\']?)[^\r\n"\']+/i' => '$1[oculto]',
            '/(X-Amz-Security-Token["\']?\s*[:=]\s*["\']?)[^\r\n"\']+/i' => '$1[oculto]',
            '/\b(?:Bearer|bearer)\s+[A-Za-z0-9._~+\/=-]{8,}/' => 'Bearer [oculto]',
            '/\bya29\.[A-Za-z0-9._-]+/' => '[token oculto]',
            '/\bsk-ant-[A-Za-z0-9_-]+/' => '[clave oculta]',
            '/("(?:private_key|access_token|client_secret)"\s*:\s*)"[^"]*"/' => '$1"[oculto]"',
        ];

        foreach ($patrones as $patron => $reemplazo) {
            $texto = (string) preg_replace($patron, $reemplazo, $texto);
        }

        return mb_substr($texto, 0, 600);
    }

    /**
     * Valores secretos de una configuracion de credenciales (para saneado).
     *
     * @param mixed $cred
     * @return list<string>
     */
    public static function secretosDe(mixed $cred): array
    {
        $valores = [];

        if (!is_array($cred)) {
            return $valores;
        }

        foreach (['access_key_id', 'secret_access_key', 'session_token'] as $k) {
            if (is_string($cred[$k] ?? null) && $cred[$k] !== '') {
                $valores[] = $cred[$k];
            }
        }

        if (is_array($cred['cuenta_servicio'] ?? null)) {
            foreach (['private_key', 'private_key_id'] as $k) {
                if (is_string($cred['cuenta_servicio'][$k] ?? null) && $cred['cuenta_servicio'][$k] !== '') {
                    $valores[] = $cred['cuenta_servicio'][$k];
                }
            }
        }

        return $valores;
    }

    /**
     * Id de modelo sin los adornos de la nube, para buscar su precio de lista: quita el ARN, los
     * prefijos de region/perfil de inferencia (us., eu., global., ...), "anthropic." y el sufijo
     * "@version" de Vertex. "us.anthropic.claude-sonnet-5-5" -> "claude-sonnet-5-5".
     */
    public static function normalizarModelo(string $modelo): string
    {
        $modelo = strtolower(trim($modelo));

        if (str_starts_with($modelo, 'arn:') && str_contains($modelo, '/')) {
            $modelo = substr($modelo, (int) strrpos($modelo, '/') + 1);
        }

        $modelo = (string) preg_replace('/^(?:(?:global|us|eu|apac|jp|au|ca|us-gov)\.)?anthropic\./', '', $modelo);
        $modelo = (string) preg_replace('/^(?:global|us|eu|apac|jp|au|ca)\.(?=claude)/', '', $modelo);

        return explode('@', $modelo, 2)[0];
    }
}
