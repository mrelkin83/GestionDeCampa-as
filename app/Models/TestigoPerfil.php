<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Perfil de un testigo electoral en una campana: cedula (unica por
 * campana), contacto, municipio de residencia y estado del proceso.
 * Complementa al usuario (users, rol testigo) y a su vinculo campana_user.
 */
final class TestigoPerfil extends Model
{
    protected static string $table = 'testigo_perfiles';

    protected static array $fillable = [
        'campana_id',
        'user_id',
        'cedula',
        'telefono',
        'correo',
        'municipio_residencia_id',
        'estado',
        'capacitado_at',
        'acreditado_at',
        'observaciones',
    ];

    protected static array $casts = [
        'capacitado_at' => 'datetime',
        'acreditado_at' => 'datetime',
    ];

    public const ESTADOS = ['reclutado', 'capacitado', 'acreditado', 'activo', 'retirado'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function municipioResidencia(): BelongsTo
    {
        return $this->belongsTo(Municipio::class, 'municipio_residencia_id');
    }

    /** Deja solo letras y numeros en mayuscula: "1.234.567-8" -> "12345678". */
    public static function normalizarCedula(string $valor): string
    {
        return strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', $valor));
    }
}
