<?php

declare(strict_types=1);

namespace App\Core;

use PDO;
use PDOException;
use PDOStatement;
use RuntimeException;

/**
 * Capa de acceso a MySQL sobre PDO.
 *
 * Mantiene una sola conexion por nombre de configuracion (patron singleton
 * por conexion) y expone consultas preparadas, transacciones anidadas por
 * savepoints y un registro de consultas para depuracion.
 */
final class Database
{
    /** @var array<string, self> */
    private static array $instances = [];

    private ?PDO $pdo = null;

    /** @var list<array{sql: string, bindings: array<mixed>, ms: float}> */
    private array $queryLog = [];

    private bool $logging = false;

    private int $transactions = 0;

    /** @param array<string, mixed> $config */
    private function __construct(private readonly array $config)
    {
    }

    public static function connection(string $name = null): self
    {
        $name ??= (string) Config::get('database.default', 'mysql');

        if (!isset(self::$instances[$name])) {
            $config = Config::get("database.connections.{$name}");

            if (!is_array($config)) {
                throw new RuntimeException("Conexion de base de datos no configurada: {$name}");
            }

            self::$instances[$name] = new self($config);
        }

        return self::$instances[$name];
    }

    public function pdo(): PDO
    {
        if ($this->pdo instanceof PDO) {
            return $this->pdo;
        }

        $dsn = sprintf(
            'mysql:host=%s;port=%d;dbname=%s;charset=%s',
            (string) ($this->config['host'] ?? '127.0.0.1'),
            (int) ($this->config['port'] ?? 3306),
            (string) ($this->config['database'] ?? ''),
            (string) ($this->config['charset'] ?? 'utf8mb4')
        );

        try {
            $this->pdo = new PDO(
                $dsn,
                (string) ($this->config['username'] ?? 'root'),
                (string) ($this->config['password'] ?? ''),
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    // Sentencias preparadas reales: con la emulacion activada
                    // MySQL devuelve todo como string y los enteros/decimales
                    // de los modelos llegarian al frontend con el tipo
                    // equivocado, rompiendo el contrato JSON de la API.
                    PDO::ATTR_EMULATE_PREPARES => false,
                    PDO::ATTR_STRINGIFY_FETCHES => false,
                ]
            );
        } catch (PDOException $e) {
            throw new RuntimeException(
                'No se pudo conectar a la base de datos: ' . $e->getMessage(),
                (int) $e->getCode(),
                $e
            );
        }

        $collation = (string) ($this->config['collation'] ?? 'utf8mb4_unicode_ci');
        $this->pdo->exec("SET NAMES '{$this->config['charset']}' COLLATE '{$collation}'");

        // Zona horaria de la sesion MySQL alineada con la de la aplicacion:
        // sin esto NOW() y los campos TIMESTAMP se guardan en la zona del
        // servidor y los reportes por fecha salen corridos.
        $offset = $this->timezoneOffset();
        $this->pdo->exec("SET time_zone = '{$offset}'");

        // STRICT_ALL_TABLES para que un dato fuera de rango falle en lugar de
        // truncarse en silencio (un voto o un monto truncado es peor que un error).
        $this->pdo->exec("SET SESSION sql_mode = 'STRICT_ALL_TABLES,NO_ENGINE_SUBSTITUTION'");

        return $this->pdo;
    }

    private function timezoneOffset(): string
    {
        $tz = new \DateTimeZone((string) Config::get('app.timezone', 'America/Bogota'));
        $seconds = $tz->getOffset(new \DateTimeImmutable('now', $tz));
        $sign = $seconds < 0 ? '-' : '+';
        $seconds = abs($seconds);

        return sprintf('%s%02d:%02d', $sign, intdiv($seconds, 3600), intdiv($seconds % 3600, 60));
    }

    /**
     * @param array<mixed> $bindings
     */
    public function statement(string $sql, array $bindings = []): PDOStatement
    {
        $start = microtime(true);
        $statement = $this->pdo()->prepare($sql);

        foreach (array_values($bindings) as $index => $value) {
            $statement->bindValue($index + 1, $value, $this->pdoType($value));
        }

        $statement->execute();

        if ($this->logging) {
            $this->queryLog[] = [
                'sql' => $sql,
                'bindings' => $bindings,
                'ms' => round((microtime(true) - $start) * 1000, 2),
            ];
        }

        return $statement;
    }

    private function pdoType(mixed $value): int
    {
        return match (true) {
            is_bool($value) => PDO::PARAM_BOOL,
            is_int($value) => PDO::PARAM_INT,
            $value === null => PDO::PARAM_NULL,
            default => PDO::PARAM_STR,
        };
    }

    /**
     * @param array<mixed> $bindings
     * @return list<array<string, mixed>>
     */
    public function select(string $sql, array $bindings = []): array
    {
        /** @var list<array<string, mixed>> $rows */
        $rows = $this->statement($sql, $bindings)->fetchAll();

        return $rows;
    }

    /**
     * @param array<mixed> $bindings
     * @return array<string, mixed>|null
     */
    public function selectOne(string $sql, array $bindings = []): ?array
    {
        $row = $this->statement($sql, $bindings)->fetch();

        return $row === false ? null : $row;
    }

    /** @param array<mixed> $bindings */
    public function insert(string $sql, array $bindings = []): int
    {
        $this->statement($sql, $bindings);

        return (int) $this->pdo()->lastInsertId();
    }

    /** @param array<mixed> $bindings */
    public function affectingStatement(string $sql, array $bindings = []): int
    {
        return $this->statement($sql, $bindings)->rowCount();
    }

    public function exec(string $sql): void
    {
        $this->pdo()->exec($sql);
    }

    /**
     * Ejecuta el callback dentro de una transaccion. Las llamadas anidadas
     * usan savepoints, de forma que un servicio que abre su propia
     * transaccion no confirma por error la del llamador.
     *
     * @template T
     * @param callable():T $callback
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $this->beginTransaction();

        try {
            $result = $callback();
            $this->commit();

            return $result;
        } catch (\Throwable $e) {
            $this->rollBack();

            throw $e;
        }
    }

    public function beginTransaction(): void
    {
        if ($this->transactions === 0) {
            $this->pdo()->beginTransaction();
        } else {
            $this->pdo()->exec('SAVEPOINT trans' . ($this->transactions + 1));
        }

        ++$this->transactions;
    }

    public function commit(): void
    {
        if ($this->transactions <= 1) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->commit();
            }

            $this->transactions = 0;

            return;
        }

        $this->pdo()->exec('RELEASE SAVEPOINT trans' . $this->transactions);
        --$this->transactions;
    }

    public function rollBack(): void
    {
        if ($this->transactions <= 1) {
            if ($this->pdo()->inTransaction()) {
                $this->pdo()->rollBack();
            }

            $this->transactions = 0;

            return;
        }

        $this->pdo()->exec('ROLLBACK TO SAVEPOINT trans' . $this->transactions);
        --$this->transactions;
    }

    public function inTransaction(): bool
    {
        return $this->transactions > 0;
    }

    public function enableQueryLog(): void
    {
        $this->logging = true;
    }

    /** @return list<array{sql: string, bindings: array<mixed>, ms: float}> */
    public function queryLog(): array
    {
        return $this->queryLog;
    }

    /**
     * Inyecta una conexion PDO ya construida. Lo usan los tests para
     * trabajar contra una base de datos temporal sin tocar la real.
     */
    public static function setTestConnection(string $name, PDO $pdo, array $config = []): void
    {
        $instance = new self($config + ['charset' => 'utf8mb4']);
        $instance->pdo = $pdo;
        self::$instances[$name] = $instance;
    }

    public static function purge(): void
    {
        self::$instances = [];
    }
}
