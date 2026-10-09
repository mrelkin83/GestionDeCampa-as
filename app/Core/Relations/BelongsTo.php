<?php

declare(strict_types=1);

namespace App\Core\Relations;

use App\Core\Model;

/**
 * Relacion inversa uno-a-muchos: el modelo padre guarda la clave ajena.
 * Por ejemplo Votante->municipio() (votantes.municipio_id => municipios.id).
 *
 * @template TRelated of Model
 * @extends Relation<TRelated>
 */
final class BelongsTo extends Relation
{
    /** @param class-string<TRelated> $related */
    public function __construct(
        Model $parent,
        string $related,
        private readonly string $foreignKey,
        private readonly string $ownerKey
    ) {
        parent::__construct($parent, $related);
    }

    protected function addConstraints(): void
    {
        $value = $this->parent->getAttribute($this->foreignKey);

        if ($value === null) {
            // Clave ajena nula: la relacion no debe devolver nada en lugar
            // de traer una fila arbitraria.
            $this->whereRaw('1 = 0');

            return;
        }

        $this->where($this->getTable() . '.' . $this->ownerKey, '=', $value);
    }

    public function getResults(): ?Model
    {
        /** @var Model|null $result */
        $result = $this->first();

        return $result;
    }

    public function eagerLoad(array $models, string $name): void
    {
        $keys = $this->collectKeys($models, $this->foreignKey);

        if ($keys === []) {
            foreach ($models as $model) {
                $model->setRelation($name, null);
            }

            return;
        }

        /** @var class-string<Model> $related */
        $related = $this->related;

        /** @var list<Model> $results */
        $results = $related::query()
            ->whereIn($related::table() . '.' . $this->ownerKey, $keys)
            ->get();

        $byKey = [];

        foreach ($results as $result) {
            $byKey[(string) $result->getAttribute($this->ownerKey)] = $result;
        }

        foreach ($models as $model) {
            $foreign = $model->getAttribute($this->foreignKey);
            $model->setRelation($name, $foreign === null ? null : ($byKey[(string) $foreign] ?? null));
        }
    }

    public function associate(Model|int|string|null $value): Model
    {
        $key = $value instanceof Model ? $value->getKey() : $value;
        $this->parent->setAttribute($this->foreignKey, $key);

        return $this->parent;
    }
}
