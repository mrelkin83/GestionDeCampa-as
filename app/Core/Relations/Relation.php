<?php

declare(strict_types=1);

namespace App\Core\Relations;

use App\Core\Model;
use App\Core\QueryBuilder;

/**
 * Base de las relaciones entre modelos.
 *
 * Una relacion ES un constructor de consultas ya restringido al modelo
 * padre, de modo que se puede seguir encadenando
 * ($user->campanas()->where(...)->get()) igual que en Eloquent, y a la vez
 * expone la informacion que necesita la carga anticipada (eager loading)
 * para resolver N modelos con una sola consulta.
 *
 * @template TRelated of Model
 */
abstract class Relation extends QueryBuilder
{
    /** @param class-string<TRelated> $related */
    public function __construct(
        protected Model $parent,
        protected string $related
    ) {
        parent::__construct($related::table());
        $this->setModel($related);
        $this->addConstraints();
    }

    /** Restringe la consulta al modelo padre concreto. */
    abstract protected function addConstraints(): void;

    /** Resultado de la relacion para un solo modelo padre. */
    abstract public function getResults(): mixed;

    /**
     * Resuelve la relacion para todos los modelos de una vez y la asigna
     * en cada uno bajo el nombre dado.
     *
     * @param list<Model> $models
     */
    abstract public function eagerLoad(array $models, string $name): void;

    /**
     * Valores distintos y no nulos de una columna a lo largo de los
     * modelos padre, para armar el WHERE IN de la carga anticipada.
     *
     * @param list<Model> $models
     * @return list<mixed>
     */
    protected function collectKeys(array $models, string $column): array
    {
        $keys = [];

        foreach ($models as $model) {
            $value = $model->getAttribute($column);

            if ($value !== null) {
                $keys[(string) $value] = $value;
            }
        }

        return array_values($keys);
    }

    /** @return class-string<TRelated> */
    public function relatedClass(): string
    {
        return $this->related;
    }
}
