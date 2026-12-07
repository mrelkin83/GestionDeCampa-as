<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Auth;
use App\Core\Database;
use App\Core\Logger;
use App\Core\Model;
use App\Core\Request;
use Throwable;

/**
 * Registro de auditoria de solo insercion.
 *
 * La tabla `auditoria` rechaza UPDATE y DELETE por trigger: lo que se
 * escribe aqui no se puede alterar desde la aplicacion. El usuario, la IP
 * y el user agent salen de la peticion en curso (Request::actual()).
 *
 * Regla de fondo: auditar nunca rompe la operacion principal. Un fallo al
 * escribir va al log y la operacion sigue.
 */
final class Auditoria
{
    /** Claves que jamas se guardan en `datos` (claves, codigos y tokens). */
    private const SENSIBLES = [
        'password', 'password_confirmation', 'current_password', 'new_password',
        'clave', 'codigo', 'codigo_acceso', 'token', 'secret', 'api_key', 'authorization',
    ];

    /** Mientras sea mayor que 0 no se escriben entradas individuales (importaciones masivas). */
    private static int $silencio = 0;

    /**
     * Registra una accion.
     *
     * @param array<string, mixed> $datos contexto de la accion (sin claves ni tokens)
     * @param Model|null $usuario quien actua, si la peticion aun no lo conoce (login)
     */
    public static function registrar(
        string $accion,
        string $entidad,
        int|string|null $entidadId = null,
        array $datos = [],
        ?Model $usuario = null
    ): void {
        if (self::$silencio > 0) {
            return;
        }

        try {
            $peticion = Request::actual();
            $actor = $usuario ?? ($peticion !== null ? $peticion->user() : Auth::user());

            $ip = null;
            $agente = null;

            if ($peticion !== null) {
                $ip = $peticion->ip();
                $agente = mb_substr($peticion->userAgent(), 0, 255);
            }

            $json = $datos === []
                ? null
                : json_encode(self::limpiar($datos), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR);

            Database::connection()->insert(
                'INSERT INTO `auditoria` (`user_id`, `rol`, `accion`, `entidad`, `entidad_id`, `datos`, `ip`, `user_agent`, `created_at`)'
                . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [
                    $actor?->getKey(),
                    $actor === null ? null : self::rolDe($actor),
                    mb_substr($accion, 0, 80),
                    mb_substr($entidad, 0, 60),
                    $entidadId !== null && is_numeric($entidadId) ? (int) $entidadId : null,
                    $json === false ? null : $json,
                    $ip === '' ? null : $ip,
                    $agente === '' ? null : $agente,
                    \App\Core\Dates::nowString(),
                ]
            );
        } catch (Throwable $e) {
            Logger::error('No se pudo escribir la auditoria', [
                'accion' => $accion,
                'entidad' => $entidad,
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Ejecuta $trabajo sin escribir entradas individuales: lo usan las
     * importaciones masivas, que dejan una sola entrada resumen.
     *
     * @template T
     * @param callable(): T $trabajo
     * @return T
     */
    public static function sinDetalle(callable $trabajo): mixed
    {
        ++self::$silencio;

        try {
            return $trabajo();
        } finally {
            --self::$silencio;
        }
    }

    /** @param array<string, mixed> $datos */
    private static function limpiar(array $datos): array
    {
        $limpio = [];

        foreach ($datos as $clave => $valor) {
            if (in_array(strtolower((string) $clave), self::SENSIBLES, true)) {
                continue;
            }

            $limpio[$clave] = is_array($valor) ? self::limpiar($valor) : $valor;
        }

        return $limpio;
    }

    private static function rolDe(Model $usuario): ?string
    {
        try {
            $rol = $usuario->role;

            return $rol instanceof Model ? (string) $rol->getAttribute('name') : null;
        } catch (Throwable) {
            return null;
        }
    }
}
