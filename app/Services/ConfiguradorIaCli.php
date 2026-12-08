<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Cifrado;
use App\Core\Database;
use Throwable;

/**
 * Logica de scripts/configurar-ia.php: deja un proveedor de IA (y, opcionalmente, uno de respaldo con
 * otro modelo) configurado desde la consola, usando los mismos servicios que Ajustes > IA. Es idempotente
 * por nombre de proveedor. No hace llamadas a la API de IA y nunca devuelve la clave en sus mensajes.
 */
final class ConfiguradorIaCli
{
    public function __construct(
        private readonly ProveedorIaService $proveedores,
        private readonly PreciosIaService $precios,
    ) {
    }

    /**
     * @param array{
     *   nombre: string, base_url?: ?string, formato?: ?string, modelo?: ?string, activar?: bool,
     *   respaldo_modelo?: ?string, precio_entrada?: ?float, precio_salida?: ?float,
     *   precio_respaldo_entrada?: ?float, precio_respaldo_salida?: ?float,
     *   region?: ?string, proyecto?: ?string, endpoint?: ?string, respaldo?: bool, prioridad?: ?int
     * } $o
     * @param string|null $clave API key en claro (null = conservar la existente)
     * @param array<string, string> $secretos credenciales de la nube (bedrock/vertex), solo las que se den:
     *        aws_access_key_id, aws_secret_access_key, aws_session_token, cuenta_servicio_json (contenido del JSON)
     * @return list<string> lineas de resultado, sin secretos
     * @throws ProveedorIaException
     */
    public function aplicar(array $o, ?string $clave, array $secretos = []): array
    {
        $salida = [];
        $nombre = trim((string) ($o['nombre'] ?? ''));
        $baseUrl = $this->texto($o['base_url'] ?? null);
        $formato = $this->texto($o['formato'] ?? null);

        if ($nombre !== '' && mb_strlen($nombre) <= 100 && ProveedorNube::esNube($formato ?? (string) $this->formatoDe($nombre))) {
            return $this->aplicarNube($o, $formato ?? (string) $this->formatoDe($nombre), $secretos);
        }

        if (!empty($o['respaldo']) || $this->texto($o['region'] ?? null) !== null || $this->texto($o['proyecto'] ?? null) !== null || $this->texto($o['endpoint'] ?? null) !== null) {
            throw new ProveedorIaException('--region, --proyecto, --endpoint y --respaldo solo aplican a --formato=bedrock o --formato=vertex.', 422);
        }
        $modelo = $this->texto($o['modelo'] ?? null);
        $respaldoModelo = $this->texto($o['respaldo_modelo'] ?? null);
        $clave = $clave === null || trim($clave) === '' ? null : trim($clave);

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            throw new ProveedorIaException('--nombre es obligatorio (maximo 100 caracteres).', 422);
        }

        $nombreRespaldo = $respaldoModelo === null ? null : $nombre . ' (respaldo ' . $respaldoModelo . ')';

        if ($nombreRespaldo !== null && mb_strlen($nombreRespaldo) > 100) {
            throw new ProveedorIaException('El nombre del proveedor de respaldo supera 100 caracteres: acorte --nombre o el modelo.', 422);
        }

        foreach (['precio_entrada', 'precio_salida', 'precio_respaldo_entrada', 'precio_respaldo_salida'] as $k) {
            if (isset($o[$k]) && ((float) $o[$k] < 0 || (float) $o[$k] > 1_000_000)) {
                throw new ProveedorIaException("--{$k} debe estar entre 0 y 1000000 (USD por millon de tokens).", 422);
            }
        }

        if (($o['precio_respaldo_entrada'] ?? null) !== null || ($o['precio_respaldo_salida'] ?? null) !== null) {
            if ($respaldoModelo === null) {
                throw new ProveedorIaException('Los precios de respaldo requieren --respaldo-modelo.', 422);
            }
        }

        $existente = $this->buscar($nombre);

        if ($existente === null && $baseUrl === null) {
            throw new ProveedorIaException('El proveedor "' . $nombre . '" no existe: --base-url es obligatoria para crearlo.', 422);
        }

        if ($existente === null && $clave === null) {
            throw new ProveedorIaException('Falta la clave de API para crear el proveedor: use la variable de entorno IA_API_KEY (o stdin con --stdin).', 422);
        }

        if ($clave !== null && !Cifrado::disponible()) {
            throw new ProveedorIaException('Falta APP_KEY en el .env: es necesaria para guardar claves de API cifradas.', 422);
        }

        // ---- Proveedor principal -------------------------------------------------------------
        if ($existente === null) {
            $id = $this->proveedores->crear([
                'nombre' => $nombre,
                'formato' => $formato ?? 'anthropic',
                'base_url' => $baseUrl,
                'api_key' => $clave,
                'modelo' => $modelo ?? ProveedorIaService::MODELO_DEFECTO,
                'activo' => true,
            ]);
            $salida[] = "Proveedor \"{$nombre}\" creado (id {$id}).";
        } else {
            $id = (int) $existente['id'];
            $datos = $existente['activo'] ? [] : ['activo' => true];

            foreach (['base_url' => $baseUrl, 'formato' => $formato, 'modelo' => $modelo, 'api_key' => $clave] as $campo => $valor) {
                // actualizar() marca como cambiado todo campo que recibe: solo se envia lo que difiere.
                if ($valor !== null && ($campo === 'api_key' || $valor !== (string) ($existente[$campo === 'base_url' ? 'base_url' : $campo] ?? ''))) {
                    $datos[$campo] = $valor;
                }
            }

            $cambios = $this->proveedores->actualizar($id, $datos);
            $salida[] = $cambios === []
                ? "Proveedor \"{$nombre}\" (id {$id}): sin cambios."
                : "Proveedor \"{$nombre}\" (id {$id}) actualizado: " . implode(', ', $cambios) . '.';

            if (in_array(ProveedorIaService::CAMBIO_CLAVE_BORRADA_POR_URL, $cambios, true)) {
                $salida[] = 'AVISO: la URL cambio de servidor y se borro la clave guardada; vuelva a ejecutar con IA_API_KEY.';
            }
        }

        $principal = $this->proveedores->obtenerPublico($id);
        $modeloPrincipal = (string) ($principal['modelo'] ?? '') !== '' ? (string) $principal['modelo'] : ProveedorIaService::MODELO_DEFECTO;

        if (($o['precio_entrada'] ?? null) !== null || ($o['precio_salida'] ?? null) !== null) {
            $this->precios->guardar($id, $modeloPrincipal, $this->numero($o['precio_entrada'] ?? null), $this->numero($o['precio_salida'] ?? null));
            $salida[] = "Precio de {$modeloPrincipal} guardado para \"{$nombre}\".";
        }

        if (!empty($o['activar'])) {
            $this->proveedores->activar($id);
            $salida[] = "\"{$nombre}\" es ahora el proveedor ACTIVO.";
        }

        // ---- Respaldo -------------------------------------------------------------------------
        if ($nombreRespaldo !== null && $respaldoModelo !== null) {
            if ((string) ($principal['formato'] ?? '') !== 'anthropic') {
                throw new ProveedorIaException('El respaldo exige el formato anthropic; "' . $nombre . '" usa otro.', 422);
            }

            $claveRespaldo = $clave;
            $existenteResp = $this->buscar($nombreRespaldo);

            if ($claveRespaldo === null && $existenteResp === null) {
                $claveRespaldo = $this->claveGuardada($id);

                if ($claveRespaldo === null) {
                    throw new ProveedorIaException('No hay clave para el respaldo: el proveedor principal no tiene clave guardada. Use IA_API_KEY.', 422);
                }
            }

            if ($claveRespaldo !== null && !Cifrado::disponible()) {
                throw new ProveedorIaException('Falta APP_KEY en el .env: es necesaria para guardar claves de API cifradas.', 422);
            }

            $urlPrincipal = (string) $principal['base_url'];

            if ($existenteResp === null) {
                $idResp = $this->proveedores->crear([
                    'nombre' => $nombreRespaldo,
                    'formato' => 'anthropic',
                    'base_url' => $urlPrincipal,
                    'api_key' => $claveRespaldo,
                    'modelo' => $respaldoModelo,
                    'activo' => true,
                ]);
                $salida[] = "Proveedor de respaldo \"{$nombreRespaldo}\" creado (id {$idResp}).";
            } else {
                $idResp = (int) $existenteResp['id'];
                $datos = [];

                foreach (['formato' => 'anthropic', 'base_url' => $urlPrincipal, 'modelo' => $respaldoModelo] as $campo => $valor) {
                    if ($valor !== (string) ($existenteResp[$campo] ?? '')) {
                        $datos[$campo] = $valor;
                    }
                }

                if (!$existenteResp['activo']) {
                    $datos['activo'] = true;
                }

                if ($claveRespaldo !== null) {
                    $datos['api_key'] = $claveRespaldo;
                }

                $cambios = $this->proveedores->actualizar($idResp, $datos);
                $salida[] = $cambios === []
                    ? "Proveedor de respaldo \"{$nombreRespaldo}\" (id {$idResp}): sin cambios."
                    : "Proveedor de respaldo \"{$nombreRespaldo}\" (id {$idResp}) actualizado: " . implode(', ', $cambios) . '.';
            }

            // Prioridad 1; los demas respaldos que ya hubiera conservan su orden detras de este.
            $otros = array_values(array_filter($this->proveedores->respaldoIds(), static fn (int $x): bool => $x !== $idResp));
            $this->proveedores->guardarRespaldo(array_merge([$idResp], $otros));
            $salida[] = "\"{$nombreRespaldo}\" fijado como respaldo con prioridad 1.";

            if (($o['precio_respaldo_entrada'] ?? null) !== null || ($o['precio_respaldo_salida'] ?? null) !== null) {
                $this->precios->guardar($idResp, $respaldoModelo, $this->numero($o['precio_respaldo_entrada'] ?? null), $this->numero($o['precio_respaldo_salida'] ?? null));
                $salida[] = "Precio de {$respaldoModelo} guardado para el respaldo.";
            }
        }

        return $salida;
    }

    /**
     * Tabla de proveedores. Solo muestra los ultimos 4 caracteres de la clave, jamas la clave.
     *
     * @return list<string>
     */
    public function listar(): array
    {
        $filas = $this->proveedores->listar();

        if ($filas === []) {
            return ['No hay proveedores de IA configurados.'];
        }

        $lineas = [sprintf('%-4s %-40s %-30s %-10s %-6s %-7s %-9s %s', 'ID', 'NOMBRE', 'MODELO', 'FORMATO', 'ACTIVO', 'ELEGIDO', 'RESPALDO', 'CLAVE')];

        foreach ($filas as $f) {
            $ultimos = !$f['tiene_clave']
                ? '(sin clave)'
                : ($f['es_nube']
                    // Nube: etiqueta no secreta (ultimos 4 del access key id o client_email) y region.
                    ? (string) $f['api_key_mascara'] . ' [' . ($f['region'] ?? '') . ($f['proyecto'] !== null ? ' ' . $f['proyecto'] : '') . ']'
                    : '…' . substr((string) $f['api_key_mascara'], -4));
            $lineas[] = sprintf(
                '%-4d %-40s %-30s %-10s %-6s %-7s %-9s %s',
                $f['id'],
                mb_substr((string) $f['nombre'], 0, 40),
                mb_substr((string) ($f['modelo'] ?? ''), 0, 30),
                $f['formato'],
                $f['activo'] ? 'si' : 'no',
                $f['seleccionado'] ? 'si' : 'no',
                $f['prioridad_respaldo'] === null ? '-' : (string) $f['prioridad_respaldo'],
                $ultimos
            );
        }

        return $lineas;
    }

    /** Formato (anthropic, openai, bedrock, vertex) del proveedor con ese nombre, o null si no existe. */
    public function formatoDe(string $nombre): ?string
    {
        $f = $this->buscar(trim($nombre));

        return $f === null ? null : (string) $f['formato'];
    }

    /**
     * Crea o actualiza un proveedor de Claude en Amazon Bedrock o Google Vertex AI (idempotente por nombre),
     * y opcionalmente lo activa y/o lo deja en la cadena de respaldo. Sin llamadas a la nube.
     *
     * @param array<string, mixed> $o
     * @param array<string, string> $secretos
     * @return list<string>
     * @throws ProveedorIaException
     */
    private function aplicarNube(array $o, string $formato, array $secretos): array
    {
        $salida = [];
        $nombre = trim((string) ($o['nombre'] ?? ''));
        $etiqueta = ProveedorNube::etiquetaFormato($formato);

        foreach (['base_url' => '--base-url', 'respaldo_modelo' => '--respaldo-modelo'] as $k => $opcion) {
            if ($this->texto($o[$k] ?? null) !== null) {
                throw new ProveedorIaException("{$opcion} no aplica a {$etiqueta}: la URL sale de la region y el respaldo se fija con --respaldo.", 422);
            }
        }

        foreach (['precio_entrada', 'precio_salida'] as $k) {
            if (isset($o[$k]) && ((float) $o[$k] < 0 || (float) $o[$k] > 1_000_000)) {
                throw new ProveedorIaException("--{$k} debe estar entre 0 y 1000000 (USD por millon de tokens).", 422);
            }
        }

        if ($nombre === '' || mb_strlen($nombre) > 100) {
            throw new ProveedorIaException('--nombre es obligatorio (maximo 100 caracteres).', 422);
        }

        $existente = $this->buscar($nombre);

        if ($existente !== null && (string) $existente['formato'] !== $formato) {
            throw new ProveedorIaException('"' . $nombre . '" ya existe con otro formato: use otro --nombre.', 422);
        }

        $datos = array_filter([
            'region' => $this->texto($o['region'] ?? null),
            'proyecto' => $this->texto($o['proyecto'] ?? null),
            'variante' => $this->texto($o['endpoint'] ?? null),
            'modelo' => $this->texto($o['modelo'] ?? null),
        ], static fn (?string $v): bool => $v !== null);

        foreach (['aws_access_key_id', 'aws_secret_access_key', 'aws_session_token', 'cuenta_servicio_json'] as $k) {
            if (isset($secretos[$k]) && trim($secretos[$k]) !== '') {
                $datos[$k] = $secretos[$k];
            }
        }

        if ($existente === null) {
            if ($formato === ProveedorNube::BEDROCK && (!isset($datos['aws_access_key_id']) || !isset($datos['aws_secret_access_key']))) {
                throw new ProveedorIaException('Faltan las credenciales de AWS: use las variables de entorno AWS_ACCESS_KEY_ID y AWS_SECRET_ACCESS_KEY (y AWS_SESSION_TOKEN si son temporales).', 422);
            }

            if ($formato === ProveedorNube::VERTEX && !isset($datos['cuenta_servicio_json'])) {
                throw new ProveedorIaException('Falta la cuenta de servicio de Google Cloud: apunte GOOGLE_APPLICATION_CREDENTIALS al archivo JSON.', 422);
            }

            $id = $this->proveedores->crear(['nombre' => $nombre, 'formato' => $formato, 'activo' => true] + $datos);
            $salida[] = "Proveedor {$etiqueta} \"{$nombre}\" creado (id {$id}).";
        } else {
            $id = (int) $existente['id'];

            if (!$existente['activo']) {
                $datos['activo'] = true;
            }

            // actualizar() marca como cambiado todo campo que recibe: solo se envia lo que difiere.
            foreach (['region', 'proyecto', 'variante', 'modelo'] as $campo) {
                if (isset($datos[$campo]) && $datos[$campo] === (string) ($existente[$campo] ?? '')) {
                    unset($datos[$campo]);
                }
            }

            $cambios = $this->proveedores->actualizar($id, $datos);
            $salida[] = $cambios === []
                ? "Proveedor {$etiqueta} \"{$nombre}\" (id {$id}): sin cambios."
                : "Proveedor {$etiqueta} \"{$nombre}\" (id {$id}) actualizado: " . implode(', ', $cambios) . '.';
        }

        $publico = (array) $this->proveedores->obtenerPublico($id);
        $modelo = (string) ($publico['modelo'] ?? '') !== '' ? (string) $publico['modelo'] : ProveedorNube::modeloDefecto($formato);
        $salida[] = "Region {$publico['region']}, modelo {$modelo}" . ($publico['variante'] !== null ? ", endpoint {$publico['variante']}" : '')
            . ($publico['proyecto'] !== null ? ", proyecto {$publico['proyecto']}" : '') . '; credencial ' . ($publico['api_key_mascara'] ?? '(sin credenciales)') . '.';

        if (($o['precio_entrada'] ?? null) !== null || ($o['precio_salida'] ?? null) !== null) {
            $this->precios->guardar($id, $modelo, $this->numero($o['precio_entrada'] ?? null), $this->numero($o['precio_salida'] ?? null));
            $salida[] = "Precio de {$modelo} guardado para \"{$nombre}\".";
        }

        if (!empty($o['activar'])) {
            $this->proveedores->activar($id);
            $salida[] = "\"{$nombre}\" es ahora el proveedor ACTIVO.";
        }

        if (!empty($o['respaldo'])) {
            $antes = $this->proveedores->respaldoIds();
            $actuales = array_values(array_filter($antes, static fn (int $x): bool => $x !== $id));
            $prioridad = isset($o['prioridad']) ? max(1, (int) $o['prioridad']) : null;

            if ($prioridad === null) {
                // Sin --prioridad: conserva su sitio si ya era respaldo; si no, va al final de la cadena.
                $pos = array_search($id, $antes, true);
                $prioridad = $pos === false ? count($actuales) + 1 : $pos + 1;
            }

            array_splice($actuales, min($prioridad - 1, count($actuales)), 0, [$id]);
            $this->proveedores->guardarRespaldo($actuales);
            $salida[] = "\"{$nombre}\" fijado como respaldo con prioridad " . ((int) array_search($id, $actuales, true) + 1) . '.';
        }

        $salida[] = 'Sin llamadas a la nube. Compruebe las credenciales con "Probar conexion" en Ajustes > IA.';

        return $salida;
    }

    /** @return array<string, mixed>|null */
    private function buscar(string $nombre): ?array
    {
        foreach ($this->proveedores->listar() as $f) {
            if (strcasecmp((string) $f['nombre'], $nombre) === 0) {
                return $f;
            }
        }

        return null;
    }

    /** Clave en claro de un proveedor ya guardado (para reutilizarla en el respaldo), o null. */
    private function claveGuardada(int $id): ?string
    {
        $fila = Database::connection()->selectOne('SELECT `api_key_cifrada` FROM `ia_proveedores` WHERE `id` = ?', [$id]);
        $cifrada = (string) ($fila['api_key_cifrada'] ?? '');

        if ($cifrada === '') {
            return null;
        }

        try {
            return Cifrado::descifrar($cifrada);
        } catch (Throwable) {
            throw new ProveedorIaException('No se pudo descifrar la clave guardada (APP_KEY distinta). Use IA_API_KEY.', 422);
        }
    }

    private function texto(mixed $v): ?string
    {
        $t = is_scalar($v) ? trim((string) $v) : '';

        return $t === '' ? null : $t;
    }

    private function numero(mixed $v): ?float
    {
        return $v === null || $v === '' ? null : (float) $v;
    }
}
