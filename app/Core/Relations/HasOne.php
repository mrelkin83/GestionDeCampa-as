<?php

declare(strict_types=1);

namespace App\Core\Relations;

use App\Core\Model;

/**
 * Relacion uno-a-uno desde el lado que NO guarda la clave ajena.
 *
 * @template TRelated of Model
 * @extends HasMany<TRelated>
 */
final class HasOne extends HasMany
{
    public function getResults(): ?Model
    {
        /** @var Model|null $result */
        $result = $this->first();

        return $result;
    }

    protected function matchValue(array $matches): mixed
    {
        return $matches[0] ?? null;
    }

    protected function emptyValue(): mixed
    {
        return null;
    }
}
