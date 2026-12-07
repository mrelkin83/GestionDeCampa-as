<?php

declare(strict_types=1);

/**
 * Prueba de la analitica de campana y de los reportes exportables en PDF,
 * Excel y CSV.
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
use App\Core\Dates;
use App\Core\Hash;
use App\Core\Request;
use App\Models\Campana;
use App\Models\CampanaComunicacion;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Donacion;
use App\Models\Donante;
use App\Models\Evento;
use App\Models\Gasto;
use App\Models\Mensaje;
use App\Models\Municipio;
use App\Models\Reporte;
use App\Models\Role;
use App\Models\Segmento;
use App\Models\User;
use App\Models\Votante;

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
// Datos: una campana con actividad en los cuatro modulos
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
$mpio = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);

$cargo = CargoElectoral::create([
    'nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal',
]);

function crearCampana(CargoElectoral $cargo, string $nombre, string $slug): Campana
{
    return Campana::create([
        'nombre' => $nombre,
        'slug' => $slug,
        'cargo_electoral_id' => $cargo->getKey(),
        'fecha_eleccion' => '2027-10-25',
        'tipo_eleccion' => 'primera_vuelta',
        'candidato_nombre' => 'Candidato ' . $nombre,
        'estado' => 'activa',
    ]);
}

$campanaA = crearCampana($cargo, 'Campana A', 'campana-a');
$campanaB = crearCampana($cargo, 'Campana B', 'campana-b');
$idA = (int) $campanaA->getKey();
$idB = (int) $campanaB->getKey();

$rolAdmin = Role::where('name', 'admin_campana')->first();
$rolSuper = Role::where('name', 'super_admin')->first();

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

$usuarioA = crearUsuario($rolAdmin, 'a@plataforma.test', '1111111111');
$usuarioB = crearUsuario($rolAdmin, 'b@plataforma.test', '2222222222');
$superAdmin = crearUsuario($rolSuper, 'super@plataforma.test', '3333333333');

$usuarioA->campanas()->attach($idA, ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$usuarioB->campanas()->attach($idB, ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabA = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioA, 'prueba')];
$cabB = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioB, 'prueba')];
$cabSuper = $json + ['Authorization' => 'Bearer ' . Auth::createToken($superAdmin, 'prueba')];

// Fechas dentro del rango por omision (ultimos tres meses).
$hoy = Dates::today();
$ayer = Dates::now()->modify('-1 day')->format('Y-m-d');

// --- Votantes: 4 a favor / en contra / indeciso, uno lider ---
$votantes = [];

foreach ([
    ['1001001001', 'Ana', 'a_favor', 'F', 30, true],
    ['1001001002', 'Bruno', 'a_favor', 'M', 40, false],
    ['1001001003', 'Carla', 'en_contra', 'F', 55, false],
    ['1001001004', 'Diego', 'indeciso', 'M', 22, false],
] as [$doc, $nombre, $intencion, $genero, $edad, $esLider]) {
    $votantes[] = Votante::create([
        'campana_id' => $idA,
        'documento' => $doc,
        'tipo_documento' => 'CC',
        'primer_nombre' => $nombre,
        'primer_apellido' => 'Perez',
        'municipio_id' => $mpio->getKey(),
        'intencion_voto' => $intencion,
        'genero' => $genero,
        'edad' => $edad,
        'es_lider' => $esLider,
        'email' => strtolower($nombre) . '@ejemplo.test',
        'estado' => 'activo',
    ]);
}

Segmento::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Lideres', 'es_dinamico' => false, 'total_votantes' => 2,
]);

// --- Finanzas: 2 donaciones confirmadas (una en especie) y 2 gastos ---
$donante = Donante::create([
    'campana_id' => $idA, 'tipo' => 'persona_natural',
    'documento' => '9001001001', 'tipo_documento' => 'CC',
    'nombres' => 'Marta', 'apellidos' => 'Gomez',
    'total_donado' => 8000000, 'numero_donaciones' => 2, 'es_valido' => true,
]);

Donacion::create([
    'campana_id' => $idA, 'donante_id' => $donante->getKey(),
    'registrado_por_id' => $usuarioA->getKey(),
    'monto' => 5000000, 'moneda' => 'COP', 'tipo' => 'transferencia',
    'fecha_donacion' => $ayer, 'fecha_registro' => $ayer, 'estado' => 'confirmada',
]);
Donacion::create([
    'campana_id' => $idA, 'donante_id' => $donante->getKey(),
    'registrado_por_id' => $usuarioA->getKey(),
    'monto' => 0, 'moneda' => 'COP', 'tipo' => 'especie',
    'valor_estimado_especie' => 3000000,
    'fecha_donacion' => $ayer, 'fecha_registro' => $ayer, 'estado' => 'confirmada',
]);
Donacion::create([
    'campana_id' => $idA, 'donante_id' => $donante->getKey(),
    'registrado_por_id' => $usuarioA->getKey(),
    'monto' => 1000000, 'moneda' => 'COP', 'tipo' => 'efectivo',
    'fecha_donacion' => $ayer, 'fecha_registro' => $ayer, 'estado' => 'pendiente',
]);

Gasto::create([
    'campana_id' => $idA, 'responsable_id' => $usuarioA->getKey(),
    'categoria' => 'publicidad', 'descripcion' => 'Vallas', 'monto' => 2000000,
    'moneda' => 'COP', 'fecha_gasto' => $ayer, 'fecha_registro' => $ayer, 'estado' => 'aprobado',
]);
Gasto::create([
    'campana_id' => $idA, 'responsable_id' => $usuarioA->getKey(),
    'categoria' => 'logistica', 'descripcion' => 'Transporte', 'monto' => 500000,
    'moneda' => 'COP', 'fecha_gasto' => $ayer, 'fecha_registro' => $ayer, 'estado' => 'pagado',
]);
Gasto::create([
    'campana_id' => $idA, 'responsable_id' => $usuarioA->getKey(),
    'categoria' => 'eventos', 'descripcion' => 'Sillas', 'monto' => 9000000,
    'moneda' => 'COP', 'fecha_gasto' => $ayer, 'fecha_registro' => $ayer, 'estado' => 'pendiente',
]);

// --- Comunicacion: un envio masivo con 2 mensajes y uno individual ---
$envio = CampanaComunicacion::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Invitacion', 'canal' => 'email', 'contenido' => 'Hola',
    'estado' => 'completada',
]);

Mensaje::create([
    'campana_comunicacion_id' => $envio->getKey(), 'votante_id' => $votantes[0]->getKey(),
    'canal' => 'email', 'destinatario' => 'ana@ejemplo.test', 'contenido' => 'Hola Ana',
    'estado' => 'entregado', 'fecha_envio' => $ayer . ' 10:00:00',
    'fecha_entrega' => $ayer . ' 10:01:00', 'fecha_apertura' => $ayer . ' 11:00:00',
]);
Mensaje::create([
    'campana_comunicacion_id' => $envio->getKey(), 'votante_id' => $votantes[1]->getKey(),
    'canal' => 'email', 'destinatario' => 'bruno@ejemplo.test', 'contenido' => 'Hola Bruno',
    'estado' => 'fallido', 'fecha_envio' => $ayer . ' 10:00:00',
]);
// Individual: sin envio masivo. El original no lo contaba.
Mensaje::create([
    'campana_comunicacion_id' => null, 'votante_id' => $votantes[2]->getKey(),
    'canal' => 'sms', 'destinatario' => '6013334455', 'contenido' => 'Hola Carla',
    'estado' => 'entregado', 'fecha_envio' => $ayer . ' 12:00:00',
    'fecha_entrega' => $ayer . ' 12:01:00',
]);

// --- Eventos: dos con meta, uno finalizado ---
Evento::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Mitin', 'tipo' => 'mitin', 'fecha_inicio' => $ayer . ' 18:00:00',
    'meta_asistentes' => 100, 'total_asistentes' => 80, 'estado' => 'finalizado',
]);
Evento::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Reunion', 'tipo' => 'reunion', 'fecha_inicio' => $ayer . ' 09:00:00',
    'meta_asistentes' => 50, 'total_asistentes' => 30, 'estado' => 'finalizado',
]);
Evento::create([
    'campana_id' => $idA, 'created_by_id' => $usuarioA->getKey(),
    'nombre' => 'Cierre', 'tipo' => 'mitin', 'fecha_inicio' => '2027-10-20 18:00:00',
    'meta_asistentes' => 500, 'total_asistentes' => 0, 'estado' => 'planificado',
]);

echo "=== 1. Analitica: acceso y validacion ===\n";

$sinAuth = $app->handle(Request::create('GET', '/api/analytics/general', ['campana_id' => $idA], [], ['Accept' => 'application/json']));
comprobar('la analitica exige autenticacion', $sinAuth->status() === 401);

$sinCampana = $app->handle(Request::create('GET', '/api/analytics/general', [], [], $cabA));
comprobar('la analitica exige campana_id', $sinCampana->status() === 422, (string) $sinCampana->status());

$ajena = $app->handle(Request::create('GET', '/api/analytics/general', ['campana_id' => $idB], [], $cabA));
comprobar('la analitica de una campana ajena da 403', $ajena->status() === 403);

$fechaMala = $app->handle(Request::create('GET', '/api/analytics/votantes', ['campana_id' => $idA, 'fecha_inicio' => 'ayer'], [], $cabA));
comprobar('una fecha invalida da 422', $fechaMala->status() === 422);

echo "=== 2. Analitica de votantes ===\n";

$vot = $app->handle(Request::create('GET', '/api/analytics/votantes', ['campana_id' => $idA], [], $cabA));
$v = $vot->decoded()['data'] ?? [];

comprobar('responde 200', $vot->status() === 200, $vot->content());
comprobar('cuenta los 4 votantes', ($v['total_votantes'] ?? null) === 4, json_encode($v['total_votantes'] ?? null));
comprobar('trae la comparativa con el periodo anterior', isset($v['tasa_crecimiento']['tendencia']), json_encode($v['tasa_crecimiento'] ?? null));
comprobar(
    'distribuye por departamento con su porcentaje',
    ($v['distribucion_por_departamento'][0]['nombre'] ?? null) === 'Cundinamarca'
        && (float) ($v['distribucion_por_departamento'][0]['porcentaje'] ?? 0) === 100.0,
    json_encode($v['distribucion_por_departamento'] ?? null)
);
comprobar(
    'distribuye por genero con etiquetas legibles',
    in_array('Femenino', array_column($v['distribucion_por_genero'] ?? [], 'nombre'), true),
    json_encode(array_column($v['distribucion_por_genero'] ?? [], 'nombre'))
);
comprobar('distribuye por los 5 rangos de edad', count($v['distribucion_por_rango_edad'] ?? []) === 5);
comprobar(
    'el rango 18-25 tiene un votante',
    (float) ($v['distribucion_por_rango_edad'][0]['valor'] ?? -1) === 1.0,
    json_encode($v['distribucion_por_rango_edad'][0] ?? null)
);
comprobar('la evolucion mensual cubre los 4 meses del rango', count($v['evolucion_mensual'] ?? []) === 4, json_encode(count($v['evolucion_mensual'] ?? [])));
comprobar('lista los segmentos mas grandes', ($v['segmentos_mas_grandes'][0]['nombre'] ?? null) === 'Lideres');

echo "=== 3. Analitica financiera ===\n";

$fin = $app->handle(Request::create('GET', '/api/analytics/financiero', ['campana_id' => $idA], [], $cabA));
$f = $fin->decoded()['data'] ?? [];

comprobar('responde 200', $fin->status() === 200, $fin->content());
comprobar(
    'los ingresos suman la especie por su valor estimado y excluyen la pendiente',
    (float) ($f['total_ingresos'] ?? -1) === 8000000.0,
    json_encode($f['total_ingresos'] ?? null)
);
comprobar(
    'los egresos cuentan aprobado y pagado, no el pendiente',
    (float) ($f['total_egresos'] ?? -1) === 2500000.0,
    json_encode($f['total_egresos'] ?? null)
);
comprobar('el balance es la diferencia', (float) ($f['balance_actual'] ?? -1) === 5500000.0);
comprobar('el balance acumulado tiene un punto por mes', count($f['balance_acumulado'] ?? []) === count($f['ingresos_por_mes'] ?? []));
comprobar('calcula el ritmo de quema', ($f['tasa_quemado'] ?? null) !== null);
comprobar(
    'proyecta el agotamiento como fecha',
    is_string($f['proyeccion_agotamiento'] ?? null) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $f['proyeccion_agotamiento']) === 1,
    json_encode($f['proyeccion_agotamiento'] ?? null)
);
comprobar('agrupa las donaciones por tipo', count($f['donaciones_por_tipo'] ?? []) === 2, json_encode($f['donaciones_por_tipo'] ?? null));
comprobar('agrupa los gastos por categoria', count($f['gastos_por_categoria'] ?? []) === 2);
comprobar('lista los mayores donantes con su nombre compuesto', ($f['top_donantes'][0]['nombre'] ?? null) === 'Marta Gomez');
comprobar('cuenta los gastos pendientes de pago', ($f['gastos_pendientes_pago'] ?? null) === 1, json_encode($f['gastos_pendientes_pago'] ?? null));
comprobar('cuenta las donaciones por confirmar', ($f['donaciones_por_confirmar'] ?? null) === 1);

echo "=== 4. Analitica de comunicacion ===\n";

$com = $app->handle(Request::create('GET', '/api/analytics/comunicacion', ['campana_id' => $idA], [], $cabA));
$c = $com->decoded()['data'] ?? [];

comprobar('responde 200', $com->status() === 200, $com->content());
comprobar(
    'cuenta los 3 mensajes, incluido el individual que el original ignoraba',
    ($c['total_mensajes_enviados'] ?? null) === 3,
    json_encode($c['total_mensajes_enviados'] ?? null)
);
comprobar('cuenta los destinatarios unicos', ($c['total_destinatarios_unicos'] ?? null) === 3);
comprobar(
    'la tasa de entrega es 2 de 3',
    (float) ($c['tasa_entrega_promedio'] ?? -1) === 66.7,
    json_encode($c['tasa_entrega_promedio'] ?? null)
);
comprobar('la tasa de apertura es 1 de 3', (float) ($c['tasa_apertura_promedio'] ?? -1) === 33.3);
comprobar('agrupa por canal', count($c['mensajes_por_canal'] ?? []) === 2, json_encode($c['mensajes_por_canal'] ?? null));
comprobar('cuenta los envios completados', ($c['campanas_completadas'] ?? null) === 1);
comprobar('deja vacio el rendimiento por segmento, en vez de inventarlo', ($c['rendimiento_por_segmento'] ?? null) === []);

echo "=== 5. Analitica de eventos ===\n";

$eve = $app->handle(Request::create('GET', '/api/analytics/eventos', ['campana_id' => $idA], [], $cabA));
$e = $eve->decoded()['data'] ?? [];

comprobar('responde 200', $eve->status() === 200, $eve->content());
comprobar('cuenta los 2 eventos del rango', ($e['total_eventos'] ?? null) === 2, json_encode($e['total_eventos'] ?? null));
comprobar('cuenta el evento futuro aparte', ($e['eventos_proximos'] ?? null) === 1);
comprobar('cuenta los finalizados', ($e['eventos_completados'] ?? null) === 2);
comprobar(
    'la tasa de asistencia promedia 80% y 60%',
    (float) ($e['tasa_asistencia_promedio'] ?? -1) === 70.0,
    json_encode($e['tasa_asistencia_promedio'] ?? null)
);
comprobar('agrupa por tipo', count($e['eventos_por_tipo'] ?? []) === 2);
comprobar('da el promedio de asistentes por tipo', ($e['asistencia_promedio_por_tipo'][0]['promedio_asistentes'] ?? null) !== null);
comprobar('ordena los de mayor asistencia', ($e['eventos_mayor_asistencia'][0]['nombre'] ?? null) === 'Mitin');
comprobar('cada evento trae su tasa', (float) ($e['eventos_mayor_asistencia'][0]['tasa_asistencia'] ?? -1) === 80.0);

echo "=== 6. Analitica general ===\n";

$gen = $app->handle(Request::create('GET', '/api/analytics/general', ['campana_id' => $idA], [], $cabA));
$g = $gen->decoded()['data'] ?? [];

comprobar('responde 200', $gen->status() === 200, $gen->content());
comprobar('reune los cuatro modulos', isset($g['votantes'], $g['financiero'], $g['comunicacion'], $g['eventos']));
comprobar('trae el resumen ejecutivo con sus 4 comparativas', count($g['resumen_ejecutivo'] ?? []) === 4, json_encode(array_keys($g['resumen_ejecutivo'] ?? [])));
comprobar(
    'la recaudacion del periodo coincide con la vista financiera',
    (float) ($g['resumen_ejecutivo']['recaudacion']['periodo_actual'] ?? -1) === 8000000.0,
    json_encode($g['resumen_ejecutivo']['recaudacion'] ?? null)
);
comprobar(
    'la tendencia se calcula contra el periodo anterior',
    ($g['resumen_ejecutivo']['base_votantes']['tendencia'] ?? null) === 'subiendo',
    json_encode($g['resumen_ejecutivo']['base_votantes'] ?? null)
);

$rangoAcotado = $app->handle(Request::create('GET', '/api/analytics/votantes', [
    'campana_id' => $idA, 'fecha_inicio' => '2020-01-01', 'fecha_fin' => '2020-12-31',
], [], $cabA));
comprobar(
    'un rango sin datos devuelve ceros, no error',
    $rangoAcotado->status() === 200 && ($rangoAcotado->decoded()['data']['total_votantes'] ?? null) === 0,
    $rangoAcotado->content()
);

echo "=== 7. Reportes: generacion ===\n";

$sinCampanaRep = $app->handle(Request::create('GET', '/api/reportes', [], [], $cabA));
comprobar('el listado de reportes exige campana_id', $sinCampanaRep->status() === 400);

$ajenoRep = $app->handle(Request::create('GET', '/api/reportes', ['campana_id' => $idB], [], $cabA));
comprobar('listar reportes de una campana ajena da 403', $ajenoRep->status() === 403);

$tipoMalo = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
    'campana_id' => $idA, 'nombre' => 'X', 'tipo' => 'inventado', 'formato' => 'csv',
], $cabA));
comprobar('un tipo de reporte fuera del catalogo da 422', $tipoMalo->status() === 422);

$csv = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
    'campana_id' => $idA,
    'nombre' => 'Informe de votantes',
    'descripcion' => 'Resumen del padrón propio',
    'tipo' => 'votantes',
    'formato' => 'csv',
], $cabA));
$repCsv = $csv->decoded()['data'] ?? [];

comprobar('generar un CSV responde 201', $csv->status() === 201, $csv->content());
comprobar(
    'el reporte queda completado antes de responder',
    ($repCsv['estado'] ?? null) === 'completado',
    json_encode([$repCsv['estado'] ?? null, $repCsv['mensaje_error'] ?? null])
);
comprobar('guarda la ruta del archivo', is_string($repCsv['archivo_path'] ?? null));

$rutaCsv = $base . '/storage/' . ($repCsv['archivo_path'] ?? '');
comprobar('el archivo existe en disco', is_file($rutaCsv), $rutaCsv);

$contenidoCsv = (string) file_get_contents($rutaCsv);
comprobar('el CSV lleva la marca de orden de bytes para Excel', str_starts_with($contenidoCsv, "\xEF\xBB\xBF"));
comprobar('el CSV trae el nombre del reporte', str_contains($contenidoCsv, 'Informe de votantes'));
comprobar('el CSV trae los indicadores del resumen', str_contains($contenidoCsv, 'Total de votantes'));
comprobar('el CSV trae el detalle por municipio', str_contains($contenidoCsv, 'Bogota D.C.'));
comprobar('el CSV cuenta los 4 votantes', str_contains($contenidoCsv, '"Total de votantes",4'), substr($contenidoCsv, 0, 200));

$pdf = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
    'campana_id' => $idA, 'nombre' => 'Informe financiero', 'tipo' => 'financiero', 'formato' => 'pdf',
], $cabA));
$repPdf = $pdf->decoded()['data'] ?? [];

comprobar('generar un PDF responde 201', $pdf->status() === 201, $pdf->content());
comprobar(
    'el PDF se genera con dompdf',
    ($repPdf['estado'] ?? null) === 'completado',
    json_encode($repPdf['mensaje_error'] ?? null)
);

$rutaPdf = $base . '/storage/' . ($repPdf['archivo_path'] ?? '');
comprobar('el PDF existe y empieza por su firma', is_file($rutaPdf) && str_starts_with((string) file_get_contents($rutaPdf), '%PDF'), $rutaPdf);

$excel = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
    'campana_id' => $idA, 'nombre' => 'Informe general', 'tipo' => 'general', 'formato' => 'excel',
], $cabA));
$repExcel = $excel->decoded()['data'] ?? [];

comprobar('generar un Excel responde 201', $excel->status() === 201, $excel->content());
comprobar(
    'el Excel se genera con PhpSpreadsheet',
    ($repExcel['estado'] ?? null) === 'completado',
    json_encode($repExcel['mensaje_error'] ?? null)
);

$rutaExcel = $base . '/storage/' . ($repExcel['archivo_path'] ?? '');
comprobar(
    'el Excel existe y es un archivo zip, como manda el formato xlsx',
    is_file($rutaExcel) && str_starts_with((string) file_get_contents($rutaExcel), 'PK'),
    $rutaExcel
);

foreach (['comunicacion', 'eventos'] as $tipo) {
    $r = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
        'campana_id' => $idA, 'nombre' => 'Informe de ' . $tipo, 'tipo' => $tipo, 'formato' => 'csv',
    ], $cabA));
    comprobar(
        "el reporte de {$tipo} se genera sin error",
        ($r->decoded()['data']['estado'] ?? null) === 'completado',
        json_encode($r->decoded()['data']['mensaje_error'] ?? null)
    );
}

echo "=== 8. Reportes: listado, descarga y borrado ===\n";

$listado = $app->handle(Request::create('GET', '/api/reportes', ['campana_id' => $idA], [], $cabA));
comprobar('el listado responde 200', $listado->status() === 200, $listado->content());
comprobar('lista los 5 reportes generados', count($listado->decoded()['data'] ?? []) === 5, json_encode(count($listado->decoded()['data'] ?? [])));

$idCsv = (int) ($repCsv['id'] ?? 0);

$descarga = $app->handle(Request::create('GET', '/api/reportes/' . $idCsv . '/descargar', [], [], $cabA));
comprobar('la descarga responde 200', $descarga->status() === 200, (string) $descarga->status());
comprobar('la descarga entrega el contenido del archivo', str_contains($descarga->content(), 'Informe de votantes'));
comprobar(
    'la descarga propone un nombre de archivo legible',
    str_contains($descarga->headers()['Content-Disposition'] ?? '', 'informe-de-votantes.csv'),
    json_encode($descarga->headers()['Content-Disposition'] ?? null)
);

$descargaAjena = $app->handle(Request::create('GET', '/api/reportes/' . $idCsv . '/descargar', [], [], $cabB));
comprobar('descargar el reporte de otra campana da 403', $descargaAjena->status() === 403);

$noExiste = $app->handle(Request::create('GET', '/api/reportes/999999/descargar', [], [], $cabA));
comprobar('un reporte inexistente da 404', $noExiste->status() === 404);

$enError = Reporte::create([
    'campana_id' => $idA, 'generado_por_id' => $usuarioA->getKey(),
    'nombre' => 'Fallido', 'tipo' => 'votantes', 'formato' => 'csv', 'estado' => 'error',
]);
$descargaError = $app->handle(Request::create('GET', '/api/reportes/' . $enError->getKey() . '/descargar', [], [], $cabA));
comprobar('un reporte en error no se puede descargar', $descargaError->status() === 409, (string) $descargaError->status());

$borrar = $app->handle(Request::create('DELETE', '/api/reportes/' . $idCsv, [], [], $cabA));
comprobar('borrar el reporte responde 200', $borrar->status() === 200, $borrar->content());
comprobar('el archivo se borra con el registro', !is_file($rutaCsv));
comprobar('el reporte ya no se lista', count($app->handle(Request::create('GET', '/api/reportes', ['campana_id' => $idA], [], $cabA))->decoded()['data'] ?? []) === 5);

$borrarAjeno = $app->handle(Request::create('DELETE', '/api/reportes/' . ($repPdf['id'] ?? 0), [], [], $cabB));
comprobar('borrar el reporte de otra campana da 403', $borrarAjeno->status() === 403);

$superDescarga = $app->handle(Request::create('GET', '/api/reportes/' . ($repPdf['id'] ?? 0) . '/descargar', [], [], $cabSuper));
comprobar('el super_admin descarga cualquier reporte', $superDescarga->status() === 200);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
