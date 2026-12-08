<?php

declare(strict_types=1);

namespace App\Support;

use PDO;

/**
 * Permisos MySQL del usuario de EJECUCION de la aplicacion.
 *
 * Dos usuarios por instalacion:
 *  - `<app>_migra` (DB_MIGRATE_USERNAME): DDL, triggers y GRANT OPTION. Solo lo
 *    usan scripts/migrar.php y scripts/setup.sh.
 *  - el usuario de ejecucion (DB_USERNAME): SELECT/INSERT/UPDATE/DELETE por
 *    tabla y EXECUTE. Sin DDL ni TRIGGER (no puede DROP TRIGGER sobre la
 *    auditoria) y SIN UPDATE/DELETE sobre `auditoria` (solo SELECT/INSERT).
 *
 * Como MySQL no permite quitar un privilegio de una tabla concedido a nivel de
 * base de datos, los permisos se conceden TABLA POR TABLA; por eso esta rutina
 * se ejecuta despues de cada migracion (puede haber tablas nuevas).
 */
final class PermisosBd
{
    /** Tablas de solo anadir: el usuario de ejecucion no puede modificarlas ni borrarlas. */
    public const SOLO_INSERCION = ['auditoria'];

    /** Privilegios a nivel de base que el usuario de ejecucion NO debe tener. */
    private const PRIVILEGIOS_AMPLIOS = 'SELECT, INSERT, UPDATE, DELETE, CREATE, DROP, ALTER, INDEX, REFERENCES, LOCK TABLES, CREATE ROUTINE, ALTER ROUTINE, TRIGGER, EVENT, SHOW VIEW, CREATE VIEW';

    /** @return list<string> sentencias GRANT/REVOKE ya montadas */
    public static function sentencias(PDO $pdo, string $base, string $usuario, string $host): array
    {
        $u = $pdo->quote($usuario) . '@' . $pdo->quote($host);
        $bd = '`' . str_replace('`', '', $base) . '`';
        $tablas = $pdo->query("SHOW FULL TABLES WHERE Table_type = 'BASE TABLE'")->fetchAll(PDO::FETCH_NUM);

        // Retira las concesiones amplias a nivel de base (instalaciones antiguas con DDL).
        // Lista explicita (el usuario de migracion no puede hacer REVOKE ALL); se ignora
        // si no habia ninguna.
        $sentencias = ["REVOKE " . self::PRIVILEGIOS_AMPLIOS . " ON {$bd}.* FROM {$u}"];

        foreach ($tablas as $fila) {
            $tabla = (string) $fila[0];
            $t = $bd . '.`' . str_replace('`', '', $tabla) . '`';
            $privilegios = in_array($tabla, self::SOLO_INSERCION, true)
                ? 'SELECT, INSERT'
                : 'SELECT, INSERT, UPDATE, DELETE';

            if ($tabla === 'schema_migrations') {
                $privilegios = 'SELECT';
            }

            if (in_array($tabla, self::SOLO_INSERCION, true)) {
                $sentencias[] = "REVOKE UPDATE, DELETE, DROP, ALTER, INDEX, REFERENCES, TRIGGER ON {$t} FROM {$u}";
            }

            $sentencias[] = "GRANT {$privilegios} ON {$t} TO {$u}";
        }

        $sentencias[] = "GRANT EXECUTE ON {$bd}.* TO {$u}";

        return $sentencias;
    }

    /**
     * Aplica los permisos. Devuelve cuantas sentencias se ejecutaron y los
     * errores no ignorados (los REVOKE sobre algo no concedido se ignoran).
     *
     * @return array{ejecutadas: int, errores: list<string>}
     */
    public static function sincronizar(PDO $pdo, string $base, string $usuario, string $host): array
    {
        $ejecutadas = 0;
        $errores = [];

        foreach (self::sentencias($pdo, $base, $usuario, $host) as $sql) {
            try {
                $pdo->exec($sql);
                ++$ejecutadas;
            } catch (\PDOException $e) {
                // 1141: no existia esa concesion. 1147: idem a nivel de tabla.
                if (str_starts_with($sql, 'REVOKE') && in_array((int) ($e->errorInfo[1] ?? 0), [1141, 1147], true)) {
                    continue;
                }

                $errores[] = $sql . ' -> ' . $e->getMessage();
            }
        }

        return ['ejecutadas' => $ejecutadas, 'errores' => $errores];
    }

    /** Host del usuario de ejecucion: DB_USER_HOST, o localhost si la BD es local. */
    public static function hostDelUsuario(string $hostBd, ?string $forzado = null): string
    {
        if ($forzado !== null && $forzado !== '') {
            return $forzado;
        }

        return in_array($hostBd, ['127.0.0.1', 'localhost', '::1'], true) ? 'localhost' : '%';
    }
}
