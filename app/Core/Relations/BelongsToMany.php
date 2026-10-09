<?php

declare(strict_types=1);

namespace App\Core\Relations;

use App\Core\Dates;
use App\Core\Expression;
use App\Core\Model;
use App\Core\QueryBuilder;

/**
 * Relacion muchos-a-muchos a traves de una tabla pivote.
 *
 * Cubre los dos casos reales del proyecto: campana_user (acceso de un
 * usuario a varias campanas, con la bandera is_active que decide la
 * autorizacion multi-campana) y segmento_votante.
 *
 * @template TRelated of Model
 * @extends Relation<TRelated>
 */
final class BelongsToMany extends Relation
{
    /** Columna que identifica al padre dentro de los resultados cargados en lote. */
    private const PIVOT_PARENT_ALIAS = '__pivot_parent';

    /** @var list<string> columnas extra de la pivote que se exponen como pivot_<col> */
    private array $pivotColumns = [];

    /** @param class-string<TRelated> $related */
    public function __construct(
        Model $parent,
        string $related,
        private readonly string $pivotTable,
        private readonly string $foreignPivotKey,
        private readonly string $relatedPivotKey
    ) {
        parent::__construct($parent, $related);
    }

    protected function addConstraints(): void
    {
        /** @var class-string<Model> $related */
        $related = $this->related;

        $this->join(
            $this->pivotTable,
            $this->pivotTable . '.' . $this->relatedPivotKey,
            '=',
            $related::table() . '.' . $related::primaryKey()
        );

        $parentKey = $this->parent->getKey();

        if ($parentKey === null) {
            $this->whereRaw('1 = 0');

            return;
        }

        $this->where($this->pivotTable . '.' . $this->foreignPivotKey, '=', $parentKey);
    }

    /** Filtra por una columna de la tabla pivote. */
    public function wherePivot(string $column, mixed $operator = null, mixed $value = null): self
    {
        if (func_num_args() === 2) {
            $this->where($this->pivotTable . '.' . $column, '=', $operator);

            return $this;
        }

        $this->where($this->pivotTable . '.' . $column, $operator, $value);

        return $this;
    }

    /** @param array<mixed> $values */
    public function wherePivotIn(string $column, array $values): self
    {
        $this->whereIn($this->pivotTable . '.' . $column, $values);

        return $this;
    }

    /** Expone columnas de la pivote en el modelo relacionado como pivot_<col>. */
    public function withPivot(string ...$columns): self
    {
        /** @var class-string<Model> $related */
        $related = $this->related;
        $this->addSelect(new Expression($related::table() . '.*'));

        foreach ($columns as $column) {
            $this->pivotColumns[] = $column;
            $this->addSelect(new Expression(
                sprintf('`%s`.`%s` AS `pivot_%s`', $this->pivotTable, $column, $column)
            ));
        }

        return $this;
    }

    /** @return list<Model> */
    public function getResults(): array
    {
        /** @var list<Model> $results */
        $results = $this->get();

        return $results;
    }

    public function eagerLoad(array $models, string $name): void
    {
        $parentKeys = [];

        foreach ($models as $model) {
            $key = $model->getKey();

            if ($key !== null) {
                $parentKeys[(string) $key] = $key;
            }
        }

        if ($parentKeys === []) {
            foreach ($models as $model) {
                $model->setRelation($name, []);
            }

            return;
        }

        /** @var class-string<Model> $related */
        $related = $this->related;

        $query = $related::query()
            ->join(
                $this->pivotTable,
                $this->pivotTable . '.' . $this->relatedPivotKey,
                '=',
                $related::table() . '.' . $related::primaryKey()
            )
            ->whereIn($this->pivotTable . '.' . $this->foreignPivotKey, array_values($parentKeys))
            ->addSelect(new Expression($related::table() . '.*'))
            ->addSelect(new Expression(sprintf(
                '`%s`.`%s` AS `%s`',
                $this->pivotTable,
                $this->foreignPivotKey,
                self::PIVOT_PARENT_ALIAS
            )));

        foreach ($this->pivotColumns as $column) {
            $query->addSelect(new Expression(
                sprintf('`%s`.`%s` AS `pivot_%s`', $this->pivotTable, $column, $column)
            ));
        }

        /** @var list<Model> $results */
        $results = $query->get();
        $grouped = [];

        foreach ($results as $result) {
            $parentKey = (string) $result->getAttribute(self::PIVOT_PARENT_ALIAS);
            $grouped[$parentKey][] = $result;
        }

        foreach ($models as $model) {
            $model->setRelation($name, $grouped[(string) $model->getKey()] ?? []);
        }
    }

    /**
     * Agrega vinculos en la pivote evitando duplicados.
     *
     * @param list<int|string>|int|string $ids
     * @param array<string, mixed> $extra columnas adicionales de la pivote
     */
    public function attach(array|int|string $ids, array $extra = []): int
    {
        $ids = is_array($ids) ? $ids : [$ids];
        $parentKey = $this->parent->getKey();

        if ($ids === [] || $parentKey === null) {
            return 0;
        }

        $existing = $this->pivotQuery()
            ->where($this->foreignPivotKey, '=', $parentKey)
            ->whereIn($this->relatedPivotKey, $ids)
            ->pluck($this->relatedPivotKey);

        $existing = array_map('strval', $existing);
        $rows = [];
        $hasTimestamps = $this->pivotHasTimestamps();

        foreach (array_unique($ids) as $id) {
            if (in_array((string) $id, $existing, true)) {
                continue;
            }

            $row = $extra + [
                $this->foreignPivotKey => $parentKey,
                $this->relatedPivotKey => $id,
            ];

            if ($hasTimestamps) {
                $row['created_at'] ??= Dates::nowString();
                $row['updated_at'] ??= Dates::nowString();
            }

            $rows[] = $row;
        }

        return $rows === [] ? 0 : $this->pivotQuery()->insertMany($rows);
    }

    /**
     * Quita vinculos. Sin argumentos quita todos los del padre.
     *
     * @param list<int|string>|int|string|null $ids
     */
    public function detach(array|int|string|null $ids = null): int
    {
        $parentKey = $this->parent->getKey();

        if ($parentKey === null) {
            return 0;
        }

        $query = $this->pivotQuery()->where($this->foreignPivotKey, '=', $parentKey);

        if ($ids !== null) {
            $ids = is_array($ids) ? $ids : [$ids];

            if ($ids === []) {
                return 0;
            }

            $query->whereIn($this->relatedPivotKey, $ids);
        }

        return $query->delete();
    }

    /**
     * Deja la pivote con exactamente los ids indicados.
     *
     * @param list<int|string> $ids
     * @return array{attached: int, detached: int}
     */
    public function sync(array $ids): array
    {
        $parentKey = $this->parent->getKey();

        if ($parentKey === null) {
            return ['attached' => 0, 'detached' => 0];
        }

        $current = array_map(
            'strval',
            $this->pivotQuery()->where($this->foreignPivotKey, '=', $parentKey)->pluck($this->relatedPivotKey)
        );

        $desired = array_map('strval', $ids);
        $toDetach = array_values(array_diff($current, $desired));
        $toAttach = array_values(array_diff($desired, $current));

        return [
            'attached' => $toAttach === [] ? 0 : $this->attach($toAttach),
            'detached' => $toDetach === [] ? 0 : $this->detach($toDetach),
        ];
    }

    /** @param array<string, mixed> $values */
    public function updateExistingPivot(int|string $relatedId, array $values): int
    {
        $parentKey = $this->parent->getKey();

        if ($parentKey === null) {
            return 0;
        }

        if ($this->pivotHasTimestamps()) {
            $values['updated_at'] = Dates::nowString();
        }

        return $this->pivotQuery()
            ->where($this->foreignPivotKey, '=', $parentKey)
            ->where($this->relatedPivotKey, '=', $relatedId)
            ->update($values);
    }

    private function pivotQuery(): QueryBuilder
    {
        return new QueryBuilder($this->pivotTable);
    }

    /**
     * Las pivotes del proyecto no son uniformes: campana_user tiene
     * timestamps y segmento_votante no. Se consulta el esquema una vez por
     * tabla para no insertar columnas inexistentes.
     */
    private function pivotHasTimestamps(): bool
    {
        static $cache = [];

        if (array_key_exists($this->pivotTable, $cache)) {
            return $cache[$this->pivotTable];
        }

        $columns = \App\Core\Database::connection()->select(
            'SELECT COLUMN_NAME FROM information_schema.COLUMNS
             WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ?',
            [$this->pivotTable, 'created_at']
        );

        return $cache[$this->pivotTable] = $columns !== [];
    }
}
