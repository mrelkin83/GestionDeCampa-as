<?php

declare(strict_types=1);

namespace App\Core;

use RuntimeException;

/**
 * Cifrado simetrico de secretos guardados en la base (claves de API).
 *
 * libsodium secretbox (XSalsa20-Poly1305, autenticado): la llave se deriva
 * de APP_KEY con BLAKE2b y un contexto fijo, de modo que APP_KEY nunca se usa
 * directamente. Cada cifrado lleva un nonce aleatorio; el resultado es
 * base64(nonce || texto cifrado). Cambiar APP_KEY vuelve ilegibles los
 * secretos ya guardados: hay que volver a escribirlos.
 */
final class Cifrado
{
    private const CONTEXTO = 'plataforma-electoral:secretos:v1';

    public static function cifrar(string $texto): string
    {
        $llave = self::llave();
        $nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $cifrado = sodium_crypto_secretbox($texto, $nonce, $llave);
        sodium_memzero($llave);

        return base64_encode($nonce . $cifrado);
    }

    /** @throws RuntimeException si falta APP_KEY, el dato esta corrupto o la llave no coincide */
    public static function descifrar(string $codificado): string
    {
        $llave = self::llave();
        $crudo = base64_decode($codificado, true);
        $minimo = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES + SODIUM_CRYPTO_SECRETBOX_MACBYTES;

        if ($crudo === false || strlen($crudo) < $minimo) {
            sodium_memzero($llave);

            throw new RuntimeException('El secreto guardado esta corrupto.');
        }

        $nonce = substr($crudo, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $texto = sodium_crypto_secretbox_open(substr($crudo, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $llave);
        sodium_memzero($llave);

        if ($texto === false) {
            throw new RuntimeException('No se pudo descifrar el secreto: APP_KEY cambio o el dato esta alterado.');
        }

        return $texto;
    }

    /** True si hay APP_KEY para cifrar. */
    public static function disponible(): bool
    {
        return trim((string) Config::get('app.key', '')) !== '';
    }

    private static function llave(): string
    {
        $base = trim((string) Config::get('app.key', ''));

        if ($base === '') {
            throw new RuntimeException(
                'Falta APP_KEY en el .env: es necesaria para cifrar las claves de API. '
                . "Genera una con: php -r \"echo 'base64:' . base64_encode(random_bytes(32)), PHP_EOL;\""
            );
        }

        if (str_starts_with($base, 'base64:')) {
            $decodificada = base64_decode(substr($base, 7), true);
            $base = $decodificada === false || $decodificada === '' ? $base : $decodificada;
        }

        return sodium_crypto_generichash(self::CONTEXTO . "\0" . $base, '', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
    }
}
