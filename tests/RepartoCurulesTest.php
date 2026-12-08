<?php

declare(strict_types=1);

/**
 * App\Services\Electoral\RepartoCurules y ResultadoUninominal: casos oficiales (MOE, Registraduria),
 * umbrales con aritmetica entera, sorteos, listas cerradas, validaciones y propiedades aleatorias.
 * Motores puros: no necesita base de datos.
 */

$base = dirname(__DIR__);

require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->register();

use App\Services\Electoral\RepartoCurules;
use App\Services\Electoral\HuellaElectoral;
use App\Services\Electoral\ReglasElectorales;
use App\Services\Electoral\ResultadoUninominal;
use App\Services\Electoral\ValidadorMotorElectoral;

$pasa = 0;
$falla = 0;

function comprobar(string $titulo, bool $ok, string $detalle = ''): void
{
    global $pasa, $falla;

    if ($ok) {
        ++$pasa;
        echo "  OK    {$titulo}\n";
    } else {
        ++$falla;
        echo "  FALLA {$titulo}" . ($detalle === '' ? '' : " -> {$detalle}") . "\n";
    }
}

$motor = new RepartoCurules();
$uni = new ResultadoUninominal();

/** @return array<string, mixed> lista por id */
$por = static function (array $res, string $id): array {
    foreach ($res['listas'] as $l) {
        if ((string) $l['id'] === $id) {
            return $l;
        }
    }

    return [];
};
$firmes = static fn (array $res): array => array_column(array_map(static fn (array $l) => ['k' => (string) $l['id'], 'v' => $l['curules_firmes']], $res['listas']), 'v', 'k');
$lista = static fn (string $id, int $votos, string $tipo = 'preferente'): array => ['id' => $id, 'nombre' => $id, 'votos_logo' => $votos, 'tipo' => $tipo, 'candidatos' => []];
$lanza = static function (callable $f): bool {
    try {
        $f();
    } catch (InvalidArgumentException) {
        return true;
    }

    return false;
};

echo "T1 Asamblea del Cesar (MOE)\n";
$r = $motor->calcular(['curules' => 11, 'listas' => [
    $lista('Siembra', 35000), $lista('Fucsia', 30000), $lista('Aguamarina', 15000), $lista('Cambio', 8000),
    $lista('Lluvia', 6000), $lista('Cafe', 2500), $lista('Magenta', 1500), $lista('Rapido', 1100), $lista('Azulito', 900),
]]);
$f = $firmes($r);
comprobar('T1 V=100000 y metodo cifra repartidora', $r['votos_validos'] === 100000 && $r['metodo'] === 'cifra_repartidora');
comprobar('T1 umbral 4545.45 y cifra 7500', abs($r['umbral'] - 4545.4545) < 0.01 && abs($r['cifra_repartidora'] - 7500.0) < 0.0001);
comprobar('T1 curules 4,4,2,1,0', [$f['Siembra'], $f['Fucsia'], $f['Aguamarina'], $f['Cambio'], $f['Lluvia']] === [4, 4, 2, 1, 0], json_encode($f));
comprobar('T1 Lluvia supera el umbral sin curul; Cafe no lo alcanza', $por($r, 'Lluvia')['alcanza_umbral'] === true && $por($r, 'Cafe')['alcanza_umbral'] === false);
comprobar('T1 sin sorteo (el empate de 7500 cabe)', $r['sorteos'] === [] && array_sum($f) === 11);
comprobar('T1 votos que faltan a Cafe para el umbral = 2046', $por($r, 'Cafe')['votos_faltan_umbral'] === 2046, (string) $por($r, 'Cafe')['votos_faltan_umbral']);

echo "T2 Concejo de 7\n";
$cands = static fn (): array => [
    ['id' => 'A1', 'nombre' => 'A1', 'orden_inscripcion' => 1, 'votos' => 300],
    ['id' => 'A2', 'nombre' => 'A2', 'orden_inscripcion' => 2, 'votos' => 900],
    ['id' => 'A3', 'nombre' => 'A3', 'orden_inscripcion' => 3, 'votos' => 650],
    ['id' => 'A4', 'nombre' => 'A4', 'orden_inscripcion' => 4, 'votos' => 500],
    ['id' => 'A5', 'nombre' => 'A5', 'orden_inscripcion' => 5, 'votos' => 500],
    ['id' => 'A6', 'nombre' => 'A6', 'orden_inscripcion' => 6, 'votos' => 150],
];
$entradaT2 = static fn (int $n): array => ['curules' => $n, 'votos_blanco' => 750, 'votos_nulos' => 300, 'votos_no_marcados' => 120, 'listas' => [
    ['id' => 'A', 'nombre' => 'A', 'votos_logo' => 1200, 'tipo' => 'preferente', 'candidatos' => $cands()],
    ['id' => 'B', 'nombre' => 'B', 'votos_logo' => 3100, 'tipo' => 'cerrada'],
    $lista('C', 1650), $lista('D', 900), $lista('E', 400),
]];
$r = $motor->calcular($entradaT2(7));
$f = $firmes($r);
comprobar('T2 V=11000, cociente 1571.43, umbral 785.71, cifra 1050', $r['votos_validos'] === 11000 && abs($r['cociente'] - 1571.4286) < 0.001 && abs($r['umbral'] - 785.7143) < 0.001 && abs($r['cifra_repartidora'] - 1050.0) < 0.001);
comprobar('T2 A=4 B=2 C=1 D=0 E=0', [$f['A'], $f['B'], $f['C'], $f['D'], $f['E']] === [4, 2, 1, 0, 0], json_encode($f));
comprobar('T2 E queda fuera del umbral, D no', $por($r, 'E')['alcanza_umbral'] === false && $por($r, 'D')['alcanza_umbral'] === true);
comprobar('T2 sin repeticion; nulos y no marcados informativos', $r['repeticion_blanco'] === false && $r['votos_nulos'] === 300 && $r['votos_no_marcados'] === 120 && $r['votos_validos'] === 11000);
comprobar('T2 la lista A suma logo + candidatos = 4200', $por($r, 'A')['votos'] === 4200 && $por($r, 'A')['votos_candidatos'] === 3000);
$ids = array_column($por($r, 'A')['electos'], 'id');
comprobar('T2b con 4 curules: A2, A3, A4, A5 sin sorteo (A1 queda fuera)', $ids === ['A2', 'A3', 'A4', 'A5'] && $por($r, 'A')['candidatos_en_sorteo'] === null, json_encode($ids));
$r6 = $motor->calcular($entradaT2(6));
$a = $por($r6, 'A');
comprobar('T2b con 3 curules (N=6): A2, A3 firmes', $a['curules_firmes'] === 3 && array_column($a['electos'], 'id') === ['A2', 'A3'], json_encode($a['electos']));
comprobar('T2b sorteo A4/A5 por 1 curul', $a['candidatos_en_sorteo']['cupos'] === 1 && array_column($a['candidatos_en_sorteo']['candidatos'], 'id') === ['A4', 'A5']);
comprobar('T2b el sorteo de candidatos aparece en sorteos[]', count(array_filter($r6['sorteos'], static fn (array $s) => $s['tipo'] === 'candidatos_en_lista' && $s['lista'] === 'A' && $s['curules_a_sortear'] === 1)) === 1);
comprobar('T2b A1 no entra por ir primero en la inscripcion', !in_array('A1', array_column($a['electos'], 'id'), true));

echo "T2c Lista cerrada\n";
$r = $motor->calcular(['curules' => 3, 'listas' => [
    ['id' => 'K', 'nombre' => 'K', 'tipo' => 'cerrada', 'votos_logo' => 100, 'candidatos' => [
        ['id' => 'k3', 'orden_inscripcion' => 3, 'votos' => 900], ['id' => 'k1', 'orden_inscripcion' => 1, 'votos' => 1],
        ['id' => 'k2', 'orden_inscripcion' => 2, 'votos' => 50], ['id' => 'k4', 'orden_inscripcion' => 4, 'votos' => 0],
    ]],
]]);
comprobar('Lista cerrada: electos por orden de inscripcion', array_column($por($r, 'K')['electos'], 'id') === ['k1', 'k2', 'k3'] && $por($r, 'K')['votos'] === 1051);

echo "T3 Cifra repartidora con empate\n";
$r = $motor->calcular(['curules' => 3, 'listas' => [$lista('X', 1000), $lista('Y', 500), $lista('Z', 500)]]);
$f = $firmes($r);
comprobar('T3 cifra 500, X 1 firme, Y y Z sin firmes', abs($r['cifra_repartidora'] - 500.0) < 0.0001 && $f === ['X' => 1, 'Y' => 0, 'Z' => 0], json_encode($f));
$s = array_values(array_filter($r['sorteos'], static fn (array $x) => $x['tipo'] === 'curules_entre_listas'));
comprobar('T3 2 curules en sorteo entre X, Y, Z', count($s) === 1 && $s[0]['curules_a_sortear'] === 2 && $s[0]['listas'] === ['X', 'Y', 'Z'], json_encode($r['sorteos']));
comprobar('T3 curules_en_sorteo marcado por lista', $por($r, 'X')['curules_en_sorteo'] === 1 && $por($r, 'Y')['curules_en_sorteo'] === 1);

echo "T4 Ninguna alcanza el umbral\n";
$vots = [190, 190, 180, 170, 160, 160, 150];
$r = $motor->calcular(['curules' => 3, 'listas' => array_map(static fn (int $v, int $i) => $lista('L' . ($i + 1), $v), $vots, array_keys($vots))]);
$f = $firmes($r);
comprobar('T4 V=1200, cociente 400, umbral 200, ninguna alcanza', $r['votos_validos'] === 1200 && abs($r['cociente'] - 400.0) < 0.001 && abs($r['umbral'] - 200.0) < 0.001 && $r['ninguna_alcanza_umbral'] === true);
comprobar('T4 cifra 180 y L1, L2, L3 una curul', abs($r['cifra_repartidora'] - 180.0) < 0.001 && array_slice($f, 0, 3) === ['L1' => 1, 'L2' => 1, 'L3' => 1] && array_sum($f) === 3 && $r['sorteos'] === [], json_encode($f));

echo "T5 Camara afro 2014 (2 curules)\n";
$r = $motor->calcular(['curules' => 2, 'listas' => [
    $lista('FUNECO', 62004), $lista('MIO', 20712),
    $lista('O1', 32155), $lista('O2', 32155), $lista('O3', 32155), $lista('O4', 32155), $lista('O5', 32159),
]]);
$f = $firmes($r);
comprobar('T5 V=243495, cociente 121747.5, umbral 36524.25', $r['votos_validos'] === 243495 && abs($r['umbral'] - 36524.25) < 0.0001 && $r['metodo'] === 'cociente');
comprobar('T5 solo FUNECO alcanza el 30 % y se lleva 2', $f['FUNECO'] === 2 && array_sum($f) === 2 && $por($r, 'MIO')['alcanza_umbral'] === false && $por($r, 'O5')['alcanza_umbral'] === false);
comprobar('T5 umbral entero exacto: 36525 lo alcanza, 36524 no', (static function () use ($motor, $lista): bool {
    // V = 243495, N=2: minimo = ceil(3*243495/20) = 36525
    $a = $motor->calcular(['curules' => 2, 'listas' => [$lista('P', 36525), $lista('Q', 243495 - 36525)]]);
    $b = $motor->calcular(['curules' => 2, 'listas' => [$lista('P', 36524), $lista('Q', 243495 - 36524)]]);

    return $a['listas'][0]['alcanza_umbral'] === true && $b['listas'][0]['alcanza_umbral'] === false;
})());

echo "Cociente N=2 con dos listas habilitadas\n";
$r = $motor->calcular(['curules' => 2, 'listas' => [$lista('A', 6000), $lista('B', 4000)]]);
comprobar('N=2: A 1 y B 1 (residuos)', $firmes($r) === ['A' => 1, 'B' => 1], json_encode($firmes($r)));
$r = $motor->calcular(['curules' => 2, 'listas' => [$lista('A', 7000), $lista('B', 3000)]]);
comprobar('N=2: cociente 5000, A 1 firme y B 1 por residuo mayor', $firmes($r) === ['A' => 1, 'B' => 1]);
$r = $motor->calcular(['curules' => 2, 'listas' => [$lista('A', 9000), $lista('B', 1000)]]);
comprobar('N=2: A 1 y B 0 si B no alcanza el 30 % del cociente (1000 < 1500)', $firmes($r) === ['A' => 2, 'B' => 0] && $por($r, 'B')['alcanza_umbral'] === false);
$r = $motor->calcular(['curules' => 2, 'listas' => [$lista('A', 3000), $lista('B', 3000), $lista('C', 3000), $lista('D', 1000)]]);
comprobar('N=2: residuos empatados A/B/C por 2 curules => sorteo de 2', $r['sorteos'] !== [] && $r['sorteos'][0]['curules_a_sortear'] === 2 && count($r['sorteos'][0]['listas']) === 3, json_encode($r['sorteos']));

echo "T6 Voto en blanco\n";
$r = $motor->calcular(['curules' => 7, 'votos_blanco' => 5600, 'listas' => [$lista('A', 3000), $lista('B', 2400)]]);
comprobar('T6 blanco 5600 de 11000 => repeticion e indicativo', $r['votos_validos'] === 11000 && $r['repeticion_blanco'] === true && $r['indicativo'] === true && $r['blanco']['alerta'] === 'repeticion');
$r = $motor->calcular(['curules' => 7, 'votos_blanco' => 5500, 'listas' => [$lista('A', 3000), $lista('B', 2500)]]);
comprobar('Blanco exactamente la mitad no repite', $r['repeticion_blanco'] === false && $r['blanco']['alerta'] === 'atencion' && $r['blanco']['votos_faltan_para_repeticion'] === 1);

echo "Segundo acepta la curul y mayoria\n";
$r = $motor->calcular(['curules' => 7, 'segundo_acepta_curul' => true, 'listas' => [$lista('A', 5000), $lista('B', 3000), $lista('C', 3000)]]);
comprobar('N_rep 7 -> 6 con supuesto avisado', $r['curules_reparto'] === 6 && $r['curules'] === 7 && array_sum($firmes($r)) + array_sum(array_map(static fn ($s) => $s['curules_a_sortear'], $r['sorteos'])) === 6 && count($r['supuestos']) >= 3);
$r = $motor->calcular(['curules' => 2, 'segundo_acepta_curul' => true, 'listas' => [$lista('A', 5000), $lista('B', 3000)]]);
comprobar('N_rep 1: gana la mas votada', $r['metodo'] === 'mayoria' && $firmes($r) === ['A' => 1, 'B' => 0] && $r['umbral'] === null && $r['cociente'] === null);
$r = $motor->calcular(['curules' => 1, 'listas' => [$lista('A', 4000), $lista('B', 4000), $lista('C', 10)]]);
comprobar('N=1 empate => sorteo de 1 curul', $firmes($r) === ['A' => 0, 'B' => 0, 'C' => 0] && $r['sorteos'][0]['listas'] === ['A', 'B'] && $r['sorteos'][0]['curules_a_sortear'] === 1);

echo "Sin votos y metricas\n";
$r = $motor->calcular(['curules' => 5, 'listas' => [$lista('A', 0), $lista('B', 0)]]);
comprobar('Sin votos: sin curules, indicativo, sin division por cero', array_sum($firmes($r)) === 0 && $r['indicativo'] === true && $r['votos_validos'] === 0);
$r = $motor->calcular(['curules' => 7, 'votos_blanco' => 750, 'listas' => [$lista('A', 4200), $lista('B', 3100), $lista('C', 1650), $lista('D', 900), $lista('E', 400)]]);
comprobar('Metrica: D (900, cifra 1050) necesita 151 votos para su 1.a curul', $por($r, 'D')['votos_para_curul_adicional'] === 151, (string) $por($r, 'D')['votos_para_curul_adicional']);
comprobar('Metrica: margen de C sobre su unica curul (1650 > 1050)', $por($r, 'C')['margen_ultima_curul'] === 1650 - 1051, (string) $por($r, 'C')['margen_ultima_curul']);
comprobar('Metrica: pct sobre validos', abs($por($r, 'A')['pct_validos'] - 38.1818) < 0.001);

echo "Entradas invalidas\n";
comprobar('N < 1', $lanza(fn () => $motor->calcular(['curules' => 0, 'listas' => [$lista('A', 1)]])));
comprobar('votos negativos', $lanza(fn () => $motor->calcular(['curules' => 3, 'listas' => [$lista('A', -1)]])));
comprobar('blanco negativo', $lanza(fn () => $motor->calcular(['curules' => 3, 'votos_blanco' => -5, 'listas' => [$lista('A', 1)]])));
comprobar('votos de candidato negativos', $lanza(fn () => $motor->calcular(['curules' => 3, 'listas' => [['id' => 'A', 'candidatos' => [['id' => 1, 'votos' => -2]]]]])));
comprobar('sin listas', $lanza(fn () => $motor->calcular(['curules' => 3, 'listas' => []])));
comprobar('ids de lista repetidos', $lanza(fn () => $motor->calcular(['curules' => 3, 'listas' => [$lista('A', 1), $lista('A', 2)]])));
comprobar('tipo de lista desconocido', $lanza(fn () => $motor->calcular(['curules' => 3, 'listas' => [$lista('A', 1, 'abierta')]])));
comprobar('segundo acepta con N=1', $lanza(fn () => $motor->calcular(['curules' => 1, 'segundo_acepta_curul' => true, 'listas' => [$lista('A', 1)]])));
comprobar('votos decimales', $lanza(fn () => $motor->calcular(['curules' => 3, 'listas' => [['id' => 'A', 'votos_logo' => 1.5]]])));

echo "Propiedades (500 escenarios, semilla fija)\n";
mt_srand(20260207);
$malos = [];
for ($e = 0; $e < 500; ++$e) {
    $n = mt_rand(1, 15);
    $segundo = $n >= 2 && mt_rand(0, 3) === 0;
    $k = mt_rand(1, 10);
    $ls = [];
    for ($i = 0; $i < $k; ++$i) {
        // Mezcla de votaciones altas, bajas y repetidas para forzar empates.
        $vot = mt_rand(0, 2) === 0 ? mt_rand(0, 20) * 50 : mt_rand(0, 50000);
        $ls[] = $lista('L' . $i, $vot);
    }
    $ls[0] = $lista('L0', max(1, $ls[0]['votos_logo']));
    $res = $motor->calcular(['curules' => $n, 'segundo_acepta_curul' => $segundo, 'votos_blanco' => mt_rand(0, 3) === 0 ? mt_rand(0, 20000) : 0, 'listas' => $ls]);
    $nRep = $n - ($segundo ? 1 : 0);
    $suma = 0;
    foreach ($res['listas'] as $l) {
        $suma += $l['curules_firmes'];
    }
    foreach ($res['sorteos'] as $s) {
        if ($s['tipo'] === 'curules_entre_listas') {
            $suma += $s['curules_a_sortear'];
        }
    }
    if ($suma !== $nRep) {
        $malos[] = "e{$e}: suma {$suma} != {$nRep}";
    }
    if ($res['umbral_pct'] !== null && !$res['ninguna_alcanza_umbral']) {
        foreach ($res['listas'] as $l) {
            if ($l['alcanza_umbral'] === false && ($l['curules_firmes'] > 0 || $l['curules_en_sorteo'] > 0)) {
                $malos[] = "e{$e}: {$l['id']} bajo umbral con curul";
            }
        }
    }
}
comprobar('500 escenarios: suma de curules == N_rep y nadie bajo el umbral con curul', $malos === [], implode('; ', array_slice($malos, 0, 3)));

echo "Uninominal\n";
$c = static fn (string $id, int $v): array => ['id' => $id, 'nombre' => $id, 'partido' => 'P' . $id, 'votos' => $v];
$r = $uni->calcular(['candidatos' => [$c('a', 4000), $c('b', 3500), $c('c', 1000)], 'blanco' => 500, 'nulos' => 40, 'no_marcados' => 10]);
comprobar('Uninominal normal: gana a, V=9000, dif 500 votos', $r['ganador']['id'] === 'a' && $r['votos_validos'] === 9000 && $r['diferencia_votos'] === 500 && abs($r['diferencia_puntos'] - 5.5556) < 0.001 && $r['segundo']['id'] === 'b' && $r['segunda_vuelta'] === false && $r['repeticion_blanco'] === false);
$r = $uni->calcular(['candidatos' => [$c('a', 3000), $c('b', 3000), $c('c', 10)]]);
comprobar('Uninominal empate => sorteo, sin ganador', $r['ganador'] === null && $r['sorteos'][0]['candidatos'] === ['a', 'b'] && $r['diferencia_votos'] === 0);
$r = $uni->calcular(['candidatos' => [$c('a', 5000), $c('b', 4000)], 'bogota' => true]);
comprobar('Bogota: 55,6 % pero ventaja 11,1 puntos => gana en 1.a vuelta', $r['ganador']['id'] === 'a' && $r['segunda_vuelta'] === false);
$r = $uni->calcular(['candidatos' => [$c('a', 4500), $c('b', 4000), $c('c', 1500)], 'bogota' => true]);
comprobar('Bogota: 45 % pero ventaja 5 puntos => segunda vuelta con a y b', $r['segunda_vuelta'] === true && $r['ganador'] === null && array_column($r['finalistas'], 'id') === ['a', 'b']);
$r = $uni->calcular(['candidatos' => [$c('a', 3900), $c('b', 1000), $c('c', 1000)], 'blanco' => 100, 'bogota' => true]);
comprobar('Bogota: 3900/6000 = 65 % cumple; 2a vuelta si <40 %', $r['segunda_vuelta'] === false);
$r = $uni->calcular(['candidatos' => [$c('a', 3999), $c('b', 1000), $c('c', 3000)], 'blanco' => 2001, 'bogota' => true]);
comprobar('Bogota: 3999/10000 < 40 % => segunda vuelta', $r['segunda_vuelta'] === true && $r['bogota']['alcanza_40_pct'] === false);
$r = $uni->calcular(['candidatos' => [$c('a', 4000), $c('b', 3000), $c('c', 0)], 'blanco' => 3000, 'bogota' => true]);
comprobar('Bogota: 40 % exacto y ventaja exacta de 10 puntos => gana', $r['ganador']['id'] === 'a' && $r['bogota']['alcanza_40_pct'] === true && $r['bogota']['ventaja_10_puntos'] === true);
$r = $uni->calcular(['candidatos' => [$c('a', 3000), $c('b', 2000)], 'blanco' => 6000]);
comprobar('Uninominal blanco mayoritario => repeticion e indicativo', $r['repeticion_blanco'] === true && $r['indicativo'] === true);
$r = $uni->calcular(['candidatos' => [$c('a', 3000), $c('b', 1000)], 'blanco' => 2000]);
comprobar('Blanco segundo: aviso art. 112, segundo sigue siendo el candidato b', $r['segundo']['id'] === 'b' && count(array_filter($r['avisos'], static fn (string $a) => str_contains($a, 'art. 112'))) === 1);
comprobar('Uninominal invalido', $lanza(fn () => $uni->calcular(['candidatos' => []])) && $lanza(fn () => $uni->calcular(['candidatos' => [$c('a', -1)]])) && $lanza(fn () => $uni->calcular(['candidatos' => [$c('a', 1)], 'blanco' => -1])));


echo "Capa 1: reglas versionadas\n";
$rv = ReglasElectorales::vigente();
comprobar('Version vigente CO-2026.12 con fecha', $rv->version() === 'CO-2026.12' && $rv->fechaVigencia() !== '');
comprobar('umbral_general >= operativa; umbral_dos_curules > literal pendiente', $rv->valor('umbral_general') === ['pct' => 50, 'comparacion' => '>='] && $rv->estado('umbral_general') === 'operativa' && $rv->valor('umbral_dos_curules')['comparacion'] === '>' && $rv->estado('umbral_dos_curules') === 'literal_pendiente_juridica');
comprobar('curul_segundo_base restantes (supuesto) y bogota (supuesto)', $rv->valor('curul_segundo_base') === 'restantes' && $rv->estado('curul_segundo_base') === 'supuesto' && $rv->estado('bogota') === 'supuesto');
$todasOk = true;
foreach ($rv->todas() as $reg) {
    $todasOk = $todasOk && in_array($reg['estado'], ReglasElectorales::ESTADOS, true) && strlen($reg['fundamento']) > 20;
}
comprobar('Toda regla tiene estado valido y fundamento', $todasOk);
$alt = $rv->conCambios('X-alt', ['umbral_dos_curules' => ['comparacion' => '>=']]);
comprobar('conCambios no muta la version original y marca supuesto', $rv->valor('umbral_dos_curules')['comparacion'] === '>' && $alt->valor('umbral_dos_curules')['comparacion'] === '>=' && $alt->valor('umbral_dos_curules')['pct'] === 30 && $alt->estado('umbral_dos_curules') === 'supuesto');
comprobar('Reglas invalidas rechazadas', $lanza(fn () => $rv->conCambios('X', ['inexistente' => 1])) && $lanza(fn () => $rv->conCambios('X', ['umbral_general' => ['comparacion' => '<']])) && $lanza(fn () => $rv->conCambios('X', ['curul_segundo_base' => 'otra'])));

echo "Capa 2: traza y auditoria (T2)\n";
$t2e = ['curules' => 7, 'votos_blanco' => 750, 'votos_nulos' => 300, 'votos_no_marcados' => 120, 'listas' => [$lista('A', 4200), $lista('B', 3100), $lista('C', 1650), $lista('D', 900), $lista('E', 400)]];
$r = $motor->calcular($t2e);
$tz = $r['traza'];
comprobar('Traza: V, N, N_rep y cociente exacto 11000/7', $tz['V'] === 11000 && $tz['N'] === 7 && $tz['N_rep'] === 7 && $tz['cociente']['numerador'] === 11000 && $tz['cociente']['denominador'] === 7);
comprobar('Traza: umbral exacto 11000/14 con >=', $tz['umbral']['numerador'] === 5500 && $tz['umbral']['denominador'] === 7 && $tz['umbral']['comparacion'] === '>=' && abs($tz['umbral']['valor'] - 785.7143) < 0.001, json_encode($tz['umbral']));
comprobar('Traza: comparacion por lista y habilitadas', count($tz['comparaciones']) === 5 && $tz['comparaciones'][4]['alcanza'] === false && $tz['habilitadas'] === ['A', 'B', 'C', 'D']);
comprobar('Traza: tabla D\'Hondt con N_rep+3 filas ordenada y cifra 1050', count($tz['tabla_cocientes']) === 10 && $tz['tabla_cocientes'][0]['lista'] === 'A' && $tz['tabla_cocientes'][6]['valor'] === 1050.0 && $tz['tabla_cocientes'][6]['estado'] === 'empatado' && $tz['cifra']['numerador'] === 1050 && $tz['cifra']['denominador'] === 1);
$ord = array_column($tz['tabla_cocientes'], 'valor');
$desc = $ord;
rsort($desc);
comprobar('Traza: tabla en orden descendente', $ord === $desc);
$rd = $motor->calcular(['curules' => 2, 'listas' => [$lista('A', 7000), $lista('B', 3000)]]);
comprobar('Traza: residuos del metodo de 2 curules', count($rd['traza']['residuos']) === 2 && $rd['traza']['residuos'][1]['residuo_numerador'] === 6000 && $rd['traza']['residuos'][1]['residuo_denominador'] === 10000);
comprobar('Traza: desempates reportados (T3)', count($motor->calcular(['curules' => 3, 'listas' => [$lista('X', 1000), $lista('Y', 500), $lista('Z', 500)]])['traza']['desempates']) === 1);
$au = $r['auditoria'];
comprobar('Auditoria: versiones y reglas aplicadas con estado y fundamento', $au['version_motor'] === HuellaElectoral::VERSION_MOTOR && $au['version_reglas'] === 'CO-2026.12' && isset($au['reglas_aplicadas']['umbral_general']['estado'], $au['reglas_aplicadas']['umbral_general']['fundamento']));
comprobar('Auditoria: hashes SHA-256', preg_match('/^[0-9a-f]{64}$/', $au['hash_entrada']) === 1 && preg_match('/^[0-9a-f]{64}$/', $au['hash_resultado']) === 1);
comprobar('Reproducible: misma entrada y reglas => mismo hash', $motor->calcular($t2e)['auditoria']['hash_resultado'] === $au['hash_resultado'] && (new RepartoCurules())->calcular($t2e)['auditoria']['hash_resultado'] === $au['hash_resultado']);
$t2cambio = $t2e;
$t2cambio['listas'][4]['votos_logo'] = 401;
comprobar('Cualquier cambio de entrada cambia los hashes', $motor->calcular($t2cambio)['auditoria']['hash_entrada'] !== $au['hash_entrada'] && $motor->calcular($t2cambio)['auditoria']['hash_resultado'] !== $au['hash_resultado']);
comprobar('Otra version de reglas cambia el hash del resultado', (new RepartoCurules($rv->conCambios('Y', ['curul_segundo_base' => 'total'])))->calcular($t2e)['auditoria']['hash_resultado'] !== $au['hash_resultado']);
comprobar('Canonizacion: el orden de claves no altera el hash', HuellaElectoral::hash(['b' => 1, 'a' => ['y' => 2, 'x' => 3]]) === HuellaElectoral::hash(['a' => ['x' => 3, 'y' => 2], 'b' => 1]));

echo "Limites exactos y cambio de regla sin tocar el calculo\n";
$l30 = ['curules' => 2, 'listas' => [$lista('A', 150), $lista('B', 700), $lista('C', 100), $lista('D', 50)]];
comprobar('50 %: exactamente igual al umbral (125 de V=1000, N=4) alcanza', $motor->calcular(['curules' => 4, 'listas' => [$lista('A', 125), $lista('B', 500), $lista('C', 375)]])['listas'][0]['alcanza_umbral'] === true);
comprobar('50 %: un voto menos no alcanza', $motor->calcular(['curules' => 4, 'listas' => [$lista('A', 124), $lista('B', 500), $lista('C', 376)]])['listas'][0]['alcanza_umbral'] === false);
$r30 = $motor->calcular($l30);
comprobar('30 % (2 curules): exactamente igual al umbral NO alcanza con >', $r30['listas'][0]['alcanza_umbral'] === false && $r30['umbral_comparacion'] === '>' && $r30['listas'][0]['votos_faltan_umbral'] === 1, (string) $r30['listas'][0]['votos_faltan_umbral']);
$r30b = (new RepartoCurules($rv->conCambios('CO-alt', ['umbral_dos_curules' => ['comparacion' => '>=']])))->calcular($l30);
comprobar('Mismo caso con reglas alternativas >= : alcanza (calculo intacto)', $r30b['listas'][0]['alcanza_umbral'] === true && $r30b['auditoria']['version_reglas'] === 'CO-alt' && $r30b['auditoria']['hash_resultado'] !== $r30['auditoria']['hash_resultado']);
$seg = ['curules' => 7, 'segundo_acepta_curul' => true, 'votos_blanco' => 750, 'listas' => [$lista('A', 4200), $lista('B', 3100), $lista('C', 1650), $lista('D', 900), $lista('E', 400)]];
$rs = $motor->calcular($seg);
$rt = (new RepartoCurules($rv->conCambios('CO-total', ['curul_segundo_base' => 'total'])))->calcular($seg);
comprobar('Art. 112: base restantes (N-1) descarta a D; base total (N) la habilita', $rs['traza']['base_calculo'] === 6 && $rs['listas'][3]['alcanza_umbral'] === false && $rt['traza']['base_calculo'] === 7 && $rt['listas'][3]['alcanza_umbral'] === true && $rs['curules_reparto'] === 6 && $rt['curules_reparto'] === 6);
$ub = ['candidatos' => [$c('a', 4000), $c('b', 3000), $c('c', 0)], 'blanco' => 3000, 'bogota' => true];
$ugt = new ResultadoUninominal($rv->conCambios('CO-bog', ['bogota' => ['comparacion_pct' => '>', 'comparacion_ventaja' => '>']]));
comprobar('Bogota: limites exactos con >= gana; con regla > va a segunda vuelta', $uni->calcular($ub)['segunda_vuelta'] === false && $ugt->calcular($ub)['segunda_vuelta'] === true);
comprobar('Uninominal: traza y auditoria reproducibles', isset($uni->calcular($ub)['traza']['bogota']) && $uni->calcular($ub)['auditoria']['hash_resultado'] === $uni->calcular($ub)['auditoria']['hash_resultado'] && $uni->calcular($ub)['auditoria']['version_reglas'] === 'CO-2026.12');

echo "Capa 3: validacion contra casos de referencia\n";
$validador = new ValidadorMotorElectoral();
$dirFix = $base . '/tests/fixtures/electoral';
$casos = $validador->cargarDirectorio($dirFix);
comprobar('Hay al menos 15 casos de referencia con fuente y tipo', count($casos) >= 15 && count(array_filter($casos, static fn (array $x) => ($x['fuente'] ?? '') !== '' && in_array($x['tipo'] ?? '', ['oficial', 'referencia', 'sintetico'], true))) === count($casos));
$malos = [];
foreach ($casos as $caso) {
    $inf = $validador->ejecutar($caso);
    if (!$inf['ok']) {
        $malos[] = $caso['id'] . ': ' . implode('; ', $inf['diferencias']);
    }
}
comprobar('Todos los casos de referencia pasan', $malos === [], implode(' | ', $malos));
$mut = $casos[0];
foreach ($casos as $x) {
    if ($x['id'] === 'T2-concejo-7') {
        $mut = $x;
    }
}
$mut['esperado']['curules']['A'] = 5;
comprobar('El validador detecta una diferencia (caso alterado)', $validador->ejecutar($mut)['ok'] === false);
$php = escapeshellarg(PHP_BINARY);
$script = escapeshellarg($base . '/scripts/validar-motor-electoral.php');
$salida = [];
exec("{$php} {$script} --json 2>&1", $salida, $codigo);
$j = json_decode(implode("\n", $salida), true);
comprobar('scripts/validar-motor-electoral.php --json sale con 0 y 0 fallidos', $codigo === 0 && is_array($j) && $j['fallidos'] === 0 && $j['total'] === count($casos), implode("\n", array_slice($salida, 0, 3)));

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
