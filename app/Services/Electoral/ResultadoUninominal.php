<?php

declare(strict_types=1);

namespace App\Services\Electoral;

use InvalidArgumentException;

/**
 * Motor PURO del resultado provisional de una eleccion uninominal (Alcaldia, Gobernacion).
 *
 * Fuentes: Constitucion arts. 258 par. 1 (voto en blanco mayoritario => se repite), 112 (el segundo
 * candidato tiene derecho a una curul en la corporacion; el voto en blanco NO da curul, de modo que
 * si queda segundo, el segundo CANDIDATO sigue siendo el mas votado entre candidatos) y 323 (Alcalde
 * Mayor de Bogota, Acto Legislativo 03 de 2019); Codigo Electoral (Decreto 2241/1986) art. 183
 * (empate => sorteo).
 *
 * Reglas:
 *  - Gana el candidato con mayoria simple de votos; empate en el primer puesto => 'sorteo' (no se sortea).
 *  - votos validos = candidatos + blanco (sin nulos ni no marcados).
 *  - repeticion si 2*blanco > validos.
 *  - Bogota (opcion): gana en primera vuelta solo si tiene >= 40 % de los votos validos Y una ventaja
 *    >= 10 puntos porcentuales sobre el segundo; si no, segunda vuelta con los dos primeros.
 *    SUPUESTOS (se devuelven en 'supuestos'): base, porcentajes y comparaciones salen de la regla 'bogota'
 *    de ReglasElectorales (estado 'supuesto'). Aritmetica entera: votos*100 (op) 40*V ; (v1-v2)*100 (op) 10*V.
 */
final class ResultadoUninominal
{
    private const REGLAS_APLICADAS = ['votos_validos', 'blanco_repeticion', 'empates', 'bogota', 'precision'];

    private readonly ReglasElectorales $reglas;

    /** Capa 2: las comparaciones y porcentajes salen de las reglas (capa 1), no estan en este codigo. */
    public function __construct(?ReglasElectorales $reglas = null)
    {
        $this->reglas = $reglas ?? ReglasElectorales::vigente();
    }

    /**
     * @param array{
     *   candidatos: list<array{id: int|string, nombre?: string, partido?: string, votos?: int}>,
     *   blanco?: int, nulos?: int, no_marcados?: int, bogota?: bool
     * } $entrada
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException si la entrada es invalida
     */
    public function calcular(array $entrada): array
    {
        $blanco = self::entero($entrada['blanco'] ?? 0, 'blanco');
        $nulos = self::entero($entrada['nulos'] ?? 0, 'nulos');
        $noMarcados = self::entero($entrada['no_marcados'] ?? 0, 'no_marcados');
        $bogota = (bool) ($entrada['bogota'] ?? false);

        $cands = $entrada['candidatos'] ?? null;
        if (!is_array($cands) || $cands === []) {
            throw new InvalidArgumentException('Se requiere al menos un candidato.');
        }
        $lista = [];
        $ids = [];
        $suma = 0;
        foreach (array_values($cands) as $pos => $c) {
            if (!is_array($c) || !isset($c['id'])) {
                throw new InvalidArgumentException('Cada candidato requiere id.');
            }
            if (isset($ids[(string) $c['id']])) {
                throw new InvalidArgumentException('Id de candidato repetido: ' . $c['id']);
            }
            $ids[(string) $c['id']] = true;
            $votos = self::entero($c['votos'] ?? 0, 'votos');
            $suma += $votos;
            $lista[] = [
                'id' => $c['id'],
                'nombre' => (string) ($c['nombre'] ?? ''),
                'partido' => (string) ($c['partido'] ?? ''),
                'votos' => $votos,
                'pos' => $pos,
            ];
        }
        $v = $suma + $blanco;

        usort($lista, static fn (array $a, array $b) => [$b['votos'], $a['pos']] <=> [$a['votos'], $b['pos']]);

        $pct = static fn (int $x): float => $v > 0 ? round($x * 100 / $v, 4) : 0.0;
        $salida = array_map(static fn (array $c) => [
            'id' => $c['id'], 'nombre' => $c['nombre'], 'partido' => $c['partido'],
            'votos' => $c['votos'], 'pct_validos' => $pct($c['votos']),
        ], $lista);

        $supuestos = ['Votos validos = votos de candidatos + voto en blanco (sin nulos ni no marcados).'];
        $avisos = [];
        $sorteos = [];
        $rb = $this->reglas->valor('blanco_repeticion');
        $repeticion = $v > 0 && ReglasElectorales::cumple($blanco * 100, (string) $rb['comparacion'], (int) $rb['pct'] * $v);
        if ($repeticion) {
            $avisos[] = 'Se repetiria la eleccion (art. 258 par. 1): el voto en blanco supera la mitad de los votos validos.';
        }

        $primero = $lista[0];
        $segundo = $lista[1] ?? null;
        $empatePrimero = $v > 0 && $segundo !== null && $segundo['votos'] === $primero['votos'];
        $sinVotos = $primero['votos'] === 0;

        $ganador = null;
        if ($sinVotos) {
            $avisos[] = 'Aun no hay votos por candidatos.';
        } elseif ($empatePrimero) {
            $grupo = array_values(array_filter($lista, static fn (array $c) => $c['votos'] === $primero['votos']));
            $sorteos[] = [
                'tipo' => 'ganador_empatado',
                'candidatos' => array_map(static fn (array $c) => $c['id'], $grupo),
                'detalle' => 'Empate en la mayor votacion: se define por sorteo.',
            ];
        } else {
            $ganador = $salida[0];
        }

        $difVotos = $segundo !== null ? $primero['votos'] - $segundo['votos'] : null;
        $difPuntos = $segundo !== null ? round(($primero['votos'] - $segundo['votos']) * 100 / max(1, $v), 4) : null;

        $segundaVuelta = false;
        $finalistas = [];
        $cumple40 = null;
        $cumple10 = null;
        if ($bogota) {
            $rg = $this->reglas->valor('bogota');
            if ($rg['base'] !== 'validos') {
                throw new InvalidArgumentException("Base de Bogota no soportada: {$rg['base']}.");
            }
            $supuestos[] = "Bogota (art. 323, AL 03/2019): base = votos validos incluido el blanco; {$rg['pct_minimo']} % ('{$rg['comparacion_pct']}') y {$rg['ventaja_puntos']} puntos ('{$rg['comparacion_ventaja']}'), estado {$this->reglas->estado('bogota')}. Verificar el texto exacto.";
            if ($v > 0 && !$sinVotos) {
                $cumple40 = ReglasElectorales::cumple($primero['votos'] * 100, (string) $rg['comparacion_pct'], (int) $rg['pct_minimo'] * $v);
                $cumple10 = $segundo === null || ReglasElectorales::cumple(($primero['votos'] - $segundo['votos']) * 100, (string) $rg['comparacion_ventaja'], (int) $rg['ventaja_puntos'] * $v);
                if (!($cumple40 && $cumple10)) {
                    $segundaVuelta = true;
                    $ganador = null;
                    $sorteos = [];
                    $finalistas = array_slice($salida, 0, 2);
                    $tercero = $lista[2] ?? null;
                    if ($segundo !== null && $tercero !== null && $tercero['votos'] === $segundo['votos']) {
                        $grupo = array_values(array_filter($lista, static fn (array $c) => $c['votos'] === $segundo['votos']));
                        $sorteos[] = [
                            'tipo' => 'finalista_empatado',
                            'candidatos' => array_map(static fn (array $c) => $c['id'], $grupo),
                            'detalle' => 'Empate por un cupo de segunda vuelta: se define por sorteo.',
                        ];
                    }
                } else {
                    $ganador = $salida[0];
                }
            }
        }

        $blancoSegundo = $segundo !== null && $blanco > $segundo['votos'] && $blanco <= $primero['votos'];
        if ($blanco > $primero['votos'] && !$repeticion) {
            $avisos[] = 'El voto en blanco supera al candidato mas votado, sin llegar a la mayoria absoluta.';
        }
        if ($blancoSegundo || ($segundo !== null && $blanco > $segundo['votos'])) {
            $avisos[] = 'El voto en blanco supera al segundo candidato: no genera la curul del art. 112; esa curul corresponde al segundo CANDIDATO.';
        }

        $resultado = [
            'metodo' => $bogota ? 'bogota' : 'mayoria_simple',
            'votos_validos' => $v,
            'votos_candidatos' => $suma,
            'votos_blanco' => $blanco,
            'votos_nulos' => $nulos,
            'votos_no_marcados' => $noMarcados,
            'pct_blanco' => $pct($blanco),
            'repeticion_blanco' => $repeticion,
            'indicativo' => $repeticion || $v === 0,
            'candidatos' => $salida,
            'ganador' => $ganador,
            'segundo' => $segundo !== null && !$empatePrimero ? $salida[1] : null,
            'diferencia_votos' => $difVotos,
            'diferencia_puntos' => $difPuntos,
            'bogota' => $bogota ? [
                'alcanza_40_pct' => $cumple40,
                'ventaja_10_puntos' => $cumple10,
            ] : null,
            'segunda_vuelta' => $segundaVuelta,
            'finalistas' => $finalistas,
            'sorteos' => $sorteos,
            'supuestos' => $supuestos,
            'avisos' => $avisos,
            'traza' => [
                'V' => $v, 'votos_candidatos' => $suma, 'blanco' => $blanco,
                'blanco_repeticion' => ['calculo' => "{$blanco}*100 {$rb['comparacion']} {$rb['pct']}*{$v}", 'cumple' => $repeticion],
                'primero' => ['id' => $primero['id'], 'votos' => $primero['votos']],
                'segundo' => $segundo !== null ? ['id' => $segundo['id'], 'votos' => $segundo['votos']] : null,
                'bogota' => $bogota ? ['alcanza_pct_minimo' => $cumple40, 'ventaja_suficiente' => $cumple10, 'regla' => $this->reglas->valor('bogota')] : null,
                'desempates' => $sorteos,
            ],
        ];
        $resultado['auditoria'] = HuellaElectoral::bloque($this->reglas, $entrada, $resultado, self::REGLAS_APLICADAS);

        return $resultado;
    }

    private static function entero(mixed $valor, string $campo): int
    {
        if (is_string($valor) && preg_match('/^\d+$/', $valor) === 1) {
            $valor = (int) $valor;
        }
        if (!is_int($valor) || $valor < 0) {
            throw new InvalidArgumentException("{$campo} debe ser un entero no negativo.");
        }

        return $valor;
    }
}
