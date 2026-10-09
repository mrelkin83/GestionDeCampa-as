<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Asistencia de un votante a un evento.
 *
 * Guarda las dos mitades del proceso: la confirmacion previa (por que
 * medio se comprometio a asistir) y el check-in del dia del evento (con
 * que metodo se registro, quien lo registro y donde).
 *
 * La tabla tiene unica (evento_id, votante_id): un votante no puede
 * figurar dos veces en el mismo evento.
 */
final class EventoAsistencia extends Model
{
    protected static string $table = 'eventos_asistencia';

    protected static array $fillable = [
        'evento_id',
        'votante_id',
        'confirmado',
        'fecha_confirmacion',
        'medio_confirmacion',
        'asistio',
        'fecha_checkin',
        'metodo_checkin',
        'registrado_por_id',
        'checkin_latitud',
        'checkin_longitud',
        'notas',
        'trajo_acompanantes',
        'numero_acompanantes',
    ];

    protected static array $casts = [
        'confirmado' => 'boolean',
        'fecha_confirmacion' => 'datetime',
        'asistio' => 'boolean',
        'fecha_checkin' => 'datetime',
        'checkin_latitud' => 'decimal:7',
        'checkin_longitud' => 'decimal:7',
        'trajo_acompanantes' => 'boolean',
        'numero_acompanantes' => 'int',
    ];

    public function evento(): BelongsTo
    {
        return $this->belongsTo(Evento::class, 'evento_id');
    }

    public function votante(): BelongsTo
    {
        return $this->belongsTo(Votante::class, 'votante_id');
    }

    public function registradoPor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'registrado_por_id');
    }
}
