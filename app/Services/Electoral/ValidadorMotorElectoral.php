<?php

declare(strict_types=1);

namespace App\Services\Electoral;

use InvalidArgumentException;

/**
 * CAPA 3 del motor electoral: validacion contra criterios oficiales.
 *
 * Corre un caso de referencia (tests/fixtures/electoral/*.json) y compara CAMPO A CAMPO el resultado del
 * motor con lo esperado. Solo se comparan los campos presentes en 'esperado'. Cada caso declara su
 * 'fuente' y su 'tipo' ('oficial' = cifras de un acta o decision oficial; 'referencia' = ejemplo publicado
 * por un tercero; 'sintetico' = construido para probar una regla). Un caso puede llevar 'reglas'
 * {version, cambios} para correrlo con una version alternativa de reglas.
 *
 * Formato del caso: {id, fuente, tipo, motor: 'corporacion'|'uninominal', reglas?, entrada, esperado}.
 */
final class ValidadorMotorElectoral
{
    /**
     * @param array<string, mixed> $caso
     *
     * @return array{id: string, tipo: string, fuente: string, ok: bool, diferencias: list<string>, hash_resultado: string, version_reglas: string}
     */
    public function ejecutar(array $caso): array
    {
        foreach (['id', 'entrada', 'esperado'] as $k) {
            if (!isset($caso[$k])) {
                throw new InvalidArgumentException("El caso no tiene '{$k}'.");
            }
        }
        $motorTipo = (string) ($caso['motor'] ?? 'corporacion');
        $reglas = ReglasElectorales::vigente();
        if (isset($caso['reglas'])) {
            $reglas = $reglas->conCambios((string) $caso['reglas']['version'], (array) $caso['reglas']['cambios']);
        }
        $motor = $motorTipo === 'uninominal' ? new ResultadoUninominal($reglas) : new RepartoCurules($reglas);
        $res = $motor->calcular($caso['entrada']);
        $dif = $motorTipo === 'uninominal' ? $this->compararUninominal($res, $caso['esperado']) : $this->compararCorporacion($res, $caso['esperado']);

        // Reproducibilidad: la misma entrada con las mismas reglas debe dar el mismo hash.
        $otra = $motor->calcular($caso['entrada']);
        if ($otra['auditoria']['hash_resultado'] !== $res['auditoria']['hash_resultado']) {
            $dif[] = 'No reproducible: dos ejecuciones dieron hash distinto.';
        }

        return [
            'id' => (string) $caso['id'],
            'tipo' => (string) ($caso['tipo'] ?? 'sintetico'),
            'fuente' => (string) ($caso['fuente'] ?? ''),
            'ok' => $dif === [],
            'diferencias' => $dif,
            'hash_resultado' => $res['auditoria']['hash_resultado'],
            'version_reglas' => $res['auditoria']['version_reglas'],
        ];
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function cargarDirectorio(string $directorio): array
    {
        $casos = [];
        $archivos = glob(rtrim($directorio, '/\\') . '/*.json') ?: [];
        sort($archivos);
        foreach ($archivos as $a) {
            $d = json_decode((string) file_get_contents($a), true);
            if (!is_array($d)) {
                throw new InvalidArgumentException("JSON invalido: {$a}");
            }
            $casos[] = $d;
        }

        return $casos;
    }

    /**
     * @param array<string, mixed> $r
     * @param array<string, mixed> $e
     *
     * @return list<string>
     */
    private function compararCorporacion(array $r, array $e): array
    {
        $d = [];
        foreach (['metodo', 'votos_validos', 'curules_reparto', 'repeticion_blanco', 'ninguna_alcanza_umbral', 'umbral_comparacion'] as $k) {
            if (array_key_exists($k, $e)) {
                $this->igual($d, $k, $r[$k], $e[$k]);
            }
        }
        foreach (['cifra_repartidora', 'umbral', 'cociente'] as $k) {
            if (array_key_exists($k, $e)) {
                $this->aprox($d, $k, $r[$k], $e[$k]);
            }
        }
        $porId = [];
        foreach ($r['listas'] as $l) {
            $porId[(string) $l['id']] = $l;
        }
        foreach ((array) ($e['curules'] ?? []) as $id => $n) {
            $this->igual($d, "curules[{$id}]", $porId[(string) $id]['curules_firmes'] ?? null, $n);
        }
        foreach ((array) ($e['curules_en_sorteo'] ?? []) as $id => $n) {
            $this->igual($d, "curules_en_sorteo[{$id}]", $porId[(string) $id]['curules_en_sorteo'] ?? null, $n);
        }
        if (isset($e['habilitadas'])) {
            $hab = array_map('strval', $r['traza']['habilitadas']);
            $esp = array_map('strval', $e['habilitadas']);
            sort($hab);
            sort($esp);
            $this->igual($d, 'habilitadas', $hab, $esp);
        }
        foreach ((array) ($e['alcanza_umbral'] ?? []) as $id => $b) {
            $this->igual($d, "alcanza_umbral[{$id}]", $porId[(string) $id]['alcanza_umbral'] ?? null, $b);
        }
        if (isset($e['sorteos'])) {
            $reales = [];
            foreach ($r['sorteos'] as $s) {
                if ($s['tipo'] === 'curules_entre_listas') {
                    $reales[] = ['listas' => array_map('strval', $s['listas']), 'curules_a_sortear' => $s['curules_a_sortear']];
                }
            }
            $this->igual($d, 'sorteos', $reales, array_map(static fn (array $s) => ['listas' => array_map('strval', $s['listas']), 'curules_a_sortear' => $s['curules_a_sortear']], $e['sorteos']));
        }
        foreach ((array) ($e['electos'] ?? []) as $id => $ids) {
            $this->igual($d, "electos[{$id}]", array_map(static fn (array $c) => (string) $c['id'], $porId[(string) $id]['electos'] ?? []), array_map('strval', $ids));
        }
        foreach ((array) ($e['candidatos_en_sorteo'] ?? []) as $id => $x) {
            $real = $porId[(string) $id]['candidatos_en_sorteo'] ?? null;
            $this->igual($d, "candidatos_en_sorteo[{$id}]", $real === null ? null : ['cupos' => $real['cupos'], 'candidatos' => array_map(static fn (array $c) => (string) $c['id'], $real['candidatos'])], $x === null ? null : ['cupos' => $x['cupos'], 'candidatos' => array_map('strval', $x['candidatos'])]);
        }

        return $d;
    }

    /**
     * @param array<string, mixed> $r
     * @param array<string, mixed> $e
     *
     * @return list<string>
     */
    private function compararUninominal(array $r, array $e): array
    {
        $d = [];
        foreach (['metodo', 'votos_validos', 'repeticion_blanco', 'segunda_vuelta'] as $k) {
            if (array_key_exists($k, $e)) {
                $this->igual($d, $k, $r[$k], $e[$k]);
            }
        }
        if (array_key_exists('ganador', $e)) {
            $this->igual($d, 'ganador', $r['ganador'] === null ? null : (string) $r['ganador']['id'], $e['ganador'] === null ? null : (string) $e['ganador']);
        }
        if (isset($e['finalistas'])) {
            $this->igual($d, 'finalistas', array_map(static fn (array $c) => (string) $c['id'], $r['finalistas']), array_map('strval', $e['finalistas']));
        }
        foreach (['diferencia_votos'] as $k) {
            if (array_key_exists($k, $e)) {
                $this->igual($d, $k, $r[$k], $e[$k]);
            }
        }
        if (array_key_exists('diferencia_puntos', $e)) {
            $this->aprox($d, 'diferencia_puntos', $r['diferencia_puntos'], $e['diferencia_puntos']);
        }

        return $d;
    }

    /** @param list<string> $d */
    private function igual(array &$d, string $campo, mixed $real, mixed $esperado): void
    {
        if ($real !== $esperado) {
            $d[] = "{$campo}: esperado " . json_encode($esperado) . ', obtenido ' . json_encode($real);
        }
    }

    /** @param list<string> $d */
    private function aprox(array &$d, string $campo, mixed $real, mixed $esperado): void
    {
        if ($esperado === null || $real === null) {
            $this->igual($d, $campo, $real, $esperado);

            return;
        }
        if (abs((float) $real - (float) $esperado) > 0.01) {
            $d[] = "{$campo}: esperado {$esperado}, obtenido {$real}";
        }
    }
}
