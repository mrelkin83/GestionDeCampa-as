<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Autenticacion por token portador (Bearer).
 *
 * Reimplementa el esquema que usaba Sanctum y conserva su formato de
 * token ("{id}|{secreto}") y su tabla personal_access_tokens guardando
 * solo el hash SHA-256 del secreto. Resultado: los tokens ya emitidos
 * siguen siendo validos despues de la migracion y un volcado de la base
 * de datos no permite suplantar a nadie.
 */
final class Auth
{
    private const TABLE = 'personal_access_tokens';

    private static ?Model $user = null;

    /**
     * Emite un token nuevo y devuelve el texto plano, que solo se puede
     * ver en este momento.
     */
    public static function createToken(Model $user, string $name = 'auth-token'): string
    {
        $secret = Hash::randomToken(20);
        $ttl = (int) Config::get('auth.token_lifetime_hours', 24);

        $id = (new QueryBuilder(self::TABLE))->insertGetId([
            'tokenable_type' => $user::class,
            'tokenable_id' => $user->getKey(),
            'name' => $name,
            'token' => hash('sha256', $secret),
            'abilities' => json_encode(['*'], JSON_THROW_ON_ERROR),
            'expires_at' => $ttl > 0 ? Dates::addHours($ttl)->format('Y-m-d H:i:s') : null,
            'created_at' => Dates::nowString(),
            'updated_at' => Dates::nowString(),
        ]);

        return $id . '|' . $secret;
    }

    /**
     * Resuelve el usuario a partir del token recibido, o null si el token
     * es invalido, expirado o el usuario ya no existe.
     */
    public static function resolve(string $token): ?Model
    {
        $parts = explode('|', $token, 2);

        if (count($parts) !== 2 || !ctype_digit($parts[0])) {
            return null;
        }

        [$id, $secret] = $parts;

        $row = (new QueryBuilder(self::TABLE))
            ->where('id', '=', (int) $id)
            ->first();

        if (!is_array($row)) {
            return null;
        }

        // Comparacion en tiempo constante: evita distinguir tokens por el
        // tiempo que tarda la verificacion.
        if (!hash_equals((string) $row['token'], hash('sha256', $secret))) {
            return null;
        }

        $expiresAt = $row['expires_at'] ?? null;

        if (is_string($expiresAt) && $expiresAt !== '') {
            $expiry = Dates::parse($expiresAt);

            if ($expiry !== null && $expiry < Dates::now()) {
                return null;
            }
        }

        /** @var class-string<Model>|null $modelClass */
        $modelClass = is_string($row['tokenable_type'] ?? null) ? $row['tokenable_type'] : null;

        if ($modelClass === null || !class_exists($modelClass) || !is_subclass_of($modelClass, Model::class)) {
            return null;
        }

        $user = $modelClass::find((int) $row['tokenable_id']);

        if ($user === null) {
            return null;
        }

        self::$user = $user;
        self::$currentTokenId = (int) $row['id'];

        self::touch((int) $row['id']);

        return $user;
    }

    private static ?int $currentTokenId = null;

    /**
     * Marca el token como usado. Se hace en una consulta aparte y sin
     * fallar la peticion si algo sale mal: es telemetria, no autorizacion.
     */
    private static function touch(int $tokenId): void
    {
        try {
            (new QueryBuilder(self::TABLE))
                ->where('id', '=', $tokenId)
                ->update(['last_used_at' => Dates::nowString()]);
        } catch (\Throwable) {
            // Sin efecto en la autenticacion.
        }
    }

    public static function currentTokenId(): ?int
    {
        return self::$currentTokenId;
    }

    /** Revoca el token con el que se hizo la peticion actual (logout). */
    public static function revokeCurrentToken(): bool
    {
        if (self::$currentTokenId === null) {
            return false;
        }

        $deleted = (new QueryBuilder(self::TABLE))
            ->where('id', '=', self::$currentTokenId)
            ->delete();

        self::$currentTokenId = null;
        self::$user = null;

        return $deleted > 0;
    }

    /**
     * Revoca todos los tokens del usuario salvo, opcionalmente, uno.
     * Lo usa el cambio de contrasena para cerrar las demas sesiones.
     */
    public static function revokeOtherTokens(Model $user, ?int $exceptTokenId = null): int
    {
        $query = (new QueryBuilder(self::TABLE))
            ->where('tokenable_type', '=', $user::class)
            ->where('tokenable_id', '=', $user->getKey());

        if ($exceptTokenId !== null) {
            $query->where('id', '!=', $exceptTokenId);
        }

        return $query->delete();
    }

    public static function revokeAllTokens(Model $user): int
    {
        return self::revokeOtherTokens($user, null);
    }

    public static function user(): ?Model
    {
        return self::$user;
    }

    public static function setUser(?Model $user): void
    {
        self::$user = $user;
    }

    public static function check(): bool
    {
        return self::$user !== null;
    }

    public static function id(): int|string|null
    {
        return self::$user?->getKey();
    }

    /** Elimina los tokens caducados. Para una tarea programada. */
    public static function pruneExpired(): int
    {
        return (new QueryBuilder(self::TABLE))
            ->whereNotNull('expires_at')
            ->where('expires_at', '<', Dates::nowString())
            ->delete();
    }

    /** Solo para los tests: limpia el estado estatico entre casos. */
    public static function flush(): void
    {
        self::$user = null;
        self::$currentTokenId = null;
    }
}
