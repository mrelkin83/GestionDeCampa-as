<?php

declare(strict_types=1);

namespace App\Core;

/**
 * Fragmento de SQL crudo que el constructor de consultas inserta sin
 * escapar ni entrecomillar. Usar solo con SQL escrito en el codigo, nunca
 * con datos que vengan del usuario.
 */
final class Expression implements \Stringable
{
    /** @param array<mixed> $bindings */
    public function __construct(
        private readonly string $value,
        private readonly array $bindings = []
    ) {
    }

    public function value(): string
    {
        return $this->value;
    }

    /** @return array<mixed> */
    public function bindings(): array
    {
        return $this->bindings;
    }

    public function __toString(): string
    {
        return $this->value;
    }
}
