<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Interaccion registrada con un votante: llamada, visita, mensaje o
 * encuentro en un evento. Guarda la intencion de voto antes y despues,
 * que es el dato con el que la campana mide si el contacto sirvio.
 */
final class Contacto extends Model
{
    protected static string $table = 'contactos';

    protected static array $fillable = [
        'campana_id',
        'votante_id',
        'user_id',
        'tipo',
        'resultado',
        'notas',
        'datos_adicionales',
        'intencion_voto_antes',
        'intencion_voto_despues',
        'cambio_datos_contacto',
        'requiere_seguimiento',
        'fecha_seguimiento',
        'asignado_a_id',
    ];

    protected static array $casts = [
        'datos_adicionales' => 'array',
        'cambio_datos_contacto' => 'boolean',
        'requiere_seguimiento' => 'boolean',
        'fecha_seguimiento' => 'date',
    ];

    public function campana(): BelongsTo
    {
        return $this->belongsTo(Campana::class, 'campana_id');
    }

    public function votante(): BelongsTo
    {
        return $this->belongsTo(Votante::class, 'votante_id');
    }

    /** Usuario que realizo el contacto. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** Usuario responsable del seguimiento. */
    public function asignadoA(): BelongsTo
    {
        return $this->belongsTo(User::class, 'asignado_a_id');
    }

    public static function scopeTipo(QueryBuilder $query, string $tipo): QueryBuilder
    {
        return $query->where('contactos.tipo', '=', $tipo);
    }

    public static function scopeRequierenSeguimiento(QueryBuilder $query): QueryBuilder
    {
        return $query->where('contactos.requiere_seguimiento', '=', true);
    }
}
