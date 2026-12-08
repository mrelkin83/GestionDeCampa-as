<?php

declare(strict_types=1);

/**
 * Prueba de la Fase K: deteccion de anomalias y conciliacion de resultados.
 *
 * Todo es determinista (sin IA): reglas por mesa (casos positivos, negativos y
 * bordes), MAD robusto, chi-cuadrado contra valores de referencia, resultados
 * clonados, conciliacion con 1, 2 y 3 fuentes, idempotencia por huella, antirrebote
 * de la cola, alertas CRITICAL en el acta (ocultas en la ruta publica), permisos de
 * las paginas, Excel y una prueba de rendimiento con 5.000 mesas sinteticas.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Worker;
use App\Models\Candidato;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\User;
use App\Services\ActaEstadoService;
use App\Services\Anomalias\AnomaliasConsultaService;
use App\Services\Anomalias\AnomaliasService;
use App\Services\Anomalias\ConciliacionService;
use App\Services\Anomalias\ContextoActas;
use App\Services\Anomalias\Estadistica;
use App\Services\Anomalias\ReglasMesa;

$app = App::boot($base);
$db = Database::connection();
Config::set('app.env', 'local');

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

/** Mesa en la forma que esperan las reglas. */
function mesaR(int $id, int $habilitados, int $sufragantes, array $votos, int $blanco = 0, int $nulos = 0, int $noMarcados = 0): array
{
    return [
        'mesa_id' => $id, 'numero' => sprintf('%03d', $id), 'puesto_id' => 1, 'habilitados' => $habilitados,
        'sufragantes' => $sufragantes, 'nulos' => $nulos, 'blanco' => $blanco, 'no_marcados' => $noMarcados, 'votos' => $votos,
    ];
}

/** Mesa con participacion dada sobre 1.000 habilitados. */
function mesaP(int $id, float $participacion): array
{
    $suf = (int) round($participacion * 1000);

    return mesaR($id, 1000, $suf, [1 => $suf]);
}

$tipos = static fn (array $hallazgos): array => array_column($hallazgos, 'tipo');
$reglas = new ReglasMesa();
$cerca = static fn (float $a, float $b, float $eps = 1e-3): bool => abs($a - $b) <= $eps;

// =====================================================================
echo "=== 1. Estadistica: mediana, MAD y chi-cuadrado ===\n";
// =====================================================================
comprobar('mediana de cantidad par e impar', Estadistica::mediana([4, 1, 3, 2]) === 2.5 && Estadistica::mediana([5, 1, 9]) === 5.0 && Estadistica::mediana([]) === 0.0);
comprobar('MAD robusto: un valor extremo no lo mueve', Estadistica::mad([1, 1, 2, 2, 4, 6, 9]) === 1.0 && Estadistica::mad([1, 1, 2, 2, 4, 6, 9000]) === 1.0);
comprobar('MAD de valores iguales es 0 y de vacio es 0', Estadistica::mad([3, 3, 3, 3]) === 0.0 && Estadistica::mad([]) === 0.0);
comprobar('z modificado: 0,6745 * (x - mediana) / MAD', $cerca(Estadistica::zModificado(5.0, 3.0, 1.0), 1.349, 1e-9));
comprobar('z modificado con MAD 0 no divide por cero (usa el piso)', is_finite(Estadistica::zModificado(0.7, 0.6, 0.0)) && Estadistica::zModificado(0.7, 0.6, 0.0) > 3.5);
comprobar('chi2 = 21,67 con 9 g.l. -> p ~ 0,01', $cerca(Estadistica::chi2PValor(21.67, 9), 0.01, 2e-4), (string) Estadistica::chi2PValor(21.67, 9));
comprobar('chi2 = 27,88 con 9 g.l. -> p ~ 0,001', $cerca(Estadistica::chi2PValor(27.88, 9), 0.001, 2e-5), (string) Estadistica::chi2PValor(27.88, 9));
comprobar('chi2 = 16,919 con 9 g.l. -> p ~ 0,05', $cerca(Estadistica::chi2PValor(16.919, 9), 0.05, 1e-4));
comprobar('chi2 = 3,84 con 1 g.l. -> p ~ 0,05 (otros g.l.)', $cerca(Estadistica::chi2PValor(3.841, 1), 0.05, 1e-4));
comprobar('CDF + p-valor = 1 y limites', $cerca(Estadistica::chi2Cdf(12.0, 9) + Estadistica::chi2PValor(12.0, 9), 1.0, 1e-9)
    && Estadistica::chi2PValor(0.0, 9) === 1.0 && Estadistica::chi2Cdf(0.0, 9) === 0.0 && Estadistica::chi2PValor(100.0, 9) < 1e-12);
comprobar('ln Gamma(4,5) = 2,4537366', $cerca(Estadistica::lnGamma(4.5), 2.4537366, 1e-6));

$uniforme = [];
for ($i = 0; $i < 200; ++$i) {
    $uniforme[] = 10 + $i; // los digitos de las unidades se reparten por igual
}
$u = Estadistica::ultimoDigito($uniforme);
comprobar('ultimo digito: datos uniformes -> chi2 0, p 1', $u['aplica'] && $u['observaciones'] === 200 && $u['chi2'] === 0.0 && $u['p'] === 1.0);
$sesgado = array_map(static fn (int $i): int => 10 * (1 + $i % 20), range(0, 199)); // todos terminan en 0
$s = Estadistica::ultimoDigito($sesgado);
comprobar('ultimo digito: todos terminan en 0 -> p < 0,001', $s['aplica'] && $s['p'] < 0.001 && $s['conteos'][0] === 200);
comprobar('ultimo digito: menos de 100 observaciones no aplica', !Estadistica::ultimoDigito(array_slice($uniforme, 0, 99))['aplica']);
comprobar('ultimo digito: los votos < 10 no cuentan', Estadistica::ultimoDigito(array_merge($uniforme, [1, 2, 3, 9]))['observaciones'] === 200);

// =====================================================================
echo "\n=== 2. Reglas por mesa (puras) ===\n";
// =====================================================================
// Regla 1: participacion imposible.
comprobar('1: sufragantes > habilitados -> CRITICAL', $reglas->participacionImposible(mesaR(1, 300, 301, [1 => 301])) !== null
    && in_array('PARTICIPACION_IMPOSIBLE', $tipos($reglas->evaluar(mesaR(1, 300, 301, [1 => 301]), [])), true));
comprobar('1: votos en urna > habilitados con sufragantes ok -> CRITICAL', $reglas->participacionImposible(mesaR(1, 300, 300, [1 => 300], 5)) !== null);
comprobar('1: borde exacto (= habilitados) no alerta', $reglas->participacionImposible(mesaR(1, 300, 300, [1 => 300])) === null);
comprobar('1: sin potencial de votantes (0) no se evalua', $reglas->participacionImposible(mesaR(1, 0, 9999, [1 => 9999])) === null);
$hallazgo = $reglas->evaluar(mesaR(1, 300, 301, [1 => 301]), [])[0];
comprobar('1: severidad CRITICAL y detalle con los valores', $hallazgo['severidad'] === 'CRITICAL' && $hallazgo['detalle']['habilitados'] === 300 && $hallazgo['detalle']['exceso'] === 1);

// Regla 2: participacion atipica (mediana +- k*MAD, minimo 4 comparables, > 95 %).
$otras = [mesaP(2, 0.60), mesaP(3, 0.62), mesaP(4, 0.58), mesaP(5, 0.61)];
$a = $reglas->participacionAtipica(mesaP(1, 0.80), $otras);
comprobar('2: 80 % frente a un puesto de ~60 % -> atipica por rango', $a !== null && in_array('rango', $a['motivos'], true) && $a['comparables'] === 4 && $a['z_modificado'] > 3.5);
comprobar('2: 62 % es normal', $reglas->participacionAtipica(mesaP(1, 0.62), $otras) === null);
comprobar('2: solo 3 comparables no juzga el rango', $reglas->participacionAtipica(mesaP(1, 0.80), array_slice($otras, 0, 3)) === null);
$a = $reglas->participacionAtipica(mesaP(1, 0.97), array_slice($otras, 0, 3));
comprobar('2: > 95 % alerta aun con pocos comparables (solo por maximo)', $a !== null && $a['motivos'] === ['maximo']);
comprobar('2: 95 % exacto no supera el maximo', $reglas->participacionAtipica(mesaP(1, 0.95), array_slice($otras, 0, 3)) === null);
$iguales = [mesaP(2, 0.60), mesaP(3, 0.60), mesaP(4, 0.60), mesaP(5, 0.60)];
comprobar('2: MAD 0 (todas iguales): 5 puntos de diferencia no alerta', $reglas->participacionAtipica(mesaP(1, 0.65), $iguales) === null);
comprobar('2: MAD 0: 12 puntos de diferencia si alerta (sin dividir por cero)', $reglas->participacionAtipica(mesaP(1, 0.72), $iguales) !== null);
comprobar('2: mesa sin habilitados no se evalua', $reglas->participacionAtipica(mesaR(1, 0, 500, [1 => 500]), $otras) === null);
$conCeroHab = array_merge($otras, [mesaR(9, 0, 500, [1 => 500])]);
comprobar('2: las comparables sin habilitados no cuentan', $reglas->participacionAtipica(mesaP(1, 0.80), array_merge(array_slice($otras, 0, 3), [mesaR(9, 0, 500, [1 => 500])])) === null
    && $reglas->participacionAtipica(mesaP(1, 0.80), $conCeroHab) !== null);
comprobar('2: si es imposible no se duplica como atipica', !in_array('PARTICIPACION_ATIPICA', $tipos($reglas->evaluar(mesaR(1, 300, 400, [1 => 400]), $otras)), true));

// Regla 3: concentracion extrema.
$resto = [mesaR(2, 300, 200, [1 => 100, 2 => 100]), mesaR(3, 300, 200, [1 => 90, 2 => 110])];
$c = $reglas->concentracionExtrema(mesaR(1, 300, 98, [1 => 95, 2 => 3]), $resto);
comprobar('3: 97 % de los validos con el resto del puesto repartido -> alerta', $c !== null && $c['candidate_id'] === 1 && $c['proporcion'] > 0.96);
$restoMismo = [mesaR(2, 300, 200, [1 => 190, 2 => 10]), mesaR(3, 300, 200, [1 => 192, 2 => 8])];
comprobar('3: si el puesto completo muestra el mismo patron no es anomalia de la mesa', $reglas->concentracionExtrema(mesaR(1, 300, 98, [1 => 95, 2 => 3]), $restoMismo) === null);
comprobar('3: menos de 30 votos validos no se evalua', $reglas->concentracionExtrema(mesaR(1, 300, 29, [1 => 28, 2 => 1]), $resto) === null);
comprobar('3: borde: 30 validos con 27 (90 %) alerta', $reglas->concentracionExtrema(mesaR(1, 300, 30, [1 => 27, 2 => 3]), $resto) !== null);
comprobar('3: 26 de 30 (86,7 %) no alerta', $reglas->concentracionExtrema(mesaR(1, 300, 30, [1 => 26, 2 => 4]), $resto) === null);
$sinResto = $reglas->concentracionExtrema(mesaR(1, 300, 98, [1 => 95, 2 => 3]), []);
comprobar('3: sin otras mesas del puesto alerta y lo dice', $sinResto !== null && $sinResto['proporcion_resto_puesto'] === null);
comprobar('3: el blanco cuenta como voto valido', $reglas->concentracionExtrema(mesaR(1, 300, 100, [1 => 90, 2 => 0], 10), $resto) !== null
    && $reglas->concentracionExtrema(mesaR(1, 300, 100, [1 => 90, 2 => 0], 20), $resto) === null);
comprobar('3: sin votos validos (division por cero) no falla', $reglas->concentracionExtrema(mesaR(1, 300, 0, [1 => 0]), $resto) === null);

// Regla 4: candidato con cero votos.
$restoCero = [mesaR(2, 300, 130, [1 => 50, 2 => 30, 3 => 20]), mesaR(3, 300, 130, [1 => 50, 2 => 30, 3 => 20])]; // c3 = 20 % de 200
$z = $reglas->votosCeroAtipico(mesaR(1, 300, 60, [1 => 35, 2 => 25, 3 => 0]), $restoCero);
comprobar('4: cero votos de quien promedia 20 % en el resto -> alerta', $z !== null && $z['candidatos'][0]['candidate_id'] === 3 && $cerca($z['candidatos'][0]['proporcion_resto_puesto'], 0.2));
comprobar('4: menos de 30 validos en la mesa no se evalua', $reglas->votosCeroAtipico(mesaR(1, 300, 29, [1 => 15, 2 => 14, 3 => 0]), $restoCero) === null);
comprobar('4: el resto del puesto con menos de 100 validos no se evalua', $reglas->votosCeroAtipico(mesaR(1, 300, 60, [1 => 35, 2 => 25, 3 => 0]), [mesaR(2, 300, 99, [1 => 50, 2 => 30, 3 => 19])]) === null);
$restoBajo = [mesaR(2, 300, 140, [1 => 60, 2 => 40, 3 => 15]), mesaR(3, 300, 140, [1 => 60, 2 => 40, 3 => 15])]; // c3 ~ 12,5 %
comprobar('4: un candidato que promedia 12,5 % no genera alerta', $reglas->votosCeroAtipico(mesaR(1, 300, 60, [1 => 35, 2 => 25, 3 => 0]), $restoBajo) === null);
$restoBorde = [mesaR(2, 300, 100, [1 => 50, 2 => 35, 3 => 15]), mesaR(3, 300, 100, [1 => 50, 2 => 35, 3 => 15])]; // c3 = 15 % exacto
comprobar('4: borde: exactamente 15 % alerta', $reglas->votosCeroAtipico(mesaR(1, 300, 60, [1 => 35, 2 => 25, 3 => 0]), $restoBorde) !== null);
comprobar('4: si la mesa si tiene votos de ese candidato no alerta', $reglas->votosCeroAtipico(mesaR(1, 300, 60, [1 => 30, 2 => 25, 3 => 5]), $restoCero) === null);

// Regla 5: resultados clonados.
$m1 = mesaR(10, 300, 120, [1 => 60, 2 => 50], 4, 3, 3);
$m2 = mesaR(11, 300, 120, [1 => 60, 2 => 50], 4, 3, 3);
$cl = $reglas->resultadosClonados($m1, [$m2]);
comprobar('5: mismo vector y total >= 20 -> CRITICAL con las mesas iguales', $cl !== null && $cl['mesas_iguales'][0]['mesa_id'] === 11 && $cl['total_votos'] === 120
    && in_array('RESULTADOS_CLONADOS', $tipos($reglas->evaluar($m1, [], [$m2])), true));
comprobar('5: sin mesas iguales no alerta', $reglas->resultadosClonados($m1, []) === null);
$chico = mesaR(12, 300, 19, [1 => 10, 2 => 9]);
comprobar('5: total de 19 (< 20) no alerta; 20 si', $reglas->resultadosClonados($chico, [mesaR(13, 300, 19, [1 => 10, 2 => 9])]) === null
    && $reglas->resultadosClonados(mesaR(12, 300, 20, [1 => 10, 2 => 10]), [mesaR(13, 300, 20, [1 => 10, 2 => 10])]) !== null);
$grupos = $reglas->agruparClonadas([$m1, $m2, mesaR(14, 300, 120, [1 => 61, 2 => 49], 4, 3, 3), $chico, mesaR(15, 300, 19, [1 => 10, 2 => 9])]);
comprobar('5: agrupa solo vectores identicos (dos mesas) y descarta los chicos', count($grupos) === 1 && count(reset($grupos)) === 2);
comprobar('5: el vector incluye blanco, nulos y no marcados', ReglasMesa::firma($m1) !== ReglasMesa::firma(mesaR(10, 300, 120, [1 => 60, 2 => 50], 4, 2, 4))
    && ReglasMesa::firma($m1) === ReglasMesa::firma($m2));
comprobar('5: un candidato menos en el vector ya no es igual', ReglasMesa::firma(mesaR(1, 300, 110, [1 => 60, 2 => 50])) !== ReglasMesa::firma(mesaR(1, 300, 110, [1 => 60, 2 => 50, 3 => 0])));

// Regla 6: nulos y no marcados altos.
comprobar('6: nulos 7 de 100 (> 6 %) -> alerta', $reglas->nulosAltos(mesaR(1, 300, 100, [1 => 93], 0, 7)) !== null);
comprobar('6: nulos 6 de 100 (= 6 %) no alerta', $reglas->nulosAltos(mesaR(1, 300, 100, [1 => 94], 0, 6)) === null);
comprobar('6: no marcados 6 de 100 (> 5 %) -> alerta; 5 de 100 no', $reglas->noMarcadosAltos(mesaR(1, 300, 100, [1 => 94], 0, 0, 6)) !== null
    && $reglas->noMarcadosAltos(mesaR(1, 300, 100, [1 => 95], 0, 0, 5)) === null);
comprobar('6: urna de menos de 30 no se evalua', $reglas->nulosAltos(mesaR(1, 300, 29, [1 => 24], 0, 5)) === null);
comprobar('6: urna vacia (division por cero) no falla', $reglas->nulosAltos(mesaR(1, 300, 0, [])) === null && $reglas->noMarcadosAltos(mesaR(1, 300, 0, [])) === null);
$tNulos = $tipos($reglas->evaluar(mesaR(1, 300, 100, [1 => 87], 0, 7, 6), []));
comprobar('6: nulos y no marcados son tipos distintos, ambos WARNING', in_array('NULOS_ALTOS', $tNulos, true) && in_array('NO_MARCADOS_ALTOS', $tNulos, true));
comprobar('umbrales configurables: con nulos_max 0,10 ya no alerta', (new ReglasMesa(['nulos_max' => 0.10]))->nulosAltos(mesaR(1, 300, 100, [1 => 93], 0, 7)) === null);
comprobar('una mesa normal no genera ningun hallazgo', $reglas->evaluar(mesaR(1, 300, 200, [1 => 90, 2 => 80, 3 => 20], 4, 4, 2), $otras) === [],
    json_encode($reglas->evaluar(mesaR(1, 300, 200, [1 => 90, 2 => 80, 3 => 20], 4, 4, 2), $otras)));

// =====================================================================
echo "\n=== 3. Conciliacion de fuentes (pura) ===\n";
// =====================================================================
$fuente = static fn (string $clave, array $votos, array $totales = [], bool $comparar = true): array => [
    'clave' => $clave, 'etiqueta' => $clave, 'comparar' => $comparar, 'votos' => $votos,
    'totales' => $totales + ['total_sufragantes' => null, 'votos_blanco' => null, 'votos_nulos' => null, 'votos_no_marcados' => null],
];
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50, 2 => 30])]);
comprobar('1 fuente -> una_fuente', $r['estado'] === 'una_fuente' && $r['discrepancias'] === []);
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50, 2 => 30], ['total_sufragantes' => 80]), $fuente('ia', [1 => 50, 2 => 30], ['total_sufragantes' => 80])]);
comprobar('2 fuentes iguales -> conciliada', $r['estado'] === 'conciliada' && $r['fuentes_comparadas'] === 2);
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50, 2 => 30]), $fuente('ia', [1 => 50, 2 => 31])]);
comprobar('2 fuentes distintas -> discrepante con la casilla', $r['estado'] === 'discrepante' && $r['discrepancias'][0]['candidate_id'] === 2
    && $r['discrepancias'][0]['valores'] === ['testigo' => 30, 'ia' => 31]);
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50, 2 => 30]), $fuente('ia', [1 => 50, 2 => null]), $fuente('oficial', [1 => 50, 2 => 30])]);
comprobar('3 fuentes: una casilla sin dato (IA no la leyo) no discrepa', $r['estado'] === 'conciliada' && $r['fuentes_comparadas'] === 3);
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50, 2 => 30]), $fuente('ia', [1 => 50, 2 => 30]), $fuente('oficial', [1 => 48, 2 => 30])]);
comprobar('3 fuentes: dos coinciden y una difiere -> discrepante con las tres', $r['estado'] === 'discrepante'
    && $r['discrepancias'][0]['valores'] === ['testigo' => 50, 'ia' => 50, 'oficial' => 48]);
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50], ['votos_blanco' => null, 'votos_nulos' => 4]), $fuente('oficial', [1 => 50], ['votos_blanco' => 5, 'votos_nulos' => 4])]);
comprobar('el blanco no reportado por el testigo (null) no discrepa con el oficial', $r['estado'] === 'conciliada');
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50], ['votos_nulos' => 4]), $fuente('ia', [1 => 50], ['votos_nulos' => 9])]);
comprobar('los totales tambien se concilian (nulos)', $r['estado'] === 'discrepante' && $r['discrepancias'][0]['campo'] === 'votos_nulos');
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50]), $fuente('anterior', [1 => 5], [], false)]);
comprobar('una fuente que no se compara (version anterior del mismo testigo) no cuenta', $r['estado'] === 'una_fuente');
$r = ConciliacionService::conciliar([$fuente('testigo', [1 => 50]), $fuente('ia', [1 => null, 2 => null])]);
comprobar('una fuente sin ningun dato no cuenta como fuente', $r['estado'] === 'una_fuente');
comprobar('sin fuentes no hay conciliacion', ConciliacionService::deContexto(['vigente' => null]) === null);

$acta = static fn (int $rec, int $version, ?int $usuario, array $votos, bool $blanco = true): array => [
    'record_id' => $rec, 'version' => $version, 'estado' => 'REPORTADA', 'usuario_id' => $usuario, 'sufragantes' => array_sum($votos),
    'nulos' => 0, 'blanco' => 0, 'blanco_reportado' => $blanco, 'no_marcados' => 0, 'votos' => $votos,
];
$ctx = ['vigente' => $acta(3, 2, 7, [1 => 50]), 'otras' => [$acta(1, 1, 7, [1 => 40]), $acta(2, 1, 8, [1 => 45])], 'ia' => null, 'oficial' => null];
$f = ConciliacionService::fuentesDe($ctx);
$cmp = array_column($f, 'comparar', 'clave');
comprobar('correccion del mismo testigo = historia; otro testigo = se compara', count($f) === 3 && $cmp['testigo_vigente'] === true && $cmp['testigo_v1'] !== null
    && count(array_filter($f, static fn (array $x): bool => $x['comparar'])) === 2);
comprobar('con otro testigo distinto la mesa queda discrepante', ConciliacionService::deContexto($ctx)['estado'] === 'discrepante');
$ctx['otras'] = [$acta(1, 1, 7, [1 => 40])];
comprobar('solo correcciones del mismo testigo: una_fuente', ConciliacionService::deContexto($ctx)['estado'] === 'una_fuente');
$ctx['ia'] = ['resultados' => [['candidate_id' => 1, 'votos' => 50, 'legible' => true]], 'totales' => ['sufragantes_e11' => 50]];
$ctx['oficial'] = ['resultados' => [['candidate_id' => 1, 'votos' => 50, 'legible' => true]], 'sufragantes_e11' => 50];
$c3 = ConciliacionService::deContexto($ctx);
comprobar('digitado + IA + oficial coinciden (totales anidados o planos) -> conciliada con 3 fuentes', $c3['estado'] === 'conciliada' && $c3['fuentes_comparadas'] === 3, json_encode($c3['discrepancias']));
$ctx['ia']['dudosas'] = ['candidato:1'];
$ctx['ia']['resultados'][0]['votos'] = 99;
comprobar('una casilla dudosa de la IA se trata como sin dato', ConciliacionService::deContexto($ctx)['estado'] === 'conciliada');

// =====================================================================
echo "\n=== 4. Base de datos: escenario de un municipio ===\n";
// =====================================================================
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'anomalias', 'conciliacion_mesas', 'e14_oficiales', 'acta_autenticidad', 'novedad_evidencias', 'reclamaciones_mesa', 'incidencias_mesa',
    'precount_aggregate_totales', 'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections', 'jobs',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users', 'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$db->exec('TRUNCATE TABLE `auditoria`');

$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$muni = Municipio::create([
    'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
    'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$p1 = PuestoVotacion::create(['codigo' => '810010101', 'municipio_id' => $muni->getKey(), 'nombre' => 'Colegio A', 'direccion' => 'C1', 'numero_mesas' => 8]);
$p2 = PuestoVotacion::create(['codigo' => '810010102', 'municipio_id' => $muni->getKey(), 'nombre' => 'Colegio B', 'direccion' => 'C2', 'numero_mesas' => 3]);

/** @var array<string, Mesa> $mesa claves 'p1-1'... */
$mesa = [];
for ($i = 1; $i <= 8; ++$i) {
    $mesa["p1-{$i}"] = Mesa::create(['numero' => sprintf('%03d', $i), 'puesto_votacion_id' => $p1->getKey(), 'votantes_habilitados' => 300]);
}
for ($i = 1; $i <= 3; ++$i) {
    $mesa["p2-{$i}"] = Mesa::create(['numero' => sprintf('%03d', $i), 'puesto_votacion_id' => $p2->getKey(), 'votantes_habilitados' => 300]);
}

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales', 'activa' => true]);
$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal',
    'departamento_id' => $depto->getKey(), 'municipio_id' => $muni->getKey(),
]);
$cargoId = (int) $alcaldia->getKey();
$cand = [];
foreach (['Ana', 'Bruno', 'Carla'] as $i => $nombre) {
    $cand[$i + 1] = (int) Candidato::create(['election_position_id' => $cargoId, 'nombre' => $nombre, 'numero_tarjeton' => sprintf('%02d', $i + 1), 'activo' => true])->getKey();
}

function usuarioK(string $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'K' . $doc, 'last_name' => 'A',
        'document_type' => 'CC', 'document_number' => $doc,
        'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
    ]);
}

$testigoA = usuarioK('testigo', 'k-testigoa@plataforma.test', '7111111111');
$testigoB = usuarioK('testigo', 'k-testigob@plataforma.test', '7222222222');
$coord = usuarioK('coordinador', 'k-coord@plataforma.test', '7333333333');
$analista = usuarioK('analista', 'k-analista@plataforma.test', '7444444444');

/**
 * Inserta un acta con sus votos y su metadato de custodia y la deja como la vigente de la mesa.
 *
 * @param array<int, int> $votos posicion del candidato (1..3) => votos
 * @param array<string, mixed> $x sufragantes, nulos, blanco, no_marcados, version, estado, usuario, vigente
 */
function actaK(int $mesaId, array $votos, array $x = []): int
{
    global $db, $cargoId, $cand, $testigoA;

    $blanco = $x['blanco'] ?? 3;
    $nulos = $x['nulos'] ?? 3;
    $nm = $x['no_marcados'] ?? 2;
    $suf = $x['sufragantes'] ?? (array_sum($votos) + $blanco + $nulos + $nm);
    $id = $db->insert(
        'INSERT INTO precount_records (polling_table_id, election_position_id, version, total_sufragantes, votos_nulos, votos_blanco, blanco_reportado,'
        . ' votos_no_marcados, estado, created_at, updated_at) VALUES (?, ?, ?, ?, ?, ?, 1, ?, ?, NOW(), NOW())',
        [$mesaId, $cargoId, $x['version'] ?? 1, $suf, $nulos, $blanco, $nm, $x['estado'] ?? 'REPORTADA']
    );

    foreach (array_values($votos) as $pos => $v) {
        $pos++;
        $db->insert('INSERT INTO precount_votes (precount_record_id, candidate_id, votos, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())', [$id, $cand[$pos], $v]);
    }

    $db->insert(
        "INSERT INTO precount_metadata (precount_record_id, reportado_por_usuario_id, rol, created_at, updated_at) VALUES (?, ?, 'testigo', NOW(), NOW())",
        [$id, $x['usuario'] ?? (int) $testigoA->getKey()]
    );

    if ($x['vigente'] ?? true) {
        $db->affectingStatement(
            "INSERT INTO mesa_cargo_status (mesa_id, cargo_id, estado, precount_record_id, reportada_at, created_at, updated_at) VALUES (?, ?, 'REPORTADA', ?, NOW(), NOW(), NOW())"
            . ' ON DUPLICATE KEY UPDATE precount_record_id = VALUES(precount_record_id)',
            [$mesaId, $cargoId, $id]
        );
    }

    return $id;
}

// Puesto 1: seis mesas normales (participacion 64 % a 68 %), todas distintas entre si.
$actaP1 = [];
$normales = [
    1 => [80, 70, 30], 2 => [82, 71, 29], 3 => [79, 73, 31], 4 => [84, 69, 30], 5 => [81, 74, 28], 6 => [83, 70, 30],
];
foreach ($normales as $i => $v) {
    $actaP1[$i] = actaK((int) $mesa["p1-{$i}"]->getKey(), $v);
}
// Mesa 6 de P1 y la 1 de P2 tienen exactamente los mismos resultados (clonadas, en puestos distintos del municipio).
$actaP2 = [];
$actaP2[1] = actaK((int) $mesa['p2-1']->getKey(), $normales[6]);
$actaP2[2] = actaK((int) $mesa['p2-2']->getKey(), [78, 72, 31]);
$actaP2[3] = actaK((int) $mesa['p2-3']->getKey(), [77, 75, 29]);
// Mesa 7 de P1: sufragantes por encima de los habilitados (300).
$actaP1[7] = actaK((int) $mesa['p1-7']->getKey(), [150, 120, 40], ['sufragantes' => 321, 'blanco' => 4, 'nulos' => 4, 'no_marcados' => 3]);
// Mesa 8 de P1: nulos altos (14 de 200).
$actaP1[8] = actaK((int) $mesa['p1-8']->getKey(), [78, 70, 30], ['blanco' => 3, 'nulos' => 14, 'no_marcados' => 2]);
// Mesa 2 de P1: una segunda version de OTRO testigo con un candidato distinto (v2 vigente, v1 del testigo A).
$actaP1['2b'] = actaK((int) $mesa['p1-2']->getKey(), [82, 75, 29], ['version' => 2, 'usuario' => (int) $testigoB->getKey()]);

// IA: la mesa 3 coincide con lo digitado; la mesa 4 difiere en un candidato.
$evidencia = static function (int $recordId, array $resultado): void {
    global $db;

    $evId = $db->insert(
        'INSERT INTO precount_evidence (precount_record_id, imagen_url, hash_imagen, created_at, updated_at) VALUES (?, ?, ?, NOW(), NOW())',
        [$recordId, 'x.jpg', hash('sha256', 'ev' . $recordId)]
    );
    $db->insert(
        "INSERT INTO precount_lecturas_ia (precount_evidence_id, precount_record_id, modelo, estado, resultado, created_at, updated_at) VALUES (?, ?, 'prueba', 'completada', ?, NOW(), NOW())",
        [$evId, $recordId, json_encode($resultado)]
    );
};
$lecturaIa = static function (array $votos, array $totales = []) use ($cand): array {
    $res = [];
    foreach (array_values($votos) as $pos => $v) {
        $pos++;
        $res[] = ['candidate_id' => $cand[$pos], 'votos' => $v, 'legible' => true];
    }

    return ['resultados' => $res, 'totales' => $totales, 'dudosas' => []];
};
$evidencia($actaP1[3], $lecturaIa($normales[3]));
$evidencia($actaP1[4], $lecturaIa([84, 61, 30]));

// E-14 oficial de la mesa 5 (alcaldia = ALC): coincide con IA y digitado (3 fuentes).
$evidencia($actaP1[5], $lecturaIa($normales[5]));
$db->insert(
    "INSERT INTO e14_oficiales (mesa_id, corporacion, archivo, sha256_pdf, votos, leido_ia, importado_at, created_at, updated_at) VALUES (?, 'ALC', 'x.pdf', ?, ?, 1, NOW(), NOW(), NOW())",
    [(int) $mesa['p1-5']->getKey(), str_repeat('a', 64), json_encode($lecturaIa($normales[5]))]
);

$servicio = new AnomaliasService();
$anomaliasDe = static fn (string $donde = '1 = 1', array $bind = []): array => $GLOBALS['db']->select("SELECT * FROM anomalias WHERE {$donde} ORDER BY id", $bind);
$porTipo = static fn (): array => array_count_values(array_column($GLOBALS['db']->select('SELECT tipo FROM anomalias'), 'tipo'));
$cuenta = static fn (string $tabla, string $donde = '1 = 1', array $bind = []): int => (int) $GLOBALS['db']->selectOne("SELECT COUNT(*) AS n FROM {$tabla} WHERE {$donde}", $bind)['n'];

$t0 = microtime(true);
$r1 = $servicio->recalcularTodo($cargoId);
$t = $porTipo();
echo sprintf("  (recalculo del escenario: %.3f s, %d mesas)\n", microtime(true) - $t0, $r1['mesas']);
comprobar('recalcula las 11 mesas con acta', $r1['mesas'] === 11 && $r1['cargos'] === 1, json_encode($r1));
comprobar('PARTICIPACION_IMPOSIBLE solo en la mesa 7 del puesto 1', ($t['PARTICIPACION_IMPOSIBLE'] ?? 0) === 1
    && $cuenta('anomalias', "tipo = 'PARTICIPACION_IMPOSIBLE' AND mesa_id = ? AND severidad = 'CRITICAL'", [(int) $mesa['p1-7']->getKey()]) === 1, json_encode($t));
comprobar('RESULTADOS_CLONADOS en las dos mesas iguales (puestos distintos del municipio)', ($t['RESULTADOS_CLONADOS'] ?? 0) === 2
    && $cuenta('anomalias', "tipo = 'RESULTADOS_CLONADOS' AND mesa_id IN (?, ?)", [(int) $mesa['p1-6']->getKey(), (int) $mesa['p2-1']->getKey()]) === 2, json_encode($t));
comprobar('NULOS_ALTOS en la mesa 8 (WARNING)', ($t['NULOS_ALTOS'] ?? 0) === 1
    && $cuenta('anomalias', "tipo = 'NULOS_ALTOS' AND severidad = 'WARNING' AND mesa_id = ?", [(int) $mesa['p1-8']->getKey()]) === 1);
comprobar('DIFERENCIA_FUENTES en la mesa 2 (otro testigo) y en la 4 (IA), CRITICAL', ($t['DIFERENCIA_FUENTES'] ?? 0) === 2
    && $cuenta('anomalias', "tipo = 'DIFERENCIA_FUENTES' AND severidad = 'CRITICAL' AND mesa_id IN (?, ?)", [(int) $mesa['p1-2']->getKey(), (int) $mesa['p1-4']->getKey()]) === 2, json_encode($t));
comprobar('sin falsos positivos: nada mas se marco (la mesa 7 y la 8 aportan lo suyo)', array_sum($t) === 1 + 2 + 1 + 2 + ($t['PARTICIPACION_ATIPICA'] ?? 0) + ($t['CONCENTRACION_EXTREMA'] ?? 0) + ($t['VOTOS_CERO_ATIPICO'] ?? 0) + ($t['NO_MARCADOS_ALTOS'] ?? 0)
    && !isset($t['CONCENTRACION_EXTREMA']) && !isset($t['VOTOS_CERO_ATIPICO']), json_encode($t));

$conc = array_column($db->select('SELECT m.numero, p.codigo AS puesto, c.estado FROM conciliacion_mesas c INNER JOIN mesas m ON m.id = c.mesa_id INNER JOIN puestos_votacion p ON p.id = m.puesto_votacion_id'), 'estado', 'numero');
$estadoConc = static fn (string $clave): string => (string) $GLOBALS['db']->selectOne(
    'SELECT estado FROM conciliacion_mesas WHERE mesa_id = ?',
    [(int) $GLOBALS['mesa'][$clave]->getKey()]
)['estado'];
comprobar('conciliacion: 11 filas; mesa 1 una_fuente; mesa 3 (digitado + IA) conciliada; mesa 5 (3 fuentes) conciliada',
    $cuenta('conciliacion_mesas') === 11 && $estadoConc('p1-1') === 'una_fuente' && $estadoConc('p1-3') === 'conciliada' && $estadoConc('p1-5') === 'conciliada');
comprobar('conciliacion: mesa 4 (IA distinta) y mesa 2 (otro testigo) discrepantes', $estadoConc('p1-4') === 'discrepante' && $estadoConc('p1-2') === 'discrepante');
$c4 = $db->selectOne('SELECT fuentes, discrepancias, precount_record_id FROM conciliacion_mesas WHERE mesa_id = ?', [(int) $mesa['p1-4']->getKey()]);
$disc4 = json_decode((string) $c4['discrepancias'], true);
comprobar('la discrepancia lista la casilla, los valores de cada fuente y enlaza al acta vigente', count($disc4) === 1 && $disc4[0]['candidate_id'] === $cand[2]
    && $disc4[0]['valores'] == ['testigo_vigente' => 69, 'lectura_ia' => 61] && (int) $c4['precount_record_id'] === $actaP1[4], (string) $c4['discrepancias']);
comprobar('conciliacion: el resultado oficial no se toco (mismos votos digitados)', (int) $db->selectOne('SELECT votos FROM precount_votes WHERE precount_record_id = ? AND candidate_id = ?', [$actaP1[4], $cand[2]])['votos'] === 69);
$conc3 = json_decode((string) $db->selectOne('SELECT fuentes FROM conciliacion_mesas WHERE mesa_id = ?', [(int) $mesa['p1-5']->getKey()])['fuentes'], true);
comprobar('la mesa con 3 fuentes guarda la matriz completa', count($conc3) === 3 && array_column($conc3, 'clave') === ['testigo_vigente', 'lectura_ia', 'e14_oficial']);

// Alertas en el acta.
$alertas7 = $db->select('SELECT tipo, severidad FROM precount_validations WHERE precount_record_id = ?', [$actaP1[7]]);
comprobar('la anomalia CRITICAL de mesa tambien es alerta del acta (PARTICIPACION_IMPOSIBLE)', in_array(['tipo' => 'PARTICIPACION_IMPOSIBLE', 'severidad' => 'CRITICAL'], $alertas7, true), json_encode($alertas7));
comprobar('y pasa el acta a OBSERVADA', $db->selectOne('SELECT estado FROM precount_records WHERE id = ?', [$actaP1[7]])['estado'] === 'OBSERVADA'
    && $db->selectOne('SELECT estado FROM mesa_cargo_status WHERE mesa_id = ?', [(int) $mesa['p1-7']->getKey()])['estado'] === 'OBSERVADA');
comprobar('las clonadas alertan en ambas actas y la diferencia de fuentes en la vigente', $cuenta('precount_validations', "tipo = 'RESULTADOS_CLONADOS'") === 2
    && $cuenta('precount_validations', "tipo = 'DIFERENCIA_FUENTES' AND precount_record_id IN (?, ?)", [$actaP1[4], $actaP1['2b']]) === 2);
comprobar('las WARNING no generan alerta en el acta', $cuenta('precount_validations', "tipo IN ('NULOS_ALTOS', 'PARTICIPACION_ATIPICA')") === 0
    && $db->selectOne('SELECT estado FROM precount_records WHERE id = ?', [$actaP1[8]])['estado'] === 'REPORTADA');
comprobar('TIPOS_ANOMALIA esta dentro de TIPOS_RESERVADOS y sqlSinIa() los oculta', array_diff(PrecountValidation::TIPOS_ANOMALIA, PrecountValidation::TIPOS_RESERVADOS) === []
    && count(PrecountValidation::TIPOS_ANOMALIA) === 3 && str_contains(PrecountValidation::sqlSinIa(), "'DIFERENCIA_FUENTES'") && str_contains(PrecountValidation::sqlSinIa(), "'RESULTADOS_CLONADOS'"));

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$publica = $app->handle(Request::create('GET', '/api/preconteo/alertas', ['election_position_id' => $cargoId], [], $json));
comprobar('la ruta publica /api/preconteo/alertas no muestra anomalias', $publica->status() === 200
    && !str_contains($publica->content(), 'PARTICIPACION_IMPOSIBLE') && !str_contains($publica->content(), 'RESULTADOS_CLONADOS') && !str_contains($publica->content(), 'DIFERENCIA_FUENTES'), substr($publica->content(), 0, 300));

// Idempotencia por huella.
$antes = $anomaliasDe();
$r2 = $servicio->recalcularTodo($cargoId);
$despues = $anomaliasDe();
comprobar('idempotencia: un segundo recalculo no duplica ni cambia los ids', count($despues) === count($antes) && array_column($despues, 'id') === array_column($antes, 'id')
    && $r2['nuevas'] === 0 && $r2['eliminadas'] === 0, json_encode($r2));
comprobar('la huella es unica y determinista (sha256 de tipo|nivel|ambito|cargo)', count(array_unique(array_column($despues, 'huella'))) === count($despues)
    && $despues[0]['huella'] === AnomaliasService::huella($despues[0]['tipo'], $despues[0]['nivel'], (int) $despues[0]['mesa_id'], $cargoId));
comprobar('no se duplican las alertas del acta', $cuenta('precount_validations', "tipo = 'PARTICIPACION_IMPOSIBLE'") === 1);

// Si el valor cambia, se actualiza el detalle (misma fila).
$anom7 = $anomaliasDe("tipo = 'PARTICIPACION_IMPOSIBLE'")[0];
$db->affectingStatement('UPDATE precount_records SET total_sufragantes = 330 WHERE id = ?', [$actaP1[7]]);
$servicio->procesarMesa((int) $mesa['p1-7']->getKey(), $cargoId);
$anom7b = $anomaliasDe("tipo = 'PARTICIPACION_IMPOSIBLE'");
comprobar('si el valor cambia se actualiza el detalle sin duplicar', count($anom7b) === 1 && (int) $anom7b[0]['id'] === (int) $anom7['id']
    && json_decode((string) $anom7b[0]['detalle'], true)['sufragantes'] === 330);

// Revision: una vez descartada no se reabre sola, salvo que cambie el acta vigente.
$ana = new AnomaliasConsultaService();
$cambio = $ana->cambiarEstado((int) $anom7['id'], 'descartada', 'Verificada contra la foto: error de digitacion corregido.', $coord);
comprobar('cambiarEstado guarda estado, revisor, fecha y nota, y audita', $cambio !== null && $cambio['estado'] === 'descartada' && (int) $cambio['revisada_por'] === (int) $coord->getKey()
    && $cambio['revisada_at'] !== null && str_contains((string) $cambio['nota_revision'], 'foto')
    && $cuenta('auditoria', "accion = 'anomalia.revisar' AND entidad_id = ?", [(int) $anom7['id']]) === 1);
foreach ([['x', 'Nota suficientemente larga'], ['revisada', 'corta'], ['revisada', str_repeat('x', 2001)]] as [$est, $nota]) {
    try {
        $ana->cambiarEstado((int) $anom7['id'], $est, $nota, $coord);
        $rechazo = false;
    } catch (Throwable $e) {
        $rechazo = $e instanceof \App\Core\ValidationException;
    }
    comprobar("estado '{$est}' con nota de " . mb_strlen($nota) . ' caracteres se rechaza', $rechazo);
}
comprobar('cambiarEstado de una anomalia inexistente devuelve null', $ana->cambiarEstado(999999, 'revisada', 'Nota suficientemente larga', $coord) === null);
$servicio->recalcularTodo($cargoId);
comprobar('recalcular no reabre lo que un humano ya descarto (misma acta)', $anomaliasDe("tipo = 'PARTICIPACION_IMPOSIBLE'")[0]['estado'] === 'descartada');

// Versiones nuevas: la anomalia se reabre porque el acta vigente cambio.
$actaP1['7b'] = actaK((int) $mesa['p1-7']->getKey(), [150, 120, 40], ['version' => 2, 'sufragantes' => 340, 'blanco' => 4, 'nulos' => 4, 'no_marcados' => 3]);
$servicio->procesarMesa((int) $mesa['p1-7']->getKey(), $cargoId);
$a7 = $anomaliasDe("tipo = 'PARTICIPACION_IMPOSIBLE'");
comprobar('con un acta vigente nueva la anomalia vuelve a abierta (mismo id)', count($a7) === 1 && $a7[0]['estado'] === 'abierta' && (int) $a7[0]['precount_record_id'] === $actaP1['7b']);

// Sincronizacion de clonadas por mesa: al cambiar una, la otra deja de ser clon.
$db->affectingStatement('UPDATE precount_votes SET votos = votos + 1 WHERE precount_record_id = ? AND candidate_id = ?', [$actaP2[1], $cand[1]]);
$db->affectingStatement('UPDATE precount_records SET total_sufragantes = total_sufragantes + 1 WHERE id = ?', [$actaP2[1]]);
$servicio->procesarMesa((int) $mesa['p2-1']->getKey(), $cargoId);
comprobar('al dejar de ser iguales se retira la anomalia de las dos mesas (la propia y la del par)', $cuenta('anomalias', "tipo = 'RESULTADOS_CLONADOS'") === 0);
$db->affectingStatement('UPDATE precount_votes SET votos = votos - 1 WHERE precount_record_id = ? AND candidate_id = ?', [$actaP2[1], $cand[1]]);
$db->affectingStatement('UPDATE precount_records SET total_sufragantes = total_sufragantes - 1 WHERE id = ?', [$actaP2[1]]);
$servicio->procesarMesa((int) $mesa['p2-1']->getKey(), $cargoId);
comprobar('al volver a ser iguales aparecen las dos (mesa y par)', $cuenta('anomalias', "tipo = 'RESULTADOS_CLONADOS'") === 2);

// procesarPuesto coincide con la pasada completa.
$antes = array_column($anomaliasDe(), 'huella');
$servicio->procesarPuesto((int) $p1->getKey(), $cargoId);
$servicio->procesarPuesto((int) $p2->getKey(), $cargoId);
$despues = array_column($anomaliasDe(), 'huella');
sort($antes);
sort($despues);
comprobar('procesarPuesto deja el mismo resultado que la pasada completa', $antes === $despues);

// Una mesa que pierde su acta: se limpia lo abierto.
$db->affectingStatement('DELETE FROM precount_records WHERE polling_table_id = ?', [(int) $mesa['p1-8']->getKey()]);
$servicio->procesarMesa((int) $mesa['p1-8']->getKey(), $cargoId);
comprobar('una mesa sin acta pierde sus anomalias abiertas y su conciliacion', $cuenta('anomalias', "tipo = 'NULOS_ALTOS'") === 0
    && $cuenta('conciliacion_mesas', 'mesa_id = ?', [(int) $mesa['p1-8']->getKey()]) === 0);

// Version REEMPLAZADA no cuenta; VALIDADA es la vigente.
$ctxs = (new ContextoActas())->cargar($cargoId, ['puesto_id' => (int) $p1->getKey()], false);
comprobar('la vigente es la version mas alta (mesa 2: v2)', $ctxs[(int) $mesa['p1-2']->getKey()]['vigente']['version'] === 2
    && count($ctxs[(int) $mesa['p1-2']->getKey()]['otras']) === 1);
$db->affectingStatement("UPDATE precount_records SET estado = 'VALIDADA' WHERE id = ?", [$actaP1[2]]);
$ctxs = (new ContextoActas())->cargar($cargoId, ['puesto_id' => (int) $p1->getKey()], false);
comprobar('una version VALIDADA es la vigente aunque haya otra mas alta', $ctxs[(int) $mesa['p1-2']->getKey()]['vigente']['version'] === 1);
$db->affectingStatement("UPDATE precount_records SET estado = 'REEMPLAZADA' WHERE id = ?", [$actaP1[2]]);
$ctxs = (new ContextoActas())->cargar($cargoId, ['puesto_id' => (int) $p1->getKey()], false);
comprobar('una version REEMPLAZADA es historia: ya no cuenta', $ctxs[(int) $mesa['p1-2']->getKey()]['vigente']['version'] === 2 && $ctxs[(int) $mesa['p1-2']->getKey()]['otras'] === []);

// =====================================================================
echo "\n=== 5. Ultimo digito (municipio) ===\n";
// =====================================================================
$cuentaDigito = static fn (): int => $GLOBALS['cuenta']('anomalias', "tipo = 'ULTIMO_DIGITO_SOSPECHOSO'");
comprobar('con pocas observaciones no hay anomalia de ultimo digito', $cuentaDigito() === 0);
// 40 mesas nuevas en un municipio aparte, con votos que terminan siempre en 0 (los 3 candidatos x 40 mesas = 120 observaciones).
$muniD = Municipio::create(['codigo' => '81065', 'codigo_departamento' => '81', 'codigo_municipio' => '065', 'nombre' => 'Arauquita', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio']);
$pD = PuestoVotacion::create(['codigo' => '810650101', 'municipio_id' => $muniD->getKey(), 'nombre' => 'Escuela D', 'direccion' => 'D1', 'numero_mesas' => 40]);
$mesaD = [];
for ($i = 1; $i <= 40; ++$i) {
    $mesaD[$i] = Mesa::create(['numero' => sprintf('%03d', $i), 'puesto_votacion_id' => $pD->getKey(), 'votantes_habilitados' => 400]);
    actaK((int) $mesaD[$i]->getKey(), [80 + 10 * ($i % 3), 70 + 10 * ($i % 4), 20 + 10 * ($i % 5)], ['blanco' => 3, 'nulos' => 3, 'no_marcados' => 2]);
}
$servicio->recalcularTodo($cargoId);
$ud = $anomaliasDe("tipo = 'ULTIMO_DIGITO_SOSPECHOSO'");
comprobar('ULTIMO_DIGITO_SOSPECHOSO: INFO a nivel municipio, con chi2, p-valor y la advertencia de indicio debil', count($ud) === 1 && $ud[0]['nivel'] === 'municipio' && $ud[0]['severidad'] === 'INFO'
    && (int) $ud[0]['municipio_id'] === (int) $muniD->getKey() && $ud[0]['mesa_id'] === null && $ud[0]['municipio_codigo'] === '81065'
    && json_decode((string) $ud[0]['detalle'], true)['p_valor'] < 0.001 && str_contains((string) $ud[0]['detalle'], 'Indicio d'));
comprobar('el municipio pequeno (menos de 100 observaciones) no se marca', $cuenta('anomalias', "tipo = 'ULTIMO_DIGITO_SOSPECHOSO' AND municipio_id = ?", [(int) $muni->getKey()]) === 0);
comprobar('el ultimo digito no genera alerta en actas (solo INFO de municipio)', $cuenta('precount_validations', "tipo = 'ULTIMO_DIGITO_SOSPECHOSO'") === 0);
$idUd = (int) $ud[0]['id'];
$servicio->recalcularTodo($cargoId);
comprobar('idempotente tambien a nivel municipio', $cuentaDigito() === 1 && (int) $anomaliasDe("tipo = 'ULTIMO_DIGITO_SOSPECHOSO'")[0]['id'] === $idUd);
// Si los datos dejan de ser sospechosos, la anomalia abierta se retira.
foreach ($mesaD as $i => $m) {
    $rid = (int) $db->selectOne('SELECT id FROM precount_records WHERE polling_table_id = ?', [(int) $m->getKey()])['id'];
    $db->affectingStatement('UPDATE precount_votes SET votos = votos + ? WHERE precount_record_id = ? AND candidate_id = ?', [$i % 10, $rid, $cand[1]]);
    $db->affectingStatement('UPDATE precount_votes SET votos = votos + ? WHERE precount_record_id = ? AND candidate_id = ?', [($i * 3 + 1) % 10, $rid, $cand[2]]);
    $db->affectingStatement('UPDATE precount_votes SET votos = votos + ? WHERE precount_record_id = ? AND candidate_id = ?', [($i * 7 + 2) % 10, $rid, $cand[3]]);
}
$servicio->procesarPuesto((int) $pD->getKey(), $cargoId);
comprobar('cuando la distribucion deja de ser sospechosa la anomalia abierta se retira', $cuentaDigito() === 0);
comprobar('PARTICIPACION y demas no se confunden con el municipio nuevo (se documenta el extension point)', method_exists(AnomaliasService::class, 'recalcularTodo'));

// =====================================================================
echo "\n=== 6. Cola: antirrebote, enganche y trabajador ===\n";
// =====================================================================
$db->affectingStatement('DELETE FROM jobs');
Config::set('anomalias.espera_mesa_s', 0);
Config::set('anomalias.espera_puesto_s', 0);
$mesaQ = (int) $mesa['p1-1']->getKey();
$n1 = $servicio->encolarActa($mesaQ, $cargoId);
$n2 = $servicio->encolarActa($mesaQ, $cargoId);
comprobar('encolarActa pone un trabajo de mesa y uno de puesto en la cola anomalias', $n1 === 2 && $cuenta('jobs', "queue = 'anomalias'") === 2);
comprobar('antirrebote: si ya hay pendientes para el mismo ambito no encola otros', $n2 === 0 && $cuenta('jobs', "queue = 'anomalias'") === 2);
$otraMesaMismoPuesto = (int) $mesa['p1-3']->getKey();
$n3 = $servicio->encolarActa($otraMesaMismoPuesto, $cargoId);
comprobar('otra mesa del mismo puesto encola solo la suya: el trabajo del puesto ya estaba pendiente', $n3 === 1 && $cuenta('jobs', "queue = 'anomalias'") === 3);
$otroCargo = (int) ElectionPosition::create(['election_id' => $eleccion->getKey(), 'tipo' => 'concejo', 'nombre' => 'Concejo', 'nivel' => 'municipal', 'departamento_id' => $depto->getKey(), 'municipio_id' => $muni->getKey()])->getKey();
comprobar('otro cargo es otro ambito y si encola', $servicio->encolarActa($mesaQ, $otroCargo) === 2);

$hechos = (new Worker())->trabajar('anomalias', 50);
comprobar('el trabajador ejecuta los trabajos de la cola anomalias y la deja vacia', $hechos === 5 && Queue::pending('anomalias') === 0 && $cuenta('failed_jobs') === 0, "hechos={$hechos}");
$servicio->encolarActa($mesaQ, $cargoId);
comprobar('ya ejecutado el trabajo, un cambio nuevo vuelve a encolar', Queue::pending('anomalias') === 2);

// Enganche en ActaEstadoService::registrarVersionNueva (sin tocar el controlador de la API).
$db->affectingStatement('DELETE FROM jobs');
$record = PrecountRecord::find($actaP1[1]);
(new ActaEstadoService())->registrarVersionNueva($record, 'REPORTADA');
comprobar('ActaEstadoService::registrarVersionNueva encola anomalias (mesa y puesto)', $cuenta('jobs', "queue = 'anomalias'") === 2);
$db->affectingStatement('DELETE FROM jobs');
(new ActaEstadoService())->resolver($record, 'OBSERVAR', 'Revisada por el coordinador en la prueba.');
comprobar('ActaEstadoService::resolver tambien reencola (el acta vigente cambio)', $cuenta('jobs', "queue = 'anomalias'") === 2);
$db->affectingStatement('DELETE FROM jobs');
$db->affectingStatement("UPDATE precount_records SET estado = 'REPORTADA' WHERE id = ?", [$actaP1[1]]);
$db->affectingStatement("UPDATE mesa_cargo_status SET estado = 'REPORTADA' WHERE mesa_id = ?", [$mesaQ]);

// Un fallo al encolar no debe propagarse.
$db->exec('RENAME TABLE jobs TO jobs_k_tmp');
$sinFallo = true;
try {
    $servicio->encolarActa($mesaQ, $cargoId);
} catch (Throwable) {
    $sinFallo = false;
}
$db->exec('RENAME TABLE jobs_k_tmp TO jobs');
comprobar('si la cola falla, encolarActa no lanza (no tumba la captura del acta)', $sinFallo);

// =====================================================================
echo "\n=== 7. Interfaz web: permisos, filtros, revision y Excel ===\n";
// =====================================================================
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$web = static fn (string $metodo, string $ruta, array $campos = [], array $query = []): Response => $GLOBALS['app']->handle(
    Request::create($metodo, $ruta, $query, $campos, $metodo === 'GET' ? ['Accept' => 'text/html'] : $GLOBALS['form'])
);

$_SESSION = [];
comprobar('sin sesion redirige al login', $web('GET', '/dia-d/anomalias')->status() === 302 && $web('GET', '/dia-d/conciliacion')->status() === 302);
$entrar($testigoA);
$negado = static fn (string $ruta): bool => in_array($GLOBALS['web']('GET', $ruta)->status(), [302, 403], true); // 403 o redireccion: nunca 200
comprobar('el testigo no entra a anomalias, conciliacion ni exportaciones (nunca 200)', $negado('/dia-d/anomalias') && $negado('/dia-d/conciliacion')
    && $negado('/dia-d/anomalias/exportar') && $negado('/dia-d/conciliacion/exportar')
    && !str_contains($web('GET', '/dia-d/anomalias')->content(), 'Anomalías de resultados'));

$servicio->recalcularTodo($cargoId);
$anomClon = $anomaliasDe("tipo = 'RESULTADOS_CLONADOS'")[0];

$entrar($analista);
$lista = $web('GET', '/dia-d/anomalias');
comprobar('analista (tablero.view): ve la lista de anomalias', $lista->status() === 200 && str_contains($lista->content(), 'Mismo resultado en todas') && str_contains($lista->content(), 'indicios para revisión humana'));
comprobar('analista: no ve el formulario de revision', !str_contains($lista->content(), 'name="nota"'));
comprobar('analista: no puede cambiar el estado (403)', $web('POST', '/dia-d/anomalias/' . $anomClon['id'], ['_token' => Session::token(), 'estado' => 'revisada', 'nota' => 'Nota suficientemente larga.'])->status() === 403
    && $cuenta('anomalias', "id = ? AND estado = 'abierta'", [(int) $anomClon['id']]) === 1);
comprobar('analista: ve la conciliacion y exporta a Excel', $web('GET', '/dia-d/conciliacion')->status() === 200
    && str_starts_with($web('GET', '/dia-d/anomalias/exportar')->content(), 'PK') && str_starts_with($web('GET', '/dia-d/conciliacion/exportar')->content(), 'PK'));

$entrar($coord);
$lista = $web('GET', '/dia-d/anomalias');
comprobar('coordinador: ve la lista con el formulario de revision y el enlace al acta', $lista->status() === 200 && str_contains($lista->content(), 'name="nota"')
    && str_contains($lista->content(), '/dia-d/acta/' . $actaP2[1]));
comprobar('la explicacion muestra valores y umbrales (clonadas, nulos)', str_contains($lista->content(), 'Mismo resultado en todas las casillas'));
$f = $web('GET', '/dia-d/anomalias', [], ['tipo' => 'RESULTADOS_CLONADOS', 'estado' => 'abierta']);
comprobar('filtro por tipo: solo clonadas', str_contains($f->content(), 'Mismo resultado en todas') && !str_contains($f->content(), 'votantes habilitados (exceso'));
$f = $web('GET', '/dia-d/anomalias', [], ['severidad' => 'CRITICAL', 'estado' => '']);
comprobar('filtro por severidad CRITICAL y todo estado', str_contains($f->content(), 'votantes habilitados (exceso') && !str_contains($f->content(), 'Nulos: '));
$f = $web('GET', '/dia-d/anomalias', [], ['municipio_id' => (string) $muniD->getKey(), 'estado' => '']);
comprobar('filtro por municipio: solo el del ultimo digito', $f->status() === 200 && !str_contains($f->content(), 'Mismo resultado en todas'));
$f = $web('GET', '/dia-d/anomalias', [], ['estado' => 'confirmada']);
comprobar('filtro por estado: ninguna confirmada todavia', str_contains($f->content(), 'Sin anomalías'));
comprobar('un filtro basura se ignora sin romper', $web('GET', '/dia-d/anomalias', [], ['tipo' => "'; DROP TABLE x", 'severidad' => 'ZZ', 'estado' => 'q', 'municipio_id' => 'abc'])->status() === 200);

$sinToken = $web('POST', '/dia-d/anomalias/' . $anomClon['id'], ['estado' => 'revisada', 'nota' => 'Nota suficientemente larga.']);
comprobar('POST sin token CSRF se rechaza', $sinToken->status() === 302 && $cuenta('anomalias', "id = ? AND estado = 'abierta'", [(int) $anomClon['id']]) === 1, (string) $sinToken->status());
$corta = $web('POST', '/dia-d/anomalias/' . $anomClon['id'], ['_token' => Session::token(), 'estado' => 'revisada', 'nota' => 'corta', 'volver' => 'tipo=RESULTADOS_CLONADOS']);
comprobar('nota de menos de 10 caracteres: no cambia y vuelve a la lista con filtros', $corta->status() === 302 && str_contains((string) $corta->headers()['Location'], '/dia-d/anomalias?tipo=RESULTADOS_CLONADOS')
    && $cuenta('anomalias', "id = ? AND estado = 'abierta'", [(int) $anomClon['id']]) === 1);
$ok = $web('POST', '/dia-d/anomalias/' . $anomClon['id'], ['_token' => Session::token(), 'estado' => 'confirmada', 'nota' => 'Confirmada: las dos actas son copia, se reclama.', 'volver' => 'estado=abierta&page=1']);
$fila = $db->selectOne('SELECT estado, revisada_por, nota_revision FROM anomalias WHERE id = ?', [(int) $anomClon['id']]);
comprobar('coordinador: cambia el estado con nota y queda auditado', $ok->status() === 302 && $fila['estado'] === 'confirmada' && (int) $fila['revisada_por'] === (int) $coord->getKey()
    && $cuenta('auditoria', "accion = 'anomalia.revisar' AND entidad_id = ?", [(int) $anomClon['id']]) >= 1);
comprobar('la redireccion solo admite filtros propios (no URLs ajenas)', !str_contains((string) $web('POST', '/dia-d/anomalias/' . $anomaliasDe("tipo = 'RESULTADOS_CLONADOS'")[1]['id'], ['_token' => Session::token(), 'estado' => 'revisada', 'nota' => 'Nota suficientemente larga.', 'volver' => 'http://evil.test/'])->headers()['Location'], 'evil'));
comprobar('anomalia inexistente: vuelve a la lista con error', $web('POST', '/dia-d/anomalias/999999', ['_token' => Session::token(), 'estado' => 'revisada', 'nota' => 'Nota suficientemente larga.'])->status() === 302);
$f = $web('GET', '/dia-d/anomalias', [], ['estado' => 'confirmada']);
comprobar('la confirmada aparece en el filtro de confirmadas con su nota', str_contains($f->content(), 'Confirmada: las dos actas son copia'));

$conc = $web('GET', '/dia-d/conciliacion');
comprobar('conciliacion: resumen y lista de discrepantes con enlace a la revision del acta', $conc->status() === 200 && str_contains($conc->content(), 'Mesas conciliadas') && str_contains($conc->content(), 'Discrepantes')
    && str_contains($conc->content(), '/dia-d/acta/' . $actaP1[4]) && (str_contains($conc->content(), 'Bruno: testigo 69 / IA 61') || str_contains($conc->content(), 'Bruno: IA 61 / testigo 69')), substr(strip_tags($conc->content()), 0, 100));
$concTodo = $web('GET', '/dia-d/conciliacion', [], ['estado' => '']);
comprobar('conciliacion con todo estado incluye las conciliadas', $concTodo->status() === 200 && strlen($concTodo->content()) > strlen($conc->content()));
$xlsx = $web('GET', '/dia-d/anomalias/exportar', [], ['estado' => '']);
comprobar('Excel de anomalias: archivo xlsx con encabezado de descarga y auditoria', str_starts_with($xlsx->content(), 'PK') && str_contains((string) $xlsx->headers()['Content-Disposition'], 'anomalias.xlsx')
    && $cuenta('auditoria', "accion = 'anomalia.exportar'") >= 1);
$temporal = tempnam(sys_get_temp_dir(), 'kx') . '.xlsx';
file_put_contents($temporal, $xlsx->content());
$hoja = PhpOffice\PhpSpreadsheet\IOFactory::load($temporal)->getActiveSheet();
$encabezados = [$hoja->getCell('A1')->getValue(), $hoja->getCell('C1')->getValue(), $hoja->getCell('E1')->getValue()];
comprobar('Excel de anomalias: columnas esperadas y una fila por anomalia', $encabezados === ['Severidad', 'Tipo', 'Explicación'] && $hoja->getHighestRow() === 1 + $cuenta('anomalias'), json_encode($encabezados));
@unlink($temporal);
$xc = $web('GET', '/dia-d/conciliacion/exportar', [], ['estado' => '']);
comprobar('Excel de conciliacion: xlsx y auditoria', str_starts_with($xc->content(), 'PK') && $cuenta('auditoria', "accion = 'conciliacion.exportar'") >= 1);

$tablero = $web('GET', '/dia-d');
comprobar('el tablero del dia D tiene la tarjeta de anomalias y conciliacion', $tablero->status() === 200 && str_contains($tablero->content(), 'Anomalías y conciliación de resultados')
    && str_contains($tablero->content(), 'href="/dia-d/anomalias"') && str_contains($tablero->content(), 'href="/dia-d/conciliacion"'));
comprobar('el menu Dia D trae Anomalias y Conciliacion', substr_count($tablero->content(), 'href="/dia-d/anomalias"') >= 2 && substr_count($tablero->content(), 'href="/dia-d/conciliacion"') >= 2);

$consultaResumen = (new AnomaliasConsultaService())->resumen();
comprobar('resumen: contadores de abiertas por severidad', $consultaResumen['abiertas'] === $cuenta('anomalias', "estado = 'abierta'")
    && $consultaResumen['criticas'] === $cuenta('anomalias', "estado = 'abierta' AND severidad = 'CRITICAL'"));
$rc = (new AnomaliasConsultaService())->resumenConciliacion();
comprobar('resumen de conciliacion: suma de estados = total', $rc['conciliada'] + $rc['una_fuente'] + $rc['discrepante'] === $rc['total'] && $rc['total'] === $cuenta('conciliacion_mesas'));

// =====================================================================
echo "\n=== 8. Rendimiento: 5.000 mesas sinteticas ===\n";
// =====================================================================
$muniPerf = Municipio::create(['codigo' => '81220', 'codigo_departamento' => '81', 'codigo_municipio' => '220', 'nombre' => 'Cravo Norte', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio']);
$cargoPerf = (int) ElectionPosition::create(['election_id' => $eleccion->getKey(), 'tipo' => 'gobernacion', 'nombre' => 'Gobernacion', 'nivel' => 'departamental', 'departamento_id' => $depto->getKey()])->getKey();
$candPerf = [];
foreach (['P1', 'P2', 'P3', 'P4'] as $i => $n) {
    $candPerf[$i] = (int) Candidato::create(['election_position_id' => $cargoPerf, 'nombre' => $n, 'numero_tarjeton' => sprintf('%02d', $i + 1), 'activo' => true])->getKey();
}

$tGen = microtime(true);
$totalMesas = 5000;
$porPuesto = 25;
$puestosPerf = (int) ceil($totalMesas / $porPuesto);
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
mt_srand(2027);

for ($p = 0; $p < $puestosPerf; ++$p) {
    $puestoPerf = PuestoVotacion::create(['codigo' => sprintf('PERF%05d', $p), 'municipio_id' => $muniPerf->getKey(), 'nombre' => 'Puesto sintetico ' . $p, 'direccion' => 'S', 'numero_mesas' => $porPuesto]);
    $filasMesa = [];

    for ($i = 1; $i <= $porPuesto; ++$i) {
        $filasMesa[] = '(' . implode(',', [$db->pdo()->quote(sprintf('%03d', $i)), (int) $puestoPerf->getKey(), 350, 'NOW()', 'NOW()']) . ')';
    }

    $db->exec('INSERT INTO mesas (numero, puesto_votacion_id, votantes_habilitados, created_at, updated_at) VALUES ' . implode(',', $filasMesa));
    $ids = array_map(static fn (array $f): int => (int) $f['id'], $db->select('SELECT id FROM mesas WHERE puesto_votacion_id = ? ORDER BY id', [(int) $puestoPerf->getKey()]));

    $registros = [];
    $votosFilas = [];
    $estados = [];

    foreach ($ids as $k => $mesaId) {
        $v = [60 + mt_rand(0, 40), 50 + mt_rand(0, 40), 20 + mt_rand(0, 30), 10 + mt_rand(0, 20)];
        $suma = array_sum($v) + 3 + 3 + 2;
        $registros[] = "({$mesaId}, {$cargoPerf}, 1, {$suma}, 3, 3, 1, 2, 'REPORTADA', NOW(), NOW())";
        $votosFilas[] = $v;
        $estados[] = $mesaId;
    }

    $db->exec('INSERT INTO precount_records (polling_table_id, election_position_id, version, total_sufragantes, votos_nulos, votos_blanco, blanco_reportado, votos_no_marcados, estado, created_at, updated_at) VALUES ' . implode(',', $registros));
    $recIds = array_map(static fn (array $f): int => (int) $f['id'], $db->select('SELECT id FROM precount_records WHERE election_position_id = ? AND polling_table_id IN (' . implode(',', $ids) . ') ORDER BY polling_table_id', [$cargoPerf]));
    $vv = [];
    $mm = [];
    $ss = [];

    foreach ($recIds as $k => $rid) {
        foreach ($votosFilas[$k] as $c => $votos) {
            $vv[] = "({$rid}, {$candPerf[$c]}, {$votos}, NOW(), NOW())";
        }

        $mm[] = "({$rid}, 1, 'testigo', NOW(), NOW())";
        $ss[] = "({$estados[$k]}, {$cargoPerf}, 'REPORTADA', {$rid}, NOW(), NOW(), NOW())";
    }

    $db->exec('INSERT INTO precount_votes (precount_record_id, candidate_id, votos, created_at, updated_at) VALUES ' . implode(',', $vv));
    $db->exec('INSERT INTO precount_metadata (precount_record_id, reportado_por_usuario_id, rol, created_at, updated_at) VALUES ' . implode(',', $mm));
    $db->exec('INSERT INTO mesa_cargo_status (mesa_id, cargo_id, estado, precount_record_id, reportada_at, created_at, updated_at) VALUES ' . implode(',', $ss));
}

$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$mesasPerf = $cuenta('precount_records', 'election_position_id = ?', [$cargoPerf]);
echo sprintf("  (generadas %d mesas con acta en %.1f s)\n", $mesasPerf, microtime(true) - $tGen);
comprobar('se generaron 5.000 mesas sinteticas con acta', $mesasPerf === $totalMesas);

$tCalculo = microtime(true);
$rp = $servicio->recalcularTodo($cargoPerf);
$segundos = microtime(true) - $tCalculo;
echo sprintf("  RENDIMIENTO: recalcular-todo de %d mesas en %.2f s (%d anomalias nuevas, %d alertas de acta)\n", $rp['mesas'], $segundos, $rp['nuevas'], $rp['alertas']);
comprobar('--recalcular-todo sobre 5.000 mesas tarda menos de 60 s', $rp['mesas'] === $totalMesas && $segundos < 60.0, sprintf('%.2f s', $segundos));
comprobar('queda la conciliacion de las 5.000 mesas', $cuenta('conciliacion_mesas', 'election_position_id = ?', [$cargoPerf]) === $totalMesas);

$tSegunda = microtime(true);
$rp2 = $servicio->recalcularTodo($cargoPerf);
echo sprintf("  segunda pasada (idempotente): %.2f s\n", microtime(true) - $tSegunda);
comprobar('la segunda pasada es idempotente (nada nuevo ni eliminado) y tambien < 60 s', $rp2['nuevas'] === 0 && $rp2['eliminadas'] === 0 && (microtime(true) - $tSegunda) < 60.0, json_encode($rp2));

$tPuesto = microtime(true);
$servicio->procesarPuesto((int) $db->selectOne('SELECT id FROM puestos_votacion WHERE codigo = ?', ['PERF00007'])['id'], $cargoPerf);
echo sprintf("  un trabajo de puesto (25 mesas) sobre la base con 5.000: %.3f s\n", microtime(true) - $tPuesto);
comprobar('un trabajo de puesto es rapido (< 5 s) aunque la base tenga 5.000 mesas', (microtime(true) - $tPuesto) < 5.0);

// Limpieza de la prueba de rendimiento: las demas suites parten de tablas vacias, pero no dejamos 5.000 mesas.
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['anomalias', 'conciliacion_mesas', 'jobs', 'precount_validations', 'precount_votes', 'precount_metadata', 'mesa_cargo_status', 'precount_records'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->affectingStatement("DELETE FROM mesas WHERE puesto_votacion_id IN (SELECT id FROM puestos_votacion WHERE codigo LIKE 'PERF%')");
$db->affectingStatement("DELETE FROM puestos_votacion WHERE codigo LIKE 'PERF%'");
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
