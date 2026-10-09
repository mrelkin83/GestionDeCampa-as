<?php

declare(strict_types=1);

namespace App\Services;

/**
 * Contrato comun de los tres proveedores de mensajeria.
 *
 * Lo que el proceso trabajador necesita saber de cualquiera de ellos: si
 * esta configurado, como se llama -para guardarlo en el mensaje- y como
 * enviar. El asunto solo lo usa el correo.
 */
interface ProveedorMensajeria
{
    /** Nombre con el que queda registrado en la columna 'proveedor'. */
    public function nombre(): string;

    /** Indica si hay credenciales suficientes para enviar. */
    public function disponible(): bool;

    public function enviar(string $destinatario, string $contenido, ?string $asunto = null): ResultadoEnvio;
}
