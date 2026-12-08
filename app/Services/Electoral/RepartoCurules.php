<?php

declare(strict_types=1);

namespace App\Services\Electoral;

use InvalidArgumentException;

/**
 * CAPA 2 del motor electoral: calculo matematico PURO (sin BD ni E/S) del reparto provisional de curules
 * de una corporacion publica (Concejo, Asamblea, JAL). Determinista: los sorteos NO se realizan, se
 * reportan. NO contiene interpretacion normativa: operadores de comparacion, porcentajes y bases salen
 * de {@see ReglasElectorales} (capa 1, inyectada; por defecto la version vigente).
 *
 * Fuentes: Constitucion arts. 258 par. 1, 262, 263, 112 y 323; Codigo Electoral (Decreto 2241/1986)
 * arts. 7, 137 y 183; Instructivo de escrutinios Registraduria 2023; Circular Unica Electoral 2024.
 * El detalle de cada regla (estado y fundamento) esta en ReglasElectorales y en docs/MOTOR-ELECTORAL.md.
 *
 * Calculo (todo en enteros/fracciones exactas; el redondeo es solo para mostrar):
 *  1. votos de lista = votos_logo + votos de sus candidatos. 2. V = listas + blanco.
 *  3. N_rep = N - 1 si segundo_acepta_curul (curules a repartir). Base del cociente y umbral: N_rep o N
 *     segun la regla curul_segundo_base.
 *  4. Blanco mayoritario => repeticion (indicativo). 5. N_rep = 1 => mayoria.
 *  6. cociente = V/base; umbral = pct % del cociente; una lista lo alcanza si
 *     votos*100*base (op) pct*V, con op '>=' o '>' segun la regla.
 *  7. N_rep = 2: cociente electoral (enteros + mayores residuos). N_rep > 2: cifra repartidora (D'Hondt).
 *  8. Electos por lista: preferente por votos de candidato; cerrada por orden de inscripcion.
 *
 * El resultado incluye 'traza' (paso a paso) y 'auditoria' (version de reglas y motor, hash de la
 * entrada y del resultado).
 */
final class RepartoCurules
{
    private const REGLAS_APLICADAS = [
        'votos_validos', 'umbral_general', 'umbral_dos_curules', 'precision', 'dos_curules', 'ninguna_supera_umbral',
        'cifra_repartidora', 'curul_segundo_base', 'doble_marca_misma_lista', 'orden_electos', 'empates', 'blanco_repeticion',
    ];

    private readonly ReglasElectorales $reglas;

    public function __construct(?ReglasElectorales $reglas = null)
    {
        $this->reglas = $reglas ?? ReglasElectorales::vigente();
    }

    public function reglas(): ReglasElectorales
    {
        return $this->reglas;
    }

    /**
     * @param array{
     *   listas: list<array{id: int|string, nombre?: string, partido?: string, votos_logo?: int, tipo?: string,
     *     candidatos?: list<array{id: int|string, nombre?: string, orden_inscripcion?: int, votos?: int}>}>,
     *   votos_blanco?: int, votos_nulos?: int, votos_no_marcados?: int,
     *   curules: int, segundo_acepta_curul?: bool
     * } $entrada
     *
     * @return array<string, mixed>
     *
     * @throws InvalidArgumentException si la entrada es invalida
     */
    public function calcular(array $entrada): array
    {
        $n = self::entero($entrada['curules'] ?? null, 'curules');
        if ($n < 1) {
            throw new InvalidArgumentException('curules debe ser >= 1.');
        }
        $segundo = (bool) ($entrada['segundo_acepta_curul'] ?? false);
        $nRep = $n - ($segundo ? 1 : 0);
        if ($nRep < 1) {
            throw new InvalidArgumentException('Con segundo_acepta_curul se necesitan al menos 2 curules.');
        }
        $baseRegla = (string) $this->reglas->valor('curul_segundo_base');
        $base = ($segundo && $baseRegla === 'total') ? $n : $nRep;

        $blanco = self::entero($entrada['votos_blanco'] ?? 0, 'votos_blanco');
        $nulos = self::entero($entrada['votos_nulos'] ?? 0, 'votos_nulos');
        $noMarcados = self::entero($entrada['votos_no_marcados'] ?? 0, 'votos_no_marcados');

        $listas = $this->normalizarListas($entrada['listas'] ?? null);
        $suma = 0;
        foreach ($listas as $l) {
            $suma += $l['votos'];
        }
        $v = $suma + $blanco;

        $metodo = $nRep === 1 ? 'mayoria' : ($nRep === 2 ? 'cociente' : 'cifra_repartidora');
        $claveUmbral = $nRep === 2 ? 'umbral_dos_curules' : 'umbral_general';
        $umbralPct = $nRep === 1 ? null : (int) $this->reglas->valor($claveUmbral)['pct'];
        $umbralOp = $nRep === 1 ? null : (string) $this->reglas->valor($claveUmbral)['comparacion'];

        $supuestos = [
            'Un voto de lista es votos_logo + votos de sus candidatos; los nulos y no marcados no cuentan como validos.',
            "Comparacion del umbral segun las reglas {$this->reglas->version()}" . ($umbralOp !== null ? ": '{$umbralOp}' ({$claveUmbral}, estado {$this->reglas->estado($claveUmbral)})." : '.'),
        ];
        $avisos = [];
        if ($segundo) {
            $supuestos[] = "Segundo acepta la curul (art. 112): se reparten {$nRep} curules (N-1). Base de cociente y umbral: {$base} (regla curul_segundo_base='{$baseRegla}', estado {$this->reglas->estado('curul_segundo_base')}); duda abierta.";
        }

        $blancoRegla = $this->reglas->valor('blanco_repeticion');
        $repeticion = $v > 0 && ReglasElectorales::cumple($blanco * 100, (string) $blancoRegla['comparacion'], (int) $blancoRegla['pct'] * $v);
        if ($repeticion) {
            $avisos[] = 'Se repetiria la eleccion (art. 258 par. 1): el voto en blanco es mayoria absoluta de los votos validos. El reparto es solo indicativo.';
        }

        $cocNum = $v;
        $cocDen = $base;
        [$cocNum, $cocDen] = self::reducir($cocNum, $cocDen);
        $umbNum = null;
        $umbDen = null;
        if ($umbralPct !== null) {
            [$umbNum, $umbDen] = self::reducir($umbralPct * $v, 100 * $base);
        }
        $cociente = $nRep >= 2 && $v > 0 ? round($v / $base, 4) : null;
        $umbral = $umbNum !== null && $v > 0 ? round($umbNum / $umbDen, 4) : null;

        $traza = [
            'V' => $v, 'N' => $n, 'N_rep' => $nRep, 'base_calculo' => $base,
            'cociente' => $nRep >= 2 && $v > 0 ? ['numerador' => $cocNum, 'denominador' => $cocDen, 'valor' => $cociente] : null,
            'umbral' => $umbralPct !== null && $v > 0 ? [
                'pct' => $umbralPct, 'comparacion' => $umbralOp, 'regla' => $claveUmbral,
                'numerador' => $umbNum, 'denominador' => $umbDen, 'valor' => $umbral,
            ] : null,
            'comparaciones' => [], 'habilitadas' => [], 'tabla_cocientes' => [], 'cifra' => null, 'residuos' => [], 'desempates' => [],
        ];

        $k = count($listas);
        $alcanza = array_fill(0, $k, null);
        $firmes = array_fill(0, $k, 0);
        $enSorteo = array_fill(0, $k, 0);
        $sorteos = [];
        $ninguna = false;
        $cifraNum = null;
        $cifraDen = null;

        if ($v === 0) {
            $avisos[] = 'Aun no hay votos validos: no se reparte ninguna curul.';
            $ninguna = true;
            $alcanza = array_fill(0, $k, false);
        } else {
            if ($umbralPct !== null) {
                foreach ($listas as $i => $l) {
                    $izq = $l['votos'] * 100 * $base;
                    $der = $umbralPct * $v;
                    $alcanza[$i] = ReglasElectorales::cumple($izq, $umbralOp, $der);
                    $traza['comparaciones'][] = [
                        'lista' => $l['id'], 'votos' => $l['votos'], 'calculo' => "{$l['votos']}*100*{$base} {$umbralOp} {$umbralPct}*{$v}",
                        'izquierda' => $izq, 'derecha' => $der, 'alcanza' => $alcanza[$i],
                    ];
                }
                $ninguna = !in_array(true, $alcanza, true);
                if ($ninguna) {
                    $avisos[] = 'Ninguna lista alcanza el umbral: participan todas las listas (regla ninguna_supera_umbral).';
                }
            }
            $habil = [];
            foreach ($listas as $i => $l) {
                if ($umbralPct === null || $ninguna || $alcanza[$i] === true) {
                    $habil[] = $i;
                }
            }
            $traza['habilitadas'] = array_map(static fn (int $i) => $listas[$i]['id'], $habil);

            if ($metodo === 'mayoria') {
                $this->repartirMayoria($listas, $firmes, $enSorteo, $sorteos, $avisos);
            } elseif ($metodo === 'cociente') {
                $this->repartirCociente($listas, $habil, $nRep, $v, $firmes, $enSorteo, $sorteos, $avisos, $traza);
            } else {
                [$cifraNum, $cifraDen] = $this->repartirCifra($listas, $habil, $nRep, $firmes, $enSorteo, $sorteos, $avisos, $traza);
            }
        }

        $salidaListas = [];
        foreach ($listas as $i => $l) {
            $salidaListas[] = $this->armarLista(
                $l, $listas, $metodo, $nRep, $base, $v, $umbralPct, $umbralOp, $alcanza[$i], $ninguna,
                $firmes[$i], $enSorteo[$i], $cifraNum, $cifraDen,
            );
        }
        foreach ($salidaListas as $sl) {
            if ($sl['candidatos_en_sorteo'] !== null) {
                $sorteos[] = [
                    'tipo' => 'candidatos_en_lista',
                    'lista' => $sl['id'],
                    'candidatos' => array_map(static fn (array $c) => $c['id'], $sl['candidatos_en_sorteo']['candidatos']),
                    'curules_a_sortear' => $sl['candidatos_en_sorteo']['cupos'],
                ];
            }
        }
        $traza['desempates'] = $sorteos;

        $pctBlanco = $v > 0 ? round($blanco * 100 / $v, 4) : 0.0;
        $alertaBlanco = $repeticion ? 'repeticion' : ($v > 0 && $blanco * 100 >= 40 * $v ? 'atencion' : 'ninguna');
        $faltaRep = null;
        if ($v > 0) {
            // Votos en blanco adicionales para activar la repeticion (aproximacion: los demas votos quedan fijos).
            $faltaRep = $repeticion ? 0 : $this->blancosParaRepetir($blanco, $v, (int) $blancoRegla['pct'], (string) $blancoRegla['comparacion']);
        }

        $resultado = [
            'metodo' => $metodo,
            'votos_validos' => $v,
            'votos_blanco' => $blanco,
            'votos_nulos' => $nulos,
            'votos_no_marcados' => $noMarcados,
            'curules' => $n,
            'curules_reparto' => $nRep,
            'cociente' => $cociente,
            'umbral' => $umbral,
            'umbral_pct' => $umbralPct,
            'umbral_comparacion' => $umbralOp,
            'ninguna_alcanza_umbral' => $ninguna && $umbralPct !== null,
            'cifra_repartidora' => $cifraNum !== null ? round($cifraNum / $cifraDen, 4) : null,
            'repeticion_blanco' => $repeticion,
            'indicativo' => $repeticion || $v === 0,
            'blanco' => [
                'votos' => $blanco,
                'pct' => $pctBlanco,
                'votos_faltan_para_repeticion' => $faltaRep,
                'alerta' => $alertaBlanco,
            ],
            'listas' => $salidaListas,
            'sorteos' => $sorteos,
            'supuestos' => $supuestos,
            'avisos' => $avisos,
            'traza' => $traza,
        ];
        $resultado['auditoria'] = HuellaElectoral::bloque($this->reglas, $entrada, $resultado, self::REGLAS_APLICADAS);

        return $resultado;
    }

    /** Votos en blanco ADICIONALES (restandose de nada mas: aproximacion con los demas votos fijos) para activar la repeticion. */
    private function blancosParaRepetir(int $blanco, int $v, int $pct, string $op): int
    {
        // Con b' = blanco + x y V' = V + x: (blanco+x)*100 op pct*(V+x)  =>  x*(100-pct) op pct*V - 100*blanco
        $coef = 100 - $pct;
        $rhs = $pct * $v - 100 * $blanco;
        if ($coef <= 0) {
            return 0;
        }
        $x = $op === '>' ? intdiv($rhs, $coef) + 1 : intdiv($rhs + $coef - 1, $coef);

        return max(0, $x);
    }

    /**
     * @param list<array<string, mixed>> $listas
     * @param list<int> $firmes
     * @param list<int> $enSorteo
     * @param list<array<string, mixed>> $sorteos
     * @param list<string> $avisos
     */
    private function repartirMayoria(array $listas, array &$firmes, array &$enSorteo, array &$sorteos, array &$avisos): void
    {
        $max = 0;
        foreach ($listas as $l) {
            $max = max($max, $l['votos']);
        }
        if ($max === 0) {
            $avisos[] = 'Ninguna lista tiene votos.';

            return;
        }
        $top = [];
        foreach ($listas as $i => $l) {
            if ($l['votos'] === $max) {
                $top[] = $i;
            }
        }
        if (count($top) === 1) {
            $firmes[$top[0]] = 1;

            return;
        }
        foreach ($top as $i) {
            $enSorteo[$i] = 1;
        }
        $sorteos[] = [
            'tipo' => 'curules_entre_listas',
            'listas' => array_map(static fn (int $i) => $listas[$i]['id'], $top),
            'curules_a_sortear' => 1,
            'detalle' => 'Empate en la mayor votacion: la curul unica se define por sorteo (Codigo Electoral art. 183).',
        ];
    }

    /**
     * Cociente electoral para 2 curules.
     *
     * @param list<array<string, mixed>> $listas
     * @param list<int> $habil
     * @param list<int> $firmes
     * @param list<int> $enSorteo
     * @param list<array<string, mixed>> $sorteos
     * @param list<string> $avisos
     * @param array<string, mixed> $traza
     */
    private function repartirCociente(array $listas, array $habil, int $nRep, int $v, array &$firmes, array &$enSorteo, array &$sorteos, array &$avisos, array &$traza): void
    {
        $conVotos = array_values(array_filter($habil, static fn (int $i) => $listas[$i]['votos'] > 0));
        if ($conVotos === []) {
            $avisos[] = 'Ninguna lista habilitada tiene votos.';

            return;
        }
        $solo = (bool) $this->reglas->valor('dos_curules')['una_lista_habilitada_se_lleva_todas'];
        if (count($conVotos) === 1 && $solo) {
            $firmes[$conVotos[0]] = $nRep;
            $avisos[] = 'Una sola lista habilitada: se lleva las 2 curules (Consejo de Estado, Seccion Quinta).';

            return;
        }
        $suma = 0;
        $resto = [];
        foreach ($conVotos as $i) {
            $firmes[$i] = intdiv($listas[$i]['votos'] * $nRep, $v);
            $suma += $firmes[$i];
            $resto[$i] = $listas[$i]['votos'] * $nRep - $firmes[$i] * $v; // residuo = $resto / V, exacto
            $traza['residuos'][] = [
                'lista' => $listas[$i]['id'], 'votos' => $listas[$i]['votos'], 'curules_por_cociente' => $firmes[$i],
                'residuo_numerador' => $resto[$i], 'residuo_denominador' => $v, 'residuo' => round($resto[$i] / $v, 6),
            ];
        }
        $faltan = $nRep - $suma;
        if ($faltan <= 0) {
            return;
        }
        $orden = $conVotos;
        usort($orden, static fn (int $a, int $b) => [$resto[$b], $a] <=> [$resto[$a], $b]);
        if ($faltan >= count($orden)) {
            foreach ($orden as $i) {
                ++$firmes[$i];
            }

            return;
        }
        $limite = $resto[$orden[$faltan - 1]];
        $seguras = [];
        $empatadas = [];
        foreach ($orden as $i) {
            if ($resto[$i] > $limite) {
                $seguras[] = $i;
            } elseif ($resto[$i] === $limite) {
                $empatadas[] = $i;
            }
        }
        foreach ($seguras as $i) {
            ++$firmes[$i];
        }
        $cupos = $faltan - count($seguras);
        if (count($empatadas) <= $cupos) {
            foreach ($empatadas as $i) {
                ++$firmes[$i];
            }

            return;
        }
        foreach ($empatadas as $i) {
            $enSorteo[$i] = 1;
        }
        $sorteos[] = [
            'tipo' => 'curules_entre_listas',
            'listas' => array_map(static fn (int $i) => $listas[$i]['id'], $empatadas),
            'curules_a_sortear' => $cupos,
            'detalle' => 'Empate de residuos en la ultima curul del cociente electoral: se define por sorteo.',
        ];
    }

    /**
     * Cifra repartidora (D'Hondt) con fracciones exactas.
     *
     * @param list<array<string, mixed>> $listas
     * @param list<int> $habil
     * @param list<int> $firmes
     * @param list<int> $enSorteo
     * @param list<array<string, mixed>> $sorteos
     * @param list<string> $avisos
     * @param array<string, mixed> $traza
     *
     * @return array{0: ?int, 1: ?int} cifra como fraccion [numerador, denominador]
     */
    private function repartirCifra(array $listas, array $habil, int $nRep, array &$firmes, array &$enSorteo, array &$sorteos, array &$avisos, array &$traza): array
    {
        $q = [];
        foreach ($habil as $i) {
            $votos = $listas[$i]['votos'];
            if ($votos <= 0) {
                continue;
            }
            for ($d = 1; $d <= $nRep; ++$d) {
                $q[] = [$votos, $d, $i];
            }
        }
        if (count($q) < $nRep) {
            $avisos[] = 'No hay suficientes cocientes para repartir todas las curules.';

            return [null, null];
        }
        // Orden descendente por fraccion exacta votos/d: a/b > c/d <=> a*d > c*b.
        usort($q, static fn (array $x, array $y) => [$y[0] * $x[1], $x[2], $x[1]] <=> [$x[0] * $y[1], $y[2], $y[1]]);
        [$ca, $cb] = [$q[$nRep - 1][0], $q[$nRep - 1][1]];
        [$cn, $cd] = self::reducir($ca, $cb);
        $traza['cifra'] = ['numerador' => $cn, 'denominador' => $cd, 'valor' => round($ca / $cb, 4), 'posicion' => $nRep];

        $nFirmes = 0;
        $empatados = [];
        $estados = [];
        foreach ($q as $pos => [$votos, $d, $i]) {
            $izq = $votos * $cb;
            $der = $ca * $d;
            if ($izq > $der) {
                ++$firmes[$i];
                ++$nFirmes;
                $estados[$pos] = 'firme';
            } elseif ($izq === $der) {
                $empatados[] = $i;
                $estados[$pos] = 'empatado';
            } else {
                $estados[$pos] = 'fuera';
            }
        }
        foreach (array_slice($q, 0, $nRep + 3, true) as $pos => [$votos, $d, $i]) {
            $traza['tabla_cocientes'][] = [
                'posicion' => $pos + 1, 'lista' => $listas[$i]['id'], 'divisor' => $d, 'votos' => $votos,
                'fraccion' => "{$votos}/{$d}", 'valor' => round($votos / $d, 4), 'estado' => $estados[$pos],
            ];
        }
        $r = $nRep - $nFirmes;
        if (count($empatados) <= $r) {
            foreach ($empatados as $i) {
                ++$firmes[$i];
            }
            if (count($empatados) > 1) {
                $avisos[] = 'Empate de cociente en la cifra repartidora, pero todas las listas empatadas alcanzan curul: no hay sorteo.';
            }
        } else {
            foreach ($empatados as $i) {
                $enSorteo[$i] = 1;
            }
            $sorteos[] = [
                'tipo' => 'curules_entre_listas',
                'listas' => array_map(static fn (int $i) => $listas[$i]['id'], $empatados),
                'curules_a_sortear' => $r,
                'detalle' => 'Empate de cociente en la cifra repartidora: no se puede decidir en preconteo; se define por sorteo.',
            ];
        }

        return [$ca, $cb];
    }

    /**
     * @param array<string, mixed> $l
     * @param list<array<string, mixed>> $listas
     *
     * @return array<string, mixed>
     */
    private function armarLista(
        array $l, array $listas, string $metodo, int $nRep, int $base, int $v, ?int $umbralPct, ?string $umbralOp, ?bool $alcanza, bool $ninguna,
        int $firmes, int $enSorteo, ?int $cifraNum, ?int $cifraDen,
    ): array {
        $votos = $l['votos'];

        $faltaUmbral = null;
        if ($umbralPct !== null && $v > 0 && $alcanza === false) {
            $num = $umbralPct * $v;
            $den = 100 * $base;
            // Minimo de votos enteros que cumple votos*den (op) num, con V fijo.
            $minimo = $umbralOp === '>=' ? intdiv($num + $den - 1, $den) : intdiv($num, $den) + 1;
            $faltaUmbral = max(0, $minimo - $votos);
        }

        $adicional = null;
        $margen = null;
        $habilitada = $umbralPct === null || $ninguna || $alcanza === true;
        if ($v > 0 && $habilitada) {
            if ($metodo === 'cifra_repartidora' && $cifraNum !== null) {
                if ($firmes + 1 <= $nRep) {
                    $adicional = max(0, intdiv($cifraNum * ($firmes + 1), $cifraDen) + 1 - $votos);
                }
                if ($firmes > 0) {
                    $margen = $votos * $cifraDen > $cifraNum * $firmes
                        ? $votos - (intdiv($cifraNum * $firmes, $cifraDen) + 1)
                        : 0;
                }
            } elseif ($metodo === 'cociente') {
                if ($firmes + 1 <= $nRep) {
                    $adicional = max(0, intdiv(($firmes + 1) * $v + $nRep - 1, $nRep) - $votos);
                }
                if ($firmes > 0) {
                    $margen = max(0, intdiv($votos * $nRep - $firmes * $v, $nRep));
                }
            } elseif ($metodo === 'mayoria') {
                $top = 0;
                $segundoVotos = 0;
                foreach ($listas as $o) {
                    if ($o['votos'] > $top) {
                        $segundoVotos = $top;
                        $top = $o['votos'];
                    } elseif ($o['votos'] > $segundoVotos) {
                        $segundoVotos = $o['votos'];
                    }
                }
                if ($firmes === 1) {
                    $margen = $votos - $segundoVotos;
                } else {
                    $adicional = $top - $votos + 1;
                }
            }
        }

        [$electos, $empate] = $this->seleccionarCandidatos($l, $firmes);
        $siguiente = null;
        if ($enSorteo > 0) {
            [$conExtra] = $this->seleccionarCandidatos($l, $firmes + 1);
            $idsFirmes = array_map(static fn (array $c) => $c['id'], $electos);
            foreach ($conExtra as $c) {
                if (!in_array($c['id'], $idsFirmes, true)) {
                    $siguiente = $c;
                    break;
                }
            }
        }

        return [
            'id' => $l['id'],
            'nombre' => $l['nombre'],
            'tipo' => $l['tipo'],
            'votos_logo' => $l['votos_logo'],
            'votos_candidatos' => $l['votos_candidatos'],
            'votos' => $votos,
            'pct_validos' => $v > 0 ? round($votos * 100 / $v, 4) : 0.0,
            'alcanza_umbral' => $alcanza,
            'habilitada' => $habilitada,
            'votos_faltan_umbral' => $faltaUmbral,
            'curules_firmes' => $firmes,
            'curules_en_sorteo' => $enSorteo,
            'votos_para_curul_adicional' => $adicional,
            'margen_ultima_curul' => $margen,
            'electos' => $electos,
            'candidatos_en_sorteo' => $empate,
            'candidato_si_gana_sorteo' => $siguiente,
        ];
    }

    /**
     * @param array<string, mixed> $l
     *
     * @return array{0: list<array<string, mixed>>, 1: ?array{cupos: int, candidatos: list<array<string, mixed>>}}
     */
    private function seleccionarCandidatos(array $l, int $k): array
    {
        $c = $l['candidatos'];
        if ($k <= 0 || $c === []) {
            return [[], null];
        }
        if ($l['tipo'] === 'cerrada') {
            usort($c, static fn (array $a, array $b) => $a['orden_inscripcion'] <=> $b['orden_inscripcion']);

            return [array_slice($c, 0, $k), null];
        }
        usort($c, static fn (array $a, array $b) => [$b['votos'], $a['orden_inscripcion']] <=> [$a['votos'], $b['orden_inscripcion']]);
        if ($k >= count($c)) {
            return [$c, null];
        }
        $limite = $c[$k - 1]['votos'];
        if ($c[$k]['votos'] !== $limite) {
            return [array_slice($c, 0, $k), null];
        }
        $seguras = [];
        $grupo = [];
        foreach ($c as $x) {
            if ($x['votos'] > $limite) {
                $seguras[] = $x;
            } elseif ($x['votos'] === $limite) {
                $grupo[] = $x;
            }
        }

        return [$seguras, ['cupos' => $k - count($seguras), 'candidatos' => $grupo]];
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function normalizarListas(mixed $listas): array
    {
        if (!is_array($listas) || $listas === []) {
            throw new InvalidArgumentException('Se requiere al menos una lista.');
        }
        $salida = [];
        $ids = [];
        foreach (array_values($listas) as $pos => $l) {
            if (!is_array($l) || !isset($l['id'])) {
                throw new InvalidArgumentException('Cada lista requiere id.');
            }
            if (isset($ids[(string) $l['id']])) {
                throw new InvalidArgumentException('Id de lista repetido: ' . $l['id']);
            }
            $ids[(string) $l['id']] = true;
            $tipo = (string) ($l['tipo'] ?? 'preferente');
            if (!in_array($tipo, ['preferente', 'cerrada'], true)) {
                throw new InvalidArgumentException("Tipo de lista invalido: {$tipo}.");
            }
            $logo = self::entero($l['votos_logo'] ?? 0, 'votos_logo');
            $cands = [];
            $sumaC = 0;
            foreach (array_values($l['candidatos'] ?? []) as $j => $c) {
                if (!is_array($c) || !isset($c['id'])) {
                    throw new InvalidArgumentException('Cada candidato requiere id.');
                }
                $vc = self::entero($c['votos'] ?? 0, 'votos del candidato');
                $sumaC += $vc;
                $cands[] = [
                    'id' => $c['id'],
                    'nombre' => (string) ($c['nombre'] ?? ''),
                    'orden_inscripcion' => self::entero($c['orden_inscripcion'] ?? ($j + 1), 'orden_inscripcion'),
                    'votos' => $vc,
                ];
            }
            $salida[] = [
                'id' => $l['id'],
                'nombre' => (string) ($l['nombre'] ?? $l['partido'] ?? ('Lista ' . ($pos + 1))),
                'tipo' => $tipo,
                'votos_logo' => $logo,
                'votos_candidatos' => $sumaC,
                'votos' => $logo + $sumaC,
                'candidatos' => $cands,
            ];
        }

        return $salida;
    }

    /** @return array{0: int, 1: int} */
    private static function reducir(int $num, int $den): array
    {
        $g = self::mcd($num, $den);

        return $g > 1 ? [intdiv($num, $g), intdiv($den, $g)] : [$num, $den];
    }

    private static function mcd(int $a, int $b): int
    {
        while ($b !== 0) {
            [$a, $b] = [$b, $a % $b];
        }

        return $a;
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
