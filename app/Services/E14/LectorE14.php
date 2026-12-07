<?php

declare(strict_types=1);

namespace App\Services\E14;

/**
 * Lector de la foto de un formulario E-14.
 *
 * Dos implementaciones: ClaudeLectorE14 (la real) y FakeLectorE14 (pruebas;
 * las pruebas nunca llaman a la API).
 */
interface LectorE14
{
    /** Identificador del modelo, que forma parte de la clave de idempotencia. */
    public function modelo(): string;

    /**
     * Lee la foto.
     *
     * @param string $imagenBinaria contenido de la imagen original
     * @param string $mime tipo de la imagen (image/jpeg, image/png, image/webp)
     * @param array<string, mixed> $contexto mesa, puesto, cargo y candidatos esperados
     *
     * @throws LectorE14Exception si la lectura no se pudo hacer (indica si vale reintentar)
     */
    public function leer(string $imagenBinaria, string $mime, array $contexto): LecturaE14;
}
