<?php

declare(strict_types=1);

namespace App\Core;

/** Respuesta de una peticion HTTP saliente. */
final class HttpResponse
{
    public function __construct(
        private readonly int $status,
        private readonly string $body,
        private readonly ?string $error = null
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function body(): string
    {
        return $this->body;
    }

    public function error(): ?string
    {
        return $this->error;
    }

    public function ok(): bool
    {
        return $this->error === null && $this->status >= 200 && $this->status < 300;
    }

    /** @return array<string, mixed> */
    public function json(): array
    {
        $datos = json_decode($this->body, true);

        return is_array($datos) ? $datos : [];
    }

    /**
     * Mensaje de error legible: el del transporte si hubo, y si no el que
     * devolvio el proveedor.
     */
    public function mensajeError(): string
    {
        if ($this->error !== null) {
            return $this->error;
        }

        $datos = $this->json();

        foreach ([['error', 'message'], ['message'], ['Message'], ['error_description']] as $ruta) {
            $valor = $datos;

            foreach ($ruta as $clave) {
                $valor = is_array($valor) ? ($valor[$clave] ?? null) : null;
            }

            if (is_string($valor) && $valor !== '') {
                return $valor;
            }
        }

        return 'El proveedor respondio con el codigo ' . $this->status . '.';
    }
}
