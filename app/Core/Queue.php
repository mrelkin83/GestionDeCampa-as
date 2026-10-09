<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Cola de trabajos sobre la tabla `jobs`.
 *
 * Reemplaza a la cola de Laravel y a la de bull que usaba el servicio de
 * Node: un trabajo es una fila con su cola, su carga util en JSON y el
 * momento a partir del cual puede ejecutarse. El proceso trabajador que
 * las consume llega en la fase 9; hasta entonces los trabajos se acumulan
 * aqui, que es exactamente lo que hacia la cola anterior cuando nadie
 * atendia la suya.
 *
 * El formato de la carga util es {tipo, datos}, legible sin deserializar
 * objetos de PHP, de modo que la cola se puede inspeccionar con SQL.
 */
final class Queue
{
    /**
     * Encola un trabajo y devuelve su id.
     *
     * @param array<string, mixed> $datos
     * @param int $retrasoSegundos segundos a esperar antes de poder ejecutarlo
     */
    public static function push(string $tipo, array $datos = [], string $cola = 'default', int $retrasoSegundos = 0): int
    {
        $ahora = Dates::now()->getTimestamp();

        return Database::connection()->insert(
            'INSERT INTO `jobs` (`queue`, `payload`, `attempts`, `available_at`, `created_at`)'
            . ' VALUES (?, ?, 0, ?, ?)',
            [
                $cola,
                (string) json_encode(['tipo' => $tipo, 'datos' => $datos], JSON_UNESCAPED_UNICODE),
                $ahora + max(0, $retrasoSegundos),
                $ahora,
            ]
        );
    }

    /**
     * Encola varios trabajos del mismo tipo en una sola sentencia.
     *
     * Los envios masivos crean un trabajo por mensaje; insertarlos de uno
     * en uno multiplicaria las idas y vueltas a la base de datos.
     *
     * @param list<array<string, mixed>> $lotes una carga util por trabajo
     * @param int $porSegundo ritmo de salida; 0 los deja todos disponibles ya
     */
    public static function pushMany(string $tipo, array $lotes, string $cola = 'default', int $porSegundo = 0): int
    {
        if ($lotes === []) {
            return 0;
        }

        $ahora = Dates::now()->getTimestamp();
        $valores = [];
        $bindings = [];
        $indice = 0;

        foreach ($lotes as $datos) {
            // Salida escalonada, para no pasarse de los limites de ritmo
            // que imponen los proveedores de SMS y correo.
            $retraso = $porSegundo > 0 ? (int) floor($indice / $porSegundo) : 0;

            $valores[] = '(?, ?, 0, ?, ?)';
            $bindings[] = $cola;
            $bindings[] = (string) json_encode(['tipo' => $tipo, 'datos' => $datos], JSON_UNESCAPED_UNICODE);
            $bindings[] = $ahora + $retraso;
            $bindings[] = $ahora;

            ++$indice;
        }

        return Database::connection()->affectingStatement(
            'INSERT INTO `jobs` (`queue`, `payload`, `attempts`, `available_at`, `created_at`) VALUES '
            . implode(', ', $valores),
            $bindings
        );
    }

    /** Trabajos pendientes en una cola. Util para diagnostico y pruebas. */
    public static function pending(string $cola = 'default'): int
    {
        $fila = Database::connection()->selectOne(
            'SELECT COUNT(*) AS total FROM `jobs` WHERE `queue` = ? AND `reserved_at` IS NULL',
            [$cola]
        );

        return (int) ($fila['total'] ?? 0);
    }
}
