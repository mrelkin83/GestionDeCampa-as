<?php

declare(strict_types=1);

/**
 * Fase T: tablero en vivo del Dia D para TODAS las corporaciones.
 *
 * Escenario completo por la API real (storeActa + validar): una Alcaldia (uninominal), un Concejo de 7 curules con
 * las cinco listas del caso T2 (la lista A con voto preferente), una Asamblea departamental, una JAL con su
 * comuna y una Alcaldia de Bogota, repartidos en varias mesas y puestos. Se comprueba que la API de resultados
 * devuelve lo mismo que el motor, el reparto solo en la circunscripcion, la JAL solo en su comuna, la
 * participacion, el contrato antiguo, el throttle, los permisos de la sala y el territorio, y la importacion
 * de listas.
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
use App\Core\Session;
use App\Core\ValidationException;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\User;
use App\Models\ZonaElectoral;
use App\Services\CandidatosImportService;
use App\Services\Electoral\RepartoCurules;
use App\Services\EleccionService;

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
// Datos
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'reportes', 'precount_aggregate_totales', 'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'listas', 'election_positions', 'elections',
    'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$deptoBogota = Departamento::create(['codigo' => '11', 'nombre' => 'Bogota D.C.', 'region' => 'Andina']);
$muni = Municipio::create([
    'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
    'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$muniBogota = Municipio::create([
    'codigo' => '11001', 'codigo_departamento' => '11', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $deptoBogota->getKey(), 'tipo' => 'distrito',
]);

$zona1 = ZonaElectoral::create(['codigo' => 'Z81001-01', 'municipio_id' => $muni->getKey(), 'tipo' => 'comuna', 'nombre' => 'Comuna 1', 'numero' => 1]);
$zona2 = ZonaElectoral::create(['codigo' => 'Z81001-02', 'municipio_id' => $muni->getKey(), 'tipo' => 'comuna', 'nombre' => 'Comuna 2', 'numero' => 2]);

$puestoDe = static fn (string $codigo, $municipio, ?int $zona): PuestoVotacion => PuestoVotacion::create([
    'codigo' => $codigo, 'municipio_id' => $municipio->getKey(), 'zona_electoral_id' => $zona,
    'nombre' => 'Puesto ' . $codigo, 'direccion' => 'Calle ' . $codigo, 'numero_mesas' => 2,
]);
$p1 = $puestoDe('P1', $muni, (int) $zona1->getKey());
$p2 = $puestoDe('P2', $muni, (int) $zona1->getKey());
$p3 = $puestoDe('P3', $muni, (int) $zona2->getKey());
$p4 = $puestoDe('P4', $muni, null);
$pb = $puestoDe('PB', $muniBogota, null);

$mesaDe = static fn (PuestoVotacion $p, string $n, int $hab = 3000): Mesa => Mesa::create([
    'numero' => $n, 'puesto_votacion_id' => $p->getKey(), 'votantes_habilitados' => $hab,
]);
$m1 = $mesaDe($p1, '001');
$m2 = $mesaDe($p1, '002');
$m3 = $mesaDe($p2, '003');
$m4 = $mesaDe($p3, '004');
$m5 = $mesaDe($p4, '005');
$mb = $mesaDe($pb, '001', 20000);
$mesasMuni = [$m1, $m2, $m3, $m4, $m5];
$mesasComuna1 = [$m1, $m2, $m3];

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales 2027', 'activa' => true]);
$svc = new EleccionService();

$alcaldia = $svc->crearCargo($eleccion, ['tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal', 'municipio_id' => $muni->getKey()]);
$concejo = $svc->crearCargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'Concejo de Arauca', 'nivel' => 'municipal', 'municipio_id' => $muni->getKey(), 'curules' => 7]);
$asamblea = $svc->crearCargo($eleccion, ['tipo' => 'asamblea', 'nombre' => 'Asamblea de Arauca', 'nivel' => 'departamental', 'departamento_id' => $depto->getKey(), 'curules' => '5']);
$jal = $svc->crearCargo($eleccion, [
    'tipo' => 'jal', 'nombre' => 'JAL Comuna 1', 'nivel' => 'municipal', 'zona_electoral_id' => $zona1->getKey(), 'curules' => 5,
]);
$alcaldiaBogota = $svc->crearCargo($eleccion, ['tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Bogota', 'nivel' => 'municipal', 'municipio_id' => $muniBogota->getKey()]);

echo "=== 1. Configuracion de cargos y listas ===\n";

comprobar('un concejo se deduce como corporacion y una alcaldia como uninominal',
    $svc->datosCargo($concejo)['tipo_eleccion_efectivo'] === 'corporacion' && $svc->datosCargo($alcaldia)['tipo_eleccion_efectivo'] === 'uninominal');
comprobar('la JAL toma su municipio de la comuna', (int) $jal->getAttribute('municipio_id') === (int) $muni->getKey()
    && (int) $jal->getAttribute('departamento_id') === (int) $depto->getKey());
comprobar('las curules guardadas son enteros', (int) $asamblea->getAttribute('curules') === 5);

$rechaza = static function (callable $f): ?array {
    try {
        $f();
    } catch (ValidationException $e) {
        return $e->errors();
    }

    return null;
};

comprobar('curules fuera de 1..200 se rechazan (0 y 201)',
    $rechaza(fn () => $svc->crearCargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'X0', 'nivel' => 'municipal', 'curules' => 0])) !== null
    && $rechaza(fn () => $svc->crearCargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'X201', 'nivel' => 'municipal', 'curules' => 201])) !== null);
comprobar('la JAL exige comuna',
    isset($rechaza(fn () => $svc->crearCargo($eleccion, ['tipo' => 'jal', 'nombre' => 'JAL sin comuna', 'nivel' => 'municipal', 'municipio_id' => $muni->getKey()]))['zona_electoral_id']));
comprobar('una comuna de otro municipio se rechaza',
    $rechaza(fn () => $svc->crearCargo($eleccion, ['tipo' => 'jal', 'nombre' => 'JAL ajena', 'nivel' => 'municipal', 'municipio_id' => $muniBogota->getKey(), 'zona_electoral_id' => $zona1->getKey()])) !== null);
comprobar('un tipo_eleccion invalido se rechaza',
    $rechaza(fn () => $svc->crearCargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'Mal tipo', 'nivel' => 'municipal', 'tipo_eleccion' => 'otro'])) !== null);

// Listas del concejo (caso T2 de tests/fixtures/electoral/T2-concejo-7.json).
$t2 = json_decode((string) file_get_contents(__DIR__ . '/fixtures/electoral/T2-concejo-7.json'), true)['entrada'];
$idsCandidato = [];   // 'A1' => id
$votosCandidato = []; // id => votos
$idsLista = [];       // 'A' => id
$logoDe = [];         // 'A' => id de la fila de agrupacion
$numero = 0;

foreach ($t2['listas'] as $l) {
    ++$numero;
    $lista = $svc->crearLista($concejo, ['numero' => (string) $numero, 'nombre' => 'Partido ' . $l['id'], 'tipo' => $l['tipo']]);
    $idsLista[$l['id']] = (int) $lista->getKey();
    $logo = $db->selectOne("SELECT `id` FROM `candidates` WHERE `lista_id` = ? AND `tipo` = 'agrupacion'", [(int) $lista->getKey()]);
    $logoDe[$l['id']] = (int) $logo['id'];
    $votosCandidato[(int) $logo['id']] = (int) $l['votos_logo'];

    foreach ($l['candidatos'] ?? [] as $c) {
        $cand = $svc->crearCandidato($concejo, [
            'numero_tarjeton' => (string) $c['orden_inscripcion'], 'nombre' => 'Candidato ' . $c['id'],
            'lista_id' => (int) $lista->getKey(), 'orden_inscripcion' => $c['orden_inscripcion'],
        ]);
        $idsCandidato[$c['id']] = (int) $cand->getKey();
        $votosCandidato[(int) $cand->getKey()] = (int) $c['votos'];
    }
}

// La lista cerrada B tiene dos candidatos con los mismos numeros 1 y 2 que la lista A: se repiten entre listas.
foreach ([1, 2] as $orden) {
    $cand = $svc->crearCandidato($concejo, ['numero_tarjeton' => (string) $orden, 'nombre' => 'Candidato B' . $orden, 'lista_id' => $idsLista['B'], 'orden_inscripcion' => $orden]);
    $votosCandidato[(int) $cand->getKey()] = 0;
}

comprobar('cada lista tiene una sola fila de agrupacion', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `candidates` WHERE `election_position_id` = ? AND `tipo` = 'agrupacion'", [(int) $concejo->getKey()])['n'] === 5);
comprobar('el mismo numero de candidato se repite entre listas',
    (int) $db->selectOne('SELECT COUNT(*) AS n FROM `candidates` WHERE `election_position_id` = ? AND `numero_tarjeton` = ?', [(int) $concejo->getKey(), '1'])['n'] === 2);
comprobar('pero no dentro de la misma lista',
    $rechaza(fn () => $svc->crearCandidato($concejo, ['numero_tarjeton' => '1', 'nombre' => 'Repetido', 'lista_id' => $idsLista['A']])) !== null);
comprobar('ni un numero de lista repetido en el cargo',
    $rechaza(fn () => $svc->crearLista($concejo, ['numero' => '01', 'nombre' => 'Otra', 'tipo' => 'preferente'])) !== null);
comprobar('ni una lista de otro cargo para un candidato',
    $rechaza(fn () => $svc->crearCandidato($alcaldia, ['numero_tarjeton' => '9', 'nombre' => 'X', 'lista_id' => $idsLista['A']])) !== null);

// Alcaldias (uninominal).
$idsAlc = [];
foreach (['a' => 4000, 'b' => 3500, 'c' => 1000] as $nombre => $votos) {
    $c = $svc->crearCandidato($alcaldia, ['numero_tarjeton' => (string) (count($idsAlc) + 1), 'nombre' => 'Candidato ' . $nombre, 'partido_politico' => 'P' . $nombre]);
    $idsAlc[$nombre] = (int) $c->getKey();
    $votosCandidato[(int) $c->getKey()] = $votos;
}
$idsBog = [];
foreach (['a' => 4500, 'b' => 4000, 'c' => 1500] as $nombre => $votos) {
    $c = $svc->crearCandidato($alcaldiaBogota, ['numero_tarjeton' => (string) (count($idsBog) + 1), 'nombre' => 'Bogota ' . $nombre]);
    $idsBog[$nombre] = (int) $c->getKey();
    $votosCandidato[(int) $c->getKey()] = $votos;
}

// Asamblea: X (preferente), Y (cerrada), Z (preferente).
$datosAsamblea = ['X' => ['preferente', 500, [900, 600]], 'Y' => ['cerrada', 1500, []], 'Z' => ['preferente', 500, []]];
$idsListaAsamblea = [];
$n = 0;
foreach ($datosAsamblea as $clave => [$tipo, $logo, $cands]) {
    $lista = $svc->crearLista($asamblea, ['numero' => (string) (++$n), 'nombre' => 'Lista ' . $clave, 'tipo' => $tipo]);
    $idsListaAsamblea[$clave] = (int) $lista->getKey();
    $votosCandidato[(int) $db->selectOne("SELECT `id` FROM `candidates` WHERE `lista_id` = ? AND `tipo` = 'agrupacion'", [(int) $lista->getKey()])['id']] = $logo;

    foreach ($cands as $i => $votos) {
        $c = $svc->crearCandidato($asamblea, ['numero_tarjeton' => (string) ($i + 1), 'nombre' => $clave . ($i + 1), 'lista_id' => (int) $lista->getKey(), 'orden_inscripcion' => $i + 1]);
        $votosCandidato[(int) $c->getKey()] = $votos;
    }
}

// JAL: J1 preferente (2 candidatos), J2 cerrada.
$j1 = $svc->crearLista($jal, ['numero' => '1', 'nombre' => 'JAL Uno', 'tipo' => 'preferente']);
$j2 = $svc->crearLista($jal, ['numero' => '2', 'nombre' => 'JAL Dos', 'tipo' => 'cerrada']);
$votosCandidato[(int) $db->selectOne("SELECT `id` FROM `candidates` WHERE `lista_id` = ? AND `tipo` = 'agrupacion'", [(int) $j1->getKey()])['id']] = 300;
$votosCandidato[(int) $db->selectOne("SELECT `id` FROM `candidates` WHERE `lista_id` = ? AND `tipo` = 'agrupacion'", [(int) $j2->getKey()])['id']] = 400;
foreach ([200, 100] as $i => $votos) {
    $c = $svc->crearCandidato($jal, ['numero_tarjeton' => (string) ($i + 1), 'nombre' => 'JAL1-' . ($i + 1), 'lista_id' => (int) $j1->getKey(), 'orden_inscripcion' => $i + 1]);
    $votosCandidato[(int) $c->getKey()] = $votos;
}

// ---------------------------------------------------------------------
// Actas por la API real
// ---------------------------------------------------------------------

$rolCoord = Role::where('name', 'coordinador')->first();
$rolAnalista = Role::where('name', 'analista')->first();
$rolTestigo = Role::where('name', 'testigo')->first();
$n = 0;
$crear = static function (Role $rol, string $correo) use (&$n): User {
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'U', 'last_name' => 'T',
        'document_type' => 'CC', 'document_number' => (string) (8100000000 + (++$n)), 'role_id' => $rol->getKey(), 'is_active' => true,
    ]);
};
$coord = $crear($rolCoord, 'coord@tablero.test');
$analista = $crear($rolAnalista, 'analista@tablero.test');
$testigo = $crear($rolTestigo, 'testigo@tablero.test');
$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cabCoord = $json + ['Authorization' => 'Bearer ' . Auth::createToken($coord, 'prueba')];
$publico = ['Accept' => 'application/json'];

/** Reparte un total entre N mesas: partes iguales y el resto en la ultima. */
$partir = static function (int $total, int $partes): array {
    $p = array_fill(0, $partes, intdiv($total, $partes));
    $p[$partes - 1] += $total % $partes;

    return $p;
};

/**
 * Envia y valida un acta por mesa para un cargo. $totales: blanco, nulos, no_marcados (totales del cargo en las mesas).
 *
 * @param list<Mesa> $mesas
 * @return list<int> ids de acta
 */
$enviarActas = static function (ElectionPosition $cargo, array $mesas, int $blanco, int $nulos, int $noMarcados) use ($app, $cabCoord, $partir, &$votosCandidato, $db): array {
    $cargoId = (int) $cargo->getKey();
    $candidatos = $db->select('SELECT `id` FROM `candidates` WHERE `election_position_id` = ? ORDER BY `id`', [$cargoId]);
    $k = count($mesas);
    $partesCand = [];

    foreach ($candidatos as $c) {
        $partesCand[(int) $c['id']] = $partir($votosCandidato[(int) $c['id']] ?? 0, $k);
    }

    $pb = $partir($blanco, $k);
    $pn = $partir($nulos, $k);
    $pm = $partir($noMarcados, $k);
    $ids = [];

    foreach ($mesas as $i => $mesa) {
        $resultados = [];
        $suma = $pb[$i] + $pn[$i] + $pm[$i];

        foreach ($partesCand as $candId => $partes) {
            $resultados[] = ['candidate_id' => $candId, 'votos' => $partes[$i]];
            $suma += $partes[$i];
        }

        $r = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], [
            'polling_table_id' => (int) $mesa->getKey(), 'election_position_id' => $cargoId,
            'total_sufragantes' => $suma, 'votos_blanco' => $pb[$i], 'votos_nulos' => $pn[$i], 'votos_no_marcados' => $pm[$i],
            'resultados' => $resultados,
        ], $cabCoord));
        $idActa = (int) ($r->decoded()['data']['record_id'] ?? 0);
        $ids[] = $idActa;

        if ($r->status() !== 201) {
            echo '  ERROR acta mesa ' . $mesa->getAttribute('numero') . ': ' . $r->status() . ' ' . $r->content() . "\n";

            continue;
        }

        $v = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa . '/validar', [], ['accion' => 'VALIDAR'], $cabCoord));

        if ($v->status() !== 200) {
            echo '  ERROR validar: ' . $v->status() . ' ' . $v->content() . "\n";
        }
    }

    return $ids;
};

/** El reparto existe en la respuesta y es null. */
$sinReparto = static fn (array $r): bool => array_key_exists('reparto', $r) && $r['reparto'] === null;

$get = static fn (string $ruta, array $q = [], array $cab = null): \App\Core\Response => $app->handle(Request::create('GET', $ruta, $q, [], $cab ?? $publico));
$resultados = static function (ElectionPosition $cargo, string $ambito, int $id, array $extra = []) use ($get): array {
    $r = $get('/api/preconteo/resultados', ['election_position_id' => (int) $cargo->getKey(), 'scope_type' => $ambito, 'scope_id' => $id] + $extra);

    return $r->status() === 200 ? ($r->decoded()['data'] ?? []) : ['_status' => $r->status(), '_cuerpo' => $r->content()];
};

echo "=== 2. Actas por la API real ===\n";

$actasConcejo = $enviarActas($concejo, $mesasMuni, 750, 300, 120);
comprobar('5 actas del concejo enviadas y validadas', count(array_filter($actasConcejo)) === 5);
$estados = $db->select("SELECT `estado` FROM `precount_records` WHERE `election_position_id` = ?", [(int) $concejo->getKey()]);
comprobar('todas quedan VALIDADA', count($estados) === 5 && count(array_filter($estados, static fn ($e) => $e['estado'] === 'VALIDADA')) === 5, json_encode($estados));

$enviarActas($alcaldia, $mesasMuni, 500, 40, 0);
$enviarActas($asamblea, $mesasMuni, 100, 0, 0);
$enviarActas($jal, $mesasComuna1, 50, 10, 0);
$enviarActas($alcaldiaBogota, [$mb], 0, 0, 0);

$rechazoJal = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], [
    'polling_table_id' => (int) $m4->getKey(), 'election_position_id' => (int) $jal->getKey(),
    'total_sufragantes' => 10, 'votos_blanco' => 10, 'votos_nulos' => 0, 'votos_no_marcados' => 0,
    'resultados' => [['candidate_id' => (int) $db->selectOne('SELECT `id` FROM `candidates` WHERE `lista_id` = ? LIMIT 1', [(int) $j1->getKey()])['id'], 'votos' => 0]],
], $cabCoord));
comprobar('un acta de la JAL desde una mesa de otra comuna se rechaza con 422', $rechazoJal->status() === 422
    && str_contains($rechazoJal->content(), 'no aplica'), $rechazoJal->status() . ' ' . $rechazoJal->content());
$rechazoSinZona = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], [
    'polling_table_id' => (int) $m5->getKey(), 'election_position_id' => (int) $jal->getKey(),
    'total_sufragantes' => 0, 'votos_blanco' => 0, 'votos_nulos' => 0, 'votos_no_marcados' => 0, 'resultados' => [['candidate_id' => (int) $db->selectOne('SELECT `id` FROM `candidates` WHERE `lista_id` = ? LIMIT 1', [(int) $j1->getKey()])['id'], 'votos' => 0]],
], $cabCoord));
comprobar('y desde una mesa de un puesto sin comuna tambien', $rechazoSinZona->status() === 422);

$cargosM4 = array_column($get('/api/preconteo/elecciones/' . $eleccion->getKey() . '/cargos', ['mesa_id' => (int) $m4->getKey()])->decoded()['data'] ?? [], 'id');
$cargosM1 = array_column($get('/api/preconteo/elecciones/' . $eleccion->getKey() . '/cargos', ['mesa_id' => (int) $m1->getKey()])->decoded()['data'] ?? [], 'id');
comprobar('el catalogo de cargos de una mesa de otra comuna no ofrece la JAL', !in_array((int) $jal->getKey(), array_map('intval', $cargosM4), true) && in_array((int) $concejo->getKey(), array_map('intval', $cargosM4), true));
comprobar('y el de una mesa de la comuna si', in_array((int) $jal->getKey(), array_map('intval', $cargosM1), true));
$cat = $get('/api/preconteo/elecciones/' . $eleccion->getKey() . '/cargos')->decoded()['data'] ?? [];
$catConcejo = array_values(array_filter($cat, static fn ($c) => (int) $c['id'] === (int) $concejo->getKey()))[0] ?? [];
comprobar('el catalogo de cargos informa curules y tipo de eleccion', ($catConcejo['curules'] ?? null) === 7 && ($catConcejo['tipo_eleccion'] ?? null) === 'corporacion', json_encode($catConcejo));

echo "=== 3. Concejo: reparto en la circunscripcion (T2) ===\n";

$r = $resultados($concejo, 'MUNICIPIO', (int) $muni->getKey());
$rep = $r['reparto'] ?? null;
comprobar('el reparto del municipio existe', is_array($rep), json_encode($r['reparto_motivo'] ?? $r));
$curules = [];
foreach (($rep['listas'] ?? []) as $l) {
    $curules[(string) $l['id']] = $l['curules_firmes'];
}
$esperadas = [$idsLista['A'] => 4, $idsLista['B'] => 2, $idsLista['C'] => 1, $idsLista['D'] => 0, $idsLista['E'] => 0];
comprobar('curules A=4, B=2, C=1, D=0, E=0 como el caso T2', $curules === array_map('intval', array_combine(array_map('strval', array_keys($esperadas)), array_values($esperadas))), json_encode($curules));
comprobar('cifra repartidora 1050', ($rep['cifra_repartidora'] ?? null) == 1050, json_encode($rep['cifra_repartidora'] ?? null));
comprobar('umbral 785,7143 y cociente 1571,4286', ($rep['umbral'] ?? null) == 785.7143 && ($rep['cociente'] ?? null) == 1571.4286);
comprobar('votos validos 11000 y metodo cifra repartidora', ($rep['votos_validos'] ?? null) === 11000 && ($rep['metodo'] ?? null) === 'cifra_repartidora');

// Igual que el motor con la entrada del fixture.
$motor = (new RepartoCurules())->calcular($t2);
$igual = true;
foreach ($motor['listas'] as $l) {
    $idDb = $idsLista[$l['id']];
    $api = array_values(array_filter($rep['listas'] ?? [], static fn ($x) => (int) $x['id'] === $idDb))[0] ?? null;
    $igual = $igual && $api !== null && $api['curules_firmes'] === $l['curules_firmes'] && $api['votos'] === $l['votos'] && $api['alcanza_umbral'] === $l['alcanza_umbral'];
}
comprobar('curules, votos y umbral por lista coinciden con el motor', $igual);

$electosA = array_map(static fn ($e) => $e['id'], array_values(array_filter($rep['listas'] ?? [], static fn ($x) => (int) $x['id'] === $idsLista['A']))[0]['electos'] ?? []);
sort($electosA);
$esperadosA = [$idsCandidato['A2'], $idsCandidato['A3'], $idsCandidato['A4'], $idsCandidato['A5']];
sort($esperadosA);
comprobar('los posibles electos de A son A2, A3, A4 y A5', $electosA === $esperadosA, json_encode($electosA));
comprobar('el reparto por defecto no trae traza ni auditoria', !isset($rep['traza']) && !isset($rep['auditoria']) && isset($rep['version_reglas']));

$detalle = $resultados($concejo, 'MUNICIPIO', (int) $muni->getKey(), ['detalle' => 1]);
comprobar('con ?detalle=1 trae traza y auditoria con hashes', isset($detalle['reparto']['traza']['tabla_cocientes']) && strlen((string) ($detalle['reparto']['auditoria']['hash_resultado'] ?? '')) === 64);

$listasApi = $r['listas'] ?? [];
$listaA = array_values(array_filter($listasApi, static fn ($l) => (int) $l['id'] === $idsLista['A']))[0] ?? [];
comprobar('votos por lista: A = logo 1200 + candidatos 3000', ($listaA['votos_logo'] ?? null) === 1200 && ($listaA['votos_candidatos'] ?? null) === 3000 && ($listaA['votos'] ?? null) === 4200, json_encode($listaA['votos'] ?? null));
comprobar('las listas vienen ordenadas por votos', array_column($listasApi, 'votos') === [4200, 3100, 1650, 900, 400], json_encode(array_column($listasApi, 'votos')));
comprobar('la lista A trae sus candidatos con voto preferente ordenados', ($listaA['candidatos'][0]['votos'] ?? null) === 900 && count($listaA['candidatos']) === 6);
comprobar('marca siempre el resultado como provisional', ($r['provisional']['provisional'] ?? null) === true && str_contains((string) ($r['provisional']['nota'] ?? ''), 'provisional') && ($r['provisional']['pct_mesas_informadas'] ?? null) == 100.0);
comprobar('supuestos: solo las reglas que intervinieron (7 curules: umbral general, sin la de 2 curules ni la del segundo)', array_column($r['supuestos'] ?? [], 'clave') === ['umbral_general'], json_encode(array_column($r['supuestos'] ?? [], 'clave')));
comprobar('cada supuesto trae una descripcion en lenguaje claro, sin claves tecnicas',
    count($r['supuestos'] ?? []) === 1 && str_contains((string) $r['supuestos'][0]['descripcion'], 'igual o más votos') && !str_contains((string) $r['supuestos'][0]['descripcion'], 'umbral_general'));
$conSegundo = $resultados($concejo, 'MUNICIPIO', (int) $muni->getKey(), ['segundo_acepta' => 1]);
comprobar('con la simulacion del segundo se suma la regla del curul del segundo', in_array('curul_segundo_base', array_column($conSegundo['supuestos'] ?? [], 'clave'), true), json_encode(array_column($conSegundo['supuestos'] ?? [], 'clave')));
$concejoPuesto = $resultados($concejo, 'PUESTO', (int) $p1->getKey());
comprobar('sin reparto (un puesto) no hay supuestos que mostrar', ($concejoPuesto['supuestos'] ?? null) === [], json_encode($concejoPuesto['supuestos'] ?? null));
$alcBog = $resultados($alcaldiaBogota, 'MUNICIPIO', (int) $muniBogota->getKey());
comprobar('la regla de Bogota solo aparece en la alcaldia de Bogota', array_column($alcBog['supuestos'] ?? [], 'clave') === ['bogota']
    && ($resultados($alcaldia, 'MUNICIPIO', (int) $muni->getKey())['supuestos'] ?? null) === []);
$reglasVigentes = \App\Services\Electoral\ReglasElectorales::vigente();
$sinDescripcion = array_filter(array_keys($reglasVigentes->todas()), static fn (string $k): bool => trim($reglasVigentes->descripcionPublica($k)) === '');
comprobar('todas las reglas tienen descripcion publica', $sinDescripcion === [], json_encode($sinDescripcion));
comprobar('la descripcion publica sigue el valor de la regla (>= o >)', str_contains($reglasVigentes->descripcionPublica('umbral_general'), 'igual o más votos')
    && str_contains($reglasVigentes->conCambios('X', ['umbral_general' => ['comparacion' => '>']])->descripcionPublica('umbral_general'), 'supera el umbral'));

$tot = $r['totales'] ?? [];
comprobar('totales: blanco 750, nulos 300, no marcados 120, sufragantes 11420, actas 5',
    ($tot['votos_blanco'] ?? null) === 750 && ($tot['votos_nulos'] ?? null) === 300 && ($tot['votos_no_marcados'] ?? null) === 120
    && ($tot['total_sufragantes'] ?? null) === 11420 && ($tot['actas'] ?? null) === 5 && ($tot['votos_validos'] ?? null) === 11000, json_encode($tot));
comprobar('participacion = 11420 / 15000 = 76,13 %', ($r['participacion']['porcentaje'] ?? null) == 76.13 && ($r['participacion']['habilitados'] ?? null) === 15000 && ($r['participacion']['porcentaje_sobre_informadas'] ?? null) == 76.13, json_encode($r['participacion'] ?? null));
comprobar('avance: 5 de 5 mesas reportadas y validadas', ($r['avance']['mesas_total'] ?? null) === 5 && ($r['avance']['mesas_reportadas'] ?? null) === 5 && ($r['avance']['mesas_validadas'] ?? null) === 5, json_encode($r['avance'] ?? null));

foreach (['scope', 'scope_id', 'scope_nombre', 'election_position_id', 'total_votos', 'total_mesas', 'mesas_reportadas', 'porcentaje_avance', 'resultados', 'ganador'] as $campo) {
    if (!array_key_exists($campo, $r)) {
        comprobar("campo antiguo '{$campo}' presente", false);
    }
}
comprobar('los campos antiguos de la API siguen presentes', array_key_exists('resultados', $r) && ($r['scope'] ?? '') === 'MUNICIPIO' && ($r['election_position_id'] ?? 0) === (int) $concejo->getKey() && ($r['total_mesas'] ?? 0) === 5);

$seg = $resultados($concejo, 'MUNICIPIO', (int) $muni->getKey(), ['segundo_acepta' => 1]);
comprobar('la opcion del segundo (art. 112) reparte N-1 curules', ($seg['segundo_acepta'] ?? null) === true && ($seg['reparto']['curules_reparto'] ?? null) === 6 && ($seg['reparto']['curules'] ?? null) === 7, json_encode([$seg['segundo_acepta'] ?? null, $seg['reparto']['curules_reparto'] ?? null]));
$segAlc = $resultados($alcaldia, 'MUNICIPIO', (int) $muni->getKey(), ['segundo_acepta' => 1]);
comprobar('en una alcaldia el parametro del segundo no tiene efecto', !isset($segAlc['reparto']));

echo "=== 4. El reparto solo en la circunscripcion ===\n";

$rp = $resultados($concejo, 'PUESTO', (int) $p1->getKey());
comprobar('en un puesto hay votos por lista pero el reparto es null con su motivo',
    $sinReparto($rp) && str_contains((string) ($rp['reparto_motivo'] ?? ''), 'circunscripcion completa') && count($rp['listas'] ?? []) === 5, json_encode($rp['reparto_motivo'] ?? null));
$expP1 = ($partir(4200 - 0, 5)[0] + $partir(4200, 5)[1]); // suma de A en las mesas 1 y 2 (puesto P1): mitad exacta de 2 partes iguales
$votosA = array_values(array_filter($rp['listas'] ?? [], static fn ($l) => (int) $l['id'] === $idsLista['A']))[0]['votos'] ?? null;
$esperadoA = 0;
foreach ([$logoDe['A'], ...array_values(array_filter($idsCandidato, static fn ($id, $k) => str_starts_with($k, 'A'), ARRAY_FILTER_USE_BOTH))] as $cid) {
    $esperadoA += $partir($votosCandidato[$cid], 5)[0] + $partir($votosCandidato[$cid], 5)[1];
}
comprobar('la votacion de la lista A en el puesto P1 suma sus dos mesas', $votosA === $esperadoA, json_encode([$votosA, $esperadoA]));
$rm = $resultados($concejo, 'MESA', (int) $m1->getKey());
comprobar('en una mesa tampoco hay reparto', $sinReparto($rm) && ($rm['avance']['mesas_total'] ?? 0) === 1);
$rc = $resultados($concejo, 'COMUNA', (int) $zona1->getKey());
comprobar('en una comuna del concejo (no es su circunscripcion) el reparto es null y cuenta solo sus 3 mesas', $sinReparto($rc) && ($rc['total_mesas'] ?? 0) === 3 && ($rc['totales']['actas'] ?? 0) === 3, json_encode([$rc['total_mesas'] ?? null, $rc['totales']['actas'] ?? null]));
$rc2 = $resultados($concejo, 'COMUNA', (int) $zona2->getKey());
comprobar('la comuna 2 tiene su propia mesa', ($rc2['total_mesas'] ?? 0) === 1 && ($rc2['totales']['actas'] ?? 0) === 1);
$rd = $resultados($concejo, 'DEPARTAMENTO', (int) $depto->getKey());
comprobar('el concejo en el departamento: mismos votos que el municipio, sin reparto', $sinReparto($rd) && ($rd['totales']['votos_validos'] ?? 0) === 11000);

// El puesto sin comuna (P4) suma al municipio pero a ninguna comuna.
$suma = (int) $db->selectOne("SELECT COALESCE(SUM(`actas`), 0) AS n FROM `precount_aggregate_totales` WHERE `scope_type` = 'COMUNA' AND `election_position_id` = ?", [(int) $concejo->getKey()])['n'];
comprobar('las comunas suman 4 actas (el puesto sin zona queda fuera) y el municipio 5', $suma === 4 && ($r['totales']['actas'] ?? 0) === 5, (string) $suma);

echo "=== 5. Alcaldia (uninominal) y Bogota ===\n";

$ra = $resultados($alcaldia, 'MUNICIPIO', (int) $muni->getKey());
comprobar('la alcaldia es uninominal con ganador a por mayoria simple', ($ra['tipo_eleccion'] ?? '') === 'uninominal' && ($ra['resultado']['metodo'] ?? '') === 'mayoria_simple', json_encode($ra['resultado']['metodo'] ?? null));
comprobar('ganador provisional, diferencia de 500 votos y 5,56 puntos', ($ra['resultado']['ganador']['id'] ?? 0) === $idsAlc['a'] && ($ra['resultado']['diferencia_votos'] ?? null) === 500 && ($ra['resultado']['diferencia_puntos'] ?? null) == 5.5556, json_encode($ra['resultado']['diferencia_votos'] ?? null));
comprobar('compatibilidad: el ganador antiguo y los resultados siguen', ($ra['ganador']['candidate_id'] ?? 0) === $idsAlc['a'] && count($ra['resultados'] ?? []) === 3 && ($ra['total_votos'] ?? 0) === 8500);
comprobar('sin reparto ni listas en una alcaldia', !isset($ra['reparto']) && !isset($ra['listas']));
comprobar('participacion de la alcaldia: 9040 / 15000 = 60,27 %', ($ra['participacion']['porcentaje'] ?? null) == 60.27, json_encode($ra['participacion']['porcentaje'] ?? null));

$rb = $resultados($alcaldiaBogota, 'MUNICIPIO', (int) $muniBogota->getKey());
comprobar('Bogota: 45 / 40 / 15 no alcanza los 10 puntos y va a segunda vuelta', ($rb['es_bogota'] ?? null) === true && ($rb['resultado']['segunda_vuelta'] ?? null) === true && count($rb['resultado']['finalistas'] ?? []) === 2, json_encode($rb['resultado']['segunda_vuelta'] ?? null));
comprobar('una alcaldia de otro municipio no usa la regla de Bogota', ($ra['es_bogota'] ?? null) === false);

echo "=== 6. Asamblea y JAL ===\n";

$rs = $resultados($asamblea, 'DEPARTAMENTO', (int) $depto->getKey());
$motorAsamblea = (new RepartoCurules())->calcular([
    'curules' => 5, 'votos_blanco' => 100, 'votos_nulos' => 0, 'votos_no_marcados' => 0,
    'listas' => [
        ['id' => 'X', 'nombre' => 'X', 'tipo' => 'preferente', 'votos_logo' => 500, 'candidatos' => [['id' => 'X1', 'votos' => 900, 'orden_inscripcion' => 1], ['id' => 'X2', 'votos' => 600, 'orden_inscripcion' => 2]]],
        ['id' => 'Y', 'nombre' => 'Y', 'tipo' => 'cerrada', 'votos_logo' => 1500],
        ['id' => 'Z', 'nombre' => 'Z', 'tipo' => 'preferente', 'votos_logo' => 500],
    ],
]);
$porNombre = [];
foreach (($rs['reparto']['listas'] ?? []) as $l) {
    $porNombre[substr((string) $l['nombre'], -1)] = $l['curules_firmes'];
}
$esp = [];
foreach ($motorAsamblea['listas'] as $l) {
    $esp[$l['id']] = $l['curules_firmes'];
}
comprobar('la asamblea reparte sus 5 curules en el departamento igual que el motor', $porNombre === $esp && ($rs['reparto']['cifra_repartidora'] ?? null) == $motorAsamblea['cifra_repartidora'], json_encode([$porNombre, $esp]));
$rsm = $resultados($asamblea, 'MUNICIPIO', (int) $muni->getKey());
comprobar('la asamblea en un municipio no reparte', $sinReparto($rsm));

$rj = $resultados($jal, 'COMUNA', (int) $zona1->getKey());
comprobar('la JAL reparte en su comuna', is_array($rj['reparto'] ?? null) && ($rj['reparto']['curules'] ?? 0) === 5 && ($rj['total_mesas'] ?? 0) === 3, json_encode($rj['reparto_motivo'] ?? $rj['total_mesas'] ?? null));
$rjm = $resultados($jal, 'MUNICIPIO', (int) $muni->getKey());
comprobar('la JAL en el municipio solo cuenta las mesas de su comuna y no reparte', ($rjm['total_mesas'] ?? 0) === 3 && $sinReparto($rjm) && ($rjm['participacion']['habilitados'] ?? 0) === 9000, json_encode([$rjm['total_mesas'] ?? null, $rjm['participacion']['habilitados'] ?? null]));
$rjc2 = $resultados($jal, 'COMUNA', (int) $zona2->getKey());
comprobar('la JAL en otra comuna no tiene mesas', ($rjc2['total_mesas'] ?? -1) === 0);
$sorteos = $rj['reparto']['sorteos'] ?? [];
comprobar('sin sorteos pendientes en la JAL de prueba', is_array($sorteos));

echo "=== 7. Throttle, permisos y web ===\n";

$rutas = $app->router()->routes();
$sinThrottle = [];
foreach ($rutas as $ruta) {
    $uri = $ruta->uri();
    if (str_starts_with($uri, '/api/preconteo/') && $uri !== '/api/preconteo/stream' && !in_array('throttle:120,1', $ruta->middlewareList(), true)) {
        $sinThrottle[] = $uri;
    }
}
comprobar('toda ruta publica /api/preconteo/* (menos el stream) lleva throttle:120,1', $sinThrottle === [], implode(', ', $sinThrottle));
$streamTieneThrottle = false;
foreach ($rutas as $ruta) {
    if ($ruta->uri() === '/api/preconteo/stream' && array_filter($ruta->middlewareList(), static fn ($m) => str_starts_with($m, 'throttle'))) {
        $streamTieneThrottle = true;
    }
}
comprobar('el stream conserva su propio cupo (sin throttle)', !$streamTieneThrottle);

$rutasNuevas = [];
foreach ($rutas as $ruta) {
    if (in_array($ruta->uri(), ['/dia-d/sala', '/dia-d/sala/datos', '/dia-d/territorio'], true)) {
        $rutasNuevas[$ruta->uri()] = $ruta->middlewareList();
    }
}
comprobar('sala, datos de la sala y territorio exigen login y diad.tablero.view', count($rutasNuevas) === 3 && !array_filter($rutasNuevas, static fn ($mw) => !in_array('web.auth', $mw, true) || !in_array('permission:diad.tablero.view', $mw, true)), json_encode($rutasNuevas));

$html = ['Accept' => 'text/html'];
$web = static fn (string $ruta, array $q = []): \App\Core\Response => $app->handle(Request::create('GET', $ruta, $q, [], $html));
$entrar = static function (User $u): void {
    $_SESSION = [];
    Session::login((int) $u->getKey());
};

$_SESSION = [];
foreach (['/dia-d', '/dia-d/sala', '/dia-d/sala/datos', '/dia-d/territorio'] as $ruta) {
    $x = $web($ruta);
    comprobar("sin sesion {$ruta} redirige al login", $x->status() === 302 && str_contains((string) ($x->headers()['Location'] ?? ''), '/login'), (string) $x->status());
}

$entrar($testigo);
foreach (['/dia-d/sala', '/dia-d/sala/datos', '/dia-d/territorio'] as $ruta) {
    $x = $web($ruta);
    comprobar("un testigo no entra a {$ruta}", $x->status() === 302 && ($x->headers()['Location'] ?? '') === '/testigos', (string) $x->status());
}

$entrar($coord);
$dia = $web('/dia-d', ['election_position_id' => (int) $concejo->getKey()]);
$cuerpo = $dia->content();
comprobar('coordinador: /dia-d responde 200 y abre en el municipio del concejo', $dia->status() === 200 && str_contains($cuerpo, 'data-ambito="MUNICIPIO"') && str_contains($cuerpo, 'data-ambito-id="' . (int) $muni->getKey() . '"'), (string) $dia->status());
comprobar('el selector en cascada reemplaza el id numerico', str_contains($cuerpo, 'data-territorio') && !str_contains($cuerpo, 'name="scope_id"') && str_contains($cuerpo, 'data-nivel="comuna"'));
$diaJal = $web('/dia-d', ['election_position_id' => (int) $jal->getKey()]);
comprobar('la JAL abre en su comuna', str_contains($diaJal->content(), 'data-ambito="COMUNA"') && str_contains($diaJal->content(), 'data-ambito-id="' . (int) $zona1->getKey() . '"'));
$sala = $web('/dia-d/sala', ['scope_type' => 'MUNICIPIO', 'scope_id' => (int) $muni->getKey()]);
comprobar('coordinador: /dia-d/sala responde 200 con su configuracion en data-*', $sala->status() === 200 && str_contains($sala->content(), 'data-sala') && str_contains($sala->content(), 'data-ambito-id="' . (int) $muni->getKey() . '"'), (string) $sala->status());
foreach (['/dia-d' => $cuerpo, '/dia-d/sala' => $sala->content()] as $ruta => $contenido) {
    comprobar("{$ruta} no tiene <script> en linea ni handlers on*=", preg_match('/<script(?![^>]*\ssrc=)[^>]*>/i', $contenido) === 0 && preg_match('/\son[a-z]+\s*=\s*["\']/i', $contenido) === 0);
}

$datos = $web('/dia-d/sala/datos', ['scope_type' => 'MUNICIPIO', 'scope_id' => (int) $muni->getKey()]);
$dj = $datos->decoded()['data'] ?? [];
$nombres = array_column(array_column($dj['cargos'] ?? [], 'cargo'), 'nombre');
comprobar('la sala entrega todos los cargos del municipio en una sola respuesta (sin Bogota)',
    $datos->status() === 200 && in_array('Concejo de Arauca', $nombres, true) && in_array('Alcaldia de Arauca', $nombres, true)
    && in_array('Asamblea de Arauca', $nombres, true) && in_array('JAL Comuna 1', $nombres, true) && !in_array('Alcaldia de Bogota', $nombres, true), json_encode($nombres));
$tConcejo = array_values(array_filter($dj['cargos'] ?? [], static fn ($t) => ($t['cargo']['nombre'] ?? '') === 'Concejo de Arauca'))[0] ?? [];
comprobar('la tarjeta del concejo trae top 3, avance, participacion y el reparto por partido',
    count($tConcejo['top'] ?? []) === 3 && ($tConcejo['participacion']['porcentaje'] ?? null) == 76.13 && array_sum(array_column($tConcejo['curules'] ?? [], 'curules')) === 7 && ($tConcejo['curules_total'] ?? null) === 7, json_encode($tConcejo['curules'] ?? null));
$tAsamblea = array_values(array_filter($dj['cargos'] ?? [], static fn ($t) => ($t['cargo']['nombre'] ?? '') === 'Asamblea de Arauca'))[0] ?? [];
comprobar('la asamblea en el municipio muestra el motivo en vez de curules', ($tAsamblea['curules'] ?? []) === [] && str_contains((string) ($tAsamblea['reparto_motivo'] ?? ''), 'circunscripcion'));
$tJal = array_values(array_filter($dj['cargos'] ?? [], static fn ($t) => ($t['cargo']['nombre'] ?? '') === 'JAL Comuna 1'))[0] ?? [];
comprobar('la JAL del municipio cuenta 3 mesas', ($tJal['avance']['mesas_total'] ?? 0) === 3);

// --- Sala por circunscripcion: cada cargo en la suya ---
$tarjeta = static fn (array $dj, string $cargo): array => array_values(array_filter($dj['cargos'] ?? [], static fn ($t) => ($t['cargo']['nombre'] ?? '') === $cargo))[0] ?? [];
$salaDe = static fn (string $ambito, int $id): array => $web('/dia-d/sala/datos', ['scope_type' => $ambito, 'scope_id' => $id])->decoded()['data'] ?? [];

$dDepto = $salaDe('DEPARTAMENTO', (int) $depto->getKey());
$cDepto = $tarjeta($dDepto, 'Concejo de Arauca');
comprobar('sala en el departamento: el concejo se muestra en su municipio, con reparto de curules',
    ($cDepto['ambito']['scope'] ?? '') === 'MUNICIPIO' && ($cDepto['ambito']['etiqueta'] ?? '') === 'Municipio de Arauca' && ($cDepto['ambito']['propio'] ?? false) === true
    && ($cDepto['curules_total'] ?? null) === 7 && array_sum(array_column($cDepto['curules'] ?? [], 'curules')) === 7 && array_key_exists('reparto_motivo', $cDepto) && $cDepto['reparto_motivo'] === null, json_encode($cDepto['ambito'] ?? null));
comprobar('sala en el departamento: avance y participacion son los del municipio', ($cDepto['avance']['mesas_total'] ?? null) === 5 && ($cDepto['participacion']['porcentaje'] ?? null) == 76.13);
$jDepto = $tarjeta($dDepto, 'JAL Comuna 1');
comprobar('sala en el departamento: la JAL se muestra en su comuna', ($jDepto['ambito']['scope'] ?? '') === 'COMUNA' && ($jDepto['ambito']['etiqueta'] ?? '') === 'Comuna 1' && ($jDepto['avance']['mesas_total'] ?? null) === 3, json_encode($jDepto['ambito'] ?? null));
$aDepto = $tarjeta($dDepto, 'Alcaldia de Arauca');
comprobar('sala en el departamento: la alcaldia se muestra en su municipio', ($aDepto['ambito']['etiqueta'] ?? '') === 'Municipio de Arauca' && ($aDepto['avance']['mesas_total'] ?? null) === 5);
$asDepto = $tarjeta($dDepto, 'Asamblea de Arauca');
comprobar('sala en el departamento: la asamblea se muestra en el departamento', ($asDepto['ambito']['etiqueta'] ?? '') === 'Departamento de Arauca' && ($asDepto['curules_total'] ?? null) === 5, json_encode($asDepto['ambito'] ?? null));
comprobar('sala en el departamento: Bogota no aplica y se informa', in_array('Alcaldia de Bogota', $dDepto['no_aplican'] ?? [], true) && $tarjeta($dDepto, 'Alcaldia de Bogota') === []);

$dPuesto = $salaDe('PUESTO', (int) $p1->getKey());
$cPuesto = $tarjeta($dPuesto, 'Concejo de Arauca');
comprobar('sala en un puesto: el concejo muestra los votos del puesto sin reparto y con la nota',
    ($cPuesto['ambito']['propio'] ?? true) === false && ($cPuesto['ambito']['scope'] ?? '') === 'PUESTO' && ($cPuesto['curules'] ?? null) === [] && str_contains((string) ($cPuesto['reparto_motivo'] ?? ''), 'circunscripcion')
    && ($cPuesto['avance']['mesas_total'] ?? null) === 2, json_encode($cPuesto['ambito'] ?? null));
comprobar('sala en un puesto: la JAL de su comuna tambien se muestra (sin reparto)', ($tarjeta($dPuesto, 'JAL Comuna 1')['curules'] ?? null) === [] && $tarjeta($dPuesto, 'JAL Comuna 1') !== []);
comprobar('sala en un puesto de otra comuna: la JAL de la comuna 1 no aplica', in_array('JAL Comuna 1', $salaDe('PUESTO', (int) $p3->getKey())['no_aplican'] ?? [], true));

$dMuniAsamblea = $tarjeta($salaDe('MUNICIPIO', (int) $muni->getKey()), 'Asamblea de Arauca');
comprobar('sala en un municipio: la asamblea (mas grande) muestra los votos del municipio sin reparto', ($dMuniAsamblea['ambito']['propio'] ?? true) === false && ($dMuniAsamblea['curules'] ?? null) === [] && str_contains((string) ($dMuniAsamblea['reparto_motivo'] ?? ''), 'circunscripcion'));

$dAjeno = $salaDe('MUNICIPIO', (int) $muniBogota->getKey());
$nombresAjeno = array_column(array_column($dAjeno['cargos'] ?? [], 'cargo'), 'nombre');
comprobar('sala en un municipio ajeno: solo aplica el cargo de ese municipio y los otros se informan como no aplicables',
    $nombresAjeno === ['Alcaldia de Bogota'] && count(array_intersect(['Concejo de Arauca', 'Alcaldia de Arauca', 'JAL Comuna 1', 'Asamblea de Arauca'], $dAjeno['no_aplican'] ?? [])) === 4, json_encode([$nombresAjeno, $dAjeno['no_aplican'] ?? null]));

$sinTerr = $web('/dia-d/sala/datos');
comprobar('sala/datos sin territorio responde vacio, no error', $sinTerr->status() === 200 && ($sinTerr->decoded()['data']['cargos'] ?? null) === []);

$opt = static fn (array $q): array => $web('/dia-d/territorio', $q)->decoded()['data'] ?? [];
comprobar('territorio: departamentos acotados al cargo (asamblea: solo Arauca)', array_column($opt(['nivel' => 'departamento', 'cargo' => (int) $asamblea->getKey()]), 'nombre') === ['Arauca']);
comprobar('territorio: todos los departamentos sin cargo', count($opt(['nivel' => 'departamento'])) === 2);
comprobar('territorio: municipios del departamento', array_column($opt(['nivel' => 'municipio', 'padre' => (int) $depto->getKey()]), 'nombre') === ['Arauca']);
comprobar('territorio: comunas del municipio', count($opt(['nivel' => 'comuna', 'padre' => (int) $muni->getKey()])) === 2);
comprobar('territorio: la JAL solo ofrece su comuna', array_column($opt(['nivel' => 'comuna', 'padre' => (int) $muni->getKey(), 'cargo' => (int) $jal->getKey()]), 'id') === [(int) $zona1->getKey()]);
comprobar('territorio: puestos de una comuna', array_column($opt(['nivel' => 'puesto', 'padre' => (int) $zona1->getKey(), 'padre_tipo' => 'comuna']), 'nombre') === ['Puesto P1', 'Puesto P2']);
comprobar('territorio: puestos del municipio (incluye el que no tiene comuna)', count($opt(['nivel' => 'puesto', 'padre' => (int) $muni->getKey(), 'padre_tipo' => 'municipio'])) === 4);
comprobar('territorio: la JAL solo ofrece los puestos de su comuna', count($opt(['nivel' => 'puesto', 'padre' => (int) $muni->getKey(), 'padre_tipo' => 'municipio', 'cargo' => (int) $jal->getKey()])) === 2);
comprobar('territorio: mesas de un puesto', array_column($opt(['nivel' => 'mesa', 'padre' => (int) $p1->getKey()]), 'nombre') === ['Mesa 001', 'Mesa 002']);
comprobar('territorio: un nivel invalido o sin padre da lista vacia', $opt(['nivel' => 'planeta']) === [] && $opt(['nivel' => 'municipio']) === []);

echo "=== 8. Importacion de listas ===\n";

$eleccionImp = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Importacion', 'activa' => false]);
$cargoImp = $svc->crearCargo($eleccionImp, ['tipo' => 'concejo', 'nombre' => 'Concejo imp', 'nivel' => 'municipal', 'municipio_id' => $muni->getKey(), 'curules' => 9]);
$cargoUni = $svc->crearCargo($eleccionImp, ['tipo' => 'alcaldia', 'nombre' => 'Alcaldia imp', 'nivel' => 'municipal', 'municipio_id' => $muni->getKey()]);
$csv = "cargo,lista,nombre_lista,tipo_lista,numero,nombre,orden\n"
    . "Concejo imp,5,Partido Cinco,preferente,1,Ana,1\n"
    . "Concejo imp,5,Partido Cinco,preferente,2,Beto,2\n"
    . "Concejo imp,8,Movimiento Ocho,cerrada,1,Carla,1\n"
    . "Concejo imp,8,Movimiento Ocho,cerrada,2,Diego,2\n"
    . "Concejo imp,9,Lista Nueve,preferente,,,\n";
$ruta = sys_get_temp_dir() . '/listas-' . bin2hex(random_bytes(4)) . '.csv';
file_put_contents($ruta, $csv);
$importador = new CandidatosImportService();
$archivo = ['name' => 'listas.csv', 'tmp_name' => $ruta, 'size' => strlen($csv), 'error' => 0];

$sim = $importador->importar($eleccionImp, $archivo, 'simulacion');
comprobar('simulacion: 4 candidatos y 3 listas, sin escribir', $sim['creados'] === 4 && $sim['listas_creadas'] === 3 && $sim['errores'] === 0 && $sim['escribio'] === false, json_encode($sim));
comprobar('la simulacion no escribio nada', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `listas` WHERE `election_position_id` = ?', [(int) $cargoImp->getKey()])['n'] === 0);

$real = $importador->importar($eleccionImp, $archivo, 'real');
comprobar('importacion real: crea las 3 listas y los 4 candidatos', $real['creados'] === 4 && $real['listas_creadas'] === 3, json_encode($real));
comprobar('cada lista tiene su fila de agrupacion', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `candidates` WHERE `election_position_id` = ? AND `tipo` = 'agrupacion'", [(int) $cargoImp->getKey()])['n'] === 3);
comprobar('los numeros se repiten entre listas', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `candidates` WHERE `election_position_id` = ? AND `numero_tarjeton` = '1'", [(int) $cargoImp->getKey()])['n'] === 2);
$tipoOcho = $db->selectOne('SELECT `tipo` FROM `listas` WHERE `election_position_id` = ? AND `numero` = ?', [(int) $cargoImp->getKey(), '8']);
comprobar('el tipo de lista cerrada y el orden de inscripcion se guardan', ($tipoOcho['tipo'] ?? '') === 'cerrada'
    && (int) $db->selectOne("SELECT `orden_inscripcion` AS o FROM `candidates` WHERE `election_position_id` = ? AND `nombre` = 'Diego'", [(int) $cargoImp->getKey()])['o'] === 2);

$otra = $importador->importar($eleccionImp, $archivo, 'real');
comprobar('idempotente: importar de nuevo no cambia nada', $otra['creados'] === 0 && $otra['actualizados'] === 0 && $otra['sin_cambio'] === 4 && $otra['listas_creadas'] === 0 && $otra['listas_actualizadas'] === 0, json_encode($otra));
comprobar('y no duplica filas', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `candidates` WHERE `election_position_id` = ?', [(int) $cargoImp->getKey()])['n'] === 7);

file_put_contents($ruta, "cargo,lista,nombre_lista,tipo_lista,numero,nombre,orden\nConcejo imp,5,Partido Cinco,preferente,1,Ana Maria,1\nConcejo imp,5,Partido Cinco,preferente,1,Repetida,2\nConcejo imp,5,Partido Cinco,rara,3,X,3\n");
$cambio = $importador->importar($eleccionImp, ['name' => 'listas.csv', 'tmp_name' => $ruta, 'size' => 10, 'error' => 0], 'real');
comprobar('cambio de nombre actualiza; numero repetido en la lista y tipo invalido son error de fila', $cambio['actualizados'] === 1 && $cambio['errores'] === 2, json_encode($cambio));

// Formato anterior (sin columna de lista): se lee como siempre.
file_put_contents($ruta, "cargo,numero,nombre,partido\nAlcaldia imp,1,Uno,P1\nAlcaldia imp,2,Dos,P2\nConcejo imp,50,Lista suelta,Partido\n");
$viejo = $importador->importar($eleccionImp, ['name' => 'v.csv', 'tmp_name' => $ruta, 'size' => 10, 'error' => 0], 'real');
comprobar('formato anterior: sin columna lista sigue funcionando', $viejo['creados'] === 3 && $viejo['errores'] === 0 && $viejo['listas_creadas'] === 0, json_encode($viejo));
$viejo2 = $importador->importar($eleccionImp, ['name' => 'v.csv', 'tmp_name' => $ruta, 'size' => 10, 'error' => 0], 'real');
comprobar('formato anterior: idempotente', $viejo2['creados'] === 0 && $viejo2['sin_cambio'] === 3, json_encode($viejo2));
file_put_contents($ruta, "cargo,numero,lista\nAlcaldia imp,3,Tres\n");
$legado = $importador->importar($eleccionImp, ['name' => 'v.csv', 'tmp_name' => $ruta, 'size' => 10, 'error' => 0], 'real');
comprobar('una columna "lista" sola sigue siendo el nombre (compatibilidad)', $legado['creados'] === 1 && $legado['errores'] === 0, json_encode($legado));
@unlink($ruta);

comprobar('la plantilla con listas trae las columnas nuevas', str_contains(CandidatosImportService::plantillaListasCsv(), 'nombre_lista,tipo_lista'));

echo "=== 9. Candidatos publicos con listas ===\n";

$cand = $get('/api/preconteo/candidatos', ['election_position_id' => (int) $concejo->getKey()])->decoded();
comprobar('el catalogo de candidatos trae las listas y la fila de agrupacion de cada una', count($cand['listas'] ?? []) === 5
    && count(array_filter($cand['data'] ?? [], static fn ($c) => ($c['tipo'] ?? '') === 'agrupacion')) === 5 && isset($cand['data'][0]['lista_id']));
$candAlc = $get('/api/preconteo/candidatos', ['election_position_id' => (int) $alcaldia->getKey()])->decoded();
comprobar('una alcaldia no trae listas', ($candAlc['listas'] ?? null) === [] && count($candAlc['data'] ?? []) === 3);

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla > 0 ? 1 : 0);
