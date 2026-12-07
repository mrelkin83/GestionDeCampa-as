<?php

declare(strict_types=1);

namespace App\Services\Autenticidad;

use App\Core\Database;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Services\ActaEstadoService;

/**
 * Crea alertas automaticas de autenticidad sobre un acta.
 *
 * Una alerta por acta y tipo: si ya existe (resuelta o no) no se repite, de
 * modo que reprocesar una foto o repetir un cotejo es inocuo y una alerta
 * que coordinacion ya resolvio no vuelve a abrirse. Las CRITICAL pasan el
 * acta a OBSERVADA con el mismo mecanismo que la lectura de IA
 * (ActaEstadoService::observarPorAlerta).
 */
final class AlertaActa
{
    public function __construct(private readonly ActaEstadoService $estados = new ActaEstadoService())
    {
    }

    /** Devuelve la alerta creada, o null si ya existia una de ese tipo para el acta. */
    public function crear(PrecountRecord $record, string $tipo, string $severidad, string $mensaje): ?PrecountValidation
    {
        $existe = Database::connection()->selectOne(
            'SELECT `id` FROM `precount_validations` WHERE `precount_record_id` = ? AND `tipo` = ? LIMIT 1',
            [(int) $record->getKey(), $tipo]
        );

        if ($existe !== null) {
            return null;
        }

        $alerta = PrecountValidation::create([
            'precount_record_id' => (int) $record->getKey(),
            'tipo' => $tipo,
            'severidad' => $severidad,
            'mensaje' => mb_substr($mensaje, 0, 2000),
            'resuelta' => false,
        ]);

        if ($severidad === 'CRITICAL') {
            $this->estados->observarPorAlerta($record);
        }

        return $alerta;
    }
}
