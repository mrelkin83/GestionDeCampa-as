<?php

declare(strict_types=1);

namespace App\Models;

use App\Core\Database;
use App\Core\Model;
use App\Core\Relations\BelongsTo;

/**
 * Asignacion de un testigo a un puesto o a una mesa concreta.
 *
 * mesa_id NULL significa que el testigo cubre todas las mesas del puesto.
 * Es lo que decide que mesas puede reportar y ver cada testigo.
 */
final class TestigoAsignacion extends Model
{
    protected static string $table = 'testigo_asignaciones';

    protected static array $fillable = [
        'campana_id',
        'user_id',
        'puesto_votacion_id',
        'mesa_id',
        'tipo',
        'is_active',
        'llegada_at',
        'llegada_lat',
        'llegada_lng',
        'llegada_distancia_m',
        'asignado_por',
    ];

    protected static array $casts = [
        'is_active' => 'boolean',
        'llegada_at' => 'datetime',
        'llegada_lat' => 'float',
        'llegada_lng' => 'float',
        'llegada_distancia_m' => 'int',
    ];

    public const TIPOS = ['principal', 'suplente', 'remanente'];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function puesto(): BelongsTo
    {
        return $this->belongsTo(PuestoVotacion::class, 'puesto_votacion_id');
    }

    public function mesa(): BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    /**
     * Indica si el testigo tiene una asignacion activa que cubra la mesa:
     * la mesa concreta, o el puesto completo (mesa_id NULL), en una campana
     * donde su vinculo (campana_user) sigue activo, igual que misMesas.
     */
    public static function cubreMesa(int $userId, int $mesaId, ?int $campanaId = null): bool
    {
        $sql = 'SELECT 1 FROM `testigo_asignaciones` a'
            . ' INNER JOIN `mesas` m ON m.`id` = ?'
            . ' INNER JOIN `campana_user` cu'
            . '   ON cu.`user_id` = a.`user_id` AND cu.`campana_id` = a.`campana_id` AND cu.`is_active` = 1'
            . ' WHERE a.`user_id` = ? AND a.`is_active` = 1'
            . ' AND (a.`mesa_id` = m.`id`'
            . '      OR (a.`mesa_id` IS NULL AND a.`puesto_votacion_id` = m.`puesto_votacion_id`))';
        $bindings = [$mesaId, $userId];

        if ($campanaId !== null) {
            $sql .= ' AND a.`campana_id` = ?';
            $bindings[] = $campanaId;
        }

        return Database::connection()->selectOne($sql . ' LIMIT 1', $bindings) !== null;
    }

    /**
     * La mesa tiene que pertenecer al puesto de la asignacion. La clave
     * ajena por si sola no lo garantiza.
     */
    public static function mesaPerteneceAlPuesto(int $mesaId, int $puestoId): bool
    {
        return Database::connection()->selectOne(
            'SELECT 1 FROM `mesas` WHERE `id` = ? AND `puesto_votacion_id` = ? LIMIT 1',
            [$mesaId, $puestoId]
        ) !== null;
    }

    /**
     * Crea una asignacion validando que la mesa (si hay) sea del puesto.
     *
     * @param array<string, mixed> $atributos
     * @throws \InvalidArgumentException si la mesa no es del puesto
     */
    public static function asignar(array $atributos): self
    {
        $mesaId = $atributos['mesa_id'] ?? null;

        if ($mesaId !== null && !self::mesaPerteneceAlPuesto((int) $mesaId, (int) ($atributos['puesto_votacion_id'] ?? 0))) {
            throw new \InvalidArgumentException('La mesa no pertenece al puesto de votacion indicado.');
        }

        // El UNIQUE de la tabla no cubre mesa_id NULL (MySQL trata cada NULL
        // como distinto), asi que las asignaciones de puesto completo se
        // validan aqui.
        if ($mesaId === null && ($atributos['is_active'] ?? true)) {
            $db = Database::connection();
            $campana = (int) ($atributos['campana_id'] ?? 0);
            $puesto = (int) ($atributos['puesto_votacion_id'] ?? 0);

            if ($db->selectOne(
                'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `user_id` = ?'
                . ' AND `puesto_votacion_id` = ? AND `mesa_id` IS NULL AND `is_active` = 1 LIMIT 1',
                [$campana, (int) ($atributos['user_id'] ?? 0), $puesto]
            ) !== null) {
                throw new \InvalidArgumentException('El testigo ya tiene asignado este puesto completo.');
            }

            if (($atributos['tipo'] ?? 'principal') === 'principal' && $db->selectOne(
                'SELECT 1 FROM `testigo_asignaciones` WHERE `campana_id` = ? AND `puesto_votacion_id` = ?'
                . " AND `mesa_id` IS NULL AND `tipo` = 'principal' AND `is_active` = 1 LIMIT 1",
                [$campana, $puesto]
            ) !== null) {
                throw new \InvalidArgumentException('El puesto ya tiene un testigo principal de puesto completo.');
            }
        }
        /** @var self $asignacion */
        $asignacion = static::create($atributos);

        return $asignacion;
    }
}
