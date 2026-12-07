<?php

declare(strict_types=1);

/**
 * Prueba de la Fase D: lectura de los E-14 con IA.
 *
 * Todo con FakeLectorE14: ninguna prueba llama a la API de Anthropic. Cubre
 * el encolado (interruptor y presupuesto), la comparacion con lo digitado y
 * sus alertas, la idempotencia, el rechazo y los fallos del lector, la
 * entrega autenticada de las fotos (permisos y path traversal), la pantalla
 * de revision y el lector de Claude (request y preprocesado de imagen, sin red).
 */

$base = dirname(__DIR__);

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
use App\Core\Worker;
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\MesaCargoStatus;
use App\Models\Municipio;
use App\Models\PrecountEvidence;
use App\Models\PrecountLecturaIa;
use App\Models\PrecountMetadata;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PrecountVote;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\ActaAlmacen;
use App\Services\ActaEstadoService;
use App\Services\ActaImagenService;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\ComparadorE14;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LectorE14Exception;
use App\Services\E14\LecturaActaService;
use App\Services\E14\LecturaE14;

$app = App::boot($base);
$db = Database::connection();

Config::set('app.env', 'local');

// Las fotos de esta prueba van a un directorio temporal, no a storage/.
$directorioActas = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actas-e14-test-' . bin2hex(random_bytes(4));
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
    'reportes',
    'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia',
    'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
    'donaciones', 'donantes', 'gastos', 'topes_legales',
    'eventos_asistencia', 'eventos',
    'segmento_votante', 'segmentos', 'contactos', 'votantes',
    'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users',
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
    'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 8,
]);

$mesas = [];
foreach (range(1, 8) as $n) {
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
]);
$concejo = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'concejo', 'nombre' => 'Concejo de Bogota', 'nivel' => 'municipal',
]);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana Restrepo', 'partido_politico' => 'Partido Uno', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno Salas', 'partido_politico' => 'Partido Dos', 'numero_tarjeton' => '02', 'activo' => true]);
$candC = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Carlos Pena', 'partido_politico' => 'Partido Tres', 'numero_tarjeton' => '03', 'activo' => true]);
$candAjeno = Candidato::create(['election_position_id' => $concejo->getKey(), 'nombre' => 'Dora Concejo', 'numero_tarjeton' => '01', 'activo' => true]);

$idA = (int) $candA->getKey();
$idB = (int) $candB->getKey();
$idC = (int) $candC->getKey();
$idAjeno = (int) $candAjeno->getKey();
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

$testigo = crearUsuario($rolTestigo, 'testigo@plataforma.test', '1111111111');
$otroTestigo = crearUsuario($rolTestigo, 'otro@plataforma.test', '3333333333');
$coordinador = crearUsuario($rolCoord, 'coord@plataforma.test', '2222222222');

$cargoCampana = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana A', 'slug' => 'campana-a', 'cargo_electoral_id' => $cargoCampana->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidata Uno', 'estado' => 'activa',
]);

foreach ([[$testigo, $rolTestigo], [$otroTestigo, $rolTestigo], [$coordinador, $rolCoord]] as [$u, $rol]) {
    $u->campanas()->attach($campana->getKey(), ['role_id' => $rol->getKey(), 'is_active' => 1]);
}

TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => null, 'tipo' => 'principal', 'is_active' => true,
]);
// El otro testigo cubre solo la mesa 8: no es dueno de ninguna acta de estas pruebas.
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $otroTestigo->getKey(),
    'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => $mesas[8]->getKey(), 'tipo' => 'suplente', 'is_active' => true,
]);

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabTestigo = $json + ['Authorization' => 'Bearer ' . Auth::createToken($testigo, 'prueba')];
$cabOtro = $json + ['Authorization' => 'Bearer ' . Auth::createToken($otroTestigo, 'prueba')];
$cabCoord = $json + ['Authorization' => 'Bearer ' . Auth::createToken($coordinador, 'prueba')];

/** PNG minimo valido, en base64. */
/** PNG real de 8x6 en base64. */
$png = base64_encode(imagepngString(8, 6));

/** Genera un PNG real con GD, de ancho x alto. */
function imagepngString(int $ancho, int $alto): string
{
    $im = imagecreatetruecolor($ancho, $alto);
    imagefill($im, 0, 0, (int) imagecolorallocate($im, 200, 200, 200));
    ob_start();
    imagepng($im);
    $datos = (string) ob_get_clean();
    imagedestroy($im);

    return $datos;
}

/**
 * Crea un acta (record, votos, foto, estado de la mesa) directamente, sin
 * pasar por la API. Devuelve [record, evidencia].
 *
 * @param array<int, int> $votos candidate_id => votos
 * @return array{0: PrecountRecord, 1: PrecountEvidence}
 */
function nuevaActa(Mesa $mesa, array $votos, int $sufragantes, int $nulos, int $noMarcados, string $estado = 'REPORTADA', ?int $reporta = null): array
{
    global $idCargo, $png, $ultimaMesa;

    $ultimaMesa = (string) $mesa->getAttribute('numero');

    $record = PrecountRecord::create([
        'polling_table_id' => $mesa->getKey(), 'election_position_id' => $idCargo,
        'version' => PrecountRecord::siguienteVersion((int) $mesa->getKey(), $idCargo),
        'total_sufragantes' => $sufragantes, 'votos_nulos' => $nulos, 'votos_no_marcados' => $noMarcados,
        'estado' => $estado,
    ]);

    foreach ($votos as $candidato => $cantidad) {
        PrecountVote::create(['precount_record_id' => $record->getKey(), 'candidate_id' => $candidato, 'votos' => $cantidad]);
    }

    $evidencia = (new ActaImagenService())->guardar((int) $record->getKey(), $png);

    if ($reporta !== null) {
        PrecountMetadata::create([
            'precount_record_id' => $record->getKey(), 'reportado_por_usuario_id' => $reporta,
            'rol' => 'testigo', 'offline' => false, 'sincronizado_at' => Dates::nowString(),
        ]);
    }

    (new ActaEstadoService())->marcarMesa((int) $mesa->getKey(), $idCargo, $estado, (int) $record->getKey(), $estado === 'VALIDADA');

    return [$record, $evidencia];
}

/**
 * Lectura de la IA que, por omision, coincide con 200/150/30 + nulos 30 y
 * no marcados 20 (suman 400 sufragantes). Los cambios se mezclan encima.
 *
 * @param array<string, mixed> $cambios
 * @return array<string, mixed>
 */
function lectura(array $cambios = []): array
{
    global $idA, $idB, $idC, $ultimaMesa;

    $base = [
        'encabezado' => ['departamento' => 'CUNDINAMARCA', 'municipio' => 'BOGOTA D.C.', 'zona' => '01', 'puesto' => 'Colegio Nacional', 'mesa' => $ultimaMesa ?? '001'],
        'corporacion' => 'ALCALDIA',
        'totales' => ['sufragantes_e11' => 400, 'votos_urna' => 400, 'votos_incinerados' => 0, 'votos_blanco' => 0, 'votos_nulos' => 30, 'votos_no_marcados' => 20],
        'resultados' => [
            ['candidate_id' => $idA, 'votos' => 200, 'legible' => true],
            ['candidate_id' => $idB, 'votos' => 100, 'legible' => true],
            ['candidate_id' => $idC, 'votos' => 50, 'legible' => true],
        ],
        'enmendaduras' => ['presentes' => false, 'detalle' => null],
        'firmas_jurados' => 6,
        'legibilidad' => 'buena',
        'observaciones' => null,
    ];

    return array_replace_recursive($base, $cambios);
}

/** Servicio con un lector falso. */
function servicio(FakeLectorE14 $fake): LecturaActaService
{
    return new LecturaActaService($fake);
}

function alertas(PrecountRecord $record): array
{
    return PrecountValidation::where('precount_validations.precount_record_id', '=', $record->getKey())->get();
}

function tiposDeAlerta(PrecountRecord $record): array
{
    return array_values(array_map(static fn ($a): string => (string) $a->getAttribute('tipo'), alertas($record)));
}

function estadoActa(PrecountRecord $record): string
{
    return (string) PrecountRecord::find((int) $record->getKey())->getAttribute('estado');
}

function estadoMesa(Mesa $mesa): string
{
    global $idCargo;

    $fila = MesaCargoStatus::where('mesa_cargo_status.mesa_id', '=', $mesa->getKey())
        ->where('mesa_cargo_status.cargo_id', '=', $idCargo)->first();

    return (string) $fila?->getAttribute('estado');
}

// =====================================================================
echo "=== 1. Guardar una foto no es procesarla ===\n";

[$recProc, $evProc] = nuevaActa($mesas[1], [$idA => 200, $idB => 150, $idC => 0], 400, 30, 20);
$evProc = PrecountEvidence::find((int) $evProc->getKey());
comprobar('ActaImagenService deja procesado = 0', (bool) $evProc->getAttribute('procesado') === false);
comprobar('y sin fecha de procesamiento', $evProc->getAttribute('procesado_at') === null);
comprobar(
    'la foto queda en el directorio configurado (ACTAS_PATH)',
    ActaAlmacen::rutaDe($evProc) !== null && str_starts_with((string) ActaAlmacen::rutaDe($evProc), (string) realpath($directorioActas))
);

// =====================================================================
echo "=== 2. Interruptor y presupuesto ===\n";

$db->affectingStatement('DELETE FROM jobs');
Config::set('services.anthropic.e14_habilitada', false);
$cargaApi = static fn (Mesa $mesa): array => [
    'polling_table_id' => $mesa->getKey(), 'election_position_id' => $idCargo,
    'total_sufragantes' => 400, 'votos_nulos' => 30, 'votos_no_marcados' => 20,
    'resultados' => [['candidate_id' => $idA, 'votos' => 200], ['candidate_id' => $idB, 'votos' => 150]],
    'imagenes_acta' => ['data:image/png;base64,' . $png],
];

$apagado = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $cargaApi($mesas[2]), $cabTestigo));
comprobar('un acta con foto se acepta con el interruptor apagado', $apagado->status() === 201, $apagado->content());
comprobar('con el interruptor apagado no se encola nada', Queue::pending('ia') === 0, (string) Queue::pending('ia'));

Config::set('services.anthropic.e14_habilitada', true);
Config::set('services.anthropic.e14_presupuesto_usd_dia', 0);
$encendido = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $cargaApi($mesas[3]), $cabTestigo));
comprobar('encendido, el acta se acepta', $encendido->status() === 201, $encendido->content());
comprobar('y se encola una lectura en la cola ia', Queue::pending('ia') === 1, (string) Queue::pending('ia'));

$trabajo = $db->selectOne("SELECT payload FROM jobs WHERE queue = 'ia' LIMIT 1");
$carga = json_decode((string) ($trabajo['payload'] ?? ''), true);
$idEvidenciaEncolada = (int) ($carga['datos']['evidence_id'] ?? 0);
comprobar(
    'el trabajo es preconteo:leer-acta con el id de la evidencia',
    ($carga['tipo'] ?? null) === 'preconteo:leer-acta' && $idEvidenciaEncolada > 0
        && PrecountEvidence::find($idEvidenciaEncolada) !== null
);

$db->affectingStatement('DELETE FROM jobs');
Config::set('services.anthropic.e14_presupuesto_usd_dia', 5.0);
PrecountLecturaIa::create([
    'precount_evidence_id' => $idEvidenciaEncolada, 'precount_record_id' => (int) PrecountEvidence::find($idEvidenciaEncolada)->getAttribute('precount_record_id'),
    'modelo' => 'otro-modelo', 'estado' => 'completada', 'costo_usd' => 6.5,
]);
$superado = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $cargaApi($mesas[4]), $cabTestigo));
comprobar('con el presupuesto superado el acta igual se acepta', $superado->status() === 201);
comprobar('pero no se encola la lectura', Queue::pending('ia') === 0, (string) Queue::pending('ia'));
comprobar('el servicio informa el presupuesto superado', (new LecturaActaService())->presupuestoSuperado() === true);

Config::set('services.anthropic.e14_presupuesto_usd_dia', 0);
comprobar('presupuesto 0 significa sin tope', (new LecturaActaService())->presupuestoSuperado() === false);
Config::set('services.anthropic.e14_habilitada', false);
$db->affectingStatement('DELETE FROM jobs');
$db->affectingStatement('DELETE FROM precount_lecturas_ia');

// =====================================================================
echo "=== 3. Lectura que coincide ===\n";

[$r1, $e1] = nuevaActa($mesas[1], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$fake = new FakeLectorE14(lectura());
$l1 = servicio($fake)->procesar((int) $e1->getKey());

comprobar('la lectura queda completada', $l1?->getAttribute('estado') === 'completada', (string) $l1?->getAttribute('estado'));
comprobar('coincide = 1', $l1?->getAttribute('coincide') === true);
comprobar('no genera alertas', tiposDeAlerta($r1) === [], json_encode(tiposDeAlerta($r1)));
comprobar('el estado del acta no cambia', estadoActa($r1) === 'REPORTADA');
comprobar('ni el de la mesa', estadoMesa($mesas[1]) === 'REPORTADA');
comprobar('se guardan tokens, costo y duracion', (int) $l1?->getAttribute('tokens_entrada') > 0 && (float) $l1?->getAttribute('costo_usd') > 0);
comprobar('guarda la legibilidad', $l1?->getAttribute('legibilidad') === 'buena');

$e1 = PrecountEvidence::find((int) $e1->getKey());
comprobar('la evidencia queda procesada, con fecha y legible', (bool) $e1->getAttribute('procesado') === true
    && $e1->getAttribute('procesado_at') !== null && (bool) $e1->getAttribute('legible') === true);
$resumenOcr = json_decode((string) $e1->getAttribute('ocr_text'), true);
comprobar('ocr_text trae el resumen JSON', is_array($resumenOcr) && ($resumenOcr['coincide'] ?? null) === true);
comprobar('el lector recibio el contexto de la mesa y los candidatos', $fake->ultimaLlamada !== null
    && ($fake->ultimaLlamada[2]['mesa'] ?? null) === '001'
    && count($fake->ultimaLlamada[2]['candidatos'] ?? []) === 3
    && ($fake->ultimaLlamada[2]['puesto'] ?? null) === 'Colegio Nacional'
    && $fake->ultimaLlamada[1] === 'image/png');

// =====================================================================
echo "=== 4. Idempotencia ===\n";

servicio($fake)->procesar((int) $e1->getKey());
comprobar('un segundo trabajo para la misma foto no llama al lector', $fake->llamadas === 1, (string) $fake->llamadas);
comprobar('y no duplica la lectura', PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $e1->getKey())->count() === 1);

// =====================================================================
echo "=== 5. Diferencia en un candidato ===\n";

[$r2, $e2] = nuevaActa($mesas[2], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$l2 = servicio(new FakeLectorE14(lectura(['resultados' => [1 => ['votos' => 120]]])))->procesar((int) $e2->getKey());

comprobar('coincide = 0', $l2?->getAttribute('coincide') === false);
comprobar('DISCREPANCIA_IA', in_array('DISCREPANCIA_IA', tiposDeAlerta($r2), true), json_encode(tiposDeAlerta($r2)));
$disc = array_values(array_filter(alertas($r2), static fn ($a): bool => $a->getAttribute('tipo') === 'DISCREPANCIA_IA'));
comprobar('es CRITICAL', ($disc[0] ?? null)?->getAttribute('severidad') === 'CRITICAL');
comprobar('el acta pasa a OBSERVADA', estadoActa($r2) === 'OBSERVADA', estadoActa($r2));
comprobar('y la mesa tambien', estadoMesa($mesas[2]) === 'OBSERVADA');
$dif = (array) $l2?->getAttribute('diferencias');
comprobar(
    'las diferencias registran candidato, digitado e IA',
    count($dif) === 1 && (int) $dif[0]['candidate_id'] === $idB && $dif[0]['digitado'] === 100 && $dif[0]['ia'] === 120,
    json_encode($dif)
);

echo "=== 6. Totales distintos ===\n";

[$r3, $e3] = nuevaActa($mesas[3], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['totales' => ['votos_nulos' => 45]])))->procesar((int) $e3->getKey());
comprobar('un total distinto da DISCREPANCIA_IA', in_array('DISCREPANCIA_IA', tiposDeAlerta($r3), true), json_encode(tiposDeAlerta($r3)));
comprobar('y observa el acta', estadoActa($r3) === 'OBSERVADA');

echo "=== 7. Encabezado de otra mesa ===\n";

[$r4, $e4] = nuevaActa($mesas[4], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['encabezado' => ['mesa' => '007']])))->procesar((int) $e4->getKey());
$tipos4 = tiposDeAlerta($r4);
comprobar('MESA_NO_COINCIDE_FOTO', in_array('MESA_NO_COINCIDE_FOTO', $tipos4, true), json_encode($tipos4));
comprobar('el acta queda OBSERVADA', estadoActa($r4) === 'OBSERVADA');

[$r4b, $e4b] = nuevaActa($mesas[5], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['encabezado' => ['mesa' => '005', 'puesto' => 'Universidad del Valle Sede Norte']])))->procesar((int) $e4b->getKey());
comprobar('un puesto distinto tambien da MESA_NO_COINCIDE_FOTO', in_array('MESA_NO_COINCIDE_FOTO', tiposDeAlerta($r4b), true), json_encode(tiposDeAlerta($r4b)));

[$r4c, $e4c] = nuevaActa($mesas[6], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['encabezado' => ['mesa' => '6', 'puesto' => 'COLEGIO NACIONAL']])))->procesar((int) $e4c->getKey());
comprobar('mesa "6" == "006" y el puesto sin distinguir mayusculas no alertan', tiposDeAlerta($r4c) === [], json_encode(tiposDeAlerta($r4c)));

echo "=== 8. Casillas en null o mala legibilidad ===\n";

[$r5, $e5] = nuevaActa($mesas[7], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['resultados' => [
    1 => ['votos' => null, 'legible' => false], 2 => ['votos' => null, 'legible' => false],
]])))->procesar((int) $e5->getKey());
$tipos5 = tiposDeAlerta($r5);
comprobar('muchas casillas en null dan ACTA_ILEGIBLE', in_array('ACTA_ILEGIBLE', $tipos5, true), json_encode($tipos5));
$ileg = array_values(array_filter(alertas($r5), static fn ($a): bool => $a->getAttribute('tipo') === 'ACTA_ILEGIBLE'));
comprobar('es WARNING', ($ileg[0] ?? null)?->getAttribute('severidad') === 'WARNING');
comprobar('los null no cuentan como diferencia ni observan el acta', !in_array('DISCREPANCIA_IA', $tipos5, true) && estadoActa($r5) === 'REPORTADA', json_encode([$tipos5, estadoActa($r5)]));

[$r5b, $e5b] = nuevaActa($mesas[8], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['legibilidad' => 'mala'])))->procesar((int) $e5b->getKey());
comprobar('legibilidad mala da ACTA_ILEGIBLE', in_array('ACTA_ILEGIBLE', tiposDeAlerta($r5b), true));
comprobar('y la evidencia queda no legible', (bool) PrecountEvidence::find((int) $e5b->getKey())->getAttribute('legible') === false);

echo "=== 9. Enmendaduras ===\n";

[$r6, $e6] = nuevaActa($mesas[1], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
servicio(new FakeLectorE14(lectura(['enmendaduras' => ['presentes' => true, 'detalle' => 'tachon en votos de Ana']])))->procesar((int) $e6->getKey());
$tipos6 = tiposDeAlerta($r6);
comprobar('ENMENDADURA_DETECTADA', $tipos6 === ['ENMENDADURA_DETECTADA'], json_encode($tipos6));
$enm = alertas($r6)[0] ?? null;
comprobar('es WARNING y cita el detalle', $enm?->getAttribute('severidad') === 'WARNING' && str_contains((string) $enm->getAttribute('mensaje'), 'tachon'));
comprobar('no cambia el estado', estadoActa($r6) === 'REPORTADA');

echo "=== 10. Acta ya VALIDADA ===\n";

[$r7, $e7] = nuevaActa($mesas[2], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20, 'VALIDADA');
servicio(new FakeLectorE14(lectura(['resultados' => [1 => ['votos' => 99]]])))->procesar((int) $e7->getKey());
comprobar('genera la alerta', in_array('DISCREPANCIA_IA', tiposDeAlerta($r7), true));
comprobar('pero el acta sigue VALIDADA', estadoActa($r7) === 'VALIDADA', estadoActa($r7));
comprobar('y la mesa tambien', estadoMesa($mesas[2]) === 'VALIDADA', estadoMesa($mesas[2]));

echo "=== 11. Candidatos ajenos al cargo ===\n";

[$r8, $e8] = nuevaActa($mesas[3], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$l8 = servicio(new FakeLectorE14(lectura(['resultados' => [3 => ['candidate_id' => $idAjeno, 'votos' => 999, 'legible' => true]]])))->procesar((int) $e8->getKey());
$guardados = array_column((array) ($l8?->getAttribute('resultado')['resultados'] ?? []), 'candidate_id');
comprobar('se descartan los candidate_id que no son del cargo', !in_array($idAjeno, $guardados, true) && count($guardados) === 3, json_encode($guardados));

echo "=== 12. Rechazo ===\n";

[$r9, $e9] = nuevaActa($mesas[4], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$fakeRechazo = new FakeLectorE14(LecturaE14::rechazada('refusal', 800, 5, 0.0033, 900));
$l9 = servicio($fakeRechazo)->procesar((int) $e9->getKey());
comprobar('la lectura queda rechazada', $l9?->getAttribute('estado') === 'rechazada', (string) $l9?->getAttribute('estado'));
comprobar('pasa a revision humana con una alerta', in_array('ACTA_ILEGIBLE', tiposDeAlerta($r9), true));
servicio($fakeRechazo)->procesar((int) $e9->getKey());
comprobar('un rechazo no se reintenta', $fakeRechazo->llamadas === 1, (string) $fakeRechazo->llamadas);

echo "=== 13. Errores del lector y reintentos ===\n";

[$r10, $e10] = nuevaActa($mesas[5], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$fakeError = new FakeLectorE14(new LectorE14Exception('429 demasiadas solicitudes', true));
$lanzo = false;

try {
    servicio($fakeError)->procesar((int) $e10->getKey());
} catch (LectorE14Exception) {
    $lanzo = true;
}

$fila10 = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $e10->getKey())->first();
comprobar('un error transitorio se relanza para que el Worker reintente', $lanzo);
comprobar('la lectura sigue pendiente, con el error anotado', $fila10?->getAttribute('estado') === 'pendiente'
    && str_contains((string) $fila10->getAttribute('error'), '429'));
comprobar('sin alertas todavia', tiposDeAlerta($r10) === []);

$lanzo = false;

try {
    servicio($fakeError)->procesar((int) $e10->getKey(), true);
} catch (Throwable) {
    $lanzo = true;
}

$fila10 = PrecountLecturaIa::find((int) $fila10->getKey());
comprobar('en el ultimo intento queda fallida sin relanzar', !$lanzo && $fila10->getAttribute('estado') === 'fallida');
comprobar('y avisa a coordinacion', in_array('ACTA_ILEGIBLE', tiposDeAlerta($r10), true));

[$r11, $e11] = nuevaActa($mesas[6], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$fakeDefinitivo = new FakeLectorE14(new LectorE14Exception('401 clave invalida', false));
$lanzo = false;

try {
    servicio($fakeDefinitivo)->procesar((int) $e11->getKey());
} catch (Throwable) {
    $lanzo = true;
}

comprobar('un error definitivo no se reintenta: queda fallida de inmediato', !$lanzo
    && PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $e11->getKey())->first()?->getAttribute('estado') === 'fallida');

echo "=== 14. Worker: tres intentos y 'fallida' ===\n";

$db->affectingStatement('DELETE FROM jobs');
[$r12, $e12] = nuevaActa($mesas[7], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$fakeWorker = new FakeLectorE14(new LectorE14Exception('503 sobrecargado', true));
$worker = new Worker(lecturaActas: servicio($fakeWorker));
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $e12->getKey()], 'ia');

for ($pasada = 1; $pasada <= 3; ++$pasada) {
    $db->affectingStatement("UPDATE jobs SET available_at = 0 WHERE queue = 'ia'");
    $worker->trabajar('ia');
}

$fila12 = PrecountLecturaIa::where('precount_lecturas_ia.precount_evidence_id', '=', $e12->getKey())->first();
comprobar('el Worker llamo al lector 3 veces', $fakeWorker->llamadas === 3, (string) $fakeWorker->llamadas);
comprobar('el trabajo se descarto y la lectura quedo fallida', Queue::pending('ia') === 0
    && (int) ($db->selectOne("SELECT COUNT(*) AS n FROM jobs WHERE queue = 'ia'")['n'] ?? 1) === 0
    && $fila12?->getAttribute('estado') === 'fallida', (string) $fila12?->getAttribute('estado'));
comprobar('y queda la alerta para coordinacion', in_array('ACTA_ILEGIBLE', tiposDeAlerta($r12), true));

[$r13, $e13] = nuevaActa($mesas[8], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20);
$fakeOk = new FakeLectorE14(lectura());
$workerOk = new Worker(lecturaActas: servicio($fakeOk));
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $e13->getKey()], 'ia');
Queue::push('preconteo:leer-acta', ['evidence_id' => (int) $e13->getKey()], 'ia');
$hechos = $workerOk->trabajar('ia');
comprobar('el Worker despacha preconteo:leer-acta', $hechos === 2 && $fakeOk->llamadas === 1, "{$hechos} trabajos, {$fakeOk->llamadas} llamadas");

// =====================================================================
echo "=== 15. Comparador (unidad) ===\n";

$cmp = new ComparadorE14();
$ctx = ['mesa' => '001', 'puesto' => 'Colegio Nacional', 'candidatos' => [
    ['candidate_id' => 1, 'nombre' => 'A'], ['candidate_id' => 2, 'nombre' => 'B'],
]];
$dig = ['total_sufragantes' => 10, 'votos_nulos' => 1, 'votos_no_marcados' => 1, 'votos' => [1 => 5, 2 => 3]];
$lect = [
    'encabezado' => ['mesa' => '001', 'puesto' => 'Colegio Nacional'],
    'totales' => ['sufragantes_e11' => 10, 'votos_nulos' => 1, 'votos_no_marcados' => 1],
    'resultados' => [['candidate_id' => 1, 'votos' => 5, 'legible' => true], ['candidate_id' => 2, 'votos' => 3, 'legible' => true]],
    'enmendaduras' => ['presentes' => false, 'detalle' => null], 'legibilidad' => 'buena',
];
$res = $cmp->comparar($dig, $lect, $ctx);
comprobar('lectura identica: coincide y sin alertas', $res['coincide'] && $res['alertas'] === [] && $res['porcentaje_null'] === 0.0);

$lect2 = $lect;
$lect2['resultados'][0] = ['candidate_id' => 1, 'votos' => null, 'legible' => false];
$lect2['resultados'][1] = ['candidate_id' => 2, 'votos' => 4, 'legible' => true];
$res2 = $cmp->comparar($dig, $lect2, $ctx);
comprobar('un null no es diferencia; un numero distinto si', count($res2['diferencias']) === 1 && $res2['diferencias'][0]['candidate_id'] === 2);
comprobar('1 de 5 casillas en null (20 %) no supera el umbral', !in_array('ACTA_ILEGIBLE', array_column($res2['alertas'], 'tipo'), true), json_encode($res2['porcentaje_null']));

$lect3 = $lect;
$lect3['totales']['votos_nulos'] = null;
$lect3['resultados'][0]['votos'] = null;
$res3 = $cmp->comparar($dig, $lect3, $ctx);
comprobar('2 de 5 casillas en null (40 %) da ACTA_ILEGIBLE', in_array('ACTA_ILEGIBLE', array_column($res3['alertas'], 'tipo'), true));

// =====================================================================
echo "=== 16. Revision del acta: endpoint JSON ===\n";

[$rRev, $eRev] = nuevaActa($mesas[1], [$idA => 200, $idB => 100, $idC => 50], 400, 30, 20, 'REPORTADA', (int) $testigo->getKey());
servicio(new FakeLectorE14(lectura(['resultados' => [1 => ['votos' => 120]]])))->procesar((int) $eRev->getKey());
$ruta = '/api/internal/preconteo/acta/' . $rRev->getKey() . '/revision';

$sinToken = $app->handle(Request::create('GET', $ruta, [], [], ['Accept' => 'application/json']));
comprobar('sin token: 401', $sinToken->status() === 401);
$comoTestigo = $app->handle(Request::create('GET', $ruta, [], [], $cabTestigo));
comprobar('un testigo: 403', $comoTestigo->status() === 403, (string) $comoTestigo->status());
$comoCoord = $app->handle(Request::create('GET', $ruta, [], [], $cabCoord));
$rev = $comoCoord->decoded()['data'] ?? [];
comprobar('el coordinador: 200', $comoCoord->status() === 200, $comoCoord->content());
comprobar('trae acta, evidencias, lectura de IA, comparacion y alertas', isset($rev['record'], $rev['evidencias'], $rev['lectura_ia'], $rev['comparacion'], $rev['alertas'])
    && $rev['record']['id'] === (int) $rRev->getKey() && $rev['record']['mesa'] === '001');
comprobar('la foto se pide por el endpoint de evidencia (no por imagen_url)', str_starts_with((string) ($rev['evidencias'][0]['url'] ?? ''), '/api/internal/preconteo/evidencia/' . $eRev->getKey() . '/imagen'));
$filaB = array_values(array_filter($rev['comparacion']['candidatos'] ?? [], static fn (array $c): bool => $c['candidate_id'] === $idB));
comprobar('marca la diferencia: digitado 100, IA 120', ($filaB[0]['digitado'] ?? null) === 100 && ($filaB[0]['ia'] ?? null) === 120 && ($filaB[0]['difiere'] ?? false) === true, json_encode($filaB));
comprobar('la lectura de IA indica que no coincide', ($rev['lectura_ia']['coincide'] ?? null) === false);
$noExiste = $app->handle(Request::create('GET', '/api/internal/preconteo/acta/999999/revision', [], [], $cabCoord));
comprobar('un acta inexistente: 404', $noExiste->status() === 404);

// =====================================================================
echo "=== 17. Foto del acta: permisos, cabeceras y path traversal ===\n";

$rutaImg = '/api/internal/preconteo/evidencia/' . $eRev->getKey() . '/imagen';

$dueno = $app->handle(Request::create('GET', $rutaImg, [], [], $cabTestigo));
comprobar('el testigo que subio el acta: 200', $dueno->status() === 200, (string) $dueno->status());
comprobar('con el Content-Type correcto', ($dueno->headers()['Content-Type'] ?? '') === 'image/png', (string) ($dueno->headers()['Content-Type'] ?? ''));
comprobar('Cache-Control privado de 300 s', ($dueno->headers()['Cache-Control'] ?? '') === 'private, max-age=300');
comprobar('y nosniff', ($dueno->headers()['X-Content-Type-Options'] ?? '') === 'nosniff');
comprobar('el cuerpo es la imagen', str_starts_with($dueno->content(), "\x89PNG"));

$otro = $app->handle(Request::create('GET', $rutaImg, [], [], $cabOtro));
comprobar('otro testigo: 403', $otro->status() === 403, (string) $otro->status());
$coord = $app->handle(Request::create('GET', $rutaImg, [], [], $cabCoord));
comprobar('el coordinador: 200', $coord->status() === 200);
$sinAuthImg = $app->handle(Request::create('GET', $rutaImg, [], [], ['Accept' => 'application/json']));
comprobar('sin token: 401', $sinAuthImg->status() === 401);
$inexistente = $app->handle(Request::create('GET', '/api/internal/preconteo/evidencia/999999/imagen', [], [], $cabCoord));
comprobar('un id inexistente: 404', $inexistente->status() === 404);
$miniatura = $app->handle(Request::create('GET', $rutaImg, ['miniatura' => '1'], [], $cabTestigo));
comprobar('la miniatura tambien se sirve (jpeg)', $miniatura->status() === 200 && ($miniatura->headers()['Content-Type'] ?? '') === 'image/jpeg', (string) $miniatura->status());

// Un secreto fuera del directorio de actas que ningun nombre guardado debe poder alcanzar.
$secreto = dirname($directorioActas) . DIRECTORY_SEPARATOR . 'secreto-e14-test.txt';
file_put_contents($secreto, 'SECRETO');
$barra = chr(92);

$intentos = [
    '../' . basename($secreto),
    '/storage/uploads/actas/../../../' . basename($secreto),
    '..' . $barra . basename($secreto),
    '/storage/uploads/actas/..' . $barra . '..' . $barra . basename($secreto),
    '....//' . basename($secreto),
    '%2e%2e/' . basename($secreto),
    $directorioActas . DIRECTORY_SEPARATOR . '..' . DIRECTORY_SEPARATOR . basename($secreto),
    '/etc/passwd',
    'C:' . $barra . 'Windows' . $barra . 'win.ini',
    "x\0.png",
];

$filtrados = 0;

foreach ($intentos as $malicioso) {
    $db->affectingStatement('UPDATE precount_evidence SET imagen_url = ?, thumbnail_url = ? WHERE id = ?', [$malicioso, $malicioso, (int) $eRev->getKey()]);
    $resp = $app->handle(Request::create('GET', $rutaImg, [], [], $cabCoord));
    $respMini = $app->handle(Request::create('GET', $rutaImg, ['miniatura' => '1'], [], $cabCoord));

    if (str_contains($resp->content(), 'SECRETO') || str_contains($respMini->content(), 'SECRETO') || $resp->status() === 200 || $respMini->status() === 200) {
        ++$filtrados;
        echo "    escapo: {$malicioso}\n";
    }
}

comprobar('ningun nombre guardado con ../ o rutas absolutas puede salirse del directorio', $filtrados === 0, (string) $filtrados);
comprobar('ActaAlmacen::resolver rechaza el traversal directamente', ActaAlmacen::resolver('../' . basename($secreto)) === null
    && ActaAlmacen::resolver($secreto) === null);
@unlink($secreto);

// Se restaura la evidencia a su nombre real para lo que sigue.
$db->affectingStatement('UPDATE precount_evidence SET imagen_url = ?, thumbnail_url = ? WHERE id = ?', [
    (string) $eRev->getAttribute('imagen_url'), $eRev->getAttribute('thumbnail_url'), (int) $eRev->getKey(),
]);

// =====================================================================
echo "=== 18. Pantalla de revision (web) ===\n";

$html = ['Accept' => 'text/html'];
$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$paginaRev = '/dia-d/acta/' . $rRev->getKey();

$_SESSION = [];
$sinSesion = $app->handle(Request::create('GET', $paginaRev, [], [], $html));
comprobar('sin sesion redirige a la entrada', $sinSesion->status() === 302 && ($sinSesion->headers()['Location'] ?? '') === '/login');

$entrar($testigo);
$webTestigo = $app->handle(Request::create('GET', $paginaRev, [], [], $html));
comprobar('un testigo no abre la revision: 403', $webTestigo->status() === 403, (string) $webTestigo->status());

$entrar($coordinador);
$webCoord = $app->handle(Request::create('GET', $paginaRev, [], [], $html));
comprobar('el coordinador la abre: 200', $webCoord->status() === 200, (string) $webCoord->status());
comprobar('muestra la foto, lo digitado y la lectura de la IA', str_contains($webCoord->content(), '/dia-d/evidencia/' . $eRev->getKey() . '/imagen')
    && str_contains($webCoord->content(), 'Digitado por el testigo') && str_contains($webCoord->content(), 'Lectura de la IA'));
comprobar('resalta las diferencias', str_contains($webCoord->content(), 'bg-red-50'));
comprobar('trae los botones de validar y observar con token CSRF', str_contains($webCoord->content(), 'value="VALIDAR"')
    && str_contains($webCoord->content(), 'value="OBSERVAR"') && str_contains($webCoord->content(), 'name="_token"'));

$imgWeb = $app->handle(Request::create('GET', '/dia-d/evidencia/' . $eRev->getKey() . '/imagen', [], [], $html));
comprobar('la foto sale tambien por la ruta web autenticada', $imgWeb->status() === 200 && ($imgWeb->headers()['Content-Type'] ?? '') === 'image/png');

$validarWeb = $app->handle(Request::create('POST', $paginaRev . '/validar', [], [
    '_token' => Session::token(), 'accion' => 'VALIDAR', 'comentario' => 'Revisada con la foto',
], $form));
comprobar('validar desde la pantalla redirige a la revision', $validarWeb->status() === 302);
comprobar('y el acta queda VALIDADA', estadoActa($rRev) === 'VALIDADA', estadoActa($rRev));
comprobar('y la mesa tambien', estadoMesa($mesas[1]) === 'VALIDADA');

$diaD = $app->handle(Request::create('GET', '/dia-d', ['election_position_id' => $idCargo, 'scope_type' => 'MUNICIPIO', 'scope_id' => $bogota->getKey()], [], $html));
comprobar('el tablero del dia D enlaza las alertas a la revision', str_contains($diaD->content(), '/dia-d/acta/'), (string) $diaD->status());

// =====================================================================
echo "=== 19. ClaudeLectorE14 (sin red) ===\n";

// Transportador PSR-18 falso: captura el request y devuelve una respuesta programada.
$transportador = new class () implements Psr\Http\Client\ClientInterface {
    /** @var list<Psr\Http\Message\RequestInterface> */
    public array $peticiones = [];

    public ?string $respuesta = null;

    public int $estado = 200;

    public function sendRequest(Psr\Http\Message\RequestInterface $request): Psr\Http\Message\ResponseInterface
    {
        $this->peticiones[] = $request;

        return new GuzzleHttp\Psr7\Response($this->estado, ['Content-Type' => 'application/json'], (string) $this->respuesta);
    }
};

$mensajeApi = static fn (array $cambios = []): string => (string) json_encode($cambios + [
    'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5',
    'content' => [['type' => 'text', 'text' => json_encode(lectura())]],
    'stop_reason' => 'end_turn', 'stop_sequence' => null,
    'usage' => ['input_tokens' => 3000, 'output_tokens' => 1500],
]);

$clienteFalso = new Anthropic\Client(apiKey: 'sk-ant-falsa-de-prueba', requestOptions: ['transporter' => $transportador, 'maxRetries' => 0]);
$claude = new ClaudeLectorE14(['modelo_e14' => 'claude-opus-5-5', 'e14_esfuerzo' => 'medium', 'e14_fallback' => false], $clienteFalso);

$contextoClaude = (new LecturaActaService())->construirContexto($rRev);
$transportador->respuesta = $mensajeApi();
$leida = $claude->leer(imagepngString(3000, 2000), 'image/png', $contextoClaude);

$peticion = $transportador->peticiones[0] ?? null;
$cuerpo = $peticion === null ? [] : (array) json_decode((string) $peticion->getBody(), true);
comprobar('la llamada va a /v1/messages con la clave del cliente en la cabecera de autorizacion', $peticion !== null
    && str_ends_with($peticion->getUri()->getPath(), '/v1/messages') && $peticion->getHeaderLine('Authorization') === 'Bearer sk-ant-falsa-de-prueba', json_encode([$peticion?->getUri()->getPath(), $peticion?->getHeaders()]));
comprobar('lleva la cabecera anthropic-version', $peticion?->getHeaderLine('anthropic-version') !== '');
comprobar('modelo y max_tokens', ($cuerpo['model'] ?? null) === 'claude-opus-5-5' && ($cuerpo['max_tokens'] ?? null) === 16000, json_encode([$cuerpo['model'] ?? null, $cuerpo['max_tokens'] ?? null]));
comprobar('sin thinking, temperature ni top_p', !array_key_exists('thinking', $cuerpo) && !array_key_exists('temperature', $cuerpo) && !array_key_exists('top_p', $cuerpo));
comprobar('output_config con effort medium y formato json_schema', ($cuerpo['output_config']['effort'] ?? null) === 'medium'
    && ($cuerpo['output_config']['format']['type'] ?? null) === 'json_schema');
$esquema = $cuerpo['output_config']['format']['schema'] ?? [];
comprobar('el esquema es estricto: additionalProperties=false y todo required', ($esquema['additionalProperties'] ?? null) === false
    && ($esquema['required'] ?? []) === array_keys($esquema['properties'] ?? [])
    && ($esquema['properties']['totales']['additionalProperties'] ?? null) === false);
comprobar('el candidate_id del esquema es un enum de los candidatos del cargo', ($esquema['properties']['resultados']['items']['properties']['candidate_id']['enum'] ?? null) === [$idA, $idB, $idC],
    json_encode($esquema['properties']['resultados']['items']['properties']['candidate_id'] ?? null));
comprobar('el system prompt describe el E-14 y la regla de null', str_contains((string) ($cuerpo['system'] ?? ''), 'E-14') && str_contains((string) ($cuerpo['system'] ?? ''), 'null'));

$contenido = $cuerpo['messages'][0]['content'] ?? [];
comprobar('el mensaje trae primero el bloque de imagen y despues el de texto', ($contenido[0]['type'] ?? null) === 'image' && ($contenido[1]['type'] ?? null) === 'text');
comprobar('la imagen va en base64 con media_type image/jpeg', ($contenido[0]['source']['type'] ?? null) === 'base64'
    && ($contenido[0]['source']['media_type'] ?? null) === 'image/jpeg' && !array_key_exists('mediaType', $contenido[0]['source'] ?? []));
$jpegEnviado = base64_decode((string) ($contenido[0]['source']['data'] ?? ''), true);
$dimEnviada = $jpegEnviado === false ? false : getimagesizefromstring($jpegEnviado);
comprobar('la imagen enviada es JPEG y se redimensiono a 2000 px de lado largo (de 3000x2000)', is_array($dimEnviada)
    && $dimEnviada['mime'] === 'image/jpeg' && max($dimEnviada[0], $dimEnviada[1]) === 2000, json_encode($dimEnviada));
comprobar('el texto incluye la mesa, el puesto y los candidatos con su id', str_contains((string) ($contenido[1]['text'] ?? ''), 'Colegio Nacional')
    && str_contains((string) ($contenido[1]['text'] ?? ''), $idA . ' | 01 | Partido Uno | Ana Restrepo'));

comprobar('se interpreta la respuesta: resultado, tokens y costo', $leida->rechazada === false && ($leida->resultado['corporacion'] ?? null) === 'ALCALDIA'
    && $leida->tokensEntrada === 3000 && $leida->tokensSalida === 1500, json_encode([$leida->tokensEntrada, $leida->tokensSalida]));
comprobar('costo = 3000 x 4/M + 1500 x 20/M = 0.042 USD', abs($leida->costoUsd - 0.042) < 0.000001, (string) $leida->costoUsd);

$transportador->respuesta = $mensajeApi(['stop_reason' => 'refusal', 'content' => []]);
$rechazo = $claude->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
comprobar('stop_reason refusal da una lectura rechazada (sin leer el contenido)', $rechazo->rechazada === true && $rechazo->resultado === null);

$transportador->respuesta = $mensajeApi(['stop_reason' => 'max_tokens']);
$excepcion = null;

try {
    $claude->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
} catch (LectorE14Exception $e) {
    $excepcion = $e;
}

comprobar('stop_reason max_tokens es un error no reintentable', $excepcion !== null && $excepcion->reintentable === false);

$transportador->estado = 429;
$transportador->respuesta = (string) json_encode(['type' => 'error', 'error' => ['type' => 'rate_limit_error', 'message' => 'Rate limited']]);
$excepcion = null;

try {
    $claude->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
} catch (LectorE14Exception $e) {
    $excepcion = $e;
}

comprobar('un 429 se convierte en error reintentable', $excepcion !== null && $excepcion->reintentable === true);

$transportador->estado = 500;
$transportador->respuesta = (string) json_encode(['type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'Boom']]);
$excepcion = null;

try {
    $claude->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
} catch (LectorE14Exception $e) {
    $excepcion = $e;
}

comprobar('un 5xx se convierte en error reintentable', $excepcion !== null && $excepcion->reintentable === true);

$transportador->estado = 401;
$transportador->respuesta = (string) json_encode(['type' => 'error', 'error' => ['type' => 'authentication_error', 'message' => 'invalid x-api-key']]);
$excepcion = null;

try {
    $claude->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
} catch (LectorE14Exception $e) {
    $excepcion = $e;
}

comprobar('un 401 es definitivo (no reintentable)', $excepcion !== null && $excepcion->reintentable === false);

// Respaldo ante rechazos (API beta): fallbacks + cabecera beta.
$transportador->estado = 200;
$transportador->respuesta = $mensajeApi();
$transportador->peticiones = [];
$conFallback = new ClaudeLectorE14(['modelo_e14' => 'claude-opus-5-5', 'e14_fallback' => true], $clienteFalso);
$conFallback->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
$pet = $transportador->peticiones[0] ?? null;
$cuerpoFb = $pet === null ? [] : (array) json_decode((string) $pet->getBody(), true);
comprobar('con respaldo activo usa fallbacks=default y la cabecera beta server-side-fallback-2026-07-01', ($cuerpoFb['fallbacks'] ?? null) === 'default'
    && str_contains($pet?->getHeaderLine('anthropic-beta') ?? '', 'server-side-fallback-2026-07-01'),
    json_encode([$cuerpoFb['fallbacks'] ?? null, $pet?->getHeaderLine('anthropic-beta')]));
comprobar('la API beta recibe el mismo output_config', ($cuerpoFb['output_config']['format']['type'] ?? null) === 'json_schema');

$claveFalta = new ClaudeLectorE14(['api_key' => '']);
$excepcion = null;

try {
    $claveFalta->leer(imagepngString(100, 100), 'image/png', $contextoClaude);
} catch (LectorE14Exception $e) {
    $excepcion = $e;
}

comprobar('sin ANTHROPIC_API_KEY falla sin llamar a la red', $excepcion !== null && $excepcion->reintentable === false, json_encode([get_class($excepcion ?? new stdClass()), $excepcion?->getMessage()]));

echo "=== 20. Preprocesado de imagen ===\n";

$grande = ClaudeLectorE14::preprocesar(imagepngString(4000, 1000));
$d = getimagesizefromstring($grande);
comprobar('una imagen de 4000x1000 pasa a 2000x500 en JPEG', is_array($d) && $d['mime'] === 'image/jpeg' && $d[0] === 2000 && $d[1] === 500, json_encode($d));
$vertical = getimagesizefromstring(ClaudeLectorE14::preprocesar(imagepngString(1000, 3000)));
comprobar('una vertical de 1000x3000 pasa a 667x2000', is_array($vertical) && $vertical[1] === 2000 && $vertical[0] === 667, json_encode($vertical));
$chica = getimagesizefromstring(ClaudeLectorE14::preprocesar(imagepngString(800, 600)));
comprobar('una imagen chica no se agranda', is_array($chica) && $chica[0] === 800 && $chica[1] === 600);
comprobar('el resultado pesa menos de 5 MB', strlen($grande) < 5_000_000);

// Orientacion EXIF: JPEG de 300x100 con Orientation = 6 debe quedar vertical (100x300).
$im = imagecreatetruecolor(300, 100);
ob_start();
imagejpeg($im, null, 90);
$jpegPlano = (string) ob_get_clean();
imagedestroy($im);
// Segmento APP1 con Exif minimo (little endian, un solo IFD0 con Orientation=6).
$tiff = "II*\x00\x08\x00\x00\x00" . "\x01\x00" . "\x12\x01\x03\x00\x01\x00\x00\x00\x06\x00\x00\x00" . "\x00\x00\x00\x00";
$exif = "Exif\x00\x00" . $tiff;
$jpegExif = substr($jpegPlano, 0, 2) . "\xFF\xE1" . pack('n', strlen($exif) + 2) . $exif . substr($jpegPlano, 2);
$conExif = getimagesizefromstring(ClaudeLectorE14::preprocesar($jpegExif));

if (function_exists('exif_read_data')) {
    comprobar('la orientacion EXIF se corrige (300x100 con Orientation 6 queda 100x300)', is_array($conExif) && $conExif[0] === 100 && $conExif[1] === 300, json_encode($conExif));
} else {
    comprobar('sin la extension exif se omite la correccion de orientacion', is_array($conExif) && $conExif[0] === 300);
}

$basura = null;

try {
    ClaudeLectorE14::preprocesar('esto no es una imagen');
} catch (LectorE14Exception $e) {
    $basura = $e;
}

comprobar('un archivo que no es imagen es un error definitivo', $basura !== null && $basura->reintentable === false);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";
exit($falla === 0 ? 0 : 1);
