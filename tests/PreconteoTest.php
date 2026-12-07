<?php

declare(strict_types=1);

/**
 * Prueba del preconteo del dia D: catalogos publicos, captura de actas
 * con sus validaciones automaticas, validacion por coordinacion y
 * agregados territoriales en los cuatro niveles.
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
use App\Core\Hash;
use App\Core\Request;
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\MesaCargoStatus;
use App\Models\Municipio;
use App\Models\Departamento;
use App\Models\PrecountAggregate;
use App\Models\PrecountEvidence;
use App\Models\PrecountRecord;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;

$app = App::boot($base);
$db = Database::connection();

// El entorno decide si los catalogos vacios devuelven datos de ejemplo.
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

// ---------------------------------------------------------------------
// Datos: un municipio con dos puestos y cuatro mesas
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'reportes',
    'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion',
    'donaciones', 'donantes', 'gastos', 'topes_legales',
    'eventos_asistencia', 'eventos',
    'segmento_votante', 'segmentos', 'contactos', 'votantes',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'divipol_importaciones', 'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$depto = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$otroDepto = Departamento::create(['codigo' => '05', 'nombre' => 'Antioquia', 'region' => 'Andina']);

$bogota = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);
$medellin = Municipio::create([
    'codigo' => '05001', 'codigo_departamento' => '05', 'codigo_municipio' => '001',
    'nombre' => 'Medellin', 'departamento_id' => $otroDepto->getKey(), 'tipo' => 'municipio',
]);

$puesto1 = PuestoVotacion::create([
    'codigo' => 'PV-001', 'municipio_id' => $bogota->getKey(),
    'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 2,
]);
$puesto2 = PuestoVotacion::create([
    'codigo' => 'PV-002', 'municipio_id' => $bogota->getKey(),
    'nombre' => 'Universidad Central', 'direccion' => 'Calle 2', 'numero_mesas' => 1,
]);
$puestoLejano = PuestoVotacion::create([
    'codigo' => 'PV-003', 'municipio_id' => $medellin->getKey(),
    'nombre' => 'Coliseo', 'direccion' => 'Calle 3', 'numero_mesas' => 1,
]);

function crearMesa(PuestoVotacion $puesto, string $numero): Mesa
{
    return Mesa::create([
        'numero' => $numero,
        'puesto_votacion_id' => $puesto->getKey(),
        'votantes_habilitados' => 350,
    ]);
}

$mesa1 = crearMesa($puesto1, '001');
$mesa2 = crearMesa($puesto1, '002');
$mesa3 = crearMesa($puesto2, '003');
$mesaLejana = crearMesa($puestoLejano, '004');

$eleccion = Election::create([
    'year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24',
    'nombre' => 'Elecciones Territoriales 2027', 'activa' => true,
]);
$eleccionInactiva = Election::create([
    'year' => 2023, 'tipo' => 'territorial', 'fecha' => '2023-10-29',
    'nombre' => 'Elecciones 2023', 'activa' => false,
]);

$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia',
    'nombre' => 'Alcaldia de Bogota', 'nivel' => 'municipal',
]);
$concejo = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'concejo',
    'nombre' => 'Concejo de Bogota', 'nivel' => 'municipal',
]);

$candA = Candidato::create([
    'election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana Restrepo',
    'partido_politico' => 'Partido Uno', 'numero_tarjeton' => '01', 'activo' => true,
]);
$candB = Candidato::create([
    'election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno Salas',
    'partido_politico' => 'Partido Dos', 'numero_tarjeton' => '02', 'activo' => true,
]);
$candInactivo = Candidato::create([
    'election_position_id' => $alcaldia->getKey(), 'nombre' => 'Retirado',
    'numero_tarjeton' => '03', 'activo' => false,
]);
$candConcejo = Candidato::create([
    'election_position_id' => $concejo->getKey(), 'nombre' => 'Carla Diaz',
    'numero_tarjeton' => '01', 'activo' => true,
]);

$rolTestigo = Role::where('name', 'testigo')->first();
$rolCoord = Role::where('name', 'coordinador')->first();

function crearUsuario(Role $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo,
        'password' => Hash::make('ClaveSegura123'),
        'first_name' => 'Nombre',
        'last_name' => 'Apellido',
        'document_type' => 'CC',
        'document_number' => $doc,
        'role_id' => $rol->getKey(),
        'is_active' => true,
    ]);
}

$testigo = crearUsuario($rolTestigo, 'testigo@plataforma.test', '1111111111');
$coordinador = crearUsuario($rolCoord, 'coord@plataforma.test', '2222222222');

// El testigo solo reporta las mesas que tiene asignadas: mesa 1 y 2 y la
// lejana por mesa concreta, y todo el puesto 2 (mesa 3) por puesto.
$cargoCampana = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana A', 'slug' => 'campana-a', 'cargo_electoral_id' => $cargoCampana->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta',
    'candidato_nombre' => 'Candidata Uno', 'estado' => 'activa',
]);

// Cada testigo necesita su vinculo activo con la campana.
function vincular(User $usuario, Campana $campana, Role $rol, bool $activo = true): void
{
    $usuario->campanas()->attach($campana->getKey(), ['role_id' => $rol->getKey(), 'is_active' => $activo ? 1 : 0]);
}

vincular($testigo, $campana, $rolTestigo);

foreach ([$mesa1, $mesa2, $mesaLejana] as $mesaAsignada) {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
        'puesto_votacion_id' => $mesaAsignada->getAttribute('puesto_votacion_id'),
        'mesa_id' => $mesaAsignada->getKey(), 'tipo' => 'principal', 'is_active' => true,
    ]);
}
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puesto2->getKey(), 'mesa_id' => null, 'tipo' => 'principal', 'is_active' => true,
]);
$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabTestigo = $json + ['Authorization' => 'Bearer ' . Auth::createToken($testigo, 'prueba')];
$cabCoord = $json + ['Authorization' => 'Bearer ' . Auth::createToken($coordinador, 'prueba')];
$publico = ['Accept' => 'application/json'];

$idAlcaldia = (int) $alcaldia->getKey();

echo "=== 1. Catalogos publicos ===\n";

$elecciones = $app->handle(Request::create('GET', '/api/preconteo/elecciones', [], [], $publico));
comprobar('las elecciones son publicas, sin token', $elecciones->status() === 200, (string) $elecciones->status());
comprobar(
    'solo lista las elecciones activas',
    count($elecciones->decoded()['data'] ?? []) === 1,
    json_encode(count($elecciones->decoded()['data'] ?? []))
);
comprobar('marca que no son datos de ejemplo', ($elecciones->decoded()['is_example_data'] ?? null) === false);

$cargos = $app->handle(Request::create('GET', '/api/preconteo/elecciones/' . $eleccion->getKey() . '/cargos', [], [], $publico));
comprobar('los cargos de la eleccion responden 200', $cargos->status() === 200, $cargos->content());
comprobar('devuelve los 2 cargos', count($cargos->decoded()['data'] ?? []) === 2);

$cargosInexistente = $app->handle(Request::create('GET', '/api/preconteo/elecciones/999999/cargos', [], [], $publico));
comprobar('una eleccion inexistente da 404', $cargosInexistente->status() === 404);

$candidatos = $app->handle(Request::create('GET', '/api/preconteo/candidatos', ['election_position_id' => $idAlcaldia], [], $publico));
comprobar('los candidatos responden 200', $candidatos->status() === 200, $candidatos->content());
comprobar(
    'solo lista los candidatos activos del cargo',
    count($candidatos->decoded()['data'] ?? []) === 2,
    json_encode(count($candidatos->decoded()['data'] ?? []))
);

$sinCargo = $app->handle(Request::create('GET', '/api/preconteo/candidatos', [], [], $publico));
comprobar('los candidatos exigen election_position_id', $sinCargo->status() === 422);

echo "=== 2. Captura de actas ===\n";

$sinAuth = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], [], $publico));
comprobar('cargar un acta exige autenticacion', $sinAuth->status() === 401);

// Acta coherente: 200 + 150 candidatos, 30 nulos, 20 no marcados = 400.
$actaBuena = [
    'polling_table_id' => $mesa1->getKey(),
    'election_position_id' => $idAlcaldia,
    'total_sufragantes' => 400,
    'votos_nulos' => 30,
    'votos_no_marcados' => 20,
    'resultados' => [
        ['candidate_id' => $candA->getKey(), 'votos' => 200],
        ['candidate_id' => $candB->getKey(), 'votos' => 150],
    ],
    'gps' => ['lat' => 4.711, 'lng' => -74.0721],
    'offline' => true,
];

$cargar = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaBuena, $cabTestigo));
$datosActa = $cargar->decoded()['data'] ?? [];

comprobar('cargar acta responde 201', $cargar->status() === 201, $cargar->content());
comprobar('la primera version es la 1', ($datosActa['version'] ?? null) === 1);
comprobar(
    'un acta que cuadra queda REPORTADA',
    ($datosActa['estado'] ?? null) === 'REPORTADA',
    json_encode($datosActa['estado'] ?? null)
);
comprobar('un acta que cuadra no genera alertas', ($datosActa['alertas'] ?? null) === []);

$idActa1 = (int) ($datosActa['record_id'] ?? 0);
$acta1 = PrecountRecord::find($idActa1);

comprobar('se guardan los votos por candidato', $acta1->votes()->count() === 2);
comprobar(
    'el total de votos suma candidatos, nulos y no marcados',
    $acta1->getTotalVotosAttribute() === 400,
    (string) $acta1->getTotalVotosAttribute()
);
comprobar('se guarda la trazabilidad del reporte', $acta1->metadata !== null);
comprobar(
    'la trazabilidad guarda el rol y el GPS',
    (string) $acta1->metadata->getAttribute('rol') === 'testigo'
        && (float) $acta1->metadata->getAttribute('gps_lat') === 4.711,
    json_encode([$acta1->metadata->getAttribute('rol'), $acta1->metadata->getAttribute('gps_lat')])
);
comprobar('se registra que venia de una captura sin conexion', (bool) $acta1->metadata->getAttribute('offline') === true);

$estadoMesa = MesaCargoStatus::where('mesa_cargo_status.mesa_id', '=', $mesa1->getKey())
    ->where('mesa_cargo_status.cargo_id', '=', $idAlcaldia)
    ->first();
comprobar('la mesa queda marcada como reportada', $estadoMesa !== null && (string) $estadoMesa->getAttribute('estado') === 'REPORTADA');

// Acta que no cuadra: 400 sufragantes pero solo 300 tarjetones.
$actaMala = $actaBuena;
$actaMala['polling_table_id'] = $mesa2->getKey();
$actaMala['resultados'] = [
    ['candidate_id' => $candA->getKey(), 'votos' => 150],
    ['candidate_id' => $candB->getKey(), 'votos' => 100],
];

$cargarMala = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaMala, $cabTestigo));
$datosMala = $cargarMala->decoded()['data'] ?? [];

comprobar('un acta que no cuadra tambien se acepta', $cargarMala->status() === 201, $cargarMala->content());
comprobar(
    'pero queda OBSERVADA por la alerta critica',
    ($datosMala['estado'] ?? null) === 'OBSERVADA',
    json_encode($datosMala['estado'] ?? null)
);
comprobar(
    'la alerta es de suma invalida y critica',
    ($datosMala['alertas'][0]['tipo'] ?? null) === 'SUMA_INVALIDA'
        && ($datosMala['alertas'][0]['severidad'] ?? null) === 'CRITICAL',
    json_encode($datosMala['alertas'][0] ?? null)
);

// Votos que superan a los sufragantes.
$actaExcedida = $actaBuena;
$actaExcedida['polling_table_id'] = $mesa3->getKey();
$actaExcedida['total_sufragantes'] = 100;
$actaExcedida['votos_nulos'] = 0;
$actaExcedida['votos_no_marcados'] = 0;
$actaExcedida['resultados'] = [['candidate_id' => $candA->getKey(), 'votos' => 500]];

$cargarExcedida = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaExcedida, $cabTestigo));
$tipos = array_column($cargarExcedida->decoded()['data']['alertas'] ?? [], 'tipo');

comprobar(
    'se detecta que los votos superan a los sufragantes',
    in_array('VOTOS_SUPERAN_SUFRAGANTES', $tipos, true),
    json_encode($tipos)
);

$candidatoAjeno = $actaBuena;
$candidatoAjeno['polling_table_id'] = $mesa3->getKey();
$candidatoAjeno['resultados'] = [['candidate_id' => $candConcejo->getKey(), 'votos' => 400]];

$cargarAjeno = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $candidatoAjeno, $cabTestigo));
comprobar(
    'no se aceptan votos de un candidato de otro cargo',
    $cargarAjeno->status() === 422,
    (string) $cargarAjeno->status() . ' ' . $cargarAjeno->content()
);

$sinResultados = $actaBuena;
$sinResultados['resultados'] = [];
$cargarSinResultados = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $sinResultados, $cabTestigo));
comprobar('un acta sin resultados da 422', $cargarSinResultados->status() === 422);

// Segundo reporte de la misma mesa y cargo: sube la version.
$segundaVersion = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaBuena, $cabTestigo));
comprobar(
    'el segundo reporte de la misma mesa es la version 2',
    ($segundaVersion->decoded()['data']['version'] ?? null) === 2,
    json_encode($segundaVersion->decoded()['data']['version'] ?? null)
);

$idActa2 = (int) ($segundaVersion->decoded()['data']['record_id'] ?? 0);
comprobar(
    'la version anterior se conserva, no se sobrescribe',
    PrecountRecord::find($idActa1) !== null && $idActa1 !== $idActa2
);

echo "=== 3. Imagen del acta ===\n";

// Un PNG de 2x2 pixeles, suficiente para ejercitar el guardado real.
$png = base64_encode((string) base64_decode(
    'iVBORw0KGgoAAAANSUhEUgAAAAIAAAACCAYAAACZgbYnAAAAFUlEQVR42mP8z8DwnwEKGHGJAQAhCgQBHsBqjQAAAABJRU5ErkJggg==',
    true
));

$conImagen = $actaBuena;
$conImagen['polling_table_id'] = $mesaLejana->getKey();
$conImagen['imagenes_acta'] = ['data:image/png;base64,' . $png, $png];

$cargarConImagen = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $conImagen, $cabTestigo));
$idActaImagen = (int) ($cargarConImagen->decoded()['data']['record_id'] ?? 0);

comprobar('un acta con imagenes responde 201', $cargarConImagen->status() === 201, $cargarConImagen->content());

$evidencias = PrecountEvidence::where('precount_evidence.precount_record_id', '=', $idActaImagen)->get();
comprobar('se guardan las 2 imagenes', count($evidencias) === 2, (string) count($evidencias));
comprobar(
    'cada imagen queda con su hash SHA-256 de 64 caracteres',
    strlen((string) $evidencias[0]->getAttribute('hash_imagen')) === 64
);
comprobar(
    'el prefijo data: y el base64 crudo dan el mismo hash',
    $evidencias[0]->getAttribute('hash_imagen') === $evidencias[1]->getAttribute('hash_imagen'),
    (string) $evidencias[0]->getAttribute('hash_imagen')
);
comprobar('la imagen queda SIN procesar al guardarse (solo el lector de IA la marca procesada)', (bool) $evidencias[0]->getAttribute('procesado') === false);

$rutaImagen = (string) $evidencias[0]->getAttribute('imagen_url');
$archivo = $base . '/storage' . substr($rutaImagen, strlen('/storage'));
comprobar('la imagen existe en disco', is_file($archivo), $archivo);
comprobar(
    'el archivo en disco coincide con el hash guardado',
    hash('sha256', (string) file_get_contents($archivo)) === $evidencias[0]->getAttribute('hash_imagen')
);

$imagenMala = $actaBuena;
$imagenMala['polling_table_id'] = $mesa2->getKey();
$imagenMala['imagenes_acta'] = ['esto-no-es-una-imagen'];
$cargarImagenMala = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $imagenMala, $cabTestigo));
comprobar(
    'una imagen invalida no tumba el reporte del acta',
    $cargarImagenMala->status() === 201,
    $cargarImagenMala->content()
);
comprobar(
    'y avisa cuantas imagenes se rechazaron',
    ($cargarImagenMala->decoded()['data']['imagenes_rechazadas'] ?? null) === 1,
    json_encode($cargarImagenMala->decoded()['data']['imagenes_rechazadas'] ?? null)
);
comprobar(
    'sin imagenes rechazadas el contador es 0',
    ($cargarConImagen->decoded()['data']['imagenes_rechazadas'] ?? null) === 0
);

echo "=== 4. Validacion por coordinacion ===\n";

$validarComoTestigo = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa1 . '/validar', [], [
    'accion' => 'VALIDAR',
], $cabTestigo));
comprobar(
    'un testigo no puede validar su propia acta',
    $validarComoTestigo->status() === 403,
    (string) $validarComoTestigo->status()
);

$accionInvalida = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa1 . '/validar', [], [
    'accion' => 'APROBAR',
], $cabCoord));
comprobar('una accion fuera del catalogo da 422', $accionInvalida->status() === 422);

$actaInexistente = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/999999/validar', [], [
    'accion' => 'VALIDAR',
], $cabCoord));
comprobar('validar un acta inexistente da 404', $actaInexistente->status() === 404);

// Se valida la version 2, la vigente: una version anterior ya no se puede validar.
$validarObsoleta = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa1 . '/validar', [], [
    'accion' => 'VALIDAR',
], $cabCoord));
comprobar('validar una version que ya no es la vigente se rechaza con 409', $validarObsoleta->status() === 409, $validarObsoleta->content());
comprobar(
    'el rechazo explica que la version fue reemplazada',
    str_contains((string) ($validarObsoleta->decoded()['message'] ?? ''), 'reemplazada')
);
comprobar('y el acta anterior no cambia de estado', (string) PrecountRecord::find($idActa1)->getAttribute('estado') !== 'VALIDADA');

$validar = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa2 . '/validar', [], [
    'accion' => 'VALIDAR',
    'comentario' => 'Coincide con el acta fisica',
], $cabCoord));
comprobar('validar responde 200', $validar->status() === 200, $validar->content());
comprobar('el acta queda VALIDADA', ($validar->decoded()['data']['estado'] ?? null) === 'VALIDADA');

$estadoMesaTrasValidar = MesaCargoStatus::where('mesa_cargo_status.mesa_id', '=', $mesa1->getKey())
    ->where('mesa_cargo_status.cargo_id', '=', $idAlcaldia)
    ->first();
comprobar('la mesa queda VALIDADA y con su fecha', (string) $estadoMesaTrasValidar->getAttribute('estado') === 'VALIDADA'
    && $estadoMesaTrasValidar->getAttribute('validada_at') !== null);

echo "=== 5. Agregados territoriales ===\n";

$agregadosMesa = PrecountAggregate::where('precount_aggregates.scope_type', '=', 'MESA')
    ->where('precount_aggregates.scope_id', '=', $mesa1->getKey())
    ->where('precount_aggregates.election_position_id', '=', $idAlcaldia)
    ->get();

comprobar('al validar se crean los agregados de la mesa', count($agregadosMesa) === 2, (string) count($agregadosMesa));

$porAmbito = static function (string $ambito, int $ambitoId) use ($idAlcaldia): int {
    $filas = PrecountAggregate::where('precount_aggregates.scope_type', '=', $ambito)
        ->where('precount_aggregates.scope_id', '=', $ambitoId)
        ->where('precount_aggregates.election_position_id', '=', $idAlcaldia)
        ->get();

    $total = 0;

    foreach ($filas as $fila) {
        $total += (int) $fila->getAttribute('votos');
    }

    return $total;
};

comprobar('el agregado de la mesa suma 350 votos', $porAmbito('MESA', (int) $mesa1->getKey()) === 350, (string) $porAmbito('MESA', (int) $mesa1->getKey()));
comprobar('el agregado sube al puesto', $porAmbito('PUESTO', (int) $puesto1->getKey()) === 350);
comprobar('el agregado sube al municipio', $porAmbito('MUNICIPIO', (int) $bogota->getKey()) === 350);
comprobar('el agregado sube al departamento', $porAmbito('DEPARTAMENTO', (int) $depto->getKey()) === 350);
comprobar('el departamento ajeno sigue en cero', $porAmbito('DEPARTAMENTO', (int) $otroDepto->getKey()) === 0);

$resultados = $app->handle(Request::create('GET', '/api/preconteo/resultados', [
    'election_position_id' => $idAlcaldia,
    'scope_type' => 'MUNICIPIO',
    'scope_id' => $bogota->getKey(),
], [], $publico));
$res = $resultados->decoded()['data'] ?? [];

comprobar('los resultados son publicos', $resultados->status() === 200, $resultados->content());
comprobar('el ambito viene con su nombre', ($res['scope_nombre'] ?? null) === 'Bogota D.C.');
comprobar('el total de votos del municipio', ($res['total_votos'] ?? null) === 350, json_encode($res['total_votos'] ?? null));
comprobar(
    'el primer resultado es el candidato con mas votos',
    ($res['resultados'][0]['candidate_nombre'] ?? null) === 'Ana Restrepo'
        && ($res['resultados'][0]['votos'] ?? null) === 200,
    json_encode($res['resultados'][0] ?? null)
);
comprobar(
    'el ganador queda marcado, lo que el original nunca hacia',
    ($res['resultados'][0]['es_ganador'] ?? null) === true
        && ($res['resultados'][1]['es_ganador'] ?? null) === false,
    json_encode(array_column($res['resultados'] ?? [], 'es_ganador'))
);
comprobar('el ganador viene aparte', ($res['ganador']['candidate_nombre'] ?? null) === 'Ana Restrepo');
comprobar(
    'los porcentajes se calculan sobre el total del ambito',
    (float) ($res['resultados'][0]['porcentaje'] ?? 0) === 57.14,
    json_encode($res['resultados'][0]['porcentaje'] ?? null)
);
comprobar('el avance del municipio cuenta sus 3 mesas', ($res['total_mesas'] ?? null) === 3, json_encode($res['total_mesas'] ?? null));

$ambitoInvalido = $app->handle(Request::create('GET', '/api/preconteo/resultados', [
    'election_position_id' => $idAlcaldia, 'scope_type' => 'PAIS', 'scope_id' => 1,
], [], $publico));
comprobar('un ambito fuera del catalogo da 422', $ambitoInvalido->status() === 422);

$ambitoVacio = $app->handle(Request::create('GET', '/api/preconteo/resultados', [
    'election_position_id' => $idAlcaldia, 'scope_type' => 'MESA', 'scope_id' => 999999,
], [], $publico));
comprobar(
    'un ambito sin datos responde 200 con cero votos',
    $ambitoVacio->status() === 200 && ($ambitoVacio->decoded()['data']['total_votos'] ?? null) === 0,
    $ambitoVacio->content()
);

echo "=== 6. Progreso y alertas ===\n";

$progreso = $app->handle(Request::create('GET', '/api/preconteo/progreso', ['election_position_id' => $idAlcaldia], [], $publico));
$pg = $progreso->decoded()['data'] ?? [];

comprobar('el progreso es publico', $progreso->status() === 200, $progreso->content());
comprobar('cuenta las 4 mesas con estado', ($pg['total_mesas'] ?? null) === 4, json_encode($pg['total_mesas'] ?? null));
comprobar('cuenta 1 validada', ($pg['validadas'] ?? null) === 1, json_encode($pg['validadas'] ?? null));
comprobar('las 4 ya reportaron', ($pg['reportadas'] ?? null) === 4 && ($pg['pendientes'] ?? null) === 0, json_encode($pg));
comprobar('las actas de la ultima hora se cuentan', ($pg['actas_ultima_hora'] ?? 0) >= 5, json_encode($pg['actas_ultima_hora'] ?? null));

$progresoMunicipio = $app->handle(Request::create('GET', '/api/preconteo/progreso', [
    'election_position_id' => $idAlcaldia, 'municipality_id' => $bogota->getKey(),
], [], $publico));
comprobar(
    'el progreso se acota por municipio',
    ($progresoMunicipio->decoded()['data']['total_mesas'] ?? null) === 3,
    json_encode($progresoMunicipio->decoded()['data']['total_mesas'] ?? null)
);

$progresoDepto = $app->handle(Request::create('GET', '/api/preconteo/progreso', [
    'election_position_id' => $idAlcaldia, 'departamento_id' => $otroDepto->getKey(),
], [], $publico));
comprobar(
    'el progreso se acota por departamento',
    ($progresoDepto->decoded()['data']['total_mesas'] ?? null) === 1,
    json_encode($progresoDepto->decoded()['data']['total_mesas'] ?? null)
);

$alertas = $app->handle(Request::create('GET', '/api/preconteo/alertas', ['election_position_id' => $idAlcaldia], [], $publico));
$al = $alertas->decoded()['data'] ?? [];

comprobar('las alertas son publicas', $alertas->status() === 200, $alertas->content());
comprobar('hay alertas sin resolver', count($al) >= 2, (string) count($al));
comprobar('las criticas van primero', ($al[0]['severidad'] ?? null) === 'CRITICAL', json_encode(array_column($al, 'severidad')));
comprobar('cada alerta trae su mesa', ($al[0]['mesa_numero'] ?? null) !== null, json_encode($al[0] ?? null));

echo "=== 7. Listado de actas ===\n";

$listado = $app->handle(Request::create('GET', '/api/internal/preconteo/actas', [], [], $cabCoord));
$li = $listado->decoded()['data'] ?? [];

comprobar('el listado de actas exige autenticacion', $app->handle(Request::create('GET', '/api/internal/preconteo/actas', [], [], $publico))->status() === 401);
comprobar('el listado responde 200', $listado->status() === 200, $listado->content());
comprobar('trae las actas cargadas', ($li['total'] ?? 0) >= 6, json_encode($li['total'] ?? null));
comprobar(
    'cada acta incluye su mesa, puesto y municipio',
    ($li['data'][0]['polling_table']['puesto_votacion']['municipio']['nombre'] ?? null) !== null,
    json_encode(array_keys($li['data'][0] ?? []))
);
comprobar('cada acta incluye sus votos y validaciones', isset($li['data'][0]['votes'], $li['data'][0]['validations']));

$porEstado = $app->handle(Request::create('GET', '/api/internal/preconteo/actas', ['estado' => 'VALIDADA'], [], $cabCoord));
comprobar('filtro por estado', ($porEstado->decoded()['data']['total'] ?? null) === 1, json_encode($porEstado->decoded()['data']['total'] ?? null));

$porCargo = $app->handle(Request::create('GET', '/api/internal/preconteo/actas', ['election_position_id' => $concejo->getKey()], [], $cabCoord));
comprobar('filtro por cargo', ($porCargo->decoded()['data']['total'] ?? null) === 0, json_encode($porCargo->decoded()['data']['total'] ?? null));

$porMunicipio = $app->handle(Request::create('GET', '/api/internal/preconteo/actas', ['municipality_id' => $medellin->getKey()], [], $cabCoord));
comprobar('filtro por municipio', ($porMunicipio->decoded()['data']['total'] ?? null) === 1, json_encode($porMunicipio->decoded()['data']['total'] ?? null));

echo "=== 8. Observar y recalcular ===\n";

// Observar el acta validada: deja de contar en los resultados.
$observar = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa2 . '/validar', [], [
    'accion' => 'OBSERVAR',
    'comentario' => 'El acta fisica no coincide',
], $cabCoord));
comprobar('observar responde 200', $observar->status() === 200, $observar->content());
comprobar('el acta queda OBSERVADA', ($observar->decoded()['data']['estado'] ?? null) === 'OBSERVADA');

// Sacar de la validacion un acta que ya contaba recalcula los agregados.
comprobar(
    'observar un acta validada la saca de los resultados (recalcula)',
    $porAmbito('MESA', (int) $mesa1->getKey()) === 0,
    (string) $porAmbito('MESA', (int) $mesa1->getKey())
);

// Se vuelve a validar la version vigente para ver el recalculo completo.
$validarV2 = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa2 . '/validar', [], [
    'accion' => 'VALIDAR',
], $cabCoord));
comprobar('validar la version 2 responde 200', $validarV2->status() === 200, $validarV2->content());
comprobar(
    'el recalculo no duplica: sigue habiendo 350 votos en la mesa',
    $porAmbito('MESA', (int) $mesa1->getKey()) === 350,
    (string) $porAmbito('MESA', (int) $mesa1->getKey())
);

echo "=== 9. Asignacion de testigos ===\n";

$cuenta = static fn (): int => (int) (Database::connection()->selectOne('SELECT COUNT(*) AS n FROM precount_records')['n'] ?? 0);

// Una mesa del puesto lejano que el testigo NO tiene asignada.
$mesaAjena = crearMesa($puestoLejano, '005');
$actaAjena = $actaBuena;
$actaAjena['polling_table_id'] = $mesaAjena->getKey();

$antes = $cuenta();
$ajena = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaAjena, $cabTestigo));
comprobar('un testigo con una mesa ajena recibe 403', $ajena->status() === 403, (string) $ajena->status());
comprobar(
    'el mensaje explica que la mesa no esta asignada',
    str_contains((string) ($ajena->decoded()['message'] ?? ''), 'no está asignada'),
    (string) ($ajena->decoded()['message'] ?? '')
);
comprobar('y no se crea ningun precount_records', $cuenta() === $antes, "{$antes} -> " . $cuenta());

// Un testigo sin ninguna asignacion tampoco puede reportar.
$testigoSinMesas = crearUsuario($rolTestigo, 'sinmesas@plataforma.test', '3333333333');
vincular($testigoSinMesas, $campana, $rolTestigo);
$cabSinMesas = $json + ['Authorization' => 'Bearer ' . Auth::createToken($testigoSinMesas, 'prueba')];
$sinAsignar = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaBuena, $cabSinMesas));
comprobar('un testigo sin asignaciones recibe 403', $sinAsignar->status() === 403, (string) $sinAsignar->status());
comprobar('y tampoco crea ningun precount_records', $cuenta() === $antes, "{$antes} -> " . $cuenta());

// Asignacion de puesto completo: cubre cualquier mesa de ese puesto.
$testigoPuesto = crearUsuario($rolTestigo, 'puesto@plataforma.test', '5555555555');
vincular($testigoPuesto, $campana, $rolTestigo);
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigoPuesto->getKey(),
    'puesto_votacion_id' => $puestoLejano->getKey(), 'mesa_id' => null, 'tipo' => 'principal', 'is_active' => true,
]);
$cabPuesto = $json + ['Authorization' => 'Bearer ' . Auth::createToken($testigoPuesto, 'prueba')];
$porPuesto = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaAjena, $cabPuesto));
comprobar('un testigo asignado al puesto completo reporta cualquier mesa del puesto', $porPuesto->status() === 201, $porPuesto->content());
$fueraDelPuesto = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaBuena, $cabPuesto));
comprobar('pero no las mesas de otro puesto', $fueraDelPuesto->status() === 403, (string) $fueraDelPuesto->status());

// Una asignacion desactivada deja de valer.
$testigoInactivo = crearUsuario($rolTestigo, 'inactivo@plataforma.test', '6666666666');
vincular($testigoInactivo, $campana, $rolTestigo);
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigoInactivo->getKey(),
    'puesto_votacion_id' => $puestoLejano->getKey(), 'mesa_id' => $mesaAjena->getKey(),
    'tipo' => 'principal', 'is_active' => false,
]);
comprobar('una asignacion inactiva no cubre la mesa', !TestigoAsignacion::cubreMesa((int) $testigoInactivo->getKey(), (int) $mesaAjena->getKey()));
comprobar(
    'cubreMesa respeta la campana indicada',
    TestigoAsignacion::cubreMesa((int) $testigoPuesto->getKey(), (int) $mesaAjena->getKey(), (int) $campana->getKey())
    && !TestigoAsignacion::cubreMesa((int) $testigoPuesto->getKey(), (int) $mesaAjena->getKey(), 999999)
);

// Asignacion activa, pero con el vinculo a la campana desactivado.
$testigoDesvinculado = crearUsuario($rolTestigo, 'desvinculado@plataforma.test', '8888888888');
vincular($testigoDesvinculado, $campana, $rolTestigo, false);
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigoDesvinculado->getKey(),
    'puesto_votacion_id' => $puestoLejano->getKey(), 'mesa_id' => $mesaAjena->getKey(),
    'tipo' => 'suplente', 'is_active' => true,
]);
$cabDesvinculado = $json + ['Authorization' => 'Bearer ' . Auth::createToken($testigoDesvinculado, 'prueba')];
$antesDesv = $cuenta();
$desvinculado = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaAjena, $cabDesvinculado));
comprobar('con el vinculo a la campana inactivo recibe 403', $desvinculado->status() === 403, (string) $desvinculado->status());
comprobar('y no se crea ningun precount_records', $cuenta() === $antesDesv);

// Duplicados de puesto completo (el UNIQUE no los ve porque mesa_id es NULL).
$duplicada = false;
try {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $testigoPuesto->getKey(),
        'puesto_votacion_id' => $puestoLejano->getKey(), 'mesa_id' => null, 'tipo' => 'suplente',
    ]);
} catch (InvalidArgumentException) {
    $duplicada = true;
}
comprobar('no se duplica la asignacion de puesto completo del mismo testigo', $duplicada);

$segundoPrincipal = false;
try {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $testigoSinMesas->getKey(),
        'puesto_votacion_id' => $puestoLejano->getKey(), 'mesa_id' => null, 'tipo' => 'principal',
    ]);
} catch (InvalidArgumentException) {
    $segundoPrincipal = true;
}
comprobar('un puesto no admite dos principales de puesto completo', $segundoPrincipal);

$suplenteOk = true;
try {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $testigoSinMesas->getKey(),
        'puesto_votacion_id' => $puestoLejano->getKey(), 'mesa_id' => null, 'tipo' => 'suplente',
    ]);
} catch (InvalidArgumentException) {
    $suplenteOk = false;
}
comprobar('pero si admite un suplente de puesto completo de otro testigo', $suplenteOk);
// La mesa de la asignacion tiene que ser del puesto.
$rechazada = false;
try {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $testigoPuesto->getKey(),
        'puesto_votacion_id' => $puesto1->getKey(), 'mesa_id' => $mesaAjena->getKey(),
    ]);
} catch (InvalidArgumentException) {
    $rechazada = true;
}
comprobar('no se asigna una mesa que no es del puesto', $rechazada);

// Coordinacion captura sin asignacion, en nombre de un testigo.
$porCoord = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], $actaAjena, $cabCoord));
comprobar('un coordinador sin asignacion reporta cualquier mesa', $porCoord->status() === 201, $porCoord->content());

echo "=== 10. Permiso para validar actas ===\n";

$rolAdminCampana = Role::where('name', 'admin_campana')->first();
comprobar('coordinador tiene diad.actas.validate', $coordinador->hasPermission('diad.actas.validate'));
comprobar('admin_campana tiene diad.actas.validate', in_array('diad.actas.validate', $rolAdminCampana->permissionList(), true));
comprobar('el testigo sigue sin poder validar', !$testigo->hasPermission('diad.actas.validate'));

$idActaCoord = (int) ($porCoord->decoded()['data']['record_id'] ?? 0);
$validaCoord = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActaCoord . '/validar', [], [
    'accion' => 'VALIDAR',
], $cabCoord));
comprobar('un coordinador puede validar un acta', $validaCoord->status() === 200, $validaCoord->content());

// La ruta exige el permiso, no el nombre del rol.
$rolAnalista = Role::where('name', 'analista')->first();
$rolOperador = Role::where('name', 'operador_call_center')->first();
$rolSuper = Role::where('name', 'super_admin')->first();
$sinPermiso = [
    'testigo' => $cabTestigo,
    'analista' => $json + ['Authorization' => 'Bearer ' . Auth::createToken(crearUsuario($rolAnalista, 'analista@plataforma.test', '9000000001'), 'prueba')],
    'operador' => $json + ['Authorization' => 'Bearer ' . Auth::createToken(crearUsuario($rolOperador, 'operador@plataforma.test', '9000000002'), 'prueba')],
];
foreach ($sinPermiso as $nombre => $cabecera) {
    $r = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActaCoord . '/validar', [], ['accion' => 'VALIDAR'], $cabecera));
    comprobar("{$nombre} no puede validar (403)", $r->status() === 403, (string) $r->status());
}
$conPermiso = [
    'admin_campana' => crearUsuario($rolAdminCampana, 'admin@plataforma.test', '9000000003'),
    'super_admin' => crearUsuario($rolSuper, 'super@plataforma.test', '9000000004'),
];
foreach ($conPermiso as $nombre => $usuarioConPermiso) {
    $cab = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioConPermiso, 'prueba')];
    $r = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActaCoord . '/validar', [], ['accion' => 'VALIDAR'], $cab));
    comprobar("{$nombre} puede validar", $r->status() === 200, (string) $r->status());
}
echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
