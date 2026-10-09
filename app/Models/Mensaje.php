<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Model;
use App\Core\QueryBuilder;
use App\Core\Relations\BelongsTo;

/**
 * Mensaje enviado a un votante por SMS, correo o WhatsApp.
 *
 * Pertenece a una campana de comunicacion cuando sale de un envio
 * masivo; en los envios individuales campana_comunicacion_id es nulo y la
 * campana electoral se deduce del votante.
 *
 * 'estado' recorre el ciclo de entrega (pendiente, enviando, enviado,
 * entregado, fallido, rebotado). La apertura y el click NO son estados:
 * se registran con sus fechas y contadores propios.
 */
final class Mensaje extends Model
{
    protected static string $table = 'mensajes';

    protected static array $fillable = [
        'campana_comunicacion_id',
        'votante_id',
        'canal',
        'destinatario',
        'asunto',
        'contenido',
        'estado',
        'fecha_envio',
        'fecha_entrega',
        'fecha_apertura',
        'fecha_click',
        'numero_aperturas',
        'numero_clicks',
        'proveedor',
        'mensaje_id_externo',
        'error_mensaje',
        'metadata_proveedor',
        'costo',
    ];

    protected static array $casts = [
        'fecha_envio' => 'datetime',
        'fecha_entrega' => 'datetime',
        'fecha_apertura' => 'datetime',
        'fecha_click' => 'datetime',
        'numero_aperturas' => 'int',
        'numero_clicks' => 'int',
        'metadata_proveedor' => 'array',
        'costo' => 'decimal:4',
    ];

    public function campanaComunicacion(): BelongsTo
    {
        return $this->belongsTo(CampanaComunicacion::class, 'campana_comunicacion_id');
    }

    public function votante(): BelongsTo
    {
        return $this->belongsTo(Votante::class, 'votante_id');
    }

    public static function scopeEnviados(QueryBuilder $query): QueryBuilder
    {
        return $query->where('mensajes.estado', '=', 'enviado');
    }

    public static function scopeEntregados(QueryBuilder $query): QueryBuilder
    {
        return $query->where('mensajes.estado', '=', 'entregado');
    }

    public static function scopeFallidos(QueryBuilder $query): QueryBuilder
    {
        return $query->where('mensajes.estado', '=', 'fallido');
    }

    public static function scopePorCanal(QueryBuilder $query, string $canal): QueryBuilder
    {
        return $query->where('mensajes.canal', '=', $canal);
    }

    /** Busca un mensaje por el identificador que le dio su proveedor. */
    public static function porIdExterno(string $idExterno, string $proveedor): ?self
    {
        /** @var self|null $mensaje */
        $mensaje = self::where('mensajes.mensaje_id_externo', '=', $idExterno)
            ->where('mensajes.proveedor', '=', $proveedor)
            ->first();

        return $mensaje;
    }
}
