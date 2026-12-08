<?php

declare(strict_types=1);

namespace App\Support;

use App\Core\Cifrado;
use App\Core\Config;
use Throwable;

/**
 * Auditoria de un .env de produccion. Recibe las variables como arreglo y devuelve
 * resultados por variable (OK, AVISO o ERROR) con un motivo que NUNCA incluye valores:
 * sirve para pegar la salida en un ticket sin filtrar secretos.
 *
 * Lo usan scripts/verificar-env-produccion.php y scripts/setup.sh.
 */
final class VerificadorEnvProduccion
{
    public const OK = 'OK';
    public const AVISO = 'AVISO';
    public const ERROR = 'ERROR';

    public const PATRON_ARN_SNS = '/^arn:aws:sns:[a-z0-9-]+:[0-9]{12}:[A-Za-z0-9_-]+$/';

    /**
     * @param string $raiz raiz del proyecto (para resolver ACTAS_PATH relativa y detectar public/)
     */
    public function __construct(private readonly string $raiz)
    {
    }

    /**
     * @param array<string, string> $vars
     * @return list<array{variable: string, nivel: string, motivo: string}>
     */
    public function verificar(array $vars): array
    {
        $r = [];
        $v = static fn (string $k): string => trim((string) ($vars[$k] ?? ''));
        $add = static function (string $variable, string $nivel, string $motivo) use (&$r): void {
            $r[] = ['variable' => $variable, 'nivel' => $nivel, 'motivo' => $motivo];
        };

        // APP_ENV / APP_DEBUG
        $v('APP_ENV') === 'production'
            ? $add('APP_ENV', self::OK, 'production')
            : $add('APP_ENV', self::ERROR, 'debe ser production');

        in_array(strtolower($v('APP_DEBUG')), ['false', '0', '(false)'], true)
            ? $add('APP_DEBUG', self::OK, 'false')
            : $add('APP_DEBUG', self::ERROR, 'debe ser false (no definida o activa)');

        // APP_KEY
        $errorClave = $this->errorDeClave($v('APP_KEY'));
        $errorClave === null
            ? $add('APP_KEY', self::OK, 'definida y valida para el cifrado de claves')
            : $add('APP_KEY', self::ERROR, $errorClave);

        // APP_URL
        preg_match('#^https://[^\s/]+#i', $v('APP_URL')) === 1
            ? $add('APP_URL', self::OK, 'usa https')
            : $add('APP_URL', self::ERROR, 'debe empezar por https://');

        // Base de datos
        $v('DB_PASSWORD') !== ''
            ? $add('DB_PASSWORD', self::OK, 'definida')
            : $add('DB_PASSWORD', self::ERROR, 'esta vacia');

        if ($v('DB_MIGRATE_USERNAME') === '') {
            $add('DB_MIGRATE_USERNAME', self::ERROR, 'falta (la app no debe ejecutarse con el usuario que tiene DDL)');
        } elseif ($v('DB_MIGRATE_USERNAME') === $v('DB_USERNAME')) {
            $add('DB_MIGRATE_USERNAME', self::ERROR, 'es igual a DB_USERNAME: deben ser usuarios distintos');
        } else {
            $add('DB_MIGRATE_USERNAME', self::OK, 'definido y distinto de DB_USERNAME');
        }

        if ($v('DB_MIGRATE_PASSWORD') === '') {
            $add('DB_MIGRATE_PASSWORD', self::ERROR, 'falta');
        } elseif ($v('DB_MIGRATE_PASSWORD') === $v('DB_PASSWORD')) {
            $add('DB_MIGRATE_PASSWORD', self::ERROR, 'es igual a DB_PASSWORD: use una contrasena distinta');
        } else {
            $add('DB_MIGRATE_PASSWORD', self::OK, 'definida y distinta de DB_PASSWORD');
        }

        // Proxies de confianza
        if ($v('TRUSTED_PROXIES') === '') {
            $add('TRUSTED_PROXIES', self::ERROR, 'esta vacia: detras de nginx/Apache toda IP llega como 127.0.0.1 y el limite de login afecta a todos juntos');
        } else {
            $m = self::validarProxies($v('TRUSTED_PROXIES'));
            $m === null
                ? $add('TRUSTED_PROXIES', self::OK, 'definida y bien formada')
                : $add('TRUSTED_PROXIES', self::ERROR, $m);
        }

        // SES SNS
        $arn = $v('SES_SNS_TOPIC_ARN');
        $hayCredencialesSes = $v('AWS_ACCESS_KEY_ID') !== '' || $v('AWS_SECRET_ACCESS_KEY') !== '' || $v('SES_FROM_EMAIL') !== '';

        if ($arn === '') {
            $hayCredencialesSes
                ? $add('SES_SNS_TOPIC_ARN', self::AVISO, 'vacia con SES/AWS configurado: el webhook de SES rechazara todo (rebotes y quejas no se registran)')
                : $add('SES_SNS_TOPIC_ARN', self::OK, 'vacia (SES no esta configurado)');
        } else {
            $m = self::validarArnSns($arn);
            $m === null
                ? $add('SES_SNS_TOPIC_ARN', self::OK, 'bien formada')
                : $add('SES_SNS_TOPIC_ARN', self::ERROR, $m);
        }

        // ACTAS_PATH
        $add(...$this->verificarActas($v('ACTAS_PATH')));

        // CORS
        $origenes = array_values(array_filter(array_map('trim', explode(',', $v('CORS_ALLOWED_ORIGINS')))));
        in_array('*', $origenes, true)
            ? $add('CORS_ALLOWED_ORIGINS', self::ERROR, 'contiene * (permite cualquier origen)')
            : $add('CORS_ALLOWED_ORIGINS', self::OK, $origenes === [] ? 'vacia (solo mismo origen)' : 'sin comodin');

        // MODULOS_ACTIVOS (opcional): ausente o vacia = todos los modulos. Las claves desconocidas se ignoran: se avisa.
        $add(...$this->verificarModulos($v('MODULOS_ACTIVOS')));

        return $r;
    }

    /**
     * @return array{0: string, 1: string, 2: string} variable, nivel, motivo
     */
    private function verificarModulos(string $valor): array
    {
        if ($valor === '') {
            return ['MODULOS_ACTIVOS', self::OK, 'no definida (todos los modulos activos)'];
        }

        try {
            $config = require $this->raiz . '/config/modulos.php';
            $validas = array_keys((array) ($config['catalogo'] ?? []));
        } catch (Throwable) {
            return ['MODULOS_ACTIVOS', self::AVISO, 'no se pudo leer config/modulos.php para validarla'];
        }

        $pedidas = array_values(array_unique(array_filter(array_map(static fn (string $c): string => strtolower(trim($c)), explode(',', $valor)), static fn (string $c): bool => $c !== '')));
        $desconocidas = array_values(array_diff($pedidas, $validas));

        if ($desconocidas !== []) {
            return ['MODULOS_ACTIVOS', self::AVISO, 'claves desconocidas (se ignoran): ' . implode(', ', $desconocidas) . '. Validas: ' . implode(', ', $validas)];
        }

        return ['MODULOS_ACTIVOS', self::OK, 'modulos activos: ' . implode(', ', $pedidas)];
    }

    /**
     * @param list<array{variable: string, nivel: string, motivo: string}> $resultados
     */
    public static function hayErrores(array $resultados): bool
    {
        foreach ($resultados as $x) {
            if ($x['nivel'] === self::ERROR) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<array{variable: string, nivel: string, motivo: string}> $resultados
     */
    public static function formatear(array $resultados): string
    {
        $salida = '';

        foreach ($resultados as $x) {
            $salida .= sprintf("  [%-5s] %s: %s\n", $x['nivel'], $x['variable'], $x['motivo']);
        }

        return $salida;
    }

    /** Lista separada por comas de IPs v4/v6 o CIDR. Devuelve null si es valida o el motivo (sin valores). */
    public static function validarProxies(string $lista): ?string
    {
        // Sin recortar: un espacio, comilla u otro caracter raro entre elementos es un error.
        foreach (explode(',', $lista) as $i => $item) {
            if ($item === '' || preg_match('/[\s"\'\\\\$`]/', $item) === 1) {
                return 'el elemento ' . ($i + 1) . ' esta vacio o contiene espacios, comillas u otros caracteres no admitidos';
            }

            $ip = $item;

            if (str_contains($item, '/')) {
                [$ip, $bits] = explode('/', $item, 2);

                if (preg_match('/^[0-9]{1,3}$/', $bits) !== 1) {
                    return 'el elemento ' . ($i + 1) . ' tiene un prefijo CIDR no numerico';
                }

                $max = filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6) !== false ? 128 : 32;

                if ((int) $bits > $max) {
                    return 'el elemento ' . ($i + 1) . ' tiene un prefijo CIDR fuera de rango';
                }
            }

            if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
                return 'el elemento ' . ($i + 1) . ' no es una IP v4/v6 ni un CIDR valido';
            }
        }

        return null;
    }

    /** Uno o varios ARN de temas SNS separados por coma. */
    public static function validarArnSns(string $lista): ?string
    {
        foreach (explode(',', $lista) as $i => $arn) {
            if (preg_match(self::PATRON_ARN_SNS, trim($arn)) !== 1) {
                return 'el ARN ' . ($i + 1) . ' esta mal formado (esperado arn:aws:sns:REGION:CUENTA(12 digitos):TEMA)';
            }
        }

        return null;
    }

    private function errorDeClave(string $clave): ?string
    {
        if ($clave === '') {
            return 'no esta definida (sin ella no se pueden cifrar las claves de API)';
        }

        $anterior = Config::get('app.key');
        Config::set('app.key', $clave);

        try {
            Cifrado::cifrar('verificacion');

            return null;
        } catch (Throwable $e) {
            // El mensaje de Cifrado no incluye el valor de la clave.
            return 'no es valida: ' . $e->getMessage();
        } finally {
            Config::set('app.key', $anterior ?? '');
        }
    }

    /**
     * @return array{0: string, 1: string, 2: string}
     */
    private function verificarActas(string $ruta): array
    {
        if ($ruta === '') {
            return ['ACTAS_PATH', self::AVISO, 'vacia: las fotos quedan en storage/uploads/actas dentro del proyecto (recomendado una ruta fuera del docroot y con respaldo)'];
        }

        $absoluta = str_starts_with($ruta, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $ruta) === 1
            ? $ruta
            : rtrim($this->raiz, '/\\') . '/' . $ruta;
        $norm = self::normalizar($absoluta);
        $public = self::normalizar(rtrim($this->raiz, '/\\') . '/public');

        if ($norm === $public || str_starts_with($norm . '/', $public . '/')) {
            return ['ACTAS_PATH', self::AVISO, 'esta dentro de public/: las fotos podrian servirse como archivos estaticos'];
        }

        return ['ACTAS_PATH', self::OK, 'definida y fuera de public/'];
    }

    private static function normalizar(string $ruta): string
    {
        $ruta = str_replace('\\', '/', $ruta);
        $partes = [];

        foreach (explode('/', $ruta) as $p) {
            if ($p === '' || $p === '.') {
                continue;
            }

            if ($p === '..') {
                array_pop($partes);

                continue;
            }

            $partes[] = $p;
        }

        return (str_starts_with($ruta, '/') ? '/' : '') . implode('/', $partes);
    }
}
