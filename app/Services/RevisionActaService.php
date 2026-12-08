<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Models\PrecountEvidence;
use App\Models\PrecountLecturaIa;
use App\Models\PrecountRecord;
use App\Services\Autenticidad\AutenticidadConsultaService;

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

        // Ultima lectura de cada foto (no una sola por acta). Vienen de la mas
        // reciente a la mas antigua: la primera de cada evidencia es la vigente.
        $ultimaPorFoto = [];

        foreach ($lecturas as $lectura) {
            $ultimaPorFoto[(int) $lectura->getAttribute('precount_evidence_id')] ??= $lectura;
        }

        ksort($ultimaPorFoto);

        $porFoto = [];

        foreach ($ultimaPorFoto as $evidenciaId => $lectura) {
            $completada = $lectura->getAttribute('estado') === PrecountLecturaIa::COMPLETADA;
            $ia = $completada ? (array) $lectura->getAttribute('resultado') : [];
            $diferencias = $completada ? (array) $lectura->getAttribute('diferencias') : [];

            $porFoto[] = [
                'evidence_id' => $evidenciaId,
                'estado' => (string) $lectura->getAttribute('estado'),
                'modelo' => $lectura->getAttribute('modelo'),
                'coincide' => $lectura->getAttribute('coincide') === null ? null : (bool) $lectura->getAttribute('coincide'),
                'legibilidad' => $lectura->getAttribute('legibilidad'),
                'encabezado' => $ia['encabezado'] ?? null,
                'enmendaduras' => $ia['enmendaduras'] ?? null,
                'firmas_jurados' => $ia['firmas_jurados'] ?? null,
                'observaciones' => $ia['observaciones'] ?? null,
                'costo_usd' => $lectura->getAttribute('costo_usd'),
                'diferencias' => $diferencias,
                'error' => $lectura->getAttribute('error'),
                'razon_omision' => $lectura->getAttribute('razon_omision'),
                'politica' => ((array) $lectura->getAttribute('trazabilidad'))['politica'] ?? null,
                'comparacion' => $completada ? $this->comparar($record, $ia, $diferencias) : null,
            ];
        }

        // Compatibilidad: la primera lectura completada, con su comparacion.
        $principal = null;

        foreach ($porFoto as $entrada) {
            if ($entrada['estado'] === PrecountLecturaIa::COMPLETADA) {
                $principal = $entrada;

                break;
            }
        }

        $sinComparar = $principal === null ? $this->comparar($record, [], []) : $principal['comparacion'];

        $alertas = $db->select(
            'SELECT v.`id`, v.`tipo`, v.`severidad`, v.`mensaje`, v.`resuelta`, v.`created_at`, v.`resuelta_at`, v.`nota_resolucion`,'
            . ' TRIM(CONCAT(COALESCE(u.`first_name`, CHAR(32)), CHAR(32), COALESCE(u.`last_name`, CHAR(32)))) AS resuelta_por_nombre'
            . ' FROM `precount_validations` v LEFT JOIN `users` u ON u.`id` = v.`resuelta_por`'
            . ' WHERE v.`precount_record_id` = ?'
            . " ORDER BY CASE v.`severidad` WHEN 'CRITICAL' THEN 0 WHEN 'WARNING' THEN 1 ELSE 2 END, v.`id`",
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
            'lectura_ia' => $principal === null ? null : array_diff_key($principal, ['comparacion' => 1]),
            'lecturas_ia' => $porFoto,
            'lecturas' => array_map(static fn (array $l): array => [
                'evidence_id' => $l['evidence_id'],
                'estado' => $l['estado'],
                'modelo' => $l['modelo'],
                'coincide' => $l['coincide'],
                'error' => $l['error'],
                'razon_omision' => $l['razon_omision'],
                'politica' => $l['politica'],
            ], $porFoto),
            'comparacion' => $sinComparar,
            'autenticidad' => (new AutenticidadConsultaService())->deActa($recordId),
            'alertas' => array_map(static fn (array $a): array => [
                'id' => (int) $a['id'],
                'tipo' => $a['tipo'],
                'severidad' => $a['severidad'],
                'mensaje' => $a['mensaje'],
                'resuelta' => (bool) $a['resuelta'],
                'resuelta_at' => $a['resuelta_at'],
                'resuelta_por' => ($a['resuelta_por_nombre'] ?? '') !== '' ? $a['resuelta_por_nombre'] : null,
                'nota_resolucion' => $a['nota_resolucion'],
            ], $alertas),
        ];
    }

    /**
     * Filas comparativas (candidatos y totales) de una lectura completada.
     *
     * @param array<string, mixed> $ia
     * @param list<array<string, mixed>> $diferencias
     * @return array{candidatos: list<array<string, mixed>>, totales: list<array<string, mixed>>}
     */
    private function comparar(PrecountRecord $record, array $ia, array $diferencias): array
    {
        $db = Database::connection();
        $cargoId = (int) $record->getAttribute('election_position_id');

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

        return ['candidatos' => $candidatos, 'totales' => $totales];
    }
}
