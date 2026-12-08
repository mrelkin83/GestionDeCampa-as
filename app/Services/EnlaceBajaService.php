<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Config;

/**
 * Enlace firmado de baja que se agrega a los correos de la campana.
 *
 * El token lleva el votante y el canal, firmados con HMAC-SHA256 derivado de APP_KEY (no se puede fabricar ni
 * cambiar el votante). El enlace solo abre una pantalla de confirmacion: la baja se aplica con un POST, para que un
 * antivirus o la vista previa del correo no den de baja a nadie sin querer. Sin APP_KEY no hay enlace (no se firma con
 * una clave vacia).
 */
final class EnlaceBajaService
{
    private const VERSION = 'v1';

    /** URL absoluta de baja para ese votante, o null si no hay APP_KEY con que firmar. */
    public static function generar(int $votanteId, string $canal = 'email', ?int $ahora = null): ?string
    {
        $llave = self::llave();

        if ($llave === null) {
            return null;
        }

        $dias = (int) Config::get('comunicacion.enlace_baja_dias', 0);
        $expira = $dias > 0 ? ($ahora ?? time()) + $dias * 86400 : 0;
        $carga = self::VERSION . '.' . $votanteId . '.' . $canal . '.' . $expira;
        $firma = hash_hmac('sha256', $carga, $llave);
        $token = self::b64($carga) . '.' . substr($firma, 0, 40);

        return rtrim((string) Config::get('app.url', ''), '/') . '/baja/' . $token;
    }

    /**
     * Valida un token y devuelve lo que firma, o null si esta alterado o vencio.
     *
     * @return array{votante_id: int, canal: string}|null
     */
    public static function verificar(string $token, ?int $ahora = null): ?array
    {
        $llave = self::llave();

        if ($llave === null || substr_count($token, '.') !== 1) {
            return null;
        }

        [$b64, $firma] = explode('.', $token, 2);
        $carga = self::deb64($b64);

        if ($carga === null) {
            return null;
        }

        $esperada = substr(hash_hmac('sha256', $carga, $llave), 0, 40);

        if (!hash_equals($esperada, $firma)) {
            return null;
        }

        $partes = explode('.', $carga);

        if (count($partes) !== 4 || $partes[0] !== self::VERSION || !ctype_digit($partes[1]) || !in_array($partes[2], BajaComunicacionService::CANALES, true)) {
            return null;
        }

        $expira = (int) $partes[3];

        if ($expira > 0 && $expira < ($ahora ?? time())) {
            return null;
        }

        return ['votante_id' => (int) $partes[1], 'canal' => $partes[2]];
    }

    /** Pie para un correo HTML: con enlace si se puede firmar, y con una indicacion honesta si no. */
    public static function pieDeBaja(?string $url): string
    {
        $estilo = 'margin-top:24px;font-size:12px;color:#666666';

        if ($url === null) {
            return '<p style="' . $estilo . '">Si no deseas recibir mas mensajes de la campana, comunicate con ella y pide tu baja.</p>';
        }

        return '<p style="' . $estilo . '">Si no deseas recibir mas mensajes de la campana, puedes <a href="'
            . htmlspecialchars($url, ENT_QUOTES, 'UTF-8') . '">darte de baja aqui</a>.</p>';
    }

    private static function llave(): ?string
    {
        $k = trim((string) Config::get('app.key', ''));

        return $k === '' ? null : hash_hmac('sha256', 'baja-comunicacion:' . self::VERSION, $k);
    }

    private static function b64(string $s): string
    {
        return rtrim(strtr(base64_encode($s), '+/', '-_'), '=');
    }

    private static function deb64(string $s): ?string
    {
        $r = base64_decode(strtr($s, '-_', '+/'), true);

        return $r === false ? null : $r;
    }
}
