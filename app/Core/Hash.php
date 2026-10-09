<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Hashing de contrasenas con bcrypt.
 *
 * Se mantiene bcrypt a proposito: los hashes que ya existen en la tabla
 * users fueron generados por Laravel con bcrypt ($2y$...), y
 * password_verify() los valida sin cambios. Asi la migracion no obliga a
 * que ningun usuario restablezca su contrasena.
 */
final class Hash
{
    private const COST = 12;

    public static function make(string $value): string
    {
        return password_hash($value, PASSWORD_BCRYPT, ['cost' => self::COST]);
    }

    public static function check(string $value, ?string $hashed): bool
    {
        if ($hashed === null || $hashed === '') {
            // Sin hash no hay comparacion posible; se gasta igualmente el
            // tiempo de un bcrypt para no revelar por temporizacion que el
            // usuario no existe.
            password_verify($value, '$2y$12$' . str_repeat('x', 53));

            return false;
        }

        return password_verify($value, $hashed);
    }

    /** Indica si el hash quedo con parametros antiguos y conviene regenerarlo. */
    public static function needsRehash(string $hashed): bool
    {
        return password_needs_rehash($hashed, PASSWORD_BCRYPT, ['cost' => self::COST]);
    }

    /** Token aleatorio en hexadecimal, apto para tokens de API y enlaces. */
    public static function randomToken(int $bytes = 20): string
    {
        return bin2hex(random_bytes($bytes));
    }
}
