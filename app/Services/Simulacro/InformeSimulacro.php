<?php

declare(strict_types=1);

namespace App\Services\Simulacro;

use App\Core\Database;

/**
 * Metricas del simulacro y comprobacion de lo esperado contra lo obtenido.
 */
final class InformeSimulacro
{
    /**
     * @param array<string, mixed> $ejec contenido de ultima-ejecucion.json
     * @return array<string, mixed>
     */
    public function generar(array $ejec): array
    {
        $db = Database::connection();
        $res = $ejec['resultados'];
        $cargoId = (int) $ejec['cargo_id'];
        $mesasPlan = array_map('intval', $ejec['mesas']);

        // --- Metricas de transporte ---
        $codigos = [];
        $porTipo = [];

        foreach ($res as $r) {
            $codigos[$r['status']] = ($codigos[$r['status']] ?? 0) + 1;
            $porTipo[$r['tipo']] = ($porTipo[$r['tipo']] ?? 0) + 1;
        }

        ksort($codigos);
        $lat = array_map(static fn (array $r): float => (float) $r['ms'], $res);
        $wall = array_sum(array_column($ejec['fases'], 'segundos'));
        $conFoto = array_filter($res, static fn (array $r): bool => $r['foto']);
        $fotos = $ejec['fotos'];

        $metricas = [
            'modo' => $ejec['modo'], 'concurrencia' => $ejec['modo'] === 'http' ? $ejec['concurrencia'] : 1,
            'semilla' => $ejec['semilla'], 'mesas_planificadas' => count($mesasPlan),
            'enviadas' => count($res), 'por_tipo' => $porTipo, 'codigos_http' => $codigos,
            'latencia_ms' => [
                'p50' => $this->percentil($lat, 50), 'p95' => $this->percentil($lat, 95),
                'p99' => $this->percentil($lat, 99), 'max' => $lat === [] ? 0 : max($lat),
                'media' => $lat === [] ? 0 : round(array_sum($lat) / count($lat), 2),
            ],
            'latencia_ms_con_foto_p50' => $this->percentil(array_map(static fn (array $r): float => (float) $r['ms'], array_values($conFoto)), 50),
            'duracion_s' => round($wall, 3), 'envios_por_s' => $wall > 0 ? round(count($res) / $wall, 2) : 0,
            'fotos_adjuntas' => $fotos['adjuntas'], 'fotos_omitidas' => $fotos['omitidas'], 'fotos_motivos_omision' => $fotos['motivos'],
            'foto_tamano_medio_kb' => $fotos['adjuntas'] > 0 ? round($fotos['bytes_total'] / $fotos['adjuntas'] / 1024, 1) : 0,
            'carga_media_kb_con_foto' => $conFoto === [] ? 0 : round(array_sum(array_column($conFoto, 'bytes')) / count($conFoto) / 1024, 1),
        ];

        // --- Estado en BD ---
        $estados = $this->mapa($db->select(
            'SELECT `estado` AS k, COUNT(*) AS n FROM `precount_records` WHERE `election_position_id` = ? GROUP BY `estado`', [$cargoId]
        ));
        $alertas = $this->mapa($db->select(
            'SELECT v.`tipo` AS k, COUNT(*) AS n FROM `precount_validations` v INNER JOIN `precount_records` r ON r.`id` = v.`precount_record_id`'
            . ' WHERE r.`election_position_id` = ? GROUP BY v.`tipo`', [$cargoId]
        ));
        // Actas creadas en ESTA corrida (la BD puede traer corridas anteriores sin limpiar).
        $ids = array_values(array_unique(array_map(
            static fn (array $r): int => (int) $r['record_id'],
            array_filter($res, static fn (array $r): bool => $r['status'] === 201 && $r['record_id'] !== null)
        )));
        $totalActas = count($ids);
        $evidN = 0;
        $lecturas = [];

        foreach (array_chunk($ids, 500) as $lote) {
            $in = implode(',', $lote);
            $evidN += (int) ($db->selectOne("SELECT COUNT(*) AS n FROM `precount_evidence` WHERE `precount_record_id` IN ({$in})")['n'] ?? 0);

            foreach ($this->mapa($db->select(
                "SELECT `estado` AS k, COUNT(*) AS n FROM `precount_lecturas_ia` WHERE `precount_record_id` IN ({$in}) GROUP BY `estado`"
            )) as $k => $n) {
                $lecturas[$k] = ($lecturas[$k] ?? 0) + $n;
            }
        }

        $bd = [
            'actas_versiones_esta_corrida' => $totalActas, 'cargo_versiones_acumuladas' => (int) array_sum($estados),
            'cargo_por_estado_acumulado' => $estados, 'cargo_alertas_acumuladas' => $alertas,
            'evidencias_esta_corrida' => $evidN, 'lecturas_ia_por_estado' => $lecturas,
        ];

        // --- Verificaciones ---
        $v = [];
        $add = static function (string $nombre, mixed $esperado, mixed $obtenido, ?bool $ok = null) use (&$v): void {
            $v[] = ['nombre' => $nombre, 'esperado' => $esperado, 'obtenido' => $obtenido, 'ok' => $ok ?? ($esperado === $obtenido)];
        };

        $normales = array_values(array_filter($res, static fn (array $r): bool => $r['tipo'] === 'normal'));
        $reenvios = array_values(array_filter($res, static fn (array $r): bool => $r['tipo'] === 'reenvio'));
        $correcciones = array_values(array_filter($res, static fn (array $r): bool => $r['tipo'] === 'correccion'));
        $noAsig = array_values(array_filter($res, static fn (array $r): bool => $r['tipo'] === 'no_asignada'));

        $inesperados = count(array_filter($res, static fn (array $r): bool => $r['status'] !== $r['esperado']));
        $add('Respuestas con codigo distinto del esperado (201/200/403)', 0, $inesperados);
        $add('Errores 5xx o de conexion', 0, count(array_filter($res, static fn (array $r): bool => $r['status'] >= 500 || $r['status'] === 0)));

        // Suma invalida.
        $inj = array_values(array_filter($normales, static fn (array $r): bool => $r['suma_invalida'] && $r['status'] === 201));
        $okSuma = 0;

        foreach ($inj as $r) {
            $tipos = $this->tiposDe((int) $r['record_id']);

            if (in_array('SUMA_INVALIDA', $tipos, true) && $this->estadoDe((int) $r['record_id']) === 'OBSERVADA') {
                ++$okSuma;
            }
        }

        $add('Actas con suma invalida inyectada que salen OBSERVADA + SUMA_INVALIDA', count($inj), $okSuma);

        // Limpias: sin alertas aritmeticas.
        $limpias = array_values(array_filter($normales, static fn (array $r): bool => !$r['suma_invalida'] && $r['status'] === 201));
        $falsas = 0;

        foreach ($limpias as $r) {
            $t = $this->tiposDe((int) $r['record_id']);

            if (array_intersect($t, ['SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES']) !== []) {
                ++$falsas;
            }
        }

        $add('Actas validas con alerta aritmetica (falsos positivos)', 0, $falsas);

        // Sin votos_blanco: cuadran y blanco_reportado = 0.
        $sb = array_values(array_filter($normales, static fn (array $r): bool => $r['sin_blanco'] && $r['status'] === 201));
        $okSb = 0;

        foreach ($sb as $r) {
            $f = $db->selectOne('SELECT `blanco_reportado` AS b FROM `precount_records` WHERE `id` = ?', [(int) $r['record_id']]);

            if ($f !== null && (int) $f['b'] === 0) {
                ++$okSb;
            }
        }

        $add('Actas sin votos_blanco guardadas con blanco_reportado = 0', count($sb), $okSb);

        // Reenvios.
        $okRe = 0;
        $originales = [];

        foreach ($normales as $r) {
            $originales[$r['uuid']] = $r;
        }

        foreach ($reenvios as $r) {
            $o = $originales[$r['uuid']] ?? null;

            if ($r['status'] === 200 && $r['duplicada'] && $o !== null && $r['record_id'] === $o['record_id'] && $r['version'] === $o['version']) {
                ++$okRe;
            }
        }

        $add('Reenvios (mismo uuid) respondidos 200 duplicada=true con el mismo acta', count($reenvios), $okRe);

        $creadas = count(array_filter($normales, static fn (array $r): bool => $r['status'] === 201))
            + count(array_filter($correcciones, static fn (array $r): bool => $r['status'] === 201));
        // Filas en BD con alguno de los uuid enviados: los reenvios (mismo uuid) no deben sumar.
        $enBd = 0;

        foreach (array_chunk(array_values(array_unique(array_column($res, 'uuid'))), 400) as $lote) {
            $enBd += (int) ($db->selectOne(
                'SELECT COUNT(*) AS n FROM `precount_records` WHERE `uuid_cliente` IN (' . implode(',', array_fill(0, count($lote), '?')) . ')',
                $lote
            )['n'] ?? 0);
        }

        $add('Versiones en BD con los uuid enviados = respuestas 201 (los reenvios no duplican)', $creadas, $enBd);

        // La correccion es la version siguiente a la del acta original de la misma mesa.
        $versionPorMesa = [];

        foreach ($normales as $r) {
            $versionPorMesa[$r['mesa_id']] = $r['version'];
        }

        $okCorr = count(array_filter(
            $correcciones,
            static fn (array $r): bool => $r['status'] === 201 && isset($versionPorMesa[$r['mesa_id']]) && $r['version'] === $versionPorMesa[$r['mesa_id']] + 1
        ));
        $add('Correcciones con uuid nuevo crean la version siguiente (v2 en mesa limpia)', count($correcciones), $okCorr);

        // 403.
        $add('Respuestas 403 = intentos de mesa no asignada inyectados', count($noAsig), $codigos[403] ?? 0);
        $creadoPorIntruso = 0;

        foreach ($noAsig as $r) {
            $u = $db->selectOne(
                'SELECT COUNT(*) AS n FROM `precount_records` WHERE `uuid_cliente` = ?', [$r['uuid']]
            );
            $creadoPorIntruso += (int) ($u['n'] ?? 0);
        }

        $add('Actas creadas por intentos no asignados', 0, $creadoPorIntruso);

        // Cobertura de mesas.
        $conActa = 0;

        foreach (array_chunk($mesasPlan, 500) as $lote) {
            $f = $db->selectOne(
                'SELECT COUNT(DISTINCT `polling_table_id`) AS n FROM `precount_records` WHERE `election_position_id` = ? AND `polling_table_id` IN (' . implode(',', $lote) . ')',
                [$cargoId]
            );
            $conActa += (int) ($f['n'] ?? 0);
        }

        $add('Mesas planificadas con al menos una version', count($mesasPlan), $conActa);

        // Fotos.
        $guardadas = $evidN;
        $enviadas = count(array_filter($res, static fn (array $r): bool => $r['foto'] && $r['status'] === 201));
        $add('Evidencias guardadas = actas nuevas con foto', $enviadas, $guardadas);

        // IA.
        if (isset($ejec['ia'])) {
            $ia = $ejec['ia'];
            $add('Cola ia vacia tras procesar', 0, $ia['pendientes_final']);
            $replay = ($ia['lector'] ?? '') === 'replay';

            // Con lecturas reales (replay) no hay una lectura por evidencia garantizada (las mesas sin
            // lectura guardada quedan sin lectura IA) ni discrepancias inducidas: solo se informa.
            if (!$replay) {
                $add('Lecturas IA completadas = evidencias', $guardadas, $lecturas['completada'] ?? 0);
            }

            $disc = 0;

            foreach (array_chunk($ids, 500) as $lote) {
                $disc += (int) $db->selectOne(
                    "SELECT COUNT(DISTINCT `precount_record_id`) AS n FROM `precount_validations` WHERE `tipo` = 'DISCREPANCIA_IA'"
                    . ' AND `precount_record_id` IN (' . implode(',', $lote) . ')'
                )['n'];
            }

            if (!$replay) {
                $add('DISCREPANCIA_IA detectadas = discrepancias inducidas', (int) $ia['discrepancias_inducidas'], $disc);
            }
        }

        $ok = !in_array(false, array_column($v, 'ok'), true);

        return ['generado' => date('c'), 'metricas' => $metricas, 'bd' => $bd, 'ia' => $ejec['ia'] ?? null, 'verificaciones' => $v, 'ok' => $ok];
    }

    /** @param array<string, mixed> $inf */
    public function markdown(array $inf): string
    {
        $m = $inf['metricas'];
        $l = $m['latencia_ms'];
        $o = "# Informe del simulacro del dia D\n\nGenerado: {$inf['generado']}\n\n## Rendimiento\n\n";
        $o .= "- Modo: {$m['modo']} (concurrencia {$m['concurrencia']}), semilla {$m['semilla']}, mesas {$m['mesas_planificadas']}\n";
        $o .= "- Envios: {$m['enviadas']} " . json_encode($m['por_tipo']) . "\n";
        $o .= '- Codigos HTTP: ' . json_encode($m['codigos_http']) . "\n";
        $o .= "- Latencia ms: p50 {$l['p50']}, p95 {$l['p95']}, p99 {$l['p99']}, max {$l['max']}, media {$l['media']} (p50 con foto {$m['latencia_ms_con_foto_p50']})\n";
        $o .= "- Duracion {$m['duracion_s']} s, {$m['envios_por_s']} envios/s\n";
        $o .= "- Fotos: {$m['fotos_adjuntas']} adjuntas, {$m['fotos_omitidas']} omitidas " . json_encode($m['fotos_motivos_omision'])
            . ", tamano medio {$m['foto_tamano_medio_kb']} KB (carga JSON media {$m['carga_media_kb_con_foto']} KB)\n\n";
        $o .= "## Estado en BD\n\n- Versiones de acta de esta corrida: {$inf['bd']['actas_versiones_esta_corrida']} (acumuladas en el cargo: {$inf['bd']['cargo_versiones_acumuladas']})\n- Estado acumulado del cargo: "
            . json_encode($inf['bd']['cargo_por_estado_acumulado'])
            . "\n- Alertas acumuladas del cargo: " . json_encode($inf['bd']['cargo_alertas_acumuladas'])
            . "\n- Evidencias de esta corrida: {$inf['bd']['evidencias_esta_corrida']}\n";

        if ($inf['ia'] !== null) {
            if (($inf['ia']['lector'] ?? '') === 'replay') {
                $o .= '- IA (lecturas reales guardadas): mesas con lectura IA real ' . $inf['ia']['mesas_con_lectura_ia_real']
                    . ', mesas sin lectura IA ' . $inf['ia']['mesas_sin_lectura_ia'] . ' | ' . json_encode($inf['ia']) . "\n";
            } else {
                $o .= '- IA (lector fake): ' . json_encode($inf['ia']) . "\n";
            }
        }

        $o .= "\n## Verificaciones (esperado vs obtenido)\n\n| Resultado | Verificacion | Esperado | Obtenido |\n|---|---|---|---|\n";

        foreach ($inf['verificaciones'] as $x) {
            $o .= '| ' . ($x['ok'] ? 'OK' : 'FALLA') . " | {$x['nombre']} | " . json_encode($x['esperado']) . ' | ' . json_encode($x['obtenido']) . " |\n";
        }

        return $o . "\nResultado global: " . ($inf['ok'] ? 'OK' : 'FALLA') . "\n";
    }

    /** @param list<float> $valores */
    private function percentil(array $valores, int $p): float
    {
        if ($valores === []) {
            return 0.0;
        }

        sort($valores);
        $i = (int) ceil($p / 100 * count($valores)) - 1;

        return round($valores[max(0, min($i, count($valores) - 1))], 2);
    }

    /** @param list<array<string, mixed>> $filas @return array<string, int> */
    private function mapa(array $filas): array
    {
        $o = [];

        foreach ($filas as $f) {
            $o[(string) $f['k']] = (int) $f['n'];
        }

        return $o;
    }

    /** @return list<string> */
    private function tiposDe(int $recordId): array
    {
        return array_map(
            static fn (array $f): string => (string) $f['tipo'],
            Database::connection()->select('SELECT `tipo` FROM `precount_validations` WHERE `precount_record_id` = ?', [$recordId])
        );
    }

    private function estadoDe(int $recordId): string
    {
        return (string) (Database::connection()->selectOne('SELECT `estado` FROM `precount_records` WHERE `id` = ?', [$recordId])['estado'] ?? '');
    }
}
