<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\PrecountEvidence;
use App\Models\PrecountLecturaIa;
use App\Models\PrecountRecord;

/**
 * Datos de la pantalla de revision de un acta: fotos, lo digitado por el
 * testigo, la lectura de la IA y las diferencias entre ambos.
 *
 * Lo comparten el endpoint JSON de la API y la pagina del tablero.
 */
final class RevisionActaService
{
    /** Totales que se muestran en la comparacion: campo de la IA, etiqueta, campo del acta (null = solo IA). */
    private const TOTALES = [
        ['sufragantes_e11', 'Total de sufragantes (E-11)', 'total_sufragantes'],
        ['votos_nulos', 'Votos nulos', 'votos_nulos'],
        ['votos_no_marcados', 'Votos no marcados', 'votos_no_marcados'],
        ['votos_urna', 'Votos en la urna', null],
        ['votos_incinerados', 'Votos incinerados', null],
        ['votos_blanco', 'Votos en blanco', null],
    ];

    /**
     * @param callable(int, bool): string|null $urlImagen arma la URL de la foto; por omision la de la API
     * @return array<string, mixed>
     */
    public function datos(PrecountRecord $record, ?callable $urlImagen = null): array
    {
        $urlImagen ??= static fn (int $id, bool $miniatura): string => ActaAlmacen::urlImagen($id, $miniatura);
        $db = Database::connection();
        $recordId = (int) $record->getKey();
        $cargoId = (int) $record->getAttribute('election_position_id');

        $ubicacion = $db->selectOne(
            'SELECT m.`numero` AS mesa, p.`nombre` AS puesto, mu.`nombre` AS municipio, c.`nombre` AS cargo,'
            . ' u.`first_name`, u.`last_name`, md.`created_at` AS reportado_at, md.`rol`'
            . ' FROM `precount_records` r'
            . ' LEFT JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' LEFT JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' LEFT JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' LEFT JOIN `election_positions` c ON c.`id` = r.`election_position_id`'
            . ' LEFT JOIN `precount_metadata` md ON md.`precount_record_id` = r.`id`'
            . ' LEFT JOIN `users` u ON u.`id` = md.`reportado_por_usuario_id`'
            . ' WHERE r.`id` = ? LIMIT 1',
            [$recordId]
        ) ?? [];

        $evidencias = PrecountEvidence::where('precount_evidence.precount_record_id', '=', $recordId)
            ->orderBy('precount_evidence.id')
            ->get();

        $lecturas = PrecountLecturaIa::where('precount_lecturas_ia.precount_record_id', '=', $recordId)
            ->orderBy('precount_lecturas_ia.id', 'desc')
            ->get();

        $lecturaPrincipal = null;

        foreach ($lecturas as $lectura) {
            if ($lectura->getAttribute('estado') === PrecountLecturaIa::COMPLETADA) {
                $lecturaPrincipal = $lectura;

                break;
            }
        }

        $ia = $lecturaPrincipal === null ? null : (array) $lecturaPrincipal->getAttribute('resultado');
        $diferencias = $lecturaPrincipal === null ? [] : (array) $lecturaPrincipal->getAttribute('diferencias');

        // Candidatos y votos digitados.
        $votos = [];

        foreach ($record->votes()->get() as $voto) {
            $votos[(int) $voto->getAttribute('candidate_id')] = (int) $voto->getAttribute('votos');
        }

        $leidos = [];

        foreach ((array) ($ia['resultados'] ?? []) as $fila) {
            $leidos[(int) $fila['candidate_id']] = $fila;
        }

        $difieren = [];

        foreach ($diferencias as $d) {
            if (($d['campo'] ?? null) === 'candidato') {
                $difieren['c' . (int) $d['candidate_id']] = true;
            } else {
                $difieren[(string) $d['campo']] = true;
            }
        }

        $candidatos = [];

        foreach ($db->select(
            'SELECT `id`, `nombre`, `partido_politico`, `numero_tarjeton` FROM `candidates`'
            . ' WHERE `election_position_id` = ? ORDER BY CAST(`numero_tarjeton` AS UNSIGNED), `id`',
            [$cargoId]
        ) as $c) {
            $id = (int) $c['id'];
            $fila = $leidos[$id] ?? null;
            $valorIa = $fila !== null && ($fila['legible'] ?? true) !== false ? ($fila['votos'] ?? null) : null;

            $candidatos[] = [
                'candidate_id' => $id,
                'nombre' => $c['nombre'],
                'partido' => $c['partido_politico'],
                'numero_tarjeton' => $c['numero_tarjeton'],
                'digitado' => $votos[$id] ?? null,
                'ia' => $valorIa === null ? null : (int) $valorIa,
                'difiere' => isset($difieren['c' . $id]),
            ];
        }

        $totales = [];

        foreach (self::TOTALES as [$campoIa, $etiqueta, $campoActa]) {
            $valorIa = $ia['totales'][$campoIa] ?? null;

            $totales[] = [
                'campo' => $campoIa,
                'etiqueta' => $etiqueta,
                'digitado' => $campoActa === null ? null : (int) $record->getAttribute($campoActa),
                'ia' => $valorIa === null ? null : (int) $valorIa,
                'difiere' => isset($difieren[$campoIa]),
            ];
        }

        $alertas = $db->select(
            'SELECT `id`, `tipo`, `severidad`, `mensaje`, `resuelta`, `created_at`'
            . ' FROM `precount_validations` WHERE `precount_record_id` = ?'
            . " ORDER BY CASE `severidad` WHEN 'CRITICAL' THEN 0 WHEN 'WARNING' THEN 1 ELSE 2 END, `id`",
            [$recordId]
        );

        return [
            'record' => [
                'id' => $recordId,
                'version' => (int) $record->getAttribute('version'),
                'estado' => (string) $record->getAttribute('estado'),
                'observaciones' => $record->getAttribute('observaciones'),
                'mesa' => $ubicacion['mesa'] ?? null,
                'puesto' => $ubicacion['puesto'] ?? null,
                'municipio' => $ubicacion['municipio'] ?? null,
                'cargo' => $ubicacion['cargo'] ?? null,
                'reportado_por' => trim(($ubicacion['first_name'] ?? '') . ' ' . ($ubicacion['last_name'] ?? '')) ?: null,
                'reportado_at' => $ubicacion['reportado_at'] ?? null,
            ],
            'evidencias' => array_map(static fn (PrecountEvidence $e): array => [
                'id' => (int) $e->getKey(),
                'url' => $urlImagen((int) $e->getKey(), false),
                'miniatura_url' => $e->getAttribute('thumbnail_url') ? $urlImagen((int) $e->getKey(), true) : null,
                'legible' => (bool) $e->getAttribute('legible'),
                'procesado' => (bool) $e->getAttribute('procesado'),
            ], $evidencias),
            'lectura_ia' => $lecturaPrincipal === null ? null : [
                'estado' => PrecountLecturaIa::COMPLETADA,
                'modelo' => $lecturaPrincipal->getAttribute('modelo'),
                'coincide' => (bool) $lecturaPrincipal->getAttribute('coincide'),
                'legibilidad' => $lecturaPrincipal->getAttribute('legibilidad'),
                'encabezado' => $ia['encabezado'] ?? null,
                'enmendaduras' => $ia['enmendaduras'] ?? null,
                'firmas_jurados' => $ia['firmas_jurados'] ?? null,
                'observaciones' => $ia['observaciones'] ?? null,
                'costo_usd' => $lecturaPrincipal->getAttribute('costo_usd'),
                'diferencias' => $diferencias,
            ],
            'lecturas' => array_map(static fn (PrecountLecturaIa $l): array => [
                'evidence_id' => (int) $l->getAttribute('precount_evidence_id'),
                'estado' => (string) $l->getAttribute('estado'),
                'modelo' => $l->getAttribute('modelo'),
                'coincide' => $l->getAttribute('coincide') === null ? null : (bool) $l->getAttribute('coincide'),
                'error' => $l->getAttribute('error'),
            ], $lecturas),
            'comparacion' => ['candidatos' => $candidatos, 'totales' => $totales],
            'alertas' => array_map(static fn (array $a): array => [
                'id' => (int) $a['id'],
                'tipo' => $a['tipo'],
                'severidad' => $a['severidad'],
                'mensaje' => $a['mensaje'],
                'resuelta' => (bool) $a['resuelta'],
            ], $alertas),
        ];
    }
}
