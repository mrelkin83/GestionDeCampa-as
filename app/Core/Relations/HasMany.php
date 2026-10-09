<?php

declare(strict_types=1);

namespace App\Core\Relations;

use App\Core\Model;

/**
 * Relacion uno-a-muchos: el modelo relacionado guarda la clave ajena.
 * Por ejemplo Campana->votantes() (votantes.campana_id => campanas.id).
 *
 * @template TRelated of Model
 * @extends Relation<TRelated>
 */
class HasMany extends Relation
{
    /** @param class-string<TRelated> $related */
    public function __construct(
        Model $parent,
        string $related,
        protected readonly string $foreignKey,
        protected readonly string $localKey
    ) {
        parent::__construct($parent, $related);
    }

    protected function addConstraints(): void
    {
        $value = $this->parent->getAttribute($this->localKey);

        if ($value === null) {
            $this->whereRaw('1 = 0');

            return;
        }

        $this->where($this->getTable() . '.' . $this->foreignKey, '=', $value);
    }

    /**
     * El tipo declarado es mixed, no array, porque HasOne lo acota a
     * un solo modelo o null: un hijo puede estrechar el tipo de
     * retorno, pero no cambiarlo por otro incompatible.
     *
     * @return list<Model>
     */
    public function getResults(): mixed
    {
        /** @var list<Model> $results */
        $results = $this->get();

        return $results;
    }

    public function eagerLoad(array $models, string $name): void
    {
        $keys = $this->collectKeys($models, $this->localKey);

        if ($keys === []) {
            foreach ($models as $model) {
                $model->setRelation($name, $this->emptyValue());
            }

            return;
        }

        /** @var class-string<Model> $related */
        $related = $this->related;

        /** @var list<Model> $results */
        $results = $related::query()
            ->whereIn($related::table() . '.' . $this->foreignKey, $keys)
            ->get();

        $grouped = [];

        foreach ($results as $result) {
            $grouped[(string) $result->getAttribute($this->foreignKey)][] = $result;
        }

        foreach ($models as $model) {
            $local = (string) $model->getAttribute($this->localKey);
            $matches = $grouped[$local] ?? [];
            $model->setRelation($name, $this->matchValue($matches));
        }
    }

    /** @param list<Model> $matches */
    protected function matchValue(array $matches): mixed
    {
        return $matches;
    }

    protected function emptyValue(): mixed
    {
        return [];
    }

    /**
     * Crea un registro relacionado con la clave ajena ya puesta.
     *
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): Model
    {
        /** @var class-string<Model> $related */
        $related = $this->related;
        $attributes[$this->foreignKey] = $this->parent->getAttribute($this->localKey);

        return $related::create($attributes);
    }
}
