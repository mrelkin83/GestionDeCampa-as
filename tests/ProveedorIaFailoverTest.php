<?php

declare(strict_types=1);

/**
 * Prueba de la Fase D4: resiliencia y costo del proveedor de IA.
 *
 * Cadena de respaldo (failover), cortacircuitos persistente, trazabilidad por
 * lectura, precios por modelo y presupuesto conservador, salud para el health
 * check y el tablero, y las rutas de ajustes nuevas. Todo con lectores falsos y
 * un transporte HTTP falso: ninguna llamada a la API real.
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
use App\Core\Cifrado;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Request;
use App\Core\Session;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Candidato;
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
use App\Services\ActaImagenService;
use App\Services\CortacircuitosIa;
use App\Services\E14\CadenaLectorE14;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\FakeLectorE14;
use App\Services\E14\LectorE14Exception;
use App\Services\E14\LecturaActaService;
use App\Services\E14\LecturaE14;
use App\Services\E14\ReplayLectorE14;
use App\Services\PreciosIaService;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;
use App\Services\SaludIaService;

$app = App::boot($base);
$db = Database::connection();
Config::set('app.env', 'local');
Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));

$directorioActas = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actas-d4-test-' . bin2hex(random_bytes(4));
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

function falla(callable $f): ?string
{
    try {
        $f();
    } catch (Throwable $e) {
        return $e->getMessage();
    }

    return null;
}

// ---------------------------------------------------------------------
// Datos
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'precount_aggregates', 'precount_validations', 'precount_metadata', 'precount_lecturas_ia',
    'precount_evidence', 'precount_votes', 'precount_records', 'mesa_cargo_status',
    'candidates', 'election_positions', 'elections', 'jobs',
    'personal_access_tokens', 'campana_user', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
    'ia_precios_modelo', 'ia_proveedor_estado', 'ia_proveedores', 'ajustes',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$depto = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$bogota = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);
$puesto = PuestoVotacion::create(['codigo' => 'PV-001', 'municipio_id' => $bogota->getKey(), 'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 20]);
$mesas = [];
foreach (range(1, 20) as $n) {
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

function http(int $estado, bool $reintentable = true): LectorE14Exception
{
    return new LectorE14Exception('Error de la API de Anthropic: ' . $estado, $reintentable, null, null, false, $estado);
}

$ahora = 1_800_000_000;
$reloj = static function () use (&$ahora): int {
    return $ahora;
};
$circuito = static fn (int $fallos = 3): CortacircuitosIa => new CortacircuitosIa($fallos, 2, 3, 300, $reloj);
$limpiarEstado = static function () use ($db): void {
    $db->affectingStatement('DELETE FROM `ia_proveedor_estado`');
    $db->affectingStatement('DELETE FROM `jobs`');
};
$auditorias = static fn (string $accion): int => (int) $db->selectOne('SELECT COUNT(*) AS n FROM `auditoria` WHERE `accion` = ?', [$accion])['n'];

// Proveedores (por SQL: no hay red). 1 = principal, 2 = respaldo 1, 3 = sin clave, 4 = deshabilitado, 5 = formato OpenAI.
$cifrada = static fn (string $clave): string => Cifrado::cifrar($clave);
$proveedor = static function (string $nombre, string $modelo, ?string $clave, int $activo = 1, ?int $prioridad = null, string $formato = 'anthropic') use ($db, $cifrada): int {
    return $db->insert(
        'INSERT INTO `ia_proveedores` (`nombre`, `formato`, `base_url`, `api_key_cifrada`, `api_key_ultimos4`, `modelo`, `soporta_fallback`,'
        . ' `soporta_output_config`, `activo`, `prioridad_respaldo`, `created_at`, `updated_at`) VALUES (?, ?, ?, ?, ?, ?, 0, 1, ?, ?, NOW(), NOW())',
        [$nombre, $formato, 'https://' . strtolower($nombre) . '.example.com', $clave === null ? null : $cifrada($clave), $clave === null ? null : substr($clave, -4), $modelo, $activo, $prioridad]
    );
};
$P1 = $proveedor('Principal', 'claude-opus-5-5', 'sk-prueba-principal-0001');
$P2 = $proveedor('Respaldo', 'claude-sonnet-5-5', 'sk-prueba-respaldo-0002', 1, 1);
$P3 = $proveedor('SinClave', 'claude-sonnet-5-5', null, 1, 2);
$P4 = $proveedor('Apagado', 'claude-sonnet-5-5', 'sk-prueba-apagado-0004', 0, 3);
$servicioIa = new ProveedorIaService();
$servicioIa->activar($P1);
$servicioIa->guardarGenerales(true, null);

// =====================================================================
echo "=== 1. Cadena de proveedores desde la BD ===\n";

$cadena = $servicioIa->cadena();
comprobar('la cadena es el activo y despues los respaldos con clave y habilitados, en orden', array_column($cadena, 'proveedor_id') === [$P1, $P2], json_encode(array_column($cadena, 'proveedor_id')));
comprobar('cada eslabon trae su modelo y su clave descifrada (solo en memoria)', $cadena[0]['modelo_e14'] === 'claude-opus-5-5' && $cadena[1]['modelo_e14'] === 'claude-sonnet-5-5'
    && $cadena[1]['api_key'] === 'sk-prueba-respaldo-0002');

$servicioIa->guardarRespaldo([$P2, $P3]);
comprobar('guardarRespaldo fija el orden', $servicioIa->respaldoIds() === [$P2, $P3]);
$servicioIa->guardarRespaldo([$P3, $P2]);
comprobar('y se puede reordenar', $servicioIa->respaldoIds() === [$P3, $P2]);
comprobar('un proveedor deshabilitado no puede ser respaldo', falla(static fn () => $GLOBALS['servicioIa']->guardarRespaldo([$GLOBALS['P4']])) !== null);
$P5 = $proveedor('OpenAi', 'gpt-x', 'sk-prueba-openai-0005', 1, null, 'openai');
comprobar('un proveedor de formato OpenAI no puede ser respaldo', falla(static fn () => $GLOBALS['servicioIa']->guardarRespaldo([$GLOBALS['P5']])) !== null);
comprobar('un id inexistente no puede ser respaldo', falla(static fn () => $GLOBALS['servicioIa']->guardarRespaldo([9999])) !== null);
comprobar('el principal no se repite aunque tambien este en la lista de respaldo', (static function () use ($servicioIa, $P1, $P2, $db): bool {
    $db->affectingStatement('UPDATE `ia_proveedores` SET `prioridad_respaldo` = 1 WHERE `id` = ?', [$P1]);
    $ids = array_column($servicioIa->cadena(), 'proveedor_id');
    $db->affectingStatement('UPDATE `ia_proveedores` SET `prioridad_respaldo` = NULL WHERE `id` = ?', [$P1]);

    return $ids === [$P1, $P2];
})());
$servicioIa->guardarRespaldo([$P2, $P3]);

// =====================================================================
echo "=== 2. Failover: primario 503 -> respaldo (por el servicio de lectura) ===\n";

$limpiarEstado();
$fakes = [
    $P1 => new FakeLectorE14(http(503)),
    $P2 => new FakeLectorE14(lecturaOk()),
];
$fabrica = static fn (array $cfg): FakeLectorE14 => $GLOBALS['fakes'][(int) $cfg['proveedor_id']];
$cadenaLector = static fn (?CortacircuitosIa $c = null, int $reintentos = 1): CadenaLectorE14 => new CadenaLectorE14($GLOBALS['servicioIa'], $c ?? $GLOBALS['circuito'](5), $GLOBALS['fabrica'], $reintentos, 0);

[$rA, $eA] = nuevaActa();
$lA = (new LecturaActaService($cadenaLector()))->procesar((int) $eA->getKey());
comprobar('la lectura se completa con el respaldo', $lA?->getAttribute('estado') === 'completada', (string) $lA?->getAttribute('estado') . ' ' . (string) $lA?->getAttribute('error'));
comprobar('el primario se llamo 2 veces (intento + 1 reintento) y el respaldo 1', $fakes[$P1]->llamadas === 2 && $fakes[$P2]->llamadas === 1, json_encode([$fakes[$P1]->llamadas, $fakes[$P2]->llamadas]));
$lA = PrecountLecturaIa::find((int) $lA->getKey());
comprobar('la lectura guarda el proveedor de respaldo y que hubo conmutacion', (int) $lA->getAttribute('proveedor_id') === $P2 && $lA->getAttribute('proveedor_nombre') === 'Respaldo'
    && $lA->getAttribute('conmutada') === true, json_encode([$lA->getAttribute('proveedor_id'), $lA->getAttribute('conmutada')]));
$traza = (array) $lA->getAttribute('trazabilidad');
comprobar('la trazabilidad lista los intentos (2 fallidos del primario y el exito del respaldo)', count($traza) === 3
    && $traza[0]['resultado'] === 'transitorio' && (int) $traza[0]['http'] === 503 && $traza[2]['resultado'] === 'ok' && $traza[2]['proveedor'] === 'Respaldo', json_encode($traza));
comprobar('la clave de la API no aparece en la trazabilidad ni en el error', !str_contains((string) json_encode($traza), 'sk-prueba') && !str_contains((string) $lA->getAttribute('error'), 'sk-prueba'));
comprobar('el modelo con el que se guardo la lectura sigue siendo el del primario (clave de idempotencia)', $lA->getAttribute('modelo') === 'claude-opus-5-5');

// Un primario sano no conmuta.
$fakes[$P1] = new FakeLectorE14(lecturaOk());
$fakes[$P2] = new FakeLectorE14(lecturaOk());
[, $eSano] = nuevaActa();
$lSano = PrecountLecturaIa::find((int) (new LecturaActaService($cadenaLector()))->procesar((int) $eSano->getKey())->getKey());
comprobar('con el primario sano no hay conmutacion', (int) $lSano->getAttribute('proveedor_id') === $P1 && $lSano->getAttribute('conmutada') === false && $fakes[$P2]->llamadas === 0);

// =====================================================================
echo "=== 3. Los dos proveedores caen: la lectura queda pendiente y se reencola ===\n";

$limpiarEstado();
$fakes = [$P1 => new FakeLectorE14(http(503)), $P2 => new FakeLectorE14(http(529))];
[$rB, $eB] = nuevaActa();
$estadoAntes = PrecountRecord::find((int) $rB->getKey())->getAttribute('estado');
$lB = (new LecturaActaService($cadenaLector(null, 0)))->procesar((int) $eB->getKey(), true);
comprobar('sin ningun proveedor la lectura queda pendiente (aunque sea el ultimo intento del Worker)', $lB?->getAttribute('estado') === 'pendiente', (string) $lB?->getAttribute('estado'));
$trabajo = $db->selectOne('SELECT * FROM `jobs` WHERE `queue` = ? AND `payload` LIKE ?', ['ia', '%"evidence_id":' . $eB->getKey() . '}%']);
comprobar('se reencola en la cola ia con espera', $trabajo !== null && (int) $trabajo['available_at'] > time() + 60, json_encode($trabajo));
comprobar('el acta del testigo no se toca: mismo estado y sin alertas', PrecountRecord::find((int) $rB->getKey())->getAttribute('estado') === $estadoAntes
    && PrecountValidation::where('precount_validations.precount_record_id', '=', $rB->getKey())->get() === []);
comprobar('el error guardado dice que se reintenta', str_contains((string) PrecountLecturaIa::find((int) $lB->getKey())->getAttribute('error'), 'se reintenta'));

// Cuando un proveedor vuelve, el siguiente trabajo la completa.
$fakes[$P2] = new FakeLectorE14(lecturaOk());
$db->affectingStatement('DELETE FROM `jobs`');
$lB2 = (new LecturaActaService($cadenaLector(null, 0)))->procesar((int) $eB->getKey());
comprobar('al volver un proveedor la misma lectura se completa', $lB2?->getAttribute('estado') === 'completada' && (int) $lB2->getAttribute('id') === (int) $lB->getKey());

// Pasadas demasiadas horas de caida: fallida y revision humana.
$limpiarEstado();
$fakes = [$P1 => new FakeLectorE14(http(503)), $P2 => new FakeLectorE14(http(503))];
[$rB3, $eB3] = nuevaActa();
$svcB = new LecturaActaService($cadenaLector(null, 0));
$lB3 = $svcB->procesar((int) $eB3->getKey());
$db->affectingStatement('UPDATE `precount_lecturas_ia` SET `created_at` = DATE_SUB(NOW(), INTERVAL 7 HOUR) WHERE `id` = ?', [$lB3->getKey()]);
$lB3 = $svcB->procesar((int) $eB3->getKey());
comprobar('tras mas de 6 h de caida total queda fallida con aviso de revision humana', $lB3?->getAttribute('estado') === 'fallida'
    && in_array('ACTA_ILEGIBLE', array_map(static fn ($v): string => (string) $v->getAttribute('tipo'), PrecountValidation::where('precount_validations.precount_record_id', '=', $rB3->getKey())->get()), true));

// =====================================================================
echo "=== 4. Clave invalida (401/403) conmuta y alerta; refusal y 400 no conmutan ===\n";

$limpiarEstado();
$antes = $auditorias('ia.proveedor.clave_invalida');
$fakes = [$P1 => new FakeLectorE14(http(401, false)), $P2 => new FakeLectorE14(lecturaOk())];
[, $eK] = nuevaActa();
$lK = PrecountLecturaIa::find((int) (new LecturaActaService($cadenaLector($circuito(5))))->procesar((int) $eK->getKey())->getKey());
comprobar('401 en el primario: la lectura se completa con el respaldo', $lK->getAttribute('estado') === 'completada' && (int) $lK->getAttribute('proveedor_id') === $P2 && $lK->getAttribute('conmutada') === true);
comprobar('401 no se reintenta en el mismo proveedor (1 llamada)', $fakes[$P1]->llamadas === 1);
comprobar('401 deja una alerta en la auditoria', $auditorias('ia.proveedor.clave_invalida') === $antes + 1);
comprobar('401 abre el circuito del primario de inmediato', $circuito()->estado($P1)['estado'] === 'abierto');
$fakes[$P1] = new FakeLectorE14(http(403, false));
$limpiarEstado();
[, $eK3] = nuevaActa();
$lK3 = PrecountLecturaIa::find((int) (new LecturaActaService($cadenaLector($circuito(5))))->procesar((int) $eK3->getKey())->getKey());
comprobar('403 tambien conmuta al respaldo', (int) $lK3->getAttribute('proveedor_id') === $P2);

$limpiarEstado();
$fakes = [$P1 => new FakeLectorE14(LecturaE14::rechazada('refusal', 1000, 10, 0.01, 5)), $P2 => new FakeLectorE14(lecturaOk())];
[, $eR] = nuevaActa();
$lR = PrecountLecturaIa::find((int) (new LecturaActaService($cadenaLector($circuito(5))))->procesar((int) $eR->getKey())->getKey());
comprobar('refusal: la lectura queda rechazada con el proveedor primario, sin conmutar', $lR->getAttribute('estado') === 'rechazada' && (int) $lR->getAttribute('proveedor_id') === $P1
    && $lR->getAttribute('conmutada') === false && $fakes[$P2]->llamadas === 0);
comprobar('refusal cuenta como exito del proveedor (circuito cerrado, ultimo exito)', $circuito()->estado($P1)['estado'] === 'cerrado' && $circuito()->estado($P1)['ultimo_exito_at'] === $ahora);

$limpiarEstado();
$fakes = [$P1 => new FakeLectorE14(http(400, false)), $P2 => new FakeLectorE14(lecturaOk())];
[, $e400] = nuevaActa();
$l400 = PrecountLecturaIa::find((int) (new LecturaActaService($cadenaLector($circuito(5))))->procesar((int) $e400->getKey())->getKey());
comprobar('400 (peticion invalida): no conmuta, la lectura queda fallida', $l400->getAttribute('estado') === 'fallida' && $fakes[$P2]->llamadas === 0 && $fakes[$P1]->llamadas === 1);
comprobar('400 no cuenta como fallo del proveedor', $circuito()->estado($P1)['fallos_recientes'] === 0 && $circuito()->estado($P1)['estado'] === 'cerrado');

$limpiarEstado();
$jsonMalo = new LectorE14Exception('La respuesta no trae un JSON valido.', true, null, ['tokens_entrada' => 10, 'tokens_salida' => 5, 'costo_usd' => 0.001, 'duracion_ms' => 5], true);
$fakes = [$P1 => new FakeLectorE14($jsonMalo), $P2 => new FakeLectorE14(lecturaOk())];
$cadenaJson = $cadenaLector($circuito(5));
$msgJson = falla(static fn () => $GLOBALS['cadenaJson']->leer(imagenPng(), 'image/png', []));
comprobar('JSON invalido (el proveedor si respondio): no conmuta y la excepcion llega tal cual', $msgJson !== null && $fakes[$P2]->llamadas === 0 && str_contains($msgJson, 'JSON'));

// =====================================================================
echo "=== 5. Cortacircuitos: abre tras N fallos, salta al respaldo, semiabierto y cierre ===\n";

$limpiarEstado();
$abiertos = $auditorias('ia.circuito.abierto');
$fakes = [$P1 => new FakeLectorE14(http(503)), $P2 => new FakeLectorE14(lecturaOk())];
$cb = $circuito(3);
$cl = $cadenaLector($cb, 0);
foreach ([1, 2] as $_) {
    $cl->leer(imagenPng(), 'image/png', []);
}
comprobar('con 2 fallos (< 3) sigue cerrado y cuenta los recientes', $cb->estado($P1)['estado'] === 'cerrado' && $cb->estado($P1)['fallos_recientes'] === 2);
$cl->leer(imagenPng(), 'image/png', []);
comprobar('al tercer fallo transitorio se abre', $cb->estado($P1)['estado'] === 'abierto' && $cb->estado($P1)['reabre_en_segundos'] === 180, json_encode($cb->estado($P1)));
comprobar('la transicion queda en la auditoria', $auditorias('ia.circuito.abierto') === $abiertos + 1);
$llamadasP1 = $fakes[$P1]->llamadas;
$lectura4 = $cl->leer(imagenPng(), 'image/png', []);
comprobar('abierto: se salta directo al respaldo sin llamar al primario', $fakes[$P1]->llamadas === $llamadasP1 && ($lectura4->origen['proveedor'] ?? null) === 'Respaldo'
    && $lectura4->origen['intentos'][0]['resultado'] === 'circuito_abierto', json_encode($lectura4->origen));
comprobar('el ultimo error guardado no lleva claves', $cb->estado($P1)['ultimo_error'] !== null && !str_contains((string) $cb->estado($P1)['ultimo_error'], 'sk-'));

$ahora += 100;
$cl->leer(imagenPng(), 'image/png', []);
comprobar('a los 100 s sigue abierto (dura 180 s)', $cb->estado($P1)['estado'] === 'abierto' && $fakes[$P1]->llamadas === $llamadasP1);

// Semiabierto: una sola llamada de prueba; si falla vuelve a abrir.
$ahora += 90;
$cl->leer(imagenPng(), 'image/png', []);
comprobar('pasado el tiempo hay UNA llamada de prueba al primario (semiabierto) y si falla vuelve a abrir', $fakes[$P1]->llamadas === $llamadasP1 + 1 && $cb->estado($P1)['estado'] === 'abierto'
    && $cb->estado($P1)['reabre_en_segundos'] === 180);

// Prueba exitosa: se cierra.
$ahora += 181;
$fakes[$P1] = new FakeLectorE14(lecturaOk());
$cerrados = $auditorias('ia.circuito.cerrado');
$lectura6 = $cl->leer(imagenPng(), 'image/png', []);
comprobar('la prueba sale bien: el circuito se cierra y se lee con el primario', $cb->estado($P1)['estado'] === 'cerrado' && ($lectura6->origen['proveedor'] ?? null) === 'Principal'
    && ($lectura6->origen['conmutada'] ?? null) === false);
comprobar('el cierre queda en la auditoria', $auditorias('ia.circuito.cerrado') === $cerrados + 1);

// La ventana: fallos espaciados mas de 2 min no abren.
$limpiarEstado();
$fakes = [$P1 => new FakeLectorE14(http(503)), $P2 => new FakeLectorE14(lecturaOk())];
$cb = $circuito(3);
$cl = $cadenaLector($cb, 0);
$cl->leer(imagenPng(), 'image/png', []);
$cl->leer(imagenPng(), 'image/png', []);
$ahora += 130;
$cl->leer(imagenPng(), 'image/png', []);
comprobar('fallos fuera de la ventana de 2 min no suman: sigue cerrado', $cb->estado($P1)['estado'] === 'cerrado' && $cb->estado($P1)['fallos_recientes'] === 1);

// Persistencia entre instancias y procesos.
$limpiarEstado();
$a = $circuito(3);
foreach ([1, 2, 3] as $_) {
    $a->fallo($P1, 'prueba con clave sk-ant-api03-ABCDEFGHIJKLMN y Bearer abcdefghijkl');
}
$b = $circuito(3);
comprobar('el estado abierto lo ve otra instancia nueva (persistido en la BD)', $b->estado($P1)['estado'] === 'abierto' && $b->permitir($P1) === CortacircuitosIa::NO);
comprobar('el ultimo error se guarda sin claves ni tokens', !str_contains((string) $b->estado($P1)['ultimo_error'], 'ABCDEFGHIJKLMN') && !str_contains((string) $b->estado($P1)['ultimo_error'], 'abcdefghijkl'), (string) $b->estado($P1)['ultimo_error']);
$ahora += 181;
comprobar('pasado el tiempo una instancia recibe el turno de prueba', $b->permitir($P1) === CortacircuitosIa::PRUEBA);
comprobar('y otra instancia no: solo una llamada de prueba a la vez', $circuito(3)->permitir($P1) === CortacircuitosIa::NO && $a->estado($P1)['estado'] === 'semiabierto');
$ahora += 301;
comprobar('si la prueba se pierde, tras su reserva otra instancia puede intentarlo', $circuito(3)->permitir($P1) === CortacircuitosIa::PRUEBA);
$b->exito($P1);
comprobar('el exito de la prueba cierra el circuito', $circuito(3)->estado($P1)['estado'] === 'cerrado' && $circuito(3)->permitir($P1) === CortacircuitosIa::SI);
$a->fallo($P2, 'x', true);
$a->restablecer($P2);
comprobar('restablecer lo cierra a mano', $a->estado($P2)['estado'] === 'cerrado');

// =====================================================================
echo "=== 6. Precios por modelo y presupuesto conservador ===\n";

$precios = new PreciosIaService();
comprobar('config/ia_precios.php trae el precio de lista por modelo (Opus 5.5 = 4/20) y conoce los 4 modelos', Config::get('ia_precios.modelos.claude-opus-5-5.entrada') === 4.0
    && Config::get('ia_precios.modelos.claude-opus-5-5.salida') === 20.0 && count($precios->modelosConocidos()) === 4);
// El resto de la seccion prueba el camino "sin precio": se vacia la tabla por defecto.
$tablaOriginal = Config::get('ia_precios.modelos');
foreach (array_keys((array) $tablaOriginal) as $m) {
    Config::set('ia_precios.modelos.' . $m, ['entrada' => null, 'salida' => null]);
}
comprobar('con la tabla vacia no hay precios por defecto', $precios->defectos() === []);
$r = $precios->costo($P1, ['claude-opus-5-5'], 1_000_000, 100_000);
comprobar('sin precio configurado el costo es desconocido y se estima con el precio conservador (15/75)', $r['desconocido'] === true && abs($r['costo'] - (15 + 7.5)) < 0.00001 && $r['origen'] === 'desconocido', json_encode($r));

$precios->guardar($P1, 'claude-opus-5-5', 5.0, 25.0);
$r = $precios->costo($P1, ['claude-opus-5-5-20261101', 'claude-opus-5-5'], 1_000_000, 100_000);
comprobar('con la sobrescritura del proveedor + modelo el costo es exacto (5/25) y casa por prefijo', $r['desconocido'] === false && abs($r['costo'] - 7.5) < 0.00001 && $r['origen'] === 'proveedor', json_encode($r));
$r2 = $precios->costo($P2, ['claude-opus-5-5'], 1_000_000, 100_000);
comprobar('la sobrescritura es por proveedor: otro proveedor con el mismo modelo sigue desconocido', $r2['desconocido'] === true);

Config::set('ia_precios.modelos.claude-sonnet-5-5', ['entrada' => 3.0, 'salida' => 15.0]);
$r3 = $precios->costo($P2, ['claude-sonnet-5-5'], 1_000_000, 1_000_000);
comprobar('la tabla por defecto aplica a cualquier proveedor (3/15)', $r3['desconocido'] === false && abs($r3['costo'] - 18.0) < 0.00001 && $r3['origen'] === 'defecto', json_encode($r3));
$precios->guardar($P2, 'claude-sonnet-5-5', 2.0, 10.0);
$r4 = $precios->costo($P2, ['claude-sonnet-5-5'], 1_000_000, 1_000_000);
comprobar('la sobrescritura del proveedor gana sobre la tabla por defecto (2/10)', abs($r4['costo'] - 12.0) < 0.00001 && $r4['origen'] === 'proveedor');
$rModeloReal = $precios->costo($P2, ['claude-opus-5-5', 'claude-sonnet-5-5'], 1_000_000, 1_000_000);
comprobar('si el modelo que respondio no tiene precio se usa el del modelo pedido', abs($rModeloReal['costo'] - 12.0) < 0.00001);
comprobar('precios negativos o incompletos se rechazan', falla(static fn () => $GLOBALS['precios']->guardar($GLOBALS['P1'], 'm', -1.0, 2.0)) !== null
    && falla(static fn () => $GLOBALS['precios']->guardar($GLOBALS['P1'], 'm', 1.0, null)) !== null);
$precios->guardar($P2, 'claude-sonnet-5-5', null, null);
comprobar('con los dos precios vacios se borra la sobrescritura', count($precios->listar()) === 1);

// El lector real calcula con el modelo realmente usado (transporte HTTP falso).
$mock = new class () implements Psr\Http\Client\ClientInterface {
    public string $modelo = 'claude-opus-5-5';

    public function sendRequest(Psr\Http\Message\RequestInterface $request): Psr\Http\Message\ResponseInterface
    {
        return new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'model' => $this->modelo, 'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'content' => [['type' => 'text', 'text' => json_encode(['resultados' => []])]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
        ]));
    }
};
$lectorReal = static fn (int $proveedorId, string $modelo): ClaudeLectorE14 => new ClaudeLectorE14([
    'transporter' => $GLOBALS['mock'], 'api_key' => 'sk-ant-falsa', 'base_url' => null, 'proveedor_id' => $proveedorId,
    'modelo_e14' => $modelo, 'e14_fallback' => false, 'e14_mosaico' => false,
], null, $GLOBALS['servicioIa']);
$lecOpus = $lectorReal($P1, 'claude-opus-5-5')->leer(imagenPng(), 'image/png', ['candidatos' => []]);
comprobar('ClaudeLectorE14: costo con el precio del modelo (1000 x 5/M + 500 x 25/M = 0.0175) y no desconocido', abs($lecOpus->costoUsd - 0.0175) < 0.000001 && $lecOpus->costoDesconocido === false, (string) $lecOpus->costoUsd);
// Tokens de cache: creacion 1,25 x y lectura 0,10 x el precio de entrada (opus 5/25 por Mtok).
comprobar('calcular: sin cache el resultado no cambia (compatibilidad)', abs(PreciosIaService::calcular(1000, 500, 5.0, 25.0) - 0.0175) < 0.000001);
comprobar('calcular: cache creacion 1,25 x + lectura 0,10 x la entrada', abs(PreciosIaService::calcular(0, 0, 5.0, 25.0, 1_000_000, 1_000_000) - (6.25 + 0.5)) < 0.000001);
$rCache = $precios->costo($P1, ['claude-opus-5-5'], 1000, 500, 2000, 10000);
comprobar('costo() con cache suma 2000 x 1,25 x 5/M + 10000 x 0,1 x 5/M al costo base', abs($rCache['costo'] - (0.0175 + 0.0125 + 0.005)) < 0.000001, (string) $rCache['costo']);
$mockCache = new class () implements Psr\Http\Client\ClientInterface {
    public function sendRequest(Psr\Http\Message\RequestInterface $request): Psr\Http\Message\ResponseInterface
    {
        return new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_2', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-opus-5-5', 'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'content' => [['type' => 'text', 'text' => json_encode(['resultados' => []])]],
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500, 'cache_creation_input_tokens' => 2000, 'cache_read_input_tokens' => 10000],
        ]));
    }
};
$lecCache = (new ClaudeLectorE14([
    'transporter' => $mockCache, 'api_key' => 'sk-ant-falsa', 'base_url' => null, 'proveedor_id' => $P1,
    'modelo_e14' => 'claude-opus-5-5', 'e14_fallback' => false, 'e14_mosaico' => false,
], null, $servicioIa))->leer(imagenPng(), 'image/png', ['candidatos' => []]);
comprobar('ClaudeLectorE14 expone los 4 conteos de tokens y cobra la cache', $lecCache->tokensEntrada === 1000 && $lecCache->tokensSalida === 500
    && $lecCache->tokensCacheCreacion === 2000 && $lecCache->tokensCacheLectura === 10000 && abs($lecCache->costoUsd - 0.035) < 0.000001, (string) $lecCache->costoUsd);
comprobar('conOrigen conserva los tokens de cache', $lecCache->conOrigen(['proveedor' => 'x'])->tokensCacheLectura === 10000);
// ReplayLectorE14: devuelve la lectura real guardada; sin lectura no inventa nada.
$dirReplay = sys_get_temp_dir() . '/replay-e14-' . getmypid();
@mkdir($dirReplay . '/GOB/001', 0775, true);
file_put_contents($dirReplay . '/GOB/001/a.pdf.lectura.json', json_encode([
    'estado' => 'ok', 'tokens' => ['entrada' => 10, 'salida' => 5, 'cache_creacion' => 7, 'cache_lectura' => 9], 'costo_usd' => 0.02, 'duracion_ms' => 5,
    'resultado' => ['resultados' => [['candidate_id' => 1, 'votos' => 11, 'legible' => true], ['candidate_id' => 2, 'votos' => 22, 'legible' => true], ['candidate_id' => 3, 'votos' => 33, 'legible' => true]]],
]));
file_put_contents($dirReplay . '/GOB/001/b.pdf.lectura.json', json_encode(['estado' => 'error', 'error' => 'PDF ilegible']));
$replay = new ReplayLectorE14($dirReplay, static fn (string $img): ?string => ['A' => 'GOB/001/a.pdf', 'B' => 'GOB/001/b.pdf'][$img] ?? null);
$lecR = $replay->leer('A', 'image/png', ['candidatos' => [['candidate_id' => 901], ['candidate_id' => 902]]]);
comprobar('Replay: devuelve la lectura guardada con sus 4 conteos de tokens', $lecR->tokensCacheCreacion === 7 && $lecR->tokensCacheLectura === 9 && $lecR->tokensEntrada === 10 && abs($lecR->costoUsd - 0.02) < 0.00001);
comprobar('Replay: reasigna candidate_id por posicion y descarta los que sobran', array_column((array) $lecR->resultado['resultados'], 'candidate_id') === [901, 902] && array_column((array) $lecR->resultado['resultados'], 'votos') === [11, 22]);
comprobar('Replay: sin lectura guardada o con estado error lanza (no se inventa)', falla(static fn () => $GLOBALS['replay']->leer('B', 'image/png', [])) !== null
    && falla(static fn () => $GLOBALS['replay']->leer('Z', 'image/png', [])) !== null && count($replay->sinLectura) === 2 && count($replay->conLectura) === 1);
array_map('unlink', glob($dirReplay . '/GOB/001/*') ?: []);
@rmdir($dirReplay . '/GOB/001');
@rmdir($dirReplay . '/GOB');
@rmdir($dirReplay);

$mock->modelo = 'modelo-sin-precio';
$lecRaro = $lectorReal($P2, 'modelo-sin-precio')->leer(imagenPng(), 'image/png', ['candidatos' => []]);
comprobar('ClaudeLectorE14: modelo sin precio -> costo desconocido con estimacion conservadora (0.0525)', $lecRaro->costoDesconocido === true && abs($lecRaro->costoUsd - 0.0525) < 0.000001, (string) $lecRaro->costoUsd);
$mock->modelo = 'claude-opus-5-5';
$lecExplicito = (new ClaudeLectorE14([
    'transporter' => $mock, 'api_key' => 'sk-ant-falsa', 'base_url' => null, 'proveedor_id' => $P1, 'modelo_e14' => 'claude-opus-5-5',
    'e14_fallback' => false, 'e14_mosaico' => false, 'precio_entrada_mtok' => 1, 'precio_salida_mtok' => 2,
], null, $servicioIa))->leer(imagenPng(), 'image/png', ['candidatos' => []]);
comprobar('un precio explicito en el config del lector (scripts, pruebas) manda sobre todo', abs($lecExplicito->costoUsd - 0.002) < 0.000001 && $lecExplicito->costoDesconocido === false);
$servicioIa->actualizar($P1, ['precio_entrada_millon' => 99, 'precio_salida_millon' => 99]);
$lecFijo = $lectorReal($P1, 'claude-opus-5-5')->leer(imagenPng(), 'image/png', ['candidatos' => []]);
comprobar('el precio fijo del proveedor (columnas viejas) ya no interviene', abs($lecFijo->costoUsd - 0.0175) < 0.000001);

// Presupuesto diario conservador: una lectura sin precio cuenta con la estimacion.
$limpiarEstado();
$db->affectingStatement('DELETE FROM `precount_lecturas_ia`');
$servicioIa->guardarGenerales(true, 0.05);
$fakeCaro = new FakeLectorE14(LecturaE14::completada(lecturaOk(), 1000, 500, 0.0525, 10, 'modelo-sin-precio', true));
[, $ePre] = nuevaActa();
$svcPre = new LecturaActaService($fakeCaro);
comprobar('antes de leer no se supera el tope', $svcPre->presupuestoSuperado() === false);
$lPre = PrecountLecturaIa::find((int) $svcPre->procesar((int) $ePre->getKey())->getKey());
comprobar('la fila queda marcada como costo desconocido y guarda la estimacion', $lPre->getAttribute('costo_desconocido') === true && abs((float) $lPre->getAttribute('costo_usd') - 0.0525) < 0.00001);
comprobar('la estimacion cuenta contra el tope: no se permite superarlo por falta de precio', $svcPre->presupuestoSuperado() === true && $svcPre->lecturasSinPrecioHoy() === 1);
$servicioIa->guardarGenerales(true, 0.0);

// =====================================================================
echo "=== 7. Salud (health check y tablero del Dia D) ===\n";

$limpiarEstado();
$salud = new SaludIaService($servicioIa, $circuito(3));
$s = $salud->resumen();
comprobar('todo cerrado y cola corta: ok sin alerta', $s['estado'] === 'ok' && $s['alerta'] === false && $s['primario'] === 'cerrado' && $s['respaldos_disponibles'] === 1, json_encode($s));
$circuito(3)->fallo($P1, 'x', true);
$s = $salud->resumen();
comprobar('primario abierto con respaldo: degradado, con alerta', $s['estado'] === 'degradado' && $s['alerta'] === true && in_array('primario_abierto', $s['motivos'], true));
$circuito(3)->fallo($P2, 'x', true);
$s = $salud->resumen();
comprobar('primario y respaldos abiertos: caido', $s['estado'] === 'caido' && in_array('sin_respaldo_disponible', $s['motivos'], true), json_encode($s));
$limpiarEstado();
Config::set('ia_resiliencia.cola_alerta_umbral', 3);
foreach (range(1, 5) as $i) {
    \App\Core\Queue::push(LecturaActaService::TRABAJO, ['evidence_id' => 100000 + $i], 'ia');
}
$s = (new SaludIaService($servicioIa, $circuito(3)))->resumen();
comprobar('cola ia por encima del umbral: alerta cola_ia_alta', $s['alerta'] === true && in_array('cola_ia_alta', $s['motivos'], true) && $s['cola_pendiente'] === 5, json_encode($s));
$servicioIa->guardarGenerales(false, null);
comprobar('con la lectura deshabilitada no hay alerta', (new SaludIaService($servicioIa, $circuito(3)))->resumen()['estado'] === 'deshabilitada');
$servicioIa->guardarGenerales(true, null);

$jsonH = ['Accept' => 'application/json'];
$health = $app->handle(Request::create('GET', '/api/health', [], [], $jsonH));
$hd = (array) json_decode($health->content(), true);
comprobar('/api/health incluye el estado de la IA y la cola', $health->status() === 200 && isset($hd['ia']['estado'], $hd['ia']['cola_pendiente'], $hd['ia']['primario']) && $hd['ia']['cola_pendiente'] === 5, $health->content());
comprobar('/api/health no expone nombres de proveedores, errores ni claves', !str_contains($health->content(), 'Principal') && !str_contains($health->content(), 'sk-') && !isset($hd['ia']['proveedores']));
Config::set('ia_resiliencia.cola_alerta_umbral', 50);

// Tablero del Dia D: alerta visible si el primario esta abierto.
$limpiarEstado();
$usuario = static fn (string $rol, string $correo, string $doc): User => User::create([
    'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N', 'last_name' => 'A',
    'document_type' => 'CC', 'document_number' => $doc, 'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
]);
$admin = $usuario('admin_campana', 'd4-admin@plataforma.test', '5111111111');
$coord = $usuario('coordinador', 'd4-coord@plataforma.test', '5222222222');
$superAdmin = $usuario('super_admin', 'd4-super@plataforma.test', '5333333333');
$html = ['Accept' => 'text/html'];
$_SESSION = [];
Session::login((int) $superAdmin->getKey());
$diaDOk = $app->handle(Request::create('GET', '/dia-d', ['election_position_id' => $idCargo], [], $html));
comprobar('tablero con el primario cerrado: sin alerta de IA', $diaDOk->status() === 200 && !str_contains($diaDOk->content(), 'data-alerta-ia'), (string) $diaDOk->status());
(new CortacircuitosIa())->fallo($P1, 'x', true);
$diaDAbierto = $app->handle(Request::create('GET', '/dia-d', ['election_position_id' => $idCargo], [], $html));
comprobar('tablero con el primario abierto: alerta visible', str_contains($diaDAbierto->content(), 'data-alerta-ia') && str_contains($diaDAbierto->content(), 'respaldo'));
$limpiarEstado();

// =====================================================================
echo "=== 8. Rutas de ajustes: respaldo, precios, circuitos ===\n";

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cab = static fn (User $u): array => $json + ['Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$cabAdmin = $cab($admin);
$cabCoord = $cab($coord);
$llamar = static fn (string $metodo, string $ruta, array $cabeceras, array $cuerpo = []) => $GLOBALS['app']->handle(Request::create($metodo, $ruta, [], $cuerpo, $cabeceras));
$B = '/api/internal/ajustes/ia';

foreach ([['PUT', $B . '/respaldo', ['orden' => []]], ['PUT', $B . '/precios', ['proveedor_id' => $P1, 'modelo' => 'm']], ['POST', $B . "/circuitos/{$P1}/restablecer", []]] as [$m, $ruta, $cuerpo]) {
    comprobar("coordinador sin ajustes.ia: 403 en {$m} " . substr($ruta, strlen($B)), $llamar($m, $ruta, $cabCoord, $cuerpo)->status() === 403);
}

$get = $llamar('GET', $B, $cabAdmin);
$gd = (array) json_decode($get->content(), true);
comprobar('GET ajustes incluye respaldo, circuitos, precios y salud', $get->status() === 200 && isset($gd['data']['respaldo'], $gd['data']['circuitos'], $gd['data']['precios']['sobrescritos'], $gd['data']['salud']['estado'])
    && array_key_exists((string) $P1, (array) $gd['data']['circuitos']), $get->content());
comprobar('la respuesta no contiene ninguna clave ni su cifrado', !str_contains($get->content(), 'sk-prueba') && !str_contains($get->content(), 'api_key_cifrada'));
comprobar('cada proveedor informa su prioridad_respaldo', (static function () use ($gd, $P2): bool {
    foreach ($gd['data']['proveedores'] as $p) {
        if ($p['id'] === $P2) {
            return $p['prioridad_respaldo'] === 1;
        }
    }

    return false;
})());

$put = $llamar('PUT', $B . '/respaldo', $cabAdmin, ['orden' => [$P3, $P2]]);
comprobar('PUT respaldo cambia el orden', $put->status() === 200 && $servicioIa->respaldoIds() === [$P3, $P2], $put->content());
comprobar('PUT respaldo deja huella en la auditoria', $auditorias('ia.respaldo.actualizar') >= 1);
comprobar('PUT respaldo con un proveedor invalido: 422', $llamar('PUT', $B . '/respaldo', $cabAdmin, ['orden' => [$P4]])->status() === 422);
$llamar('PUT', $B . '/respaldo', $cabAdmin, ['orden' => [$P2]]);

$putP = $llamar('PUT', $B . '/precios', $cabAdmin, ['proveedor_id' => $P2, 'modelo' => 'claude-sonnet-5-5', 'precio_entrada_millon' => 2.5, 'precio_salida_millon' => 12.5]);
$pd = (array) json_decode($putP->content(), true);
comprobar('PUT precios guarda la sobrescritura y la devuelve', $putP->status() === 200 && count($pd['data']['precios']['sobrescritos']) === 2, $putP->content());
comprobar('PUT precios con uno solo de los dos: 422', $llamar('PUT', $B . '/precios', $cabAdmin, ['proveedor_id' => $P2, 'modelo' => 'x', 'precio_entrada_millon' => 1])->status() === 422);
$llamar('PUT', $B . '/precios', $cabAdmin, ['proveedor_id' => $P2, 'modelo' => 'claude-sonnet-5-5', 'precio_entrada_millon' => null, 'precio_salida_millon' => null]);
comprobar('PUT precios con los dos vacios borra', count($precios->listar()) === 1);

(new CortacircuitosIa())->fallo($P1, 'x', true);
$rest = $llamar('POST', $B . "/circuitos/{$P1}/restablecer", $cabAdmin);
comprobar('POST restablecer cierra el cortacircuitos', $rest->status() === 200 && (new CortacircuitosIa())->estado($P1)['estado'] === 'cerrado');

$_SESSION = [];
Session::login((int) $admin->getKey());
$pagina = $app->handle(Request::create('GET', '/ajustes/ia', [], [], $html));
comprobar('la pantalla de ajustes trae las secciones de respaldo y precios', $pagina->status() === 200 && str_contains($pagina->content(), 'data-respaldo') && str_contains($pagina->content(), 'data-form-precio'));

// Limpieza: deja la base como la dejan las migraciones.
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['ia_precios_modelo', 'ia_proveedor_estado', 'ia_proveedores', 'ajustes', 'jobs'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
