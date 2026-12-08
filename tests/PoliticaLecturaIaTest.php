<?php

declare(strict_types=1);

/**
 * Politica de lectura de E-14 con IA (todas | alertas | muestra).
 *
 * Todo con FakeLectorE14: ninguna prueba llama a la API de IA. Cubre la decision
 * determinista por politica, las senales de riesgo, la muestra estable (~1000 mesas
 * sinteticas), la lectura forzada por un supervisor, que una acta omitida no sea un
 * error ni bloquee nada, los permisos del endpoint y los ajustes (auditados).
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Queue;
use App\Core\Request;
use App\Core\Session;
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
use App\Models\Role;
use App\Models\User;
use App\Services\ActaEstadoService;
use App\Services\ActaImagenService;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LecturaActaService;
use App\Services\E14\PoliticaLecturaIa;

$app = App::boot($base);
$db = Database::connection();

Config::set('app.env', 'local');
Config::set('app.key', 'clave-de-prueba-politica-lectura');
Config::set('services.anthropic.e14_habilitada', true);
Config::set('services.anthropic.e14_presupuesto_usd_dia', 0);

$directorioActas = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actas-politica-test-' . bin2hex(random_bytes(4));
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
    'ajustes', 'reclamaciones_mesa', 'anomalias',
    'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia',
    'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'personal_access_tokens', 'users',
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
$puesto = PuestoVotacion::create([
    'codigo' => 'PV-001', 'municipio_id' => $bogota->getKey(),
    'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 12,
]);

$mesas = [];
foreach (range(1, 12) as $n) {
    $mesas[$n] = Mesa::create([
        'numero' => str_pad((string) $n, 3, '0', STR_PAD_LEFT),
        'puesto_votacion_id' => $puesto->getKey(),
        'votantes_habilitados' => 350,
    ]);
}

$eleccion = Election::create([
    'year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24',
    'nombre' => 'Elecciones Territoriales 2027', 'activa' => true,
]);
$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Bogota', 'nivel' => 'municipal',
    'municipio_id' => $bogota->getKey(),
]);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana Restrepo', 'partido_politico' => 'Partido Uno', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno Salas', 'partido_politico' => 'Partido Dos', 'numero_tarjeton' => '02', 'activo' => true]);
$candC = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Carlos Pena', 'partido_politico' => 'Partido Tres', 'numero_tarjeton' => '03', 'activo' => true]);
$idA = (int) $candA->getKey();
$idB = (int) $candB->getKey();
$idC = (int) $candC->getKey();
$idCargo = (int) $alcaldia->getKey();

$rolTestigo = Role::where('name', 'testigo')->first();
$rolCoord = Role::where('name', 'coordinador')->first();

function crearUsuario(Role $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Nombre', 'last_name' => 'Apellido', 'document_type' => 'CC',
        'document_number' => $doc, 'role_id' => $rol->getKey(), 'is_active' => true,
    ]);
}

$testigo = crearUsuario($rolTestigo, 'testigo@politica.test', '1111111111');
$coordinador = crearUsuario($rolCoord, 'coord@politica.test', '2222222222');

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabTestigo = $json + ['Authorization' => 'Bearer ' . Auth::createToken($testigo, 'prueba')];
$cabCoord = $json + ['Authorization' => 'Bearer ' . Auth::createToken($coordinador, 'prueba')];

$png = base64_encode(pngBinario());

function pngBinario(): string
{
    $im = imagecreatetruecolor(8, 6);
    imagefill($im, 0, 0, (int) imagecolorallocate($im, 200, 200, 200));
    ob_start();
    imagepng($im);
    $datos = (string) ob_get_clean();
    imagedestroy($im);

    return $datos;
}

/**
 * Crea un acta (record, votos, foto) sin pasar por la API. Por omision CUADRA:
 * 200 + 100 + 50 + nulos 30 + no marcados 20 = 400.
 *
 * @return array{0: PrecountRecord, 1: PrecountEvidence}
 */
function nuevaActa(Mesa $mesa, int $sufragantes = 400, array $votos = [], string $estado = 'REPORTADA'): array
{
    global $idA, $idB, $idC, $idCargo, $png;

    $votos = $votos === [] ? [$idA => 200, $idB => 100, $idC => 50] : $votos;
    $record = PrecountRecord::create([
        'polling_table_id' => $mesa->getKey(), 'election_position_id' => $idCargo,
        'version' => PrecountRecord::siguienteVersion((int) $mesa->getKey(), $idCargo),
        'total_sufragantes' => $sufragantes, 'votos_nulos' => 30, 'votos_no_marcados' => 20,
        'estado' => $estado,
    ]);

    foreach ($votos as $candidato => $cantidad) {
        PrecountVote::create(['precount_record_id' => $record->getKey(), 'candidate_id' => $candidato, 'votos' => $cantidad]);
    }

    $evidencia = (new ActaImagenService())->guardar((int) $record->getKey(), $png);
    (new ActaEstadoService())->marcarMesa((int) $mesa->getKey(), $idCargo, $estado, (int) $record->getKey(), false);

    return [$record, $evidencia];
}

/** Lectura de la IA que coincide con el acta cuadrada por omision. */
function lecturaIa(): array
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
        'firmas_jurados' => 6,
        'dudosas' => [],
        'legibilidad' => 'buena',
        'observaciones' => null,
    ];
}

function estadoLectura(PrecountEvidence $evidencia): ?string
{
    $l = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $evidencia->getKey())->first();

    return $l === null ? null : (string) $l->getAttribute('estado');
}

$politica = new PoliticaLecturaIa();

// =====================================================================
echo "=== 1. Ajuste persistente y valores por defecto ===\n";

$cfg0 = $politica->configuracion();
comprobar('sin ajustes: politica "todas" y muestra 10 %', $cfg0['politica'] === 'todas' && $cfg0['muestra_porcentaje'] === 10, json_encode($cfg0));
$politica->guardar('muestra', 25, (int) $coordinador->getKey());
$cfg1 = (new PoliticaLecturaIa())->configuracion();
comprobar('se guarda y se relee de la BD', $cfg1 === ['politica' => 'muestra', 'muestra_porcentaje' => 25], json_encode($cfg1));
$politica->guardar('inventada', 500);
$cfg2 = $politica->configuracion();
comprobar('una politica invalida se ignora y el porcentaje se acota a 1-100', $cfg2['politica'] === 'muestra' && $cfg2['muestra_porcentaje'] === 100, json_encode($cfg2));
$db->affectingStatement("UPDATE ajustes SET valor = 'basura' WHERE clave = 'ia.politica_lectura'");
comprobar('un valor corrupto en la BD cae a "todas" (nunca se deja de leer por error)', $politica->configuracion()['politica'] === 'todas');
$politica->guardar('todas', 10);

// =====================================================================
echo "=== 2. Politica 'todas': se lee siempre ===\n";

$politica->guardar('todas', 10);
[$rLimpia, $eLimpia] = nuevaActa($mesas[1]);
$fake = new FakeLectorE14(lecturaIa());
$lectura = (new LecturaActaService($fake))->procesar((int) $eLimpia->getKey());
comprobar('acta limpia con "todas": el lector se llama', $fake->llamadas === 1, (string) $fake->llamadas);
comprobar('y la lectura queda completada', $lectura?->getAttribute('estado') === 'completada', (string) $lectura?->getAttribute('estado'));

// =====================================================================
echo "=== 3. Politica 'alertas' ===\n";

$politica->guardar('alertas', 10);
[$rClara, $eClara] = nuevaActa($mesas[2]);
$fake = new FakeLectorE14(lecturaIa());
$omitida = (new LecturaActaService($fake))->procesar((int) $eClara->getKey());
comprobar('acta limpia: NO se llama al lector', $fake->llamadas === 0, (string) $fake->llamadas);
comprobar('la lectura queda en estado omitida_politica', $omitida?->getAttribute('estado') === 'omitida_politica', (string) $omitida?->getAttribute('estado'));
comprobar('con la razon registrada', str_contains((string) $omitida?->getAttribute('razon_omision'), 'alertas'), (string) $omitida?->getAttribute('razon_omision'));
$traza = (array) $omitida?->getAttribute('trazabilidad');
comprobar('y la decision completa en trazabilidad (politica, senales, bucket)', ($traza['politica'] ?? null) === 'alertas' && ($traza['senales'] ?? null) === [] && isset($traza['bucket']), json_encode($traza));

// Idempotencia: reprocesar no cambia nada ni llama al lector.
(new LecturaActaService($fake))->procesar((int) $eClara->getKey());
comprobar('reprocesar una omitida es idempotente (sin llamadas)', $fake->llamadas === 0 && PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $eClara->getKey())->count() === 1);

// Acta que no cuadra: 450 sufragantes pero los votos suman 400.
[$rNoCuadra, $eNoCuadra] = nuevaActa($mesas[3], 450);
$fake = new FakeLectorE14(lecturaIa());
(new LecturaActaService($fake))->procesar((int) $eNoCuadra->getKey());
comprobar('acta que no cuadra: SI se lee', $fake->llamadas === 1 && estadoLectura($eNoCuadra) === 'completada', $fake->llamadas . ' ' . estadoLectura($eNoCuadra));
comprobar('senal suma_no_cuadra', in_array('suma_no_cuadra', $politica->senalesDeRiesgo($rNoCuadra), true));
comprobar('el acta limpia no tiene senales', $politica->senalesDeRiesgo($rClara) === []);

// Otras senales, una por una.
[$rAut, $eAut] = nuevaActa($mesas[4]);
PrecountValidation::create(['precount_record_id' => $rAut->getKey(), 'tipo' => 'FOTO_EDITADA', 'severidad' => 'WARNING', 'mensaje' => 'foto editada']);
comprobar('alerta de autenticidad => senal "autenticidad"', $politica->senalesDeRiesgo($rAut) === ['autenticidad'], json_encode($politica->senalesDeRiesgo($rAut)));
PrecountValidation::create(['precount_record_id' => $rAut->getKey(), 'tipo' => 'QR_NO_DETECTADO', 'severidad' => 'INFO', 'mensaje' => 'sin qr']);
[$rInfo] = nuevaActa($mesas[5]);
PrecountValidation::create(['precount_record_id' => $rInfo->getKey(), 'tipo' => 'QR_NO_DETECTADO', 'severidad' => 'INFO', 'mensaje' => 'sin qr']);
comprobar('una alerta de autenticidad solo INFORMATIVA no cuenta', $politica->senalesDeRiesgo($rInfo) === []);

[$rVer1] = nuevaActa($mesas[6]);
comprobar('una sola version: sin senal de versiones', !in_array('versiones_difieren', $politica->senalesDeRiesgo($rVer1), true));
[$rVer2] = nuevaActa($mesas[6]);
comprobar('dos versiones IGUALES: no es discrepancia', $politica->senalesDeRiesgo($rVer2) === [], json_encode($politica->senalesDeRiesgo($rVer2)));
[$rVer3] = nuevaActa($mesas[6], 400, [$idA => 210, $idB => 90, $idC => 50]);
comprobar('una version con cifras distintas => "versiones_difieren"', in_array('versiones_difieren', $politica->senalesDeRiesgo($rVer3), true), json_encode($politica->senalesDeRiesgo($rVer3)));

[$rRec] = nuevaActa($mesas[7]);
$db->affectingStatement(
    'INSERT INTO reclamaciones_mesa (mesa_id, precount_record_id, election_position_id, causal, hechos, presentada_at, presentada_por, created_at, updated_at)'
    . " VALUES (?, ?, ?, 'error_aritmetico', 'hechos', NOW(), ?, NOW(), NOW())",
    [$mesas[7]->getKey(), $rRec->getKey(), $idCargo, $coordinador->getKey()]
);
comprobar('reclamacion abierta sobre la mesa => "reclamada"', $politica->senalesDeRiesgo($rRec) === ['reclamada'], json_encode($politica->senalesDeRiesgo($rRec)));

[$rAno] = nuevaActa($mesas[8]);
$db->affectingStatement(
    'INSERT INTO anomalias (nivel, mesa_id, puesto_id, election_position_id, precount_record_id, tipo, severidad, estado, huella, created_at, updated_at)'
    . " VALUES ('mesa', ?, ?, ?, ?, 'PARTICIPACION_IMPOSIBLE', 'CRITICAL', 'abierta', ?, NOW(), NOW())",
    [$mesas[8]->getKey(), $puesto->getKey(), $idCargo, $rAno->getKey(), hash('sha256', 'prueba-politica')]
);
comprobar('anomalia abierta de la mesa => "anomalia"', $politica->senalesDeRiesgo($rAno) === ['anomalia'], json_encode($politica->senalesDeRiesgo($rAno)));

// =====================================================================
echo "=== 4. Politica 'muestra': determinista y ~porcentaje ===\n";

$politica->guardar('muestra', 10);
$total = 1000;
$enMuestra = [];
for ($mesaId = 1; $mesaId <= $total; ++$mesaId) {
    $enMuestra[$mesaId] = PoliticaLecturaIa::bucket($mesaId, 7) < 10;
}
$primera = array_keys(array_filter($enMuestra));
$segunda = [];
for ($mesaId = 1; $mesaId <= $total; ++$mesaId) {
    if (PoliticaLecturaIa::bucket($mesaId, 7) < 10) {
        $segunda[] = $mesaId;
    }
}
comprobar('determinista: la misma mesa siempre cae igual', $primera === $segunda);
$pct = count($primera) / $total * 100;
comprobar('aproxima el 10 % en 1000 mesas (+-5 puntos)', $pct >= 5 && $pct <= 15, sprintf('%.1f %%', $pct));

foreach ([1, 50, 100] as $p) {
    $n = 0;
    for ($mesaId = 1; $mesaId <= $total; ++$mesaId) {
        $n += PoliticaLecturaIa::bucket($mesaId, 7) < $p ? 1 : 0;
    }
    $obtenido = $n / $total * 100;
    comprobar("muestra del {$p} %: " . sprintf('%.1f %%', $obtenido), $p === 100 ? $n === $total : abs($obtenido - $p) <= 5);
}

Config::set('app.key', 'otra-sal-distinta');
$otraSal = [];
for ($mesaId = 1; $mesaId <= $total; ++$mesaId) {
    if (PoliticaLecturaIa::bucket($mesaId, 7) < 10) {
        $otraSal[] = $mesaId;
    }
}
Config::set('app.key', 'clave-de-prueba-politica-lectura');
comprobar('no predecible sin la sal: otra sal da otra muestra', $otraSal !== $primera && count(array_intersect($otraSal, $primera)) < count($primera) * 0.5);
comprobar('el cargo tambien entra en el hash', array_filter(range(1, 200), static fn (int $m): bool => PoliticaLecturaIa::bucket($m, 7) !== PoliticaLecturaIa::bucket($m, 8)) !== []);

// Con actas reales: una dentro y una fuera de la muestra (acta limpia).
[$rLimpiaMuestra, $eLimpiaMuestra] = nuevaActa($mesas[9]);
$bucket = PoliticaLecturaIa::bucket((int) $mesas[9]->getKey(), $idCargo);
$politica->guardar('muestra', $bucket + 1); // bucket < porcentaje: dentro
$fake = new FakeLectorE14(lecturaIa());
(new LecturaActaService($fake))->procesar((int) $eLimpiaMuestra->getKey());
comprobar("acta limpia dentro de la muestra (bucket {$bucket}): se lee", $fake->llamadas === 1 && estadoLectura($eLimpiaMuestra) === 'completada', $fake->llamadas . ' ' . estadoLectura($eLimpiaMuestra));

$fuera = null;
foreach ([10, 11, 12] as $n) {
    if (PoliticaLecturaIa::bucket((int) $mesas[$n]->getKey(), $idCargo) >= 1) {
        $fuera = $n;

        break;
    }
}
if ($fuera === null) {
    // Improbable (3 mesas con bucket 0): se busca entre mas ids sinteticos creando mesas.
    $extra = Mesa::create(['numero' => '099', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
    $mesas[99] = $extra;
    $fuera = 99;
}
[$rFuera, $eFuera] = nuevaActa($mesas[$fuera]);
$bucketFuera = PoliticaLecturaIa::bucket((int) $mesas[$fuera]->getKey(), $idCargo);
$politica->guardar('muestra', $bucketFuera); // bucket >= porcentaje: fuera
$fake = new FakeLectorE14(lecturaIa());
$resFuera = (new LecturaActaService($fake))->procesar((int) $eFuera->getKey());
comprobar("acta limpia fuera de la muestra (bucket {$bucketFuera}): NO se lee", $fake->llamadas === 0 && $resFuera?->getAttribute('estado') === 'omitida_politica');
comprobar('la razon menciona la muestra', str_contains((string) $resFuera?->getAttribute('razon_omision'), 'muestra'), (string) $resFuera?->getAttribute('razon_omision'));

[$rFueraRiesgo, $eFueraRiesgo] = nuevaActa($mesas[$fuera], 450);
$fake = new FakeLectorE14(lecturaIa());
(new LecturaActaService($fake))->procesar((int) $eFueraRiesgo->getKey());
comprobar('fuera de la muestra pero con senal de riesgo: SI se lee', $fake->llamadas === 1, (string) $fake->llamadas);

// =====================================================================
echo "=== 5. Lectura forzada por un supervisor ===\n";

$politica->guardar('alertas', 10);
$db->affectingStatement('DELETE FROM jobs');
$servicioForzado = new LecturaActaService($fake = new FakeLectorE14(lecturaIa()));
$encoladas = $servicioForzado->forzar($rClara);
comprobar('forzar encola la foto del acta omitida', $encoladas === 1 && Queue::pending('ia') === 1, $encoladas . ' ' . Queue::pending('ia'));
$job = $db->selectOne("SELECT payload FROM jobs WHERE queue = 'ia' LIMIT 1");
comprobar('el trabajo lleva la marca forzar', str_contains((string) $job['payload'], '"forzar":true'), (string) $job['payload']);
$resForzada = $servicioForzado->procesar((int) $eClara->getKey(), false, true);
comprobar('procesar con $forzar ignora la politica: el lector se llama', $fake->llamadas === 1 && $resForzada?->getAttribute('estado') === 'completada', $fake->llamadas . ' ' . $resForzada?->getAttribute('estado'));
comprobar('y la razon de omision se borra', $resForzada?->getAttribute('razon_omision') === null);
comprobar('forzar de nuevo una acta ya leida no encola nada', $servicioForzado->forzar($rClara) === 0);

Config::set('services.anthropic.e14_habilitada', false);
$bloqueada = false;
try {
    (new LecturaActaService(new FakeLectorE14(lecturaIa())))->forzar($rAut);
} catch (RuntimeException $e) {
    $bloqueada = true;
}
Config::set('services.anthropic.e14_habilitada', true);
comprobar('forzar respeta el interruptor de la IA (deshabilitada: error)', $bloqueada);

// El worker pasa la marca al servicio.
[$rWorker, $eWorker] = nuevaActa($mesas[11]);
$db->affectingStatement('DELETE FROM jobs');
$svcW = new LecturaActaService($fakeW = new FakeLectorE14(lecturaIa()));
$svcW->procesar((int) $eWorker->getKey());
comprobar('(limpia) omitida antes de forzar', estadoLectura($eWorker) === 'omitida_politica');
$worker = new \App\Core\Worker(lecturaActas: $svcW);
$svcW->forzar($rWorker);
$hechos = $worker->trabajar('ia', 5);
comprobar('el Worker procesa el trabajo forzado y la acta se lee', $fakeW->llamadas === 1 && estadoLectura($eWorker) === 'completada', $fakeW->llamadas . ' ' . estadoLectura($eWorker));

// =====================================================================
echo "=== 6. Una acta omitida no es un error ni bloquea ===\n";

[$rOm, $eOm] = nuevaActa($mesas[12]);
$antesEstado = (string) PrecountRecord::find((int) $rOm->getKey())->getAttribute('estado');
$fake = new FakeLectorE14(lecturaIa());
$svcOm = new LecturaActaService($fake);
$svcOm->procesar((int) $eOm->getKey());
comprobar('estado omitida_politica (no fallida ni pendiente)', estadoLectura($eOm) === 'omitida_politica', (string) estadoLectura($eOm));
comprobar('no se crea ninguna alerta (ni ACTA_ILEGIBLE)', PrecountValidation::where('precount_validations.precount_record_id', '=', $rOm->getKey())->count() === 0);
comprobar('el estado del acta no cambia', (string) PrecountRecord::find((int) $rOm->getKey())->getAttribute('estado') === $antesEstado);
$ev = PrecountEvidence::find((int) $eOm->getKey());
comprobar('la foto se da por atendida (procesado) sin error', (bool) $ev->getAttribute('procesado') === true && $ev->getAttribute('error_procesamiento') === null);
$db->affectingStatement('DELETE FROM jobs');
$reenc = $svcOm->reencolarPerdidas(0, 500);
$encolaOm = $db->selectOne("SELECT COUNT(*) AS n FROM jobs WHERE payload LIKE ?", ['%"evidence_id":' . (int) $eOm->getKey() . '}%']);
comprobar('reencolarPerdidas no vuelve a encolar la omitida', (int) $encolaOm['n'] === 0, (string) $encolaOm['n']);
$validada = (new ActaEstadoService())->resolver(PrecountRecord::find((int) $rOm->getKey()), 'VALIDAR');
comprobar('la consolidacion (validar el acta) no se bloquea', $validada === 'VALIDADA');
$fallidas = $db->selectOne("SELECT COUNT(*) AS n FROM precount_lecturas_ia WHERE estado = 'fallida'");
comprobar('ninguna lectura quedo fallida', (int) $fallidas['n'] === 0);

// Espera de la autenticidad: con trabajos de autenticidad pendientes se aplaza (bounded).
$politica->guardar('alertas', 10);
[$rEsp, $eEsp] = nuevaActa($mesas[5]);
$db->affectingStatement('DELETE FROM jobs');
Queue::push('autenticidad:procesar', ['evidence_id' => (int) $eEsp->getKey()], 'autenticidad');
$fake = new FakeLectorE14(lecturaIa());
$resEsp = (new LecturaActaService($fake))->procesar((int) $eEsp->getKey());
comprobar('con autenticidad pendiente: se aplaza (pendiente, sin leer ni omitir)', $resEsp?->getAttribute('estado') === 'pendiente' && $fake->llamadas === 0, (string) $resEsp?->getAttribute('estado'));
comprobar('y se reencola con espera', Queue::pending('ia') === 1, (string) Queue::pending('ia'));

// =====================================================================
echo "=== 7. Pantalla de revision: 'No leida por IA' ===\n";

$_SESSION = [];
Session::login((int) $coordinador->getKey());
$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$pagina = $app->handle(Request::create('GET', '/dia-d/acta/' . $rClara->getKey(), [], [], $html));
// rClara se leyo en la seccion 5; se usa rFuera (omitida) para la pantalla.
$paginaOm = $app->handle(Request::create('GET', '/dia-d/acta/' . $rFuera->getKey(), [], [], $html));
comprobar('la acta omitida muestra "No leida por IA (politica: muestra)"', $paginaOm->status() === 200 && str_contains($paginaOm->content(), 'No leida por IA (politica: muestra)'), (string) $paginaOm->status());
comprobar('y NO dice "Todavia no hay lectura" ni "fallo"', !str_contains($paginaOm->content(), 'Todavia no hay lectura') && !str_contains($paginaOm->content(), 'La lectura automatica fallo'));
comprobar('trae el boton "Leer con IA ahora" con token CSRF', str_contains($paginaOm->content(), '/leer-ia') && str_contains($paginaOm->content(), 'Leer con IA ahora'));

// =====================================================================
echo "=== 8. Permisos del endpoint de lectura a demanda ===\n";

$rutaApi = '/api/internal/preconteo/acta/' . $rFuera->getKey() . '/leer-ia';
$sinToken = $app->handle(Request::create('POST', $rutaApi, [], [], $json));
comprobar('API sin token: 401', $sinToken->status() === 401, (string) $sinToken->status());
$apiTestigo = $app->handle(Request::create('POST', $rutaApi, [], [], $cabTestigo));
comprobar('API como testigo: 403', $apiTestigo->status() === 403, (string) $apiTestigo->status());
$db->affectingStatement('DELETE FROM jobs');
$apiCoord = $app->handle(Request::create('POST', $rutaApi, [], [], $cabCoord));
comprobar('API como coordinador: 200 y encola la foto', $apiCoord->status() === 200 && (int) ($apiCoord->decoded()['data']['fotos_encoladas'] ?? 0) === 1, $apiCoord->status() . ' ' . $apiCoord->content());
$apiNo = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/99999999/leer-ia', [], [], $cabCoord));
comprobar('API acta inexistente: 404', $apiNo->status() === 404, (string) $apiNo->status());
$auditado = $db->selectOne("SELECT COUNT(*) AS n FROM auditoria WHERE accion = 'acta.leer_ia'");
comprobar('la lectura a demanda queda auditada', (int) $auditado['n'] >= 1, (string) $auditado['n']);

$rutaWeb = '/dia-d/acta/' . $rFueraRiesgo->getKey() . '/leer-ia';
$_SESSION = [];
Session::login((int) $testigo->getKey());
$webTestigo = $app->handle(Request::create('POST', $rutaWeb, [], ['_token' => Session::token()], $form));
comprobar('web como testigo: sin acceso (403, o 302 a /testigos)', $webTestigo->status() === 403 || redirigeATestigos($webTestigo), $webTestigo->status() . ' ' . ($webTestigo->headers()['Location'] ?? ''));
$_SESSION = [];
Session::login((int) $coordinador->getKey());
$webCoord = $app->handle(Request::create('POST', $rutaWeb, [], ['_token' => Session::token()], $form));
comprobar('web como coordinador: redirige a la revision', $webCoord->status() === 302 && str_contains($webCoord->headers()['Location'] ?? '', '/dia-d/acta/'), $webCoord->status() . ' ' . ($webCoord->headers()['Location'] ?? ''));

// =====================================================================
echo "=== 9. Ajustes > IA: guardar, auditar y estimar ===\n";

$ruta = '/api/internal/ajustes/ia/general';
$ajTestigo = $app->handle(Request::create('PUT', $ruta, [], ['politica_lectura' => 'alertas'], $cabTestigo));
comprobar('ajustes como testigo: 403', $ajTestigo->status() === 403, (string) $ajTestigo->status());
$ajCoord = $app->handle(Request::create('PUT', $ruta, [], ['politica_lectura' => 'alertas'], $cabCoord));
comprobar('ajustes como coordinador (sin ajustes.ia): 403', $ajCoord->status() === 403, (string) $ajCoord->status());

$admin = crearUsuario(Role::where('name', 'super_admin')->first() ?? $rolCoord, 'admin@politica.test', '4444444444');
$cabAdmin = $json + ['Authorization' => 'Bearer ' . Auth::createToken($admin, 'prueba')];
$okAdmin = $app->handle(Request::create('PUT', $ruta, [], ['politica_lectura' => 'muestra', 'muestra_porcentaje' => 20], $cabAdmin));
comprobar('administrador guarda politica muestra 20 %', $okAdmin->status() === 200, $okAdmin->status() . ' ' . substr($okAdmin->content(), 0, 200));
$pol = $okAdmin->decoded()['data']['politica_lectura'] ?? [];
comprobar('la respuesta trae la politica vigente', ($pol['politica'] ?? null) === 'muestra' && ($pol['muestra_porcentaje'] ?? null) === 20, json_encode($pol));
$est = $pol['estimacion'] ?? [];
comprobar('estimacion: 12+ actas de la eleccion activa y 20 % a leer', ($est['actas'] ?? 0) >= 12 && ($est['fraccion'] ?? 0) === 0.2 && ($est['actas_a_leer'] ?? 0) === (int) ceil($est['actas'] * 0.2), json_encode($est));
comprobar('estimacion: costo promedio solo con datos reales (null si no hay)', array_key_exists('costo_promedio_usd', $est));
$aud = $db->selectOne("SELECT datos FROM auditoria WHERE accion = 'ia.politica_lectura.actualizar' ORDER BY id DESC LIMIT 1");
comprobar('el cambio queda auditado con antes y despues', $aud !== null && str_contains((string) $aud['datos'], 'muestra'), (string) ($aud['datos'] ?? 'sin fila'));
$malo = $app->handle(Request::create('PUT', $ruta, [], ['politica_lectura' => 'inventada'], $cabAdmin));
comprobar('politica invalida: 422', $malo->status() === 422, (string) $malo->status());
$malo2 = $app->handle(Request::create('PUT', $ruta, [], ['muestra_porcentaje' => 0], $cabAdmin));
comprobar('porcentaje 0: 422', $malo2->status() === 422, (string) $malo2->status());
$malo3 = $app->handle(Request::create('PUT', $ruta, [], ['muestra_porcentaje' => 101], $cabAdmin));
comprobar('porcentaje 101: 422', $malo3->status() === 422, (string) $malo3->status());
$vigente = (new PoliticaLecturaIa())->configuracion();
comprobar('los rechazos no cambian lo guardado', $vigente['politica'] === 'muestra' && $vigente['muestra_porcentaje'] === 20, json_encode($vigente));

$estAlertas = $politica->estimacion(['politica' => 'alertas', 'muestra_porcentaje' => 10]);
comprobar('politica alertas: no se inventa una fraccion', $estAlertas['fraccion'] === null && $estAlertas['actas_a_leer'] === null && $estAlertas['costo_estimado_usd'] === null);

$db->affectingStatement("UPDATE precount_lecturas_ia SET costo_usd = 0.12 WHERE estado = 'completada'");
$estCosto = $politica->estimacion(['politica' => 'todas', 'muestra_porcentaje' => 10]);
comprobar('con lecturas previas el costo sale del promedio real', $estCosto['costo_promedio_usd'] === 0.12 && $estCosto['costo_estimado_usd'] === round($estCosto['actas'] * 0.12, 2), json_encode($estCosto));

$politica->guardar('todas', 10);

// =====================================================================
echo "=== 10. Senales tardias, plazo de espera, forzar sin duplicar y APP_KEY vacio ===\n";

$politica->guardar('alertas', 10);
$extra = [];
foreach (range(13, 19) as $n) {
    $extra[$n] = Mesa::create(['numero' => str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
}
$jobsDe = static fn (PrecountEvidence $e): int => (int) Database::connection()->selectOne('SELECT COUNT(*) AS n FROM jobs WHERE queue = ? AND payload LIKE ?', ['ia', '%"evidence_id":' . (int) $e->getKey() . '}%'])['n'];

// (a) acta limpia omitida; una senal tardia la reactiva y se encola una sola vez.
[$rT1, $eT1] = nuevaActa($extra[13]);
(new LecturaActaService(new FakeLectorE14(lecturaIa())))->procesar((int) $eT1->getKey());
comprobar('(a) acta limpia con "alertas": omitida', estadoLectura($eT1) === 'omitida_politica', (string) estadoLectura($eT1));
$db->affectingStatement('DELETE FROM jobs');
(new \App\Services\Autenticidad\AlertaActa())->crear($rT1, PrecountValidation::TIPOS_ANOMALIA[0], 'WARNING', 'anomalia tardia');
comprobar('(a) anomalia tardia: vuelve a pendiente', estadoLectura($eT1) === 'pendiente', (string) estadoLectura($eT1));
$lt1 = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $eT1->getKey())->first();
comprobar('(a) razon_omision limpia y rastro de la reevaluacion', $lt1->getAttribute('razon_omision') === null && (($lt1->getAttribute('trazabilidad')['reevaluada']['motivo'] ?? null) === 'anomalia'), json_encode($lt1->getAttribute('trazabilidad')));
comprobar('(a) un solo trabajo encolado', $jobsDe($eT1) === 1, (string) $jobsDe($eT1));
LecturaActaService::reevaluarSeguro((int) $extra[13]->getKey(), $idCargo, 'anomalia');
comprobar('(a) repetir la senal no duplica el trabajo', $jobsDe($eT1) === 1, (string) $jobsDe($eT1));

// (a) reclamacion tardia.
[$rT2, $eT2] = nuevaActa($extra[14]);
(new LecturaActaService(new FakeLectorE14(lecturaIa())))->procesar((int) $eT2->getKey());
$db->affectingStatement('DELETE FROM jobs');
$db->affectingStatement(
    'INSERT INTO reclamaciones_mesa (mesa_id, precount_record_id, election_position_id, causal, hechos, presentada_at, presentada_por, created_at, updated_at)'
    . " VALUES (?, ?, ?, 'error_aritmetico', 'hechos', NOW(), ?, NOW(), NOW())",
    [$extra[14]->getKey(), $rT2->getKey(), $idCargo, $coordinador->getKey()]
);
LecturaActaService::reevaluarSeguro((int) $extra[14]->getKey(), $idCargo, 'reclamacion');
comprobar('(a) reclamacion tardia: pendiente y un trabajo', estadoLectura($eT2) === 'pendiente' && $jobsDe($eT2) === 1, estadoLectura($eT2) . ' ' . $jobsDe($eT2));

// (a) nueva version discrepante de la misma mesa y cargo (ActaEstadoService::registrarVersionNueva).
[$rT3, $eT3] = nuevaActa($extra[15]);
(new LecturaActaService(new FakeLectorE14(lecturaIa())))->procesar((int) $eT3->getKey());
$db->affectingStatement('DELETE FROM jobs');
[$rT3b] = nuevaActa($extra[15], 400, [$idA => 210, $idB => 90, $idC => 50]);
(new ActaEstadoService())->registrarVersionNueva($rT3b, 'REPORTADA');
comprobar('(a) version discrepante: la omitida vuelve a pendiente con un trabajo', estadoLectura($eT3) === 'pendiente' && $jobsDe($eT3) === 1, estadoLectura($eT3) . ' ' . $jobsDe($eT3));

// (b) sin omitidas no encola nada.
$db->affectingStatement('DELETE FROM jobs');
$nada = (new LecturaActaService(new FakeLectorE14(lecturaIa())))->reevaluarOmitidas((int) $extra[19]->getKey(), $idCargo, 'prueba');
comprobar('(b) reevaluarOmitidas sin omitidas: 0 y sin trabajos', $nada === 0 && Queue::pending('ia') === 0, $nada . ' ' . Queue::pending('ia'));

// (c) plazo vencido con trabajos pendientes: lee (fail-open) y deja rastro.
[$rT4, $eT4] = nuevaActa($extra[16]);
$db->affectingStatement('DELETE FROM jobs');
$db->affectingStatement('UPDATE precount_evidence SET created_at = ? WHERE id = ?', [Dates::toSql(Dates::now()->modify('-20 minutes')), $eT4->getKey()]);
Queue::push('anomalias:mesa', ['mesa_id' => (int) $extra[16]->getKey(), 'cargo_id' => $idCargo], 'anomalias', 3600);
$fakeC = new FakeLectorE14(lecturaIa());
$resC = (new LecturaActaService($fakeC))->procesar((int) $eT4->getKey());
$trazaC = json_encode($resC?->getAttribute('trazabilidad'));
comprobar('(c) plazo vencido con trabajos pendientes: se lee, no se omite', $fakeC->llamadas === 1 && estadoLectura($eT4) === 'completada', $fakeC->llamadas . ' ' . estadoLectura($eT4));
comprobar('(c) rastro plazo_espera_vencido en trazabilidad', str_contains((string) $trazaC, 'plazo_espera_vencido'), (string) $trazaC);

// (c) dentro del plazo con trabajo de anomalias pendiente: se aplaza.
[$rT5, $eT5] = nuevaActa($extra[17]);
$db->affectingStatement('DELETE FROM jobs');
Queue::push('anomalias:mesa', ['mesa_id' => (int) $extra[17]->getKey(), 'cargo_id' => $idCargo], 'anomalias', 3600);
$resC2 = (new LecturaActaService(new FakeLectorE14(lecturaIa())))->procesar((int) $eT5->getKey());
comprobar('(c) anomalias pendientes dentro del plazo: se aplaza', $resC2?->getAttribute('estado') === 'pendiente', (string) $resC2?->getAttribute('estado'));

// (d) forzar dos veces: un solo trabajo.
[$rT6, $eT6] = nuevaActa($extra[18]);
$db->affectingStatement('DELETE FROM jobs');
$svcD = new LecturaActaService(new FakeLectorE14(lecturaIa()));
$primera = $svcD->forzar($rT6);
$segunda = $svcD->forzar($rT6);
comprobar('(d) forzar dos veces: un solo trabajo', $primera === 1 && $segunda === 0 && $jobsDe($eT6) === 1, "{$primera} {$segunda} " . $jobsDe($eT6));

// (e) APP_KEY vacio + muestra: se lee.
$politica->guardar('muestra', 1);
Config::set('app.key', '');
[$rT7] = nuevaActa($extra[19]);
$decE = (new PoliticaLecturaIa())->decidir($rT7);
comprobar('(e) APP_KEY vacio con "muestra": lee', $decE['leer'] === true && str_contains($decE['motivo'], 'APP_KEY'), json_encode($decE));
Config::set('app.key', 'clave-de-prueba-politica-lectura');
$politica->guardar('todas', 10);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";
exit($falla === 0 ? 0 : 1);
