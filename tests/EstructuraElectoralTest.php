<?php

declare(strict_types=1);

/**
 * Prueba del modulo de estructura electoral: modelos con columnas
 * geometricas, filtros, paginacion y busqueda por proximidad.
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
use App\Core\Database;
use App\Core\Hash;
use App\Core\Request;
use App\Models\Departamento;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\User;
use App\Models\ZonaElectoral;

$app = App::boot($base);
$db = Database::connection();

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
// Datos de prueba
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$cundinamarca = Departamento::create([
    'codigo' => '25',
    'nombre' => 'Cundinamarca',
    'capital' => 'Bogota',
    'poblacion' => 3242999,
    'region' => 'Andina',
]);

$antioquia = Departamento::create([
    'codigo' => '05',
    'nombre' => 'Antioquia',
    'capital' => 'Medellin',
    'poblacion' => 6677930,
    'region' => 'Andina',
]);

$atlantico = Departamento::create([
    'codigo' => '08',
    'nombre' => 'Atlantico',
    'capital' => 'Barranquilla',
    'poblacion' => 2535517,
    'region' => 'Caribe',
]);

$bogota = Municipio::create([
    'codigo' => '25001',
    'codigo_departamento' => '25',
    'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.',
    'departamento_id' => $cundinamarca->getKey(),
    'tipo' => 'distrito',
    'poblacion' => 7901653,
]);

$soacha = Municipio::create([
    'codigo' => '25754',
    'codigo_departamento' => '25',
    'codigo_municipio' => '754',
    'nombre' => 'Soacha',
    'departamento_id' => $cundinamarca->getKey(),
    'tipo' => 'municipio',
    'poblacion' => 808000,
]);

$zona = ZonaElectoral::create([
    'codigo' => '25001001',
    'municipio_id' => $bogota->getKey(),
    'tipo' => 'comuna',
    'nombre' => 'Comuna 1',
    'numero' => 1,
]);

// Centro de Bogota como referencia.
$latCentro = 4.7110;
$lngCentro = -74.0721;

$puestoCentro = PuestoVotacion::create([
    'codigo' => 'PV-001',
    'municipio_id' => $bogota->getKey(),
    'zona_electoral_id' => $zona->getKey(),
    'nombre' => 'Colegio Nacional',
    'direccion' => 'Calle 1 # 2-3',
    'numero_mesas' => 10,
    'votantes_habilitados' => 3500,
    'zona' => 'urbana',
    'latitud' => $latCentro,
    'longitud' => $lngCentro,
    'accesibilidad_discapacitados' => true,
]);

// ~2 km al norte: 1 grado de latitud son ~111,32 km.
$puestoCerca = PuestoVotacion::create([
    'codigo' => 'PV-002',
    'municipio_id' => $bogota->getKey(),
    'nombre' => 'Universidad Central',
    'direccion' => 'Avenida 4 # 5-6',
    'numero_mesas' => 20,
    'votantes_habilitados' => 7000,
    'zona' => 'urbana',
    'latitud' => $latCentro + (2 / 111.32),
    'longitud' => $lngCentro,
]);

// ~30 km al norte: debe quedar fuera de un radio de 5 km.
$puestoLejos = PuestoVotacion::create([
    'codigo' => 'PV-003',
    'municipio_id' => $soacha->getKey(),
    'nombre' => 'Coliseo Municipal',
    'direccion' => 'Carrera 7 # 8-9',
    'numero_mesas' => 5,
    'zona' => 'rural',
    'latitud' => $latCentro + (30 / 111.32),
    'longitud' => $lngCentro,
]);

// Puesto sin coordenadas: no debe aparecer nunca en la busqueda.
$puestoSinCoords = PuestoVotacion::create([
    'codigo' => 'PV-004',
    'municipio_id' => $bogota->getKey(),
    'nombre' => 'Escuela Rural Sin GPS',
    'direccion' => 'Vereda El Alto',
    'numero_mesas' => 2,
]);

Mesa::create([
    'numero' => '001',
    'puesto_votacion_id' => $puestoCentro->getKey(),
    'genero' => 'M',
    'votantes_habilitados' => 350,
]);
Mesa::create([
    'numero' => '002',
    'puesto_votacion_id' => $puestoCentro->getKey(),
    'genero' => 'F',
    'votantes_habilitados' => 350,
    'es_especial' => true,
    'tipo_especial' => 'carcelaria',
]);

echo "=== 1. Columnas geometricas (ida y vuelta) ===\n";

$recargado = PuestoVotacion::find((int) $puestoCentro->getKey());
$location = $recargado->getAttribute('location');

comprobar(
    'la geometria se devuelve como texto legible (WKT), no binario',
    is_string($location) && str_starts_with($location, 'POINT('),
    var_export($location, true)
);
comprobar(
    'la geometria se derivo de latitud/longitud al guardar',
    is_string($location) && str_contains($location, '-74.0721') && str_contains($location, '4.711')
);
comprobar(
    'el puesto sin coordenadas deja la geometria vacia',
    PuestoVotacion::find((int) $puestoSinCoords->getKey())->getAttribute('location') === null
);
comprobar('el modelo con geometria serializa a JSON sin error', json_encode($recargado->toArray()) !== false);

echo "=== 2. Scopes y relaciones ===\n";

$andinos = Departamento::scopeRegion(Departamento::query(), 'Andina')->get();
comprobar('scope region filtra 2 departamentos andinos', count($andinos) === 2, 'contados: ' . count($andinos));

$caribe = Departamento::scopeRegion(Departamento::query(), 'Caribe')->get();
comprobar('scope region filtra 1 del Caribe', count($caribe) === 1);

$porPoblacion = Departamento::scopeByPoblacion(Departamento::query())->get();
comprobar(
    'scope byPoblacion ordena descendente',
    $porPoblacion[0]->getAttribute('nombre') === 'Antioquia',
    (string) $porPoblacion[0]->getAttribute('nombre')
);

comprobar('hasMany municipios del departamento', $cundinamarca->municipios()->count() === 2);
comprobar('scope capitales solo cuenta el distrito', Municipio::scopeCapitales($cundinamarca->municipios())->count() === 1);
comprobar('belongsTo departamento desde municipio', $bogota->departamento->getAttribute('nombre') === 'Cundinamarca');
comprobar('hasMany puestos del municipio', $bogota->puestosVotacion()->count() === 3);
comprobar('hasMany mesas del puesto', $puestoCentro->mesas()->count() === 2);
comprobar('scope especiales de mesas', Mesa::scopeEspeciales(Mesa::query())->count() === 1);
comprobar('scope genero de mesas', Mesa::scopeGenero(Mesa::query(), 'F')->count() === 1);

echo "=== 3. API protegida ===\n";

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['reportes', 'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records', 'mesa_cargo_status', 'candidates', 'election_positions', 'elections', 'jobs', 'mensajes', 'campanas_comunicacion', 'templates_comunicacion', 'donaciones', 'donantes', 'gastos', 'topes_legales', 'eventos_asistencia', 'eventos', 'divipol_importaciones', 'personal_access_tokens', 'users'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$rol = Role::where('name', 'coordinador')->first();
$usuario = User::create([
    'email' => 'coordinador@plataforma.test',
    'password' => Hash::make('ClaveCoord123'),
    'first_name' => 'Luis',
    'last_name' => 'Pardo',
    'document_type' => 'CC',
    'document_number' => '5555555555',
    'role_id' => $rol->getKey(),
    'is_active' => true,
]);
$token = Auth::createToken($usuario, 'prueba');

$cabeceras = ['Accept' => 'application/json', 'Authorization' => 'Bearer ' . $token];

$sinAuth = $app->handle(Request::create('GET', '/api/electoral/departamentos', [], [], ['Accept' => 'application/json']));
comprobar('estructura electoral exige autenticacion', $sinAuth->status() === 401);

$deptos = $app->handle(Request::create('GET', '/api/electoral/departamentos', [], [], $cabeceras));
$cuerpo = $deptos->decoded();
comprobar('GET departamentos responde 200', $deptos->status() === 200, 'estado: ' . $deptos->status() . ' ' . $deptos->content());
comprobar('devuelve los 3 departamentos', ($cuerpo['total'] ?? null) === 3, json_encode($cuerpo['total'] ?? null));
comprobar('ordena por nombre ascendente', ($cuerpo['data'][0]['nombre'] ?? null) === 'Antioquia');

$filtrados = $app->handle(Request::create('GET', '/api/electoral/departamentos', ['region' => 'Caribe'], [], $cabeceras));
comprobar('filtro por region', ($filtrados->decoded()['total'] ?? null) === 1);

$ordenados = $app->handle(Request::create(
    'GET',
    '/api/electoral/departamentos',
    ['sort_by' => 'poblacion', 'sort_order' => 'desc'],
    [],
    $cabeceras
));
comprobar(
    'sort_by poblacion desc',
    ($ordenados->decoded()['data'][0]['nombre'] ?? null) === 'Antioquia',
    json_encode($ordenados->decoded()['data'][0]['nombre'] ?? null)
);

// Columna inventada: debe caer a 'nombre' en lugar de romper con un 500.
$ordenInvalido = $app->handle(Request::create(
    'GET',
    '/api/electoral/departamentos',
    ['sort_by' => 'columna_que_no_existe'],
    [],
    $cabeceras
));
comprobar(
    'sort_by invalido no rompe: cae a nombre',
    $ordenInvalido->status() === 200
        && ($ordenInvalido->decoded()['data'][0]['nombre'] ?? null) === 'Antioquia',
    'estado: ' . $ordenInvalido->status()
);

$unDepto = $app->handle(Request::create('GET', '/api/electoral/departamentos/' . $cundinamarca->getKey(), [], [], $cabeceras));
comprobar('GET departamento por id', $unDepto->status() === 200);
comprobar('incluye sus municipios', count($unDepto->decoded()['data']['municipios'] ?? []) === 2);

$inexistente = $app->handle(Request::create('GET', '/api/electoral/departamentos/999999', [], [], $cabeceras));
comprobar('departamento inexistente da 404', $inexistente->status() === 404);

$stats = $app->handle(Request::create('GET', '/api/electoral/departamentos/' . $cundinamarca->getKey() . '/estadisticas', [], [], $cabeceras));
$sd = $stats->decoded()['data'] ?? [];
comprobar('estadisticas: total de municipios', ($sd['total_municipios'] ?? null) === 2, json_encode($sd));
comprobar('estadisticas: municipios capitales', ($sd['municipios_capitales'] ?? null) === 1);

echo "=== 4. Municipios: busqueda y paginacion ===\n";

$muns = $app->handle(Request::create('GET', '/api/electoral/municipios', ['per_page' => 1], [], $cabeceras));
$pm = $muns->decoded();
comprobar('paginacion devuelve 1 por pagina', count($pm['data'] ?? []) === 1);
comprobar('la paginacion informa el total', ($pm['pagination']['total'] ?? null) === 2, json_encode($pm['pagination'] ?? null));
comprobar('la paginacion informa la ultima pagina', ($pm['pagination']['last_page'] ?? null) === 2);

$busqueda = $app->handle(Request::create('GET', '/api/electoral/municipios', ['search' => 'soa'], [], $cabeceras));
comprobar(
    'busqueda insensible a mayusculas (sustituye a ILIKE)',
    ($busqueda->decoded()['pagination']['total'] ?? null) === 1,
    json_encode($busqueda->decoded()['pagination'] ?? null)
);

$porCodigo = $app->handle(Request::create('GET', '/api/electoral/municipios', ['search' => '25754'], [], $cabeceras));
comprobar('busqueda por codigo', ($porCodigo->decoded()['pagination']['total'] ?? null) === 1);

$porDepto = $app->handle(Request::create(
    'GET',
    '/api/electoral/municipios',
    ['departamento_id' => (string) $cundinamarca->getKey()],
    [],
    $cabeceras
));
comprobar('filtro por departamento_id', ($porDepto->decoded()['pagination']['total'] ?? null) === 2);

echo "=== 5. Puestos cercanos (reemplazo de PostGIS) ===\n";

$cercanos = $app->handle(Request::create('GET', '/api/electoral/puestos/cercanos', [
    'latitud' => (string) $latCentro,
    'longitud' => (string) $lngCentro,
    'radio_km' => '5',
], [], $cabeceras));

comprobar('/puestos/cercanos responde 200', $cercanos->status() === 200, 'estado: ' . $cercanos->status() . ' ' . $cercanos->content());

$cc = $cercanos->decoded();
$nombres = array_map(static fn (array $p): string => (string) $p['nombre'], $cc['data'] ?? []);

comprobar('encuentra los 2 puestos dentro de 5 km', count($nombres) === 2, json_encode($nombres));
comprobar('excluye el puesto a 30 km', !in_array('Coliseo Municipal', $nombres, true));
comprobar('excluye el puesto sin coordenadas', !in_array('Escuela Rural Sin GPS', $nombres, true));
comprobar('ordena por distancia: el mas cercano primero', ($nombres[0] ?? null) === 'Colegio Nacional', json_encode($nombres));

$d0 = (float) ($cc['data'][0]['distancia_metros'] ?? -1);
$d1 = (float) ($cc['data'][1]['distancia_metros'] ?? -1);
comprobar('la distancia del puesto en el centro es ~0 m', $d0 >= 0 && $d0 < 1.0, (string) $d0);
comprobar('la distancia del segundo es ~2000 m', $d1 > 1900 && $d1 < 2100, (string) $d1);

$radioAmplio = $app->handle(Request::create('GET', '/api/electoral/puestos/cercanos', [
    'latitud' => (string) $latCentro,
    'longitud' => (string) $lngCentro,
    'radio_km' => '50',
], [], $cabeceras));
comprobar(
    'con radio de 50 km aparecen los 3 puestos con coordenadas',
    count($radioAmplio->decoded()['data'] ?? []) === 3,
    json_encode(count($radioAmplio->decoded()['data'] ?? []))
);

$sinCoords = $app->handle(Request::create('GET', '/api/electoral/puestos/cercanos', [], [], $cabeceras));
comprobar('/puestos/cercanos sin coordenadas da 422', $sinCoords->status() === 422);

$latInvalida = $app->handle(Request::create('GET', '/api/electoral/puestos/cercanos', [
    'latitud' => '200',
    'longitud' => '-74',
], [], $cabeceras));
comprobar('latitud fuera de rango da 422', $latInvalida->status() === 422);

echo "=== 6. La ruta /cercanos no la captura /{id} ===\n";

$porId = $app->handle(Request::create('GET', '/api/electoral/puestos/' . $puestoCentro->getKey(), [], [], $cabeceras));
comprobar('GET puesto por id responde 200', $porId->status() === 200);
comprobar('incluye sus mesas', count($porId->decoded()['data']['mesas'] ?? []) === 2);
comprobar(
    'incluye el municipio y su departamento (relacion anidada)',
    ($porId->decoded()['data']['municipio']['departamento']['nombre'] ?? null) === 'Cundinamarca',
    json_encode($porId->decoded()['data']['municipio']['departamento'] ?? null)
);

$statsPuesto = $app->handle(Request::create('GET', '/api/electoral/puestos/' . $puestoCentro->getKey() . '/estadisticas', [], [], $cabeceras));
$sp = $statsPuesto->decoded()['data'] ?? [];
comprobar('estadisticas del puesto: tiene coordenadas', ($sp['tiene_coordenadas'] ?? null) === true);
comprobar('estadisticas del puesto: accesibilidad', ($sp['accesibilidad']['discapacitados'] ?? null) === true);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
