<?php

declare(strict_types=1);

namespace App\Core;

use Closure;
use InvalidArgumentException;
use RuntimeException;

/**
 * Constructor de consultas SQL fluido.
 *
 * Reemplaza al query builder de Eloquent conservando la misma forma de
 * llamada (where/orderBy/with/paginate...), de modo que la logica de los
 * controladores y servicios migrados se lee igual que antes. Todos los
 * valores viajan como parametros enlazados: no se interpola nada en el SQL.
 */
class QueryBuilder
{
    /** @var list<string|Expression> */
    protected array $columns = [];

    protected bool $distinct = false;

    /** @var list<array<string, mixed>> */
    protected array $wheres = [];

    /** @var list<array{type: string, table: string, first: string, operator: string, second: string}> */
    protected array $joins = [];

    /** @var list<string|Expression> */
    protected array $groups = [];

    /** @var list<array{column: string|Expression, operator: string, value: mixed, boolean: string}> */
    protected array $havings = [];

    /** @var list<array{column: string|Expression, direction: string}> */
    protected array $orders = [];

    protected ?int $limit = null;

    protected ?int $offset = null;

    /** @var list<string> */
    protected array $eagerLoad = [];

    /** Clase de modelo a hidratar; null devuelve arrays planos. */
    protected ?string $modelClass = null;

    protected bool $includeTrashed = false;

    protected bool $onlyTrashed = false;

    public function __construct(
        protected string $table,
        protected ?Database $db = null
    ) {
        $this->db ??= Database::connection();
    }

    public function setModel(string $modelClass): self
    {
        $this->modelClass = $modelClass;

        return $this;
    }

    public function getTable(): string
    {
        return $this->table;
    }

    public function from(string $table): self
    {
        $this->table = $table;

        return $this;
    }

    // -----------------------------------------------------------------
    // SELECT
    // -----------------------------------------------------------------

    public function select(string|Expression ...$columns): self
    {
        $this->columns = array_values($columns);

        return $this;
    }

    public function addSelect(string|Expression ...$columns): self
    {
        foreach ($columns as $column) {
            $this->columns[] = $column;
        }

        return $this;
    }

    /** @param array<mixed> $bindings */
    public function selectRaw(string $sql, array $bindings = []): self
    {
        $this->columns[] = new Expression($sql, $bindings);

        return $this;
    }

    public function distinct(bool $value = true): self
    {
        $this->distinct = $value;

        return $this;
    }

    // -----------------------------------------------------------------
    // WHERE
    // -----------------------------------------------------------------

    /**
     * where('estado', 'activo') | where('edad', '>=', 18) |
     * where(fn ($q) => $q->where(...)->orWhere(...)) para agrupar
     * where(['estado' => 'activo', 'genero' => 'F']) para varias igualdades
     */
    public function where(
        string|Closure|array $column,
        mixed $operator = null,
        mixed $value = null,
        string $boolean = 'and'
    ): self {
        if ($column instanceof Closure) {
            return $this->whereNested($column, $boolean);
        }

        if (is_array($column)) {
            foreach ($column as $key => $val) {
                $this->where($key, '=', $val, $boolean);
            }

            return $this;
        }

        // where('col', 'valor') -> operador implicito '='
        if (func_num_args() === 2 || ($operator !== null && $value === null && !in_array((string) $operator, self::OPERATORS, true))) {
            $value = $operator;
            $operator = '=';
        }

        $operator = strtolower((string) ($operator ?? '='));

        if (!in_array($operator, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Operador SQL no permitido: {$operator}");
        }

        // where('col', '=', null) se interpreta como IS NULL, igual que Eloquent
        if ($value === null && in_array($operator, ['=', '!=', '<>'], true)) {
            return $operator === '=' ? $this->whereNull($column, $boolean) : $this->whereNotNull($column, $boolean);
        }

        $this->wheres[] = [
            'type' => 'basic',
            'column' => $column,
            'operator' => $operator,
            'value' => $value,
            'boolean' => $boolean,
        ];

        return $this;
    }

    private const OPERATORS = [
        '=', '!=', '<>', '<', '<=', '>', '>=',
        'like', 'not like', 'in', 'not in', 'between', 'is', 'is not',
    ];

    public function orWhere(string|Closure|array $column, mixed $operator = null, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            return $this->where($column, '=', $operator, 'or');
        }

        return $this->where($column, $operator, $value, 'or');
    }

    private function whereNested(Closure $callback, string $boolean): self
    {
        $nested = new self($this->table, $this->db);
        $callback($nested);

        if ($nested->wheres !== []) {
            $this->wheres[] = [
                'type' => 'nested',
                'query' => $nested,
                'boolean' => $boolean,
            ];
        }

        return $this;
    }

    /** @param array<mixed> $values */
    public function whereIn(string $column, array $values, string $boolean = 'and', bool $not = false): self
    {
        if ($values === []) {
            // IN () es SQL invalido: una lista vacia no debe coincidir con nada
            // (y NOT IN () debe coincidir con todo).
            $this->wheres[] = [
                'type' => 'raw',
                'sql' => $not ? '1 = 1' : '1 = 0',
                'bindings' => [],
                'boolean' => $boolean,
            ];

            return $this;
        }

        $this->wheres[] = [
            'type' => 'in',
            'column' => $column,
            'values' => array_values($values),
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    /** @param array<mixed> $values */
    public function whereNotIn(string $column, array $values, string $boolean = 'and'): self
    {
        return $this->whereIn($column, $values, $boolean, true);
    }

    /** @param array<mixed> $values */
    public function orWhereIn(string $column, array $values): self
    {
        return $this->whereIn($column, $values, 'or');
    }

    public function whereNull(string $column, string $boolean = 'and', bool $not = false): self
    {
        $this->wheres[] = [
            'type' => 'null',
            'column' => $column,
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function whereNotNull(string $column, string $boolean = 'and'): self
    {
        return $this->whereNull($column, $boolean, true);
    }

    public function orWhereNull(string $column): self
    {
        return $this->whereNull($column, 'or');
    }

    public function whereBetween(string $column, mixed $from, mixed $to, string $boolean = 'and', bool $not = false): self
    {
        $this->wheres[] = [
            'type' => 'between',
            'column' => $column,
            'from' => $from,
            'to' => $to,
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function whereNotBetween(string $column, mixed $from, mixed $to): self
    {
        return $this->whereBetween($column, $from, $to, 'and', true);
    }

    /** Compara solo la parte de fecha de una columna datetime. */
    public function whereDate(string $column, string $operator, string $date, string $boolean = 'and'): self
    {
        return $this->whereRaw(
            sprintf('DATE(%s) %s ?', $this->wrap($column), $this->assertOperator($operator)),
            [$date],
            $boolean
        );
    }

    public function whereYear(string $column, string $operator, int $year, string $boolean = 'and'): self
    {
        return $this->whereRaw(
            sprintf('YEAR(%s) %s ?', $this->wrap($column), $this->assertOperator($operator)),
            [$year],
            $boolean
        );
    }

    public function whereMonth(string $column, string $operator, int $month, string $boolean = 'and'): self
    {
        return $this->whereRaw(
            sprintf('MONTH(%s) %s ?', $this->wrap($column), $this->assertOperator($operator)),
            [$month],
            $boolean
        );
    }

    /** Compara dos columnas entre si (`where('a.id', '=', 'b.a_id')`). */
    public function whereColumn(string $first, string $operator, string $second, string $boolean = 'and'): self
    {
        return $this->whereRaw(
            sprintf('%s %s %s', $this->wrap($first), $this->assertOperator($operator), $this->wrap($second)),
            [],
            $boolean
        );
    }

    /** @param array<mixed> $bindings */
    public function whereRaw(string $sql, array $bindings = [], string $boolean = 'and'): self
    {
        $this->wheres[] = [
            'type' => 'raw',
            'sql' => $sql,
            'bindings' => array_values($bindings),
            'boolean' => $boolean,
        ];

        return $this;
    }

    /** @param array<mixed> $bindings */
    public function orWhereRaw(string $sql, array $bindings = []): self
    {
        return $this->whereRaw($sql, $bindings, 'or');
    }

    /**
     * Condicion EXISTS sobre una subconsulta ya construida. Es la base de
     * whereHas() en el modelo.
     */
    public function whereExists(self $query, string $boolean = 'and', bool $not = false): self
    {
        $this->wheres[] = [
            'type' => 'exists',
            'query' => $query,
            'not' => $not,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function whereNotExists(self $query, string $boolean = 'and'): self
    {
        return $this->whereExists($query, $boolean, true);
    }

    /** Aplica el callback solo si la condicion es verdadera. */
    public function when(mixed $condition, Closure $callback, ?Closure $default = null): self
    {
        if ($condition) {
            $callback($this, $condition);
        } elseif ($default !== null) {
            $default($this, $condition);
        }

        return $this;
    }

    // -----------------------------------------------------------------
    // JOIN
    // -----------------------------------------------------------------

    public function join(string $table, string $first, string $operator, string $second, string $type = 'inner'): self
    {
        $this->joins[] = [
            'type' => $type,
            'table' => $table,
            'first' => $first,
            'operator' => $this->assertOperator($operator),
            'second' => $second,
        ];

        return $this;
    }

    public function leftJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this->join($table, $first, $operator, $second, 'left');
    }

    public function rightJoin(string $table, string $first, string $operator, string $second): self
    {
        return $this->join($table, $first, $operator, $second, 'right');
    }

    // -----------------------------------------------------------------
    // GROUP / HAVING / ORDER / LIMIT
    // -----------------------------------------------------------------

    public function groupBy(string|Expression ...$columns): self
    {
        foreach ($columns as $column) {
            $this->groups[] = $column;
        }

        return $this;
    }

    public function having(string|Expression $column, string $operator, mixed $value, string $boolean = 'and'): self
    {
        $this->havings[] = [
            'column' => $column,
            'operator' => $this->assertOperator($operator),
            'value' => $value,
            'boolean' => $boolean,
        ];

        return $this;
    }

    public function orderBy(string|Expression $column, string $direction = 'asc'): self
    {
        $direction = strtolower($direction) === 'desc' ? 'desc' : 'asc';
        $this->orders[] = ['column' => $column, 'direction' => $direction];

        return $this;
    }

    public function orderByRaw(string $sql): self
    {
        $this->orders[] = ['column' => new Expression($sql), 'direction' => ''];

        return $this;
    }

    public function latest(string $column = 'created_at'): self
    {
        return $this->orderBy($column, 'desc');
    }

    public function oldest(string $column = 'created_at'): self
    {
        return $this->orderBy($column, 'asc');
    }

    public function inRandomOrder(): self
    {
        return $this->orderByRaw('RAND()');
    }

    public function limit(int $value): self
    {
        $this->limit = max(0, $value);

        return $this;
    }

    public function offset(int $value): self
    {
        $this->offset = max(0, $value);

        return $this;
    }

    public function take(int $value): self
    {
        return $this->limit($value);
    }

    public function skip(int $value): self
    {
        return $this->offset($value);
    }

    // -----------------------------------------------------------------
    // Soft deletes y carga de relaciones
    // -----------------------------------------------------------------

    public function withTrashed(): self
    {
        $this->includeTrashed = true;

        return $this;
    }

    public function onlyTrashed(): self
    {
        $this->onlyTrashed = true;

        return $this;
    }

    public function with(string ...$relations): self
    {
        foreach ($relations as $relation) {
            $this->eagerLoad[] = $relation;
        }

        return $this;
    }

    /** @return list<string> */
    public function eagerLoads(): array
    {
        return $this->eagerLoad;
    }

    // -----------------------------------------------------------------
    // Compilacion
    // -----------------------------------------------------------------

    private function assertOperator(string $operator): string
    {
        $normalized = strtolower(trim($operator));

        if (!in_array($normalized, self::OPERATORS, true)) {
            throw new InvalidArgumentException("Operador SQL no permitido: {$operator}");
        }

        return strtoupper($normalized);
    }

    /**
     * Entrecomilla un identificador (`tabla`.`columna`), rechazando
     * cualquier cosa que no sea un identificador valido. Es la barrera que
     * impide inyeccion a traves de nombres de columna dinamicos (los
     * filtros `sort_by` de los listados vienen del cliente).
     */
    protected function wrap(string|Expression $column): string
    {
        if ($column instanceof Expression) {
            return $column->value();
        }

        if ($column === '*') {
            return '*';
        }

        // Alias: "columna as alias"
        if (preg_match('/^(.+?)\s+as\s+(.+)$/i', $column, $m) === 1) {
            return $this->wrap(trim($m[1])) . ' AS ' . $this->wrap(trim($m[2]));
        }

        $parts = explode('.', $column);
        $wrapped = [];

        foreach ($parts as $part) {
            $part = trim($part);

            if ($part === '*') {
                $wrapped[] = '*';

                continue;
            }

            if (preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $part) !== 1) {
                throw new InvalidArgumentException("Identificador SQL invalido: {$column}");
            }

            $wrapped[] = '`' . $part . '`';
        }

        return implode('.', $wrapped);
    }

    /** @return array{0: string, 1: array<mixed>} */
    public function toSql(): array
    {
        $bindings = [];

        $sql = 'SELECT ' . ($this->distinct ? 'DISTINCT ' : '') . $this->compileColumns($bindings)
            . ' FROM ' . $this->wrap($this->table);

        $sql .= $this->compileJoins();
        $sql .= $this->compileWheres($bindings);
        $sql .= $this->compileGroups();
        $sql .= $this->compileHavings($bindings);
        $sql .= $this->compileOrders();
        $sql .= $this->compileLimit();

        return [$sql, $bindings];
    }

    /** @param array<mixed> $bindings */
    private function compileColumns(array &$bindings): string
    {
        if ($this->columns === []) {
            return $this->joins === [] ? '*' : $this->wrap($this->table) . '.*';
        }

        $parts = [];

        foreach ($this->columns as $column) {
            if ($column instanceof Expression) {
                $parts[] = $column->value();

                foreach ($column->bindings() as $binding) {
                    $bindings[] = $binding;
                }

                continue;
            }

            $parts[] = $this->wrap($column);
        }

        return implode(', ', $parts);
    }

    private function compileJoins(): string
    {
        $sql = '';

        foreach ($this->joins as $join) {
            $type = strtoupper($join['type']);
            $sql .= sprintf(
                ' %s JOIN %s ON %s %s %s',
                $type,
                $this->wrap($join['table']),
                $this->wrap($join['first']),
                $join['operator'],
                $this->wrap($join['second'])
            );
        }

        return $sql;
    }

    /** @param array<mixed> $bindings */
    protected function compileWheres(array &$bindings, bool $withKeyword = true): string
    {
        $clauses = $this->allWheres();

        if ($clauses === []) {
            return '';
        }

        $sql = '';

        foreach ($clauses as $index => $where) {
            $boolean = $index === 0 ? '' : strtoupper((string) $where['boolean']) . ' ';
            $sql .= $boolean . $this->compileWhere($where, $bindings) . ' ';
        }

        return ($withKeyword ? ' WHERE ' : ' ') . trim($sql);
    }

    /**
     * Devuelve las condiciones incluyendo el filtro automatico de soft
     * deletes, que se aplica al compilar y no al construir para que
     * withTrashed() funcione sin importar el orden de las llamadas.
     *
     * @return list<array<string, mixed>>
     */
    private function allWheres(): array
    {
        $clauses = $this->wheres;

        if ($this->softDeleteColumn() === null) {
            return $clauses;
        }

        $column = (string) $this->softDeleteColumn();

        if ($this->onlyTrashed) {
            array_unshift($clauses, [
                'type' => 'null',
                'column' => $this->table . '.' . $column,
                'not' => true,
                'boolean' => 'and',
            ]);
        } elseif (!$this->includeTrashed) {
            array_unshift($clauses, [
                'type' => 'null',
                'column' => $this->table . '.' . $column,
                'not' => false,
                'boolean' => 'and',
            ]);
        }

        return $clauses;
    }

    private function softDeleteColumn(): ?string
    {
        if ($this->modelClass === null) {
            return null;
        }

        /** @var class-string<Model> $class */
        $class = $this->modelClass;

        return $class::usesSoftDeletes() ? $class::deletedAtColumn() : null;
    }

    /**
     * @param array<string, mixed> $where
     * @param array<mixed> $bindings
     */
    private function compileWhere(array $where, array &$bindings): string
    {
        switch ($where['type']) {
            case 'basic':
                $bindings[] = $where['value'];

                return sprintf(
                    '%s %s ?',
                    $this->wrap((string) $where['column']),
                    strtoupper((string) $where['operator'])
                );

            case 'in':
                /** @var list<mixed> $values */
                $values = $where['values'];
                $placeholders = implode(', ', array_fill(0, count($values), '?'));

                foreach ($values as $value) {
                    $bindings[] = $value;
                }

                return sprintf(
                    '%s %sIN (%s)',
                    $this->wrap((string) $where['column']),
                    $where['not'] === true ? 'NOT ' : '',
                    $placeholders
                );

            case 'null':
                return sprintf(
                    '%s IS %sNULL',
                    $this->wrap((string) $where['column']),
                    $where['not'] === true ? 'NOT ' : ''
                );

            case 'between':
                $bindings[] = $where['from'];
                $bindings[] = $where['to'];

                return sprintf(
                    '%s %sBETWEEN ? AND ?',
                    $this->wrap((string) $where['column']),
                    $where['not'] === true ? 'NOT ' : ''
                );

            case 'nested':
                /** @var self $nested */
                $nested = $where['query'];
                $inner = $nested->compileWheres($bindings, false);

                return '(' . trim($inner) . ')';

            case 'exists':
                /** @var self $query */
                $query = $where['query'];
                [$sub, $subBindings] = $query->toSql();

                foreach ($subBindings as $binding) {
                    $bindings[] = $binding;
                }

                return sprintf('%sEXISTS (%s)', $where['not'] === true ? 'NOT ' : '', $sub);

            case 'raw':
                foreach ((array) $where['bindings'] as $binding) {
                    $bindings[] = $binding;
                }

                return '(' . $where['sql'] . ')';

            default:
                throw new RuntimeException('Tipo de condicion WHERE desconocido: ' . (string) $where['type']);
        }
    }

    private function compileGroups(): string
    {
        if ($this->groups === []) {
            return '';
        }

        return ' GROUP BY ' . implode(', ', array_map(fn ($c) => $this->wrap($c), $this->groups));
    }

    /** @param array<mixed> $bindings */
    private function compileHavings(array &$bindings): string
    {
        if ($this->havings === []) {
            return '';
        }

        $sql = '';

        foreach ($this->havings as $index => $having) {
            $boolean = $index === 0 ? '' : strtoupper($having['boolean']) . ' ';
            $bindings[] = $having['value'];
            $sql .= sprintf('%s%s %s ? ', $boolean, $this->wrap($having['column']), $having['operator']);
        }

        return ' HAVING ' . trim($sql);
    }

    private function compileOrders(): string
    {
        if ($this->orders === []) {
            return '';
        }

        $parts = [];

        foreach ($this->orders as $order) {
            $column = $this->wrap($order['column']);
            $parts[] = $order['direction'] === '' ? $column : $column . ' ' . strtoupper($order['direction']);
        }

        return ' ORDER BY ' . implode(', ', $parts);
    }

    private function compileLimit(): string
    {
        $sql = '';

        if ($this->limit !== null) {
            $sql .= ' LIMIT ' . $this->limit;
        }

        if ($this->offset !== null) {
            // MySQL exige LIMIT para aceptar OFFSET.
            if ($this->limit === null) {
                $sql .= ' LIMIT 18446744073709551615';
            }

            $sql .= ' OFFSET ' . $this->offset;
        }

        return $sql;
    }

    // -----------------------------------------------------------------
    // Ejecucion
    // -----------------------------------------------------------------

    /** @return list<array<string, mixed>>|list<Model> */
    public function get(): array
    {
        [$sql, $bindings] = $this->toSql();
        $rows = $this->database()->select($sql, $bindings);

        if ($this->modelClass === null) {
            return $rows;
        }

        /** @var class-string<Model> $class */
        $class = $this->modelClass;
        $models = array_map(static fn (array $row): Model => $class::hydrate($row), $rows);

        if ($this->eagerLoad !== [] && $models !== []) {
            $class::eagerLoadRelations($models, $this->eagerLoad);
        }

        return $models;
    }

    public function first(): mixed
    {
        $results = (clone $this)->limit(1)->get();

        return $results[0] ?? null;
    }

    public function find(int|string $id, string $column = 'id'): mixed
    {
        return (clone $this)->where($this->table . '.' . $column, '=', $id)->first();
    }

    public function exists(): bool
    {
        $clone = clone $this;
        $clone->columns = [new Expression('1')];
        $clone->orders = [];
        [$sql, $bindings] = $clone->limit(1)->toSql();

        return $this->database()->selectOne($sql, $bindings) !== null;
    }

    public function doesntExist(): bool
    {
        return !$this->exists();
    }

    public function count(string $column = '*'): int
    {
        return (int) $this->aggregate('COUNT', $column);
    }

    /**
     * Admite una Expression para sumar algo que no es una columna, como
     * COALESCE(valor_estimado_especie, monto) en las donaciones.
     */
    public function sum(string|Expression $column): float
    {
        return (float) ($this->aggregate('SUM', $column) ?? 0);
    }

    public function avg(string|Expression $column): ?float
    {
        $value = $this->aggregate('AVG', $column);

        return $value === null ? null : (float) $value;
    }

    public function max(string|Expression $column): mixed
    {
        return $this->aggregate('MAX', $column);
    }

    public function min(string|Expression $column): mixed
    {
        return $this->aggregate('MIN', $column);
    }

    private function aggregate(string $function, string|Expression $column): mixed
    {
        $clone = clone $this;
        $clone->orders = [];
        $clone->limit = null;
        $clone->offset = null;

        if ($column instanceof Expression) {
            $expression = new Expression(
                $function . '(' . $column->value() . ') AS aggregate',
                $column->bindings()
            );
        } else {
            $expression = $column === '*'
                ? new Expression($function . '(*) AS aggregate')
                : new Expression($function . '(' . $this->wrap($column) . ') AS aggregate');
        }

        // Con GROUP BY el agregado debe envolverse en una subconsulta, o
        // MySQL devuelve una fila por grupo en lugar del total.
        if ($clone->groups !== []) {
            [$inner, $innerBindings] = $clone->toSql();
            $row = $this->database()->selectOne(
                "SELECT {$function}(*) AS aggregate FROM ({$inner}) AS agregado_sub",
                $innerBindings
            );

            return $row['aggregate'] ?? null;
        }

        $clone->columns = [$expression];
        [$sql, $bindings] = $clone->toSql();
        $row = $this->database()->selectOne($sql, $bindings);

        return $row['aggregate'] ?? null;
    }

    /**
     * Devuelve una columna como lista, o un mapa clave => valor si se
     * indica $key.
     *
     * @return array<mixed>
     */
    public function pluck(string $column, ?string $key = null): array
    {
        $clone = clone $this;
        $clone->modelClass = null;
        $clone->eagerLoad = [];
        $clone->columns = $key === null ? [$column] : [$column, $key];

        $short = str_contains($column, '.') ? substr($column, (int) strrpos($column, '.') + 1) : $column;
        $shortKey = $key !== null && str_contains($key, '.')
            ? substr($key, (int) strrpos($key, '.') + 1)
            : $key;

        $results = [];

        /** @var list<array<string, mixed>> $rows */
        $rows = $clone->get();

        foreach ($rows as $row) {
            if ($shortKey === null) {
                $results[] = $row[$short] ?? null;
            } else {
                $results[(string) ($row[$shortKey] ?? '')] = $row[$short] ?? null;
            }
        }

        return $results;
    }

    /**
     * Pagina los resultados devolviendo la misma estructura que usaba el
     * frontend con Laravel (data + meta de paginacion).
     *
     * @return array{data: list<mixed>, meta: array<string, int>}
     */
    public function paginate(int $perPage = 15, int $page = 1): array
    {
        $perPage = max(1, min($perPage, 200));
        $page = max(1, $page);

        $countQuery = clone $this;
        $countQuery->eagerLoad = [];
        $total = $countQuery->count();

        $items = (clone $this)->limit($perPage)->offset(($page - 1) * $perPage)->get();
        $lastPage = (int) max(1, (int) ceil($total / $perPage));

        return [
            'data' => $items,
            'meta' => [
                'current_page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'last_page' => $lastPage,
                'from' => $total === 0 ? 0 : (($page - 1) * $perPage) + 1,
                'to' => min($page * $perPage, $total),
            ],
        ];
    }

    /**
     * Recorre los resultados en bloques para no cargar tablas grandes
     * completas en memoria (censo electoral, envios masivos).
     *
     * @param Closure(list<mixed>, int):(bool|null) $callback
     */
    public function chunk(int $size, Closure $callback): void
    {
        $page = 1;

        do {
            $results = (clone $this)->limit($size)->offset(($page - 1) * $size)->get();
            $count = count($results);

            if ($count === 0) {
                break;
            }

            if ($callback($results, $page) === false) {
                return;
            }

            ++$page;
        } while ($count === $size);
    }

    // -----------------------------------------------------------------
    // Escritura
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $values */
    public function insertGetId(array $values): int
    {
        if ($values === []) {
            throw new InvalidArgumentException('No hay valores para insertar.');
        }

        $wrapped = [];
        $placeholders = [];
        $bindings = [];

        foreach ($values as $column => $value) {
            $wrapped[] = $this->wrap((string) $column);

            // Una expresion se inserta como SQL (por ejemplo
            // ST_GeomFromText(?, 4326) para una columna geometrica), no
            // como un valor enlazado: MySQL no acepta texto crudo en una
            // columna GEOMETRY.
            if ($value instanceof Expression) {
                $placeholders[] = $value->value();

                foreach ($value->bindings() as $binding) {
                    $bindings[] = $binding;
                }

                continue;
            }

            $placeholders[] = '?';
            $bindings[] = $value;
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $this->wrap($this->table),
            implode(', ', $wrapped),
            implode(', ', $placeholders)
        );

        return $this->database()->insert($sql, $bindings);
    }

    /** @param list<array<string, mixed>> $rows */
    public function insertMany(array $rows): int
    {
        if ($rows === []) {
            return 0;
        }

        $columns = array_keys($rows[0]);
        $wrapped = implode(', ', array_map(fn (string $c): string => $this->wrap($c), $columns));
        $bindings = [];
        $grupos = [];

        foreach ($rows as $row) {
            $placeholders = [];

            foreach ($columns as $column) {
                $value = $row[$column] ?? null;

                if ($value instanceof Expression) {
                    $placeholders[] = $value->value();

                    foreach ($value->bindings() as $binding) {
                        $bindings[] = $binding;
                    }

                    continue;
                }

                $placeholders[] = '?';
                $bindings[] = $value;
            }

            $grupos[] = '(' . implode(', ', $placeholders) . ')';
        }

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES %s',
            $this->wrap($this->table),
            $wrapped,
            implode(', ', $grupos)
        );

        return $this->database()->affectingStatement($sql, $bindings);
    }

    /** @param array<string, mixed> $values */
    public function update(array $values): int
    {
        if ($values === []) {
            return 0;
        }

        $sets = [];
        $bindings = [];

        foreach ($values as $column => $value) {
            if ($value instanceof Expression) {
                $sets[] = $this->wrap($column) . ' = ' . $value->value();

                foreach ($value->bindings() as $binding) {
                    $bindings[] = $binding;
                }

                continue;
            }

            $sets[] = $this->wrap($column) . ' = ?';
            $bindings[] = $value;
        }

        $sql = 'UPDATE ' . $this->wrap($this->table) . ' SET ' . implode(', ', $sets);
        $sql .= $this->compileWheres($bindings);

        return $this->database()->affectingStatement($sql, $bindings);
    }

    public function increment(string $column, int|float $amount = 1): int
    {
        return $this->update([
            $column => new Expression($this->wrap($column) . ' + ?', [$amount]),
        ]);
    }

    public function decrement(string $column, int|float $amount = 1): int
    {
        return $this->update([
            $column => new Expression($this->wrap($column) . ' - ?', [$amount]),
        ]);
    }

    public function delete(): int
    {
        $bindings = [];
        $sql = 'DELETE FROM ' . $this->wrap($this->table) . $this->compileWheres($bindings);

        return $this->database()->affectingStatement($sql, $bindings);
    }

    protected function database(): Database
    {
        if (!$this->db instanceof Database) {
            $this->db = Database::connection();
        }

        return $this->db;
    }

    public function __clone(): void
    {
        foreach ($this->wheres as $index => $where) {
            if (isset($where['query']) && $where['query'] instanceof self) {
                $this->wheres[$index]['query'] = clone $where['query'];
            }
        }
    }
}
