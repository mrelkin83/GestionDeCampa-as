<?php

declare(strict_types=1);

/**
 * Fase J: resiliencia de la cola 'ia' cuando el proveedor de IA esta caido (503).
 *
 * Con el lector simulado (ninguna llamada a la API real) se comprueba de punta a punta,
 * pasando por el Worker y la tabla jobs:
 *   - el acta del testigo se acepta y su estado no cambia aunque la IA este caida;
 *   - la lectura queda pendiente y el trabajo se reprograma con espera, sin gastar los
 *     intentos del Worker ni martillar al proveedor caido;
 *   - una cola caida no bloquea a las demas (default, mensajes);
 *   - un trabajo reprogramado no estorba a los que si pueden ejecutarse;
 *   - al volver el proveedor, todas las lecturas pendientes se procesan;
 *   - pasadas mas de 6 h de caida la lectura queda fallida con aviso de revision humana;
 *   - un trabajo reservado por otro proceso no frena la pasada y, si ese proceso muere, se recupera.
 *     (La carrera real entre procesos, reclamar() reintentando, se midio con 4 procesos: ver
 *     docs/PRUEBAS-CARGA-Y-RECUPERACION.md.)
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
use App\Core\Queue;
use App\Core\Worker;
use App\Models\Candidato;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountEvidence;
use App\Models\PrecountLecturaIa;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PrecountVote;
use App\Models\PuestoVotacion;
use App\Services\ActaImagenService;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LectorE14Exception;
use App\Services\E14\LecturaActaService;

$app = App::boot($base);
$db = Database::connection();
Config::set('app.env', 'local');

$directorioActas = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actas-resil-test-' . bin2hex(random_bytes(4));
mkdir($directorioActas, 0775, true);
Config::set('app.actas_path', $directorioActas);

register_shutdown_function(static function () use ($directorioActas): void {
    foreach (glob($directorioActas . '/*') ?: [] as $archivo) {
        @unlink($archivo);
    }

    @rmdir($directorioActas);
});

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

// ---------------------------------------------------------------------
// Datos
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia',
    'precount_evidence', 'precount_votes', 'precount_records', 'mesa_cargo_status',
    'candidates', 'election_positions', 'elections', 'jobs',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$depto = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$bogota = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);
$puesto = PuestoVotacion::create(['codigo' => 'PV-001', 'municipio_id' => $bogota->getKey(), 'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 12]);
$mesas = [];
foreach (range(1, 12) as $n) {
    $mesas[$n] = Mesa::create(['numero' => str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
}
$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Elecciones 2027', 'activa' => true]);
$alcaldia = ElectionPosition::create(['election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Bogota', 'nivel' => 'municipal']);
$idCargo = (int) $alcaldia->getKey();
$idA = (int) Candidato::create(['election_position_id' => $idCargo, 'nombre' => 'Ana', 'partido_politico' => 'P1', 'numero_tarjeton' => '01', 'activo' => true])->getKey();
$idB = (int) Candidato::create(['election_position_id' => $idCargo, 'nombre' => 'Bruno', 'partido_politico' => 'P2', 'numero_tarjeton' => '02', 'activo' => true])->getKey();
$idC = (int) Candidato::create(['election_position_id' => $idCargo, 'nombre' => 'Carlos', 'partido_politico' => 'P3', 'numero_tarjeton' => '03', 'activo' => true])->getKey();

function imagenPng(): string
{
    $im = imagecreatetruecolor(8, 6);
    imagefill($im, 0, 0, (int) imagecolorallocate($im, 200, 200, 200));
    ob_start();
    imagepng($im);
    $datos = (string) ob_get_clean();
    imagedestroy($im);

    return $datos;
}

$siguienteMesa = 0;

/** @return array{0: PrecountRecord, 1: PrecountEvidence} acta 200/100/50 + 30 nulos + 20 no marcados = 400 */
function nuevaActa(): array
{
    global $mesas, $idCargo, $idA, $idB, $idC, $siguienteMesa;

    $mesa = $mesas[++$siguienteMesa];
    $record = PrecountRecord::create([
        'polling_table_id' => $mesa->getKey(), 'election_position_id' => $idCargo,
        'version' => PrecountRecord::siguienteVersion((int) $mesa->getKey(), $idCargo),
        'total_sufragantes' => 400, 'votos_nulos' => 30, 'votos_no_marcados' => 20, 'estado' => 'REPORTADA',
    ]);

    foreach ([$idA => 200, $idB => 100, $idC => 50] as $candidato => $votos) {
        PrecountVote::create(['precount_record_id' => $record->getKey(), 'candidate_id' => $candidato, 'votos' => $votos]);
    }

    return [$record, (new ActaImagenService())->guardar((int) $record->getKey(), base64_encode(imagenPng()))];
}

/** Lectura que coincide con lo digitado de nuevaActa(): sin alertas. */
function lecturaOk(): array
{
    global $idA, $idB, $idC;

    return [
        'encabezado' => ['departamento' => 'CUNDINAMARCA', 'municipio' => 'BOGOTA D.C.', 'zona' => '01', 'puesto' => 'Colegio Nacional', 'mesa' => '001'],
        'corporacion' => 'ALCALDIA',
        'totales' => ['sufragantes_e11' => 400, 'votos_urna' => 400, 'votos_incinerados' => 0, 'votos_blanco' => 0, 'votos_nulos' => 30, 'votos_no_marcados' => 20, 'suma_total' => 400],
        'resultados' => [
            ['candidate_id' => $idA, 'votos' => 200, 'legible' => true],
            ['candidate_id' => $idB, 'votos' => 100, 'legible' => true],
            ['candidate_id' => $idC, 'votos' => 50, 'legible' => true],
        ],
        'enmendaduras' => ['presentes' => false, 'detalle' => null],
        'firmas_jurados' => 6, 'dudosas' => [], 'legibilidad' => 'buena', 'observaciones' => null,
    ];
}

/** El proveedor esta caido: lo que lanza la cadena de respaldo cuando TODOS fallan. */
function caida(): LectorE14Exception
{
    return new LectorE14Exception('Todos los proveedores de IA fallaron: 503 Service Unavailable', true, null, null, false, 503, false, true);
}

$jobsDe = static fn (string $cola): array => $db->select('SELECT `id`, `attempts`, `available_at`, `reserved_at` FROM `jobs` WHERE `queue` = ? ORDER BY `id`', [$cola]);
$ahoraTs = static fn (): int => time();

// =====================================================================
echo "=== 1. Proveedor caido (503): el acta se acepta y la lectura queda pendiente ===\n";

[$record1, $ev1] = nuevaActa();
$estadoAntes = (string) PrecountRecord::find((int) $record1->getKey())->getAttribute('estado');
$lector = new FakeLectorE14(caida());
$worker = new Worker(lecturaActas: new LecturaActaService($lector));
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $ev1->getKey()], 'ia');
$hechos = $worker->trabajar('ia');

$lectura1 = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $ev1->getKey())->first();
comprobar('el Worker intento la lectura una vez', $hechos === 1 && $lector->llamadas === 1, "{$hechos} trabajos, {$lector->llamadas} llamadas");
comprobar('la lectura queda pendiente (no fallida) con el motivo guardado', $lectura1?->getAttribute('estado') === 'pendiente'
    && str_contains((string) $lectura1->getAttribute('error'), 'no disponibles'), (string) $lectura1?->getAttribute('estado'));
comprobar('el acta del testigo sigue aceptada y sin tocar', PrecountRecord::find((int) $record1->getKey())->getAttribute('estado') === $estadoAntes);
comprobar('no se crea ninguna alerta ACTA_ILEGIBLE por una caida del proveedor', PrecountValidation::where('precount_validations.precount_record_id', '=', $record1->getKey())->count() === 0);

$pendientes = $jobsDe('ia');
$espera = (int) (Config::get('ia_resiliencia.caida_total.reencolar_segundos', 120));
comprobar('queda exactamente un trabajo en la cola, nuevo (0 intentos gastados) y sin reservar', count($pendientes) === 1 && (int) $pendientes[0]['attempts'] === 0 && $pendientes[0]['reserved_at'] === null, json_encode($pendientes));
comprobar("y reprogramado con ~{$espera} s de espera (backoff de la caida)", count($pendientes) === 1 && (int) $pendientes[0]['available_at'] - $ahoraTs() >= max(10, $espera) - 5, (string) ((int) ($pendientes[0]['available_at'] ?? 0) - $ahoraTs()));

$worker->trabajar('ia');
comprobar('otra pasada inmediata NO vuelve a llamar al proveedor caido', $lector->llamadas === 1, (string) $lector->llamadas);

// =====================================================================
echo "=== 2. Una cola de IA caida no bloquea las demas ni a los trabajos que si pueden correr ===\n";

[$record2, $ev2] = nuevaActa();
[$record3, $ev3] = nuevaActa();
Queue::push('preconteo:recalcular-agregados', ['record_id' => (int) $record2->getKey()], 'default');
Queue::push('preconteo:recalcular-agregados', ['record_id' => (int) $record3->getKey()], 'default');
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $ev2->getKey()], 'ia');
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $ev3->getKey()], 'ia');
$hechosIa = $worker->trabajar('ia');
$hechosDefault = (new Worker())->trabajar('default');
comprobar('mientras la IA esta caida la cola default se procesa completa', $hechosDefault === 2 && Queue::pending('default') === 0, "{$hechosDefault} trabajos");
comprobar('la cola ia atendio las 2 lecturas nuevas (cada una se reprograma) y no se atasco con la vieja', $hechosIa === 2, (string) $hechosIa);
comprobar('hay 3 lecturas pendientes esperando al proveedor, cada una con un solo trabajo', count($jobsDe('ia')) === 3
    && PrecountLecturaIa::where('precount_lecturas_ia.estado', '=', 'pendiente')->count() === 3);

// =====================================================================
echo "=== 3. Vuelve el proveedor: todas las lecturas pendientes se procesan ===\n";

$lector->programar(lecturaOk());
$db->affectingStatement("UPDATE `jobs` SET `available_at` = 0 WHERE `queue` = 'ia'");
$hechos = $worker->trabajar('ia');
$completadas = PrecountLecturaIa::where('precount_lecturas_ia.estado', '=', 'completada')->count();
comprobar('las 3 lecturas se completan', $hechos === 3 && $completadas === 3, "{$hechos} trabajos, {$completadas} completadas");
comprobar('la cola ia queda vacia y no quedan lecturas pendientes', Queue::pending('ia') === 0 && PrecountLecturaIa::where('precount_lecturas_ia.estado', '=', 'pendiente')->count() === 0);
comprobar('cada acta tiene una sola lectura (sin duplicados por los reintentos)', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `precount_lecturas_ia`')['n'] === 3);

// =====================================================================
echo "=== 4. Caida de mas de 6 horas: fallida y revision humana ===\n";

[$record4, $ev4] = nuevaActa();
$lector->programar(caida());
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $ev4->getKey()], 'ia');
$worker->trabajar('ia');
$db->affectingStatement('UPDATE `precount_lecturas_ia` SET `created_at` = DATE_SUB(NOW(), INTERVAL 7 HOUR) WHERE `precount_evidence_id` = ?', [$ev4->getKey()]);
$db->affectingStatement("UPDATE `jobs` SET `available_at` = 0 WHERE `queue` = 'ia'");
$worker->trabajar('ia');
$l4 = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $ev4->getKey())->first();
$tipos4 = array_map(static fn ($v): string => (string) $v->getAttribute('tipo'), PrecountValidation::where('precount_validations.precount_record_id', '=', $record4->getKey())->get());
comprobar('la lectura queda fallida con la alerta ACTA_ILEGIBLE para coordinacion', $l4?->getAttribute('estado') === 'fallida' && in_array('ACTA_ILEGIBLE', $tipos4, true), (string) $l4?->getAttribute('estado'));
comprobar('y el trabajo ya no se reencola', Queue::pending('ia') === 0);

// =====================================================================
echo "=== 5. Trabajos reservados por otro proceso: no se tocan y se recuperan si caducan ===\n";

$db->affectingStatement('DELETE FROM `jobs`');
$ids = [];
foreach (range(1, 6) as $i) {
    $ids[] = Queue::push('preconteo:recalcular-agregados', ['record_id' => 0], 'prueba');
}
// Simula la carrera: el primero ya fue reservado por otro proceso entre el SELECT y el UPDATE.
// El Worker lo ve libre en su SELECT solo si nadie lo reservo, asi que se emula con un trabajo
// reservado recientemente (otro proceso lo esta ejecutando): no debe frenar a los demas.
$db->affectingStatement('UPDATE `jobs` SET `reserved_at` = ? WHERE `id` = ?', [time(), $ids[0]]);
$hechos = (new Worker())->trabajar('prueba');
$quedan = static fn (): int => (int) $db->selectOne("SELECT COUNT(*) AS n FROM `jobs` WHERE `queue` = 'prueba'")['n'];
comprobar('procesa los 5 libres y deja el reservado por el otro proceso', $hechos === 5 && $quedan() === 1, "{$hechos} trabajos, {$quedan()} en la tabla");
$db->affectingStatement('UPDATE `jobs` SET `reserved_at` = ? WHERE `id` = ?', [time() - Worker::RESERVA_CADUCA - 5, $ids[0]]);
$hechos = (new Worker())->trabajar('prueba');
comprobar('si el otro proceso murio, la reserva caduca y el trabajo se recupera', $hechos === 1 && $quedan() === 0, (string) $hechos);

// Limpieza: deja la base como la dejan las migraciones.
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['precount_validations', 'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records', 'mesa_cargo_status', 'jobs'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
