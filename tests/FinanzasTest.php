<?php

declare(strict_types=1);

/**
 * Prueba del modulo de finanzas: donantes, donaciones y gastos, con los
 * topes legales del CNE y sus alertas.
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
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Donacion;
use App\Models\Donante;
use App\Models\Gasto;
use App\Models\Municipio;
use App\Models\Role;
use App\Models\TopeLegal;
use App\Models\User;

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
// Datos: dos campanas, la primera con tope legal configurado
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

// Tope legal solo de la campana A: 100 millones de gasto y 20 millones por
// donante. La campana B se queda sin tope, para probar ese camino.
$tope = TopeLegal::create([
    'campana_id' => $idA,
    'tipo_eleccion' => 'territorial',
    'nivel' => 'municipal',
    'ano_eleccion' => 2027,
    'tope_gastos' => 100000000,
    'tope_donaciones_individuales' => 20000000,
    'limite_efectivo' => 5000000,
]);

$rolAdmin = Role::where('name', 'admin_campana')->first();
$rolCoord = Role::where('name', 'coordinador')->first();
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
$coordA = crearUsuario($rolCoord, 'coord@plataforma.test', '4444444444');
$superAdmin = crearUsuario($rolSuper, 'super@plataforma.test', '3333333333');

$usuarioA->campanas()->attach($idA, ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$usuarioB->campanas()->attach($idB, ['role_id' => $rolAdmin->getKey(), 'is_active' => 1]);
$coordA->campanas()->attach($idA, ['role_id' => $rolCoord->getKey(), 'is_active' => 1]);

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabA = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioA, 'prueba')];
$cabB = $json + ['Authorization' => 'Bearer ' . Auth::createToken($usuarioB, 'prueba')];
$cabCoord = $json + ['Authorization' => 'Bearer ' . Auth::createToken($coordA, 'prueba')];
$cabSuper = $json + ['Authorization' => 'Bearer ' . Auth::createToken($superAdmin, 'prueba')];

echo "=== 1. Validador: required_if ===\n";

$sinEspecie = $app->handle(Request::create('POST', '/api/donaciones', [], [
    'campana_id' => $idA,
    'donante_id' => 1,
    'monto' => 0,
    'moneda' => 'COP',
    'tipo' => 'especie',
    'fecha_donacion' => '2027-01-15',
], $cabA));
$errores = $sinEspecie->decoded()['errors'] ?? [];

comprobar('una donacion en especie sin descripcion da 422', $sinEspecie->status() === 422, (string) $sinEspecie->status());
comprobar(
    'required_if exige descripcion y valor cuando el tipo es especie',
    isset($errores['descripcion_especie'], $errores['valor_estimado_especie']),
    json_encode(array_keys($errores))
);

echo "=== 2. Donantes ===\n";

$sinCampana = $app->handle(Request::create('GET', '/api/donantes', [], [], $cabA));
comprobar('el listado de donantes exige campana_id', $sinCampana->status() === 400);

$ajeno = $app->handle(Request::create('GET', '/api/donantes', ['campana_id' => $idB], [], $cabA));
comprobar('listar donantes de una campana ajena da 403', $ajeno->status() === 403);

$crearNatural = $app->handle(Request::create('POST', '/api/donantes', [], [
    'campana_id' => $idA,
    'tipo' => 'persona_natural',
    'documento' => '9001001001',
    'tipo_documento' => 'CC',
    'nombres' => 'Marta Elena',
    'apellidos' => 'Gomez Ruiz',
    'email' => 'marta@ejemplo.test',
    'telefono' => '3001112233',
    'municipio_id' => $mpio->getKey(),
    // Campos que el endpoint no debe aceptar.
    'total_donado' => 999999999,
    'numero_donaciones' => 42,
    'razon_invalido' => 'inventado',
], $cabA));
$natural = $crearNatural->decoded()['data'] ?? [];

comprobar('crear donante natural responde 201', $crearNatural->status() === 201, $crearNatural->content());
comprobar('el donante nace valido', ($natural['es_valido'] ?? null) === true);
comprobar(
    'nombre_completo compone nombres y apellidos',
    ($natural['nombre_completo'] ?? null) === 'Marta Elena Gomez Ruiz',
    (string) ($natural['nombre_completo'] ?? '')
);

$donanteGuardado = Donante::find((int) ($natural['id'] ?? 0));
comprobar(
    'el cliente no puede fijar los acumulados del donante',
    $donanteGuardado !== null
        && (float) $donanteGuardado->getAttribute('total_donado') === 0.0
        && (int) $donanteGuardado->getAttribute('numero_donaciones') === 0,
    json_encode([$donanteGuardado?->getAttribute('total_donado'), $donanteGuardado?->getAttribute('numero_donaciones')])
);
comprobar(
    'el cliente no puede fijar razon_invalido',
    $donanteGuardado !== null && $donanteGuardado->getAttribute('razon_invalido') === null
);

$duplicado = $app->handle(Request::create('POST', '/api/donantes', [], [
    'campana_id' => $idA,
    'tipo' => 'persona_natural',
    'documento' => '9001001001',
    'tipo_documento' => 'CC',
    'nombres' => 'Otra',
    'apellidos' => 'Persona',
], $cabA));
comprobar('un documento repetido en la misma campana da 409', $duplicado->status() === 409, (string) $duplicado->status());

$mismoDocOtraCampana = $app->handle(Request::create('POST', '/api/donantes', [], [
    'campana_id' => $idB,
    'tipo' => 'persona_natural',
    'documento' => '9001001001',
    'tipo_documento' => 'CC',
    'nombres' => 'Marta Elena',
    'apellidos' => 'Gomez Ruiz',
], $cabB));
comprobar(
    'el mismo documento si puede repetirse en otra campana',
    $mismoDocOtraCampana->status() === 201,
    (string) $mismoDocOtraCampana->status()
);

$crearJuridica = $app->handle(Request::create('POST', '/api/donantes', [], [
    'campana_id' => $idA,
    'tipo' => 'persona_juridica',
    'nit' => '900123456-7',
    'razon_social' => 'Constructora del Norte S.A.S.',
    'representante_legal' => 'Pedro Niño',
], $cabA));
comprobar('crear donante juridico responde 201', $crearJuridica->status() === 201, $crearJuridica->content());
comprobar(
    'nombre_completo de una juridica es su razon social',
    ($crearJuridica->decoded()['data']['nombre_completo'] ?? null) === 'Constructora del Norte S.A.S.'
);

$faltanDatos = $app->handle(Request::create('POST', '/api/donantes', [], [
    'campana_id' => $idA,
    'tipo' => 'persona_juridica',
    'nombres' => 'Esto no sirve para una juridica',
], $cabA));
comprobar('una juridica sin NIT ni razon social da 422', $faltanDatos->status() === 422);

$crearEnAjena = $app->handle(Request::create('POST', '/api/donantes', [], [
    'campana_id' => $idB,
    'tipo' => 'persona_natural',
    'documento' => '7007007007',
    'tipo_documento' => 'CC',
    'nombres' => 'Colado',
    'apellidos' => 'Colado',
], $cabA));
comprobar('crear un donante en campana ajena da 403', $crearEnAjena->status() === 403);

$idDonante = (int) ($natural['id'] ?? 0);
$idJuridica = (int) ($crearJuridica->decoded()['data']['id'] ?? 0);

$editar = $app->handle(Request::create('PUT', '/api/donantes/' . $idDonante, [], [
    'telefono' => '3009998877',
    'categoria' => 'grande',
    'notas' => 'Aporta desde la primera campana',
    // Campos que el endpoint no debe tocar.
    'documento' => '0000000000',
    'campana_id' => $idB,
    'es_valido' => false,
], $cabA));
$editado = $editar->decoded()['data'] ?? [];

comprobar('editar donante responde 200', $editar->status() === 200, $editar->content());
comprobar('se guardo la categoria del catalogo real de la tabla', ($editado['categoria'] ?? null) === 'grande');
comprobar('editar no cambia el documento ni la campana', ($editado['documento'] ?? null) === '9001001001' && ($editado['campana_id'] ?? null) === $idA);
comprobar('editar no invalida al donante por la puerta de atras', ($editado['es_valido'] ?? null) === true);

$categoriaMala = $app->handle(Request::create('PUT', '/api/donantes/' . $idDonante, [], [
    'categoria' => 'mayor',
], $cabA));
comprobar(
    'una categoria fuera del catalogo da 422 y no un error del motor',
    $categoriaMala->status() === 422,
    (string) $categoriaMala->status()
);

$invalidar = $app->handle(Request::create('POST', '/api/donantes/' . $idJuridica . '/marcar-invalido', [], [
    'razon_invalido' => 'Contratista del Estado, prohibido por el CNE',
], $cabA));
comprobar('marcar invalido responde 200', $invalidar->status() === 200, $invalidar->content());
comprobar('el donante queda invalido con su motivo', ($invalidar->decoded()['data']['es_valido'] ?? null) === false);

$invalidarSinMotivo = $app->handle(Request::create('POST', '/api/donantes/' . $idDonante . '/marcar-invalido', [], [], $cabA));
comprobar('marcar invalido sin motivo da 422', $invalidarSinMotivo->status() === 422);

echo "=== 3. Donaciones ===\n";

$donanteAjeno = (int) ($mismoDocOtraCampana->decoded()['data']['id'] ?? 0);

$cruzada = $app->handle(Request::create('POST', '/api/donaciones', [], [
    'campana_id' => $idA,
    'donante_id' => $donanteAjeno,
    'monto' => 1000000,
    'moneda' => 'COP',
    'tipo' => 'transferencia',
    'fecha_donacion' => '2027-02-01',
], $cabA));
comprobar(
    'no se puede donar en la campana A citando un donante de la B',
    $cruzada->status() === 422,
    (string) $cruzada->status() . ' ' . $cruzada->content()
);

$donar = $app->handle(Request::create('POST', '/api/donaciones', [], [
    'campana_id' => $idA,
    'donante_id' => $idDonante,
    'monto' => 5000000,
    'moneda' => 'COP',
    'tipo' => 'transferencia',
    'fecha_donacion' => '2027-02-01',
    'concepto' => 'Aporte de campana',
    // Campos que el endpoint no debe aceptar: falsificarian el reporte.
    'reportada_cne' => true,
    'numero_reporte_cne' => 'FALSO-001',
    'estado' => 'confirmada',
], $cabA));
$donacion1 = $donar->decoded()['data'] ?? [];

comprobar('registrar donacion responde 201', $donar->status() === 201, $donar->content());
comprobar('la donacion nace pendiente', ($donacion1['estado'] ?? null) === 'pendiente');
comprobar('no excede el tope individual', ($donacion1['excede_tope_individual'] ?? null) === false);
comprobar('sin exceso no hay avisos', ($donar->decoded()['warnings'] ?? null) === []);

// Las banderas con valor por defecto en la tabla se comprueban sobre la
// fila guardada: la respuesta de creacion no las trae.
$donacionGuardada = Donacion::find((int) ($donacion1['id'] ?? 0));
comprobar(
    'el cliente no puede marcarla como reportada al CNE',
    $donacionGuardada !== null
        && (bool) $donacionGuardada->getAttribute('reportada_cne') === false
        && $donacionGuardada->getAttribute('numero_reporte_cne') === null,
    json_encode($donacionGuardada?->getAttribute('numero_reporte_cne'))
);

$donanteTrasPrimera = Donante::find($idDonante);
comprobar(
    'al registrar se fija la fecha de primera donacion',
    $donanteTrasPrimera->getAttribute('fecha_primera_donacion') !== null
);
comprobar(
    'comportamiento conservado: el acumulado del donante aun es 0 porque la donacion esta pendiente',
    (float) $donanteTrasPrimera->getAttribute('total_donado') === 0.0,
    (string) $donanteTrasPrimera->getAttribute('total_donado')
);

$idDonacion1 = (int) ($donacion1['id'] ?? 0);

$confirmarComoCoord = $app->handle(Request::create('POST', '/api/donaciones/' . $idDonacion1 . '/confirmar', [], [
    'numero_comprobante' => 'TRF-001',
], $cabCoord));
comprobar(
    'confirmar esta cerrado a un coordinador',
    $confirmarComoCoord->status() === 403,
    (string) $confirmarComoCoord->status()
);

$confirmarSinComprobante = $app->handle(Request::create('POST', '/api/donaciones/' . $idDonacion1 . '/confirmar', [], [], $cabA));
comprobar('confirmar sin comprobante da 422', $confirmarSinComprobante->status() === 422);

$confirmar = $app->handle(Request::create('POST', '/api/donaciones/' . $idDonacion1 . '/confirmar', [], [
    'numero_comprobante' => 'TRF-001',
], $cabA));
comprobar('confirmar donacion responde 200', $confirmar->status() === 200, $confirmar->content());
comprobar('la donacion queda confirmada', ($confirmar->decoded()['data']['estado'] ?? null) === 'confirmada');

$topeTrasConfirmar = TopeLegal::deCampana($idA);
comprobar(
    'al confirmar se acumula en el tope legal',
    (float) $topeTrasConfirmar->getAttribute('total_donaciones_actual') === 5000000.0,
    (string) $topeTrasConfirmar->getAttribute('total_donaciones_actual')
);
comprobar(
    'el porcentaje del tope de donaciones se recalcula',
    (float) $topeTrasConfirmar->getAttribute('porcentaje_tope_donaciones') === 25.0,
    (string) $topeTrasConfirmar->getAttribute('porcentaje_tope_donaciones')
);
comprobar('al 25% no hay alerta del 80%', (bool) $topeTrasConfirmar->getAttribute('alerta_80_porciento') === false);

$confirmarOtraVez = $app->handle(Request::create('POST', '/api/donaciones/' . $idDonacion1 . '/confirmar', [], [
    'numero_comprobante' => 'TRF-001',
], $cabA));
comprobar('confirmar dos veces da 409', $confirmarOtraVez->status() === 409);

// Donacion en especie: el importe que cuenta es el valor estimado.
$especie = $app->handle(Request::create('POST', '/api/donaciones', [], [
    'campana_id' => $idA,
    'donante_id' => $idDonante,
    'monto' => 0,
    'moneda' => 'COP',
    'tipo' => 'especie',
    'fecha_donacion' => '2027-02-10',
    'descripcion_especie' => '500 camisetas impresas',
    'valor_estimado_especie' => 12000000,
], $cabA));
comprobar('una donacion en especie con sus datos responde 201', $especie->status() === 201, $especie->content());

$idEspecie = (int) ($especie->decoded()['data']['id'] ?? 0);
$app->handle(Request::create('POST', '/api/donaciones/' . $idEspecie . '/confirmar', [], [
    'numero_comprobante' => 'ESP-001',
], $cabA));

$topeTrasEspecie = TopeLegal::deCampana($idA);
comprobar(
    'la especie suma por su valor estimado, no por el monto',
    (float) $topeTrasEspecie->getAttribute('total_donaciones_actual') === 17000000.0,
    (string) $topeTrasEspecie->getAttribute('total_donaciones_actual')
);
comprobar(
    'al 85% se levanta la alerta del 80% y no la del 90%',
    (bool) $topeTrasEspecie->getAttribute('alerta_80_porciento') === true
        && (bool) $topeTrasEspecie->getAttribute('alerta_90_porciento') === false,
    (string) $topeTrasEspecie->getAttribute('porcentaje_tope_donaciones')
);

// Tercera donacion del mismo donante: pasa del tope individual.
$excede = $app->handle(Request::create('POST', '/api/donaciones', [], [
    'campana_id' => $idA,
    'donante_id' => $idDonante,
    'monto' => 8000000,
    'moneda' => 'COP',
    'tipo' => 'cheque',
    'fecha_donacion' => '2027-03-01',
], $cabA));
$donacionExcede = $excede->decoded()['data'] ?? [];

comprobar('la donacion que excede el tope se registra igual', $excede->status() === 201, $excede->content());
comprobar('queda marcada como excedida', ($donacionExcede['excede_tope_individual'] ?? null) === true);
comprobar('queda marcada para validacion', ($donacionExcede['requiere_validacion'] ?? null) === true);
comprobar(
    'el aviso viaja en la respuesta',
    ($excede->decoded()['warnings']['excede_tope_individual'] ?? null) === true,
    json_encode($excede->decoded()['warnings'] ?? null)
);
comprobar(
    'la observacion explica el tope superado',
    is_string($donacionExcede['observaciones_validacion'] ?? null)
        && str_contains((string) $donacionExcede['observaciones_validacion'], '20.000.000'),
    (string) ($donacionExcede['observaciones_validacion'] ?? '')
);

// Una campana sin tope configurado no marca nada.
$donanteB = (int) ($mismoDocOtraCampana->decoded()['data']['id'] ?? 0);
$sinTope = $app->handle(Request::create('POST', '/api/donaciones', [], [
    'campana_id' => $idB,
    'donante_id' => $donanteB,
    'monto' => 999000000,
    'moneda' => 'COP',
    'tipo' => 'efectivo',
    'fecha_donacion' => '2027-02-01',
], $cabB));
comprobar('sin tope configurado la donacion no se marca', $sinTope->status() === 201
    && ($sinTope->decoded()['data']['excede_tope_individual'] ?? null) === false,
    $sinTope->content());

$rechazar = $app->handle(Request::create('POST', '/api/donaciones/' . ($donacionExcede['id'] ?? 0) . '/rechazar', [], [
    'motivo' => 'Supera el tope individual permitido por el CNE',
], $cabA));
comprobar('rechazar donacion responde 200', $rechazar->status() === 200, $rechazar->content());
comprobar('la donacion queda rechazada con su motivo', ($rechazar->decoded()['data']['estado'] ?? null) === 'rechazada');

$reportarPendiente = $app->handle(Request::create('POST', '/api/donaciones/' . ($donacionExcede['id'] ?? 0) . '/reportar-cne', [], [
    'numero_reporte_cne' => 'CNE-001',
], $cabA));
comprobar(
    'solo se reportan al CNE donaciones confirmadas',
    $reportarPendiente->status() === 400,
    (string) $reportarPendiente->status()
);

$reportar = $app->handle(Request::create('POST', '/api/donaciones/' . $idDonacion1 . '/reportar-cne', [], [
    'numero_reporte_cne' => 'CNE-001',
], $cabA));
comprobar('reportar al CNE responde 200', $reportar->status() === 200, $reportar->content());
comprobar('la donacion queda reportada', ($reportar->decoded()['data']['reportada_cne'] ?? null) === true);

$listado = $app->handle(Request::create('GET', '/api/donaciones', ['campana_id' => $idA], [], $cabA));
comprobar('GET donaciones responde 200', $listado->status() === 200, $listado->content());
comprobar('devuelve las 3 donaciones de la campana A', ($listado->decoded()['pagination']['total'] ?? null) === 3, json_encode($listado->decoded()['pagination'] ?? null));

$porEstado = $app->handle(Request::create('GET', '/api/donaciones', ['campana_id' => $idA, 'estado' => 'confirmada'], [], $cabA));
comprobar('filtro por estado', ($porEstado->decoded()['pagination']['total'] ?? null) === 2);

$pendientesReporte = $app->handle(Request::create('GET', '/api/donaciones', ['campana_id' => $idA, 'pendientes_reporte' => '1'], [], $cabA));
comprobar(
    'filtro pendientes_reporte deja fuera la ya reportada',
    ($pendientesReporte->decoded()['pagination']['total'] ?? null) === 1,
    json_encode($pendientesReporte->decoded()['pagination'] ?? null)
);

$porFecha = $app->handle(Request::create('GET', '/api/donaciones', ['campana_id' => $idA, 'desde' => '2027-02-05'], [], $cabA));
comprobar('filtro por fecha desde', ($porFecha->decoded()['pagination']['total'] ?? null) === 2);

$statsDon = $app->handle(Request::create('GET', '/api/donaciones/estadisticas', ['campana_id' => $idA], [], $cabA));
$sd = $statsDon->decoded()['data'] ?? [];
comprobar('estadisticas de donaciones responde 200', $statsDon->status() === 200, $statsDon->content());
comprobar('resumen: total recaudado solo cuenta confirmadas', (float) ($sd['resumen']['total_recaudado'] ?? -1) === 17000000.0, json_encode($sd['resumen'] ?? null));
comprobar('resumen: promedio por donacion', (float) ($sd['resumen']['promedio_donacion'] ?? -1) === 8500000.0);
comprobar('resumen: la especie se contabiliza aparte', (float) ($sd['resumen']['especie'] ?? -1) === 12000000.0);
comprobar('topes: porcentaje usado', (float) ($sd['topes_legales']['porcentaje_usado'] ?? -1) === 85.0, json_encode($sd['topes_legales'] ?? null));
comprobar('topes: disponible', (float) ($sd['topes_legales']['disponible'] ?? -1) === 3000000.0);
comprobar('cumplimiento: una reportada y una pendiente', ($sd['cumplimiento']['reportadas_cne'] ?? null) === 1 && ($sd['cumplimiento']['pendientes_reporte_cne'] ?? null) === 1);
comprobar('por_tipo agrupa las confirmadas', count($sd['por_tipo'] ?? []) === 2, json_encode($sd['por_tipo'] ?? null));

$statsSinTope = $app->handle(Request::create('GET', '/api/donaciones/estadisticas', ['campana_id' => $idB], [], $cabB));
$datosSinTope = $statsSinTope->decoded()['data'] ?? [];
comprobar(
    'una campana sin tope responde con topes_legales nulo',
    $statsSinTope->status() === 200
        && array_key_exists('topes_legales', $datosSinTope)
        && $datosSinTope['topes_legales'] === null,
    $statsSinTope->content()
);

$historial = $app->handle(Request::create('GET', '/api/donantes/' . $idDonante . '/historial', [], [], $cabA));
$h = $historial->decoded()['data'] ?? [];
comprobar('historial del donante responde 200', $historial->status() === 200, $historial->content());
comprobar('el historial nombra al donante', ($h['donante'] ?? null) === 'Marta Elena Gomez Ruiz');
comprobar('el historial lista sus 3 donaciones', count($h['donaciones'] ?? []) === 3, json_encode(count($h['donaciones'] ?? [])));

echo "=== 4. Gastos ===\n";

$gastoAjeno = $app->handle(Request::create('POST', '/api/gastos', [], [
    'campana_id' => $idB,
    'categoria' => 'publicidad',
    'descripcion' => 'Vallas',
    'monto' => 1000000,
    'moneda' => 'COP',
    'fecha_gasto' => '2027-03-01',
], $cabA));
comprobar('registrar un gasto en campana ajena da 403', $gastoAjeno->status() === 403);

$crearGasto = $app->handle(Request::create('POST', '/api/gastos', [], [
    'campana_id' => $idA,
    'categoria' => 'publicidad',
    'subcategoria' => 'vallas',
    'descripcion' => 'Diez vallas en la via principal',
    'monto' => 30000000,
    'moneda' => 'COP',
    'fecha_gasto' => '2027-03-05',
    'proveedor' => 'Publicidad Andina',
    'nit_proveedor' => '800555444-1',
    'numero_factura' => 'FV-1001',
    'metodo_pago' => 'transferencia',
    // Campos que el endpoint no debe aceptar.
    'estado' => 'aprobado',
    'aprobado_por_id' => $usuarioA->getKey(),
    'reportado_cne' => true,
], $cabA));
$gasto1 = $crearGasto->decoded()['data'] ?? [];

comprobar('registrar gasto responde 201', $crearGasto->status() === 201, $crearGasto->content());
comprobar('el gasto nace pendiente', ($gasto1['estado'] ?? null) === 'pendiente');
comprobar('el cliente no puede auto-aprobar el gasto', ($gasto1['aprobado_por_id'] ?? null) === null);
comprobar('dentro del tope no requiere validacion', ($gasto1['requiere_validacion'] ?? null) === false);

$gastoGuardado = Gasto::find((int) ($gasto1['id'] ?? 0));
comprobar(
    'el cliente no puede marcarlo como reportado',
    $gastoGuardado !== null && (bool) $gastoGuardado->getAttribute('reportado_cne') === false,
    json_encode($gastoGuardado?->getAttribute('reportado_cne'))
);

$categoriaMalGasto = $app->handle(Request::create('POST', '/api/gastos', [], [
    'campana_id' => $idA,
    'categoria' => 'cafe',
    'descripcion' => 'Categoria inventada',
    'monto' => 1000,
    'moneda' => 'COP',
    'fecha_gasto' => '2027-03-05',
], $cabA));
comprobar('una categoria fuera del catalogo da 422', $categoriaMalGasto->status() === 422);

$idGasto1 = (int) ($gasto1['id'] ?? 0);

$editarGasto = $app->handle(Request::create('PUT', '/api/gastos/' . $idGasto1, [], [
    'monto' => 25000000,
    'cuenta_bancaria' => '12345678901',
    // Campos que el endpoint no debe tocar.
    'estado' => 'aprobado',
    'campana_id' => $idB,
], $cabA));
$gastoEditado = $editarGasto->decoded()['data'] ?? [];

comprobar('editar un gasto pendiente responde 200', $editarGasto->status() === 200, $editarGasto->content());
comprobar('se guardo el monto nuevo', (float) ($gastoEditado['monto'] ?? -1) === 25000000.0);
comprobar('editar no aprueba el gasto ni lo mueve de campana', ($gastoEditado['estado'] ?? null) === 'pendiente' && ($gastoEditado['campana_id'] ?? null) === $idA);

$aprobarComoCoord = $app->handle(Request::create('POST', '/api/gastos/' . $idGasto1 . '/aprobar', [], [], $cabCoord));
comprobar('aprobar esta cerrado a un coordinador', $aprobarComoCoord->status() === 403);

$pagarSinAprobar = $app->handle(Request::create('POST', '/api/gastos/' . $idGasto1 . '/pagar', [], [], $cabA));
comprobar('solo se paga un gasto aprobado', $pagarSinAprobar->status() === 409, (string) $pagarSinAprobar->status());

$aprobar = $app->handle(Request::create('POST', '/api/gastos/' . $idGasto1 . '/aprobar', [], [], $cabA));
comprobar('aprobar gasto responde 200', $aprobar->status() === 200, $aprobar->content());
comprobar('el gasto queda aprobado y con su aprobador', ($aprobar->decoded()['data']['estado'] ?? null) === 'aprobado'
    && ($aprobar->decoded()['data']['aprobado_por_id'] ?? null) === (int) $usuarioA->getKey());

$topeTrasGasto = TopeLegal::deCampana($idA);
comprobar(
    'al aprobar se acumula en el tope de gastos',
    (float) $topeTrasGasto->getAttribute('total_gastos_actual') === 25000000.0,
    (string) $topeTrasGasto->getAttribute('total_gastos_actual')
);
comprobar(
    'el porcentaje del tope de gastos se recalcula',
    (float) $topeTrasGasto->getAttribute('porcentaje_tope_gastos') === 25.0,
    (string) $topeTrasGasto->getAttribute('porcentaje_tope_gastos')
);

$aprobarOtraVez = $app->handle(Request::create('POST', '/api/gastos/' . $idGasto1 . '/aprobar', [], [], $cabA));
comprobar('aprobar dos veces da 409', $aprobarOtraVez->status() === 409);

$editarAprobado = $app->handle(Request::create('PUT', '/api/gastos/' . $idGasto1, [], [
    'monto' => 1,
], $cabA));
comprobar('un gasto aprobado ya no se puede editar', $editarAprobado->status() === 409, (string) $editarAprobado->status());

$pagar = $app->handle(Request::create('POST', '/api/gastos/' . $idGasto1 . '/pagar', [], [
    'numero_comprobante' => 'PAGO-001',
], $cabA));
comprobar('pagar gasto responde 200', $pagar->status() === 200, $pagar->content());
comprobar('el gasto queda pagado con su comprobante', ($pagar->decoded()['data']['estado'] ?? null) === 'pagado'
    && ($pagar->decoded()['data']['numero_comprobante'] ?? null) === 'PAGO-001');

// Un gasto que haria pasar del tope legal de 100 millones. Ojo: el gasto
// anterior ya esta 'pagado' y por tanto dejo de contar para el tope
// -rareza del original que queda fijada mas abajo, en las estadisticas-,
// asi que el acumulado que se compara contra el tope vuelve a ser cero.
$gastoGrande = $app->handle(Request::create('POST', '/api/gastos', [], [
    'campana_id' => $idA,
    'categoria' => 'eventos',
    'descripcion' => 'Cierre de campana en el estadio',
    'monto' => 110000000,
    'moneda' => 'COP',
    'fecha_gasto' => '2027-04-01',
], $cabA));
$gg = $gastoGrande->decoded()['data'] ?? [];

comprobar('el gasto que excede el tope se registra igual', $gastoGrande->status() === 201, $gastoGrande->content());
comprobar('queda marcado para validacion', ($gg['requiere_validacion'] ?? null) === true);
comprobar(
    'el aviso viaja en la respuesta',
    ($gastoGrande->decoded()['warnings']['excede_tope_legal'] ?? null) === true,
    json_encode($gastoGrande->decoded()['warnings'] ?? null)
);

$idGastoGrande = (int) ($gg['id'] ?? 0);

$rechazarGasto = $app->handle(Request::create('POST', '/api/gastos/' . $idGastoGrande . '/rechazar', [], [
    'motivo' => 'Excede el tope legal de gastos',
], $cabA));
comprobar('rechazar gasto responde 200', $rechazarGasto->status() === 200, $rechazarGasto->content());
comprobar('el gasto queda rechazado', ($rechazarGasto->decoded()['data']['estado'] ?? null) === 'rechazado');

$reportarGastoNoAprobado = $app->handle(Request::create('POST', '/api/gastos/' . $idGastoGrande . '/reportar-cne', [], [
    'numero_reporte_cne' => 'CNE-G-001',
], $cabA));
comprobar('solo se reportan al CNE gastos aprobados', $reportarGastoNoAprobado->status() === 400);

// Un segundo gasto para poder reportarlo al CNE.
$gasto2 = $app->handle(Request::create('POST', '/api/gastos', [], [
    'campana_id' => $idA,
    'categoria' => 'logistica',
    'descripcion' => 'Transporte de material',
    'monto' => 4000000,
    'moneda' => 'COP',
    'fecha_gasto' => '2027-04-10',
], $cabA));
$idGasto2 = (int) ($gasto2->decoded()['data']['id'] ?? 0);
$app->handle(Request::create('POST', '/api/gastos/' . $idGasto2 . '/aprobar', [], [], $cabA));

$reportarGasto = $app->handle(Request::create('POST', '/api/gastos/' . $idGasto2 . '/reportar-cne', [], [
    'numero_reporte_cne' => 'CNE-G-002',
], $cabA));
comprobar('reportar gasto al CNE responde 200', $reportarGasto->status() === 200, $reportarGasto->content());
comprobar('el gasto queda reportado', ($reportarGasto->decoded()['data']['reportado_cne'] ?? null) === true);

$listadoGastos = $app->handle(Request::create('GET', '/api/gastos', ['campana_id' => $idA], [], $cabA));
comprobar('GET gastos responde 200', $listadoGastos->status() === 200, $listadoGastos->content());
comprobar('devuelve los 3 gastos de la campana A', ($listadoGastos->decoded()['pagination']['total'] ?? null) === 3, json_encode($listadoGastos->decoded()['pagination'] ?? null));

$porCategoria = $app->handle(Request::create('GET', '/api/gastos', ['campana_id' => $idA, 'categoria' => 'eventos'], [], $cabA));
comprobar('filtro por categoria', ($porCategoria->decoded()['pagination']['total'] ?? null) === 1);

$pendientesAprob = $app->handle(Request::create('GET', '/api/gastos', ['campana_id' => $idA, 'pendientes_aprobacion' => '1'], [], $cabA));
comprobar('filtro pendientes_aprobacion', ($pendientesAprob->decoded()['pagination']['total'] ?? null) === 0, json_encode($pendientesAprob->decoded()['pagination'] ?? null));

$statsGasto = $app->handle(Request::create('GET', '/api/gastos/estadisticas', ['campana_id' => $idA], [], $cabA));
$sg = $statsGasto->decoded()['data'] ?? [];
comprobar('estadisticas de gastos responde 200', $statsGasto->status() === 200, $statsGasto->content());
comprobar(
    'comportamiento conservado: un gasto pagado deja de contar para el tope',
    (float) ($sg['resumen']['total_gastado'] ?? -1) === 4000000.0,
    json_encode($sg['resumen'] ?? null)
);
comprobar('cumplimiento: un gasto reportado', ($sg['cumplimiento']['reportados_cne'] ?? null) === 1);
comprobar('por_categoria agrupa los aprobados', count($sg['por_categoria'] ?? []) === 1, json_encode($sg['por_categoria'] ?? null));
comprobar(
    'por_mes trunca la fecha al primer dia del mes (DATE_FORMAT, no DATE_TRUNC)',
    ($sg['por_mes'][0]['mes'] ?? null) === '2027-04-01',
    json_encode($sg['por_mes'] ?? null)
);

echo "=== 5. Aislamiento entre campanas ===\n";

$verDonanteAjeno = $app->handle(Request::create('GET', '/api/donantes/' . $donanteAjeno, [], [], $cabA));
comprobar('ver un donante de otra campana da 403', $verDonanteAjeno->status() === 403);

$verDonacionAjena = $app->handle(Request::create('GET', '/api/donaciones/' . ($sinTope->decoded()['data']['id'] ?? 0), [], [], $cabA));
comprobar('ver una donacion de otra campana da 403', $verDonacionAjena->status() === 403);

$verGastoAjeno = $app->handle(Request::create('GET', '/api/gastos/' . $idGasto1, [], [], $cabB));
comprobar('ver un gasto de otra campana da 403', $verGastoAjeno->status() === 403);

$superVeTodo = $app->handle(Request::create('GET', '/api/gastos', ['campana_id' => $idA], [], $cabSuper));
comprobar('el super_admin si entra a cualquier campana', $superVeTodo->status() === 200);

$noExiste = $app->handle(Request::create('GET', '/api/donantes/999999', [], [], $cabA));
comprobar('donante inexistente da 404', $noExiste->status() === 404);

$sinAuth = $app->handle(Request::create('GET', '/api/gastos', ['campana_id' => $idA], [], ['Accept' => 'application/json']));
comprobar('finanzas exige autenticacion', $sinAuth->status() === 401);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
