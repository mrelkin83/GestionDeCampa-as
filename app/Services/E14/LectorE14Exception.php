<?php

declare(strict_types=1);

namespace App\Services\E14;

use RuntimeException;
use Throwable;

/**
 * Fallo al leer un E-14. $reintentable distingue los errores transitorios
 * (429, 5xx, red), que el Worker debe reintentar, de los definitivos
 * (clave invalida, imagen rechazada por la API), que no tiene sentido repetir.
 *
 * $uso lleva los tokens y el costo cuando la API SI respondio (max_tokens,
 * JSON invalido): esa llamada se cobra aunque la lectura falle, y el servicio
 * la suma a la fila. $reintentoUnico marca los fallos que se reintentan una
 * sola vez (JSON invalido): a la segunda vez la lectura queda fallida.
 *
 * Fase D4: $estadoHttp es el estado HTTP del proveedor cuando lo hubo (la cadena
 * de respaldo decide con el: 401/403 conmutan, 400 no); $configuracion marca una
 * clave o URL ausente o invalida; $caidaProveedores marca que TODOS los
 * proveedores de la cadena fallaron (la lectura se reencola, no se da por perdida).
 */
final class LectorE14Exception extends RuntimeException
{
    /**
     * @param array{tokens_entrada: int, tokens_salida: int, costo_usd: float, duracion_ms: int, costo_desconocido?: bool, tokens_cache_creacion?: int, tokens_cache_lectura?: int}|null $uso
     */
    public function __construct(
        string $mensaje,
        public readonly bool $reintentable = true,
        ?Throwable $previo = null,
        public readonly ?array $uso = null,
        public readonly bool $reintentoUnico = false,
        public readonly ?int $estadoHttp = null,
        public readonly bool $configuracion = false,
        public readonly bool $caidaProveedores = false
    ) {
        parent::__construct($mensaje, 0, $previo);
    }
}
