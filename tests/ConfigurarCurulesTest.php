<?php

declare(strict_types=1);

/**
 * Curules reales de Arauca: scripts/configurar-curules.php (logica en ConfiguradorCurulesCli/ConfiguradorCurules).
 *
 * Elecciones de prueba con los cargos de Arauca: el script asigna 15 al concejo de Arauca, 13 al de Tame y 11 a
 * la asamblea; --simular no escribe; es idempotente; informa los cargos que no encuentra y los de concejo/asamblea
 * que quedan sin curules; avisa (sin bloquear) por la Ley 136 cuando hay poblacion. Despues el tablero
 * (ResultadosPreconteoService) reparte el concejo de Arauca con 15 curules por cifra repartidora y umbral del 50 %.
 * Ademas se verifica que el CSV versionado trae los 7 concejos (81 curules) y la asamblea (11).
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
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\User;
use App\Services\Electoral\ConfiguradorCurules;
use App\Services\Electoral\ConfiguradorCurulesCli;
use App\Services\EleccionService;
use App\Services\ResultadosPreconteoService;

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

$csv = $base . '/database/seeds/data/curules_arauca.csv';

echo "=== 1. El CSV versionado ===\n";

$servicio = new ConfiguradorCurules();
$lectura = $servicio->leerCsv($csv);
$concejos = array_values(array_filter($lectura['filas'], static fn (array $f): bool => $f['corporacion'] === 'concejo'));
$asambleas = array_values(array_filter($lectura['filas'], static fn (array $f): bool => $f['corporacion'] === 'asamblea'));
comprobar('se lee sin errores', $lectura['errores'] === [], json_encode($lectura['errores']));
comprobar('7 concejos que suman 81 curules', count($concejos) === 7 && array_sum(array_column($concejos, 'curules')) === 81);
comprobar('una asamblea de 11 diputados', count($asambleas) === 1 && $asambleas[0]['curules'] === 11);
$porCodigo = array_column($concejos, 'curules', 'municipio_codigo');
comprobar('curules por municipio DANE', $porCodigo === ['81001' => 15, '81065' => 13, '81736' => 13, '81794' => 13, '81300' => 13, '81591' => 7, '81220' => 7], json_encode($porCodigo));
comprobar('la fuente queda registrada', str_contains((string) $concejos[0]['fuente'], 'dato suministrado por la campaña'));

echo "=== 2. Validacion del CSV ===\n";

$tmp = sys_get_temp_dir() . '/curules_' . bin2hex(random_bytes(4)) . '.csv';
$escribir = static function (string $contenido) use ($tmp): string {
    file_put_contents($tmp, $contenido);

    return $tmp;
};
$cab = "departamento_codigo,municipio_codigo,municipio_nombre,corporacion,curules,fuente\n";
$l = $servicio->leerCsv($escribir($cab . "81,81001,Arauca,concejo,0,x\n81,8100,Arauca,concejo,15,x\n81,81001,Arauca,alcaldia,15,x\n81,81001,Arauca,concejo,abc,x\n"));
comprobar('curules 0, municipio corto, corporacion invalida y curules no numericas se rechazan', count($l['errores']) === 4 && $l['filas'] === [], json_encode($l['errores']));
$l = $servicio->leerCsv($escribir($cab . "81,81001,Arauca,concejo,15,x\n81,81001,Arauca,concejo,15,y\n"));
comprobar('una fila repetida se informa', count($l['filas']) === 1 && count($l['errores']) === 1 && str_contains($l['errores'][0], 'repite'), json_encode($l['errores']));
$l = $servicio->leerCsv($escribir("departamento_codigo,curules\n81,5\n"));
comprobar('faltan columnas', $l['filas'] === [] && str_contains($l['errores'][0] ?? '', 'Faltan columnas'));
$l = $servicio->leerCsv($escribir($cab . "81,91001,Otro,concejo,15,x\n"));
comprobar('un municipio de otro departamento se rechaza', $l['filas'] === [] && count($l['errores']) === 1);
$l = $servicio->leerCsv($base . '/no-existe.csv');
comprobar('archivo inexistente', $l['filas'] === [] && count($l['errores']) === 1);

echo "=== 3. Datos de prueba ===\n";

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'precount_aggregate_totales', 'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'listas', 'election_positions', 'elections',
    'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$arauca = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$bogota = Departamento::create(['codigo' => '11', 'nombre' => 'Bogota D.C.', 'region' => 'Andina']);
$munis = [];

foreach (['81001' => 'Arauca', '81065' => 'Arauquita', '81220' => 'Cravo Norte', '81300' => 'Fortul', '81591' => 'Puerto Rondón', '81736' => 'Saravena', '81794' => 'Tame'] as $codigo => $nombre) {
    $codigo = (string) $codigo;
    $munis[$codigo] = Municipio::create([
        'codigo' => $codigo, 'codigo_departamento' => '81', 'codigo_municipio' => substr($codigo, 2),
        'nombre' => $nombre, 'departamento_id' => $arauca->getKey(), 'tipo' => 'municipio',
    ]);
}

// Poblacion: Arauca coincide con la Ley 136 (15 concejales); Tame no (8.000 hab. => 9, el CSV trae 13).
$db->affectingStatement('UPDATE `municipios` SET `poblacion` = 90000 WHERE `codigo` = ?', ['81001']);
$db->affectingStatement('UPDATE `municipios` SET `poblacion` = 8000 WHERE `codigo` = ?', ['81794']);

$muniBogota = Municipio::create([
    'codigo' => '11001', 'codigo_departamento' => '11', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $bogota->getKey(), 'tipo' => 'distrito',
]);
$puesto = PuestoVotacion::create([
    'codigo' => 'P1', 'municipio_id' => $munis['81001']->getKey(), 'nombre' => 'Puesto 1', 'direccion' => 'Calle 1', 'numero_mesas' => 2,
]);
$mesa = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 20000]);

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales 2027 (Arauca)', 'activa' => true]);
$otra = Election::create(['year' => 2031, 'tipo' => 'territorial', 'fecha' => '2031-10-26', 'nombre' => 'Otra eleccion', 'activa' => false]);
$svc = new EleccionService();
$cargo = static fn (Election $e, array $d): ElectionPosition => $svc->crearCargo($e, $d);

$concejoArauca = $cargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'Concejo de Arauca', 'nivel' => 'municipal', 'municipio_id' => $munis['81001']->getKey()]);
$concejoTame = $cargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'Concejo de Tame', 'nivel' => 'municipal', 'municipio_id' => $munis['81794']->getKey()]);
$asamblea = $cargo($eleccion, ['tipo' => 'asamblea', 'nombre' => 'Asamblea de Arauca', 'nivel' => 'departamental', 'departamento_id' => $arauca->getKey()]);
$alcaldia = $cargo($eleccion, ['tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal', 'municipio_id' => $munis['81001']->getKey()]);
$concejoBogota = $cargo($eleccion, ['tipo' => 'concejo', 'nombre' => 'Concejo de Bogota', 'nivel' => 'municipal', 'municipio_id' => $muniBogota->getKey()]);
$concejoOtra = $cargo($otra, ['tipo' => 'concejo', 'nombre' => 'Concejo de Arauca (otra)', 'nivel' => 'municipal', 'municipio_id' => $munis['81001']->getKey()]);

$fila = static fn (ElectionPosition $c): array => $db->selectOne('SELECT `curules`, `tipo_eleccion` FROM `election_positions` WHERE `id` = ?', [(int) $c->getKey()]);
$auditorias = static fn (): int => (int) $db->selectOne("SELECT COUNT(*) AS n FROM `auditoria` WHERE `accion` = 'cargo.curules_configuradas'")['n'];

$correr = static function (array $opciones) use ($csv): array {
    $out = [];
    $err = [];
    $codigo = (new ConfiguradorCurulesCli())->ejecutar($opciones, $csv, static function (string $x) use (&$out): void {
        $out[] = $x;
    }, static function (string $x) use (&$err): void {
        $err[] = $x;
    });

    return ['codigo' => $codigo, 'salida' => implode("\n", $out), 'errores' => implode("\n", $err)];
};

echo "=== 4. --simular no escribe ===\n";

$auditoriasAntes = $auditorias();
$sim = $correr(['simular' => true]);
comprobar('termina bien y dice que es una simulacion', $sim['codigo'] === 0 && str_contains($sim['salida'], '[SIMULACION'), $sim['salida'] . $sim['errores']);
comprobar('muestra lo que cambiaria (3 cargos)', substr_count($sim['salida'], 'CAMBIARIA') === 3 && str_contains($sim['salida'], 'Cargos que cambiarian: 3.'), $sim['salida']);
comprobar('no cambia ningun cargo ni escribe auditoria', $fila($concejoArauca)['curules'] === null && $fila($asamblea)['curules'] === null && $fila($concejoTame)['curules'] === null && $auditorias() === $auditoriasAntes);

echo "=== 5. Aplicar sobre la eleccion activa ===\n";

$real = $correr([]);
comprobar('termina bien', $real['codigo'] === 0, $real['salida'] . $real['errores']);
$fa = $fila($concejoArauca);
comprobar('concejo de Arauca: 15 curules y corporacion', (int) $fa['curules'] === 15 && $fa['tipo_eleccion'] === 'corporacion', json_encode($fa));
comprobar('concejo de Tame: 13 curules', (int) $fila($concejoTame)['curules'] === 13);
$fs = $fila($asamblea);
comprobar('asamblea de Arauca: 11 curules y corporacion', (int) $fs['curules'] === 11 && $fs['tipo_eleccion'] === 'corporacion', json_encode($fs));
comprobar('la alcaldia no se toca', $fila($alcaldia)['curules'] === null && $fila($alcaldia)['tipo_eleccion'] === null);
comprobar('el concejo de Bogota (fuera del CSV) no se toca', $fila($concejoBogota)['curules'] === null);
comprobar('otra eleccion no se toca', $fila($concejoOtra)['curules'] === null);
comprobar('informa los 5 municipios del CSV sin cargo en la eleccion', substr_count($real['salida'], 'NO ENCONTRADO') === 5, $real['salida']);
comprobar('informa los cargos de concejo/asamblea sin curules (Bogota)', str_contains($real['salida'], 'SIN curules configuradas') && str_contains($real['salida'], 'Concejo de Bogota') && !str_contains($real['salida'], '- #' . $concejoArauca->getKey()), $real['salida']);
comprobar('la auditoria registra los 3 cambios', $auditorias() === $auditoriasAntes + 3);
$audit = $db->selectOne("SELECT `datos` FROM `auditoria` WHERE `accion` = 'cargo.curules_configuradas' AND `entidad_id` = ?", [(int) $concejoArauca->getKey()]);
$datosAud = json_decode((string) ($audit['datos'] ?? ''), true);
comprobar('la auditoria guarda antes, despues y la fuente', is_array($datosAud) && $datosAud['curules_antes'] === null && $datosAud['curules'] === 15 && str_contains((string) $datosAud['fuente'], 'campaña'), json_encode($datosAud));
comprobar('aviso Ley 136 para Tame (8.000 hab. => 9, el CSV trae 13) y ninguno para Arauca', str_contains($real['salida'], 'AVISO') && str_contains($real['salida'], 'Tame') && !str_contains($real['salida'], 'AVISO  Aviso informativo: Arauca '), $real['salida']);
comprobar('Ley 136: 2 concejos comparados y 5 sin poblacion omitidos', str_contains($real['salida'], 'comparados 2 concejo(s)') && str_contains($real['salida'], '5 sin poblacion'), $real['salida']);

echo "=== 6. Idempotencia ===\n";

$auditoriasAntes = $auditorias();
$otraVez = $correr(['eleccion' => (string) $eleccion->getKey()]);
comprobar('segunda corrida: sin cambios', $otraVez['codigo'] === 0 && str_contains($otraVez['salida'], 'No hay nada que cambiar') && substr_count($otraVez['salida'], 'SIN CAMBIOS') === 3, $otraVez['salida']);
comprobar('no escribe auditoria ni cambia valores', $auditorias() === $auditoriasAntes && (int) $fila($concejoArauca)['curules'] === 15);

// Un valor distinto se corrige y se audita.
$db->affectingStatement('UPDATE `election_positions` SET `curules` = 9 WHERE `id` = ?', [(int) $concejoArauca->getKey()]);
$corrige = $correr([]);
comprobar('un valor distinto se corrige a 15 y se audita', (int) $fila($concejoArauca)['curules'] === 15 && $auditorias() === $auditoriasAntes + 1, $corrige['salida']);

echo "=== 7. Errores de uso ===\n";

$noExiste = $correr(['eleccion' => '999999']);
comprobar('eleccion inexistente: codigo 1', $noExiste['codigo'] === 1 && str_contains($noExiste['errores'], 'No existe la eleccion'));
$mal = $correr(['eleccion' => 'abc']);
comprobar('--eleccion no numerico: codigo 2', $mal['codigo'] === 2);
$malCsv = $correr(['archivo' => $escribir($cab . "81,81001,Arauca,concejo,0,x\n")]);
comprobar('CSV invalido: codigo 1 y no escribe', $malCsv['codigo'] === 1 && (int) $fila($concejoArauca)['curules'] === 15);
$otroNombre = $correr(['archivo' => $escribir($cab . "81,81001,Villavicencio,concejo,15,x\n")]);
comprobar('un nombre que no coincide con el DANE avisa y usa el codigo', $otroNombre['codigo'] === 0 && str_contains($otroNombre['salida'], 'se usa el codigo DANE'), $otroNombre['salida']);
$db->affectingStatement('UPDATE `elections` SET `activa` = 0');
$sinActiva = $correr([]);
comprobar('sin eleccion activa y sin --eleccion: codigo 1', $sinActiva['codigo'] === 1 && str_contains($sinActiva['errores'], 'No hay una eleccion activa'));
$db->affectingStatement('UPDATE `elections` SET `activa` = 1 WHERE `id` = ?', [(int) $eleccion->getKey()]);
@unlink($tmp);

comprobar('Ley 136: rangos de poblacion', array_map([ConfiguradorCurules::class, 'concejalesLey136'], [5000, 5001, 10001, 20001, 50001, 100001, 250001, 1000000, 1000001]) === [7, 9, 11, 13, 15, 17, 19, 19, 21]);

echo "=== 8. El tablero reparte el concejo de Arauca con 15 curules ===\n";

$rolCoord = Role::where('name', 'coordinador')->first();
$coord = User::create([
    'email' => 'coord@curules.test', 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'U', 'last_name' => 'T',
    'document_type' => 'CC', 'document_number' => '8100000001', 'role_id' => $rolCoord->getKey(), 'is_active' => true,
]);
$cab = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($coord, 'prueba')];

$votosLogo = ['Partido A' => 6100, 'Partido B' => 3000, 'Partido C' => 800, 'Partido D' => 100];
$resultados = [];
$suma = 200; // blanco

foreach (array_keys($votosLogo) as $i => $nombre) {
    $lista = $svc->crearLista($concejoArauca, ['numero' => (string) ($i + 1), 'nombre' => $nombre, 'tipo' => 'cerrada']);
    $logo = $db->selectOne("SELECT `id` FROM `candidates` WHERE `lista_id` = ? AND `tipo` = 'agrupacion'", [(int) $lista->getKey()]);
    $resultados[] = ['candidate_id' => (int) $logo['id'], 'votos' => $votosLogo[$nombre]];
    $suma += $votosLogo[$nombre];
}

$envio = $app->handle(Request::create('POST', '/api/internal/preconteo/acta', [], [
    'polling_table_id' => (int) $mesa->getKey(), 'election_position_id' => (int) $concejoArauca->getKey(),
    'total_sufragantes' => $suma, 'votos_blanco' => 200, 'votos_nulos' => 0, 'votos_no_marcados' => 0, 'resultados' => $resultados,
], $cab));
$idActa = (int) ($envio->decoded()['data']['record_id'] ?? 0);
$valida = $app->handle(Request::create('POST', '/api/internal/preconteo/acta/' . $idActa . '/validar', [], ['accion' => 'VALIDAR'], $cab));
comprobar('acta del concejo enviada y validada', $envio->status() === 201 && $valida->status() === 200, $envio->status() . ' ' . $valida->status() . ' ' . $envio->content());

$r = (new ResultadosPreconteoService())->instantanea((int) $concejoArauca->getKey(), 'MUNICIPIO', (int) $munis['81001']->getKey());
$rep = $r['reparto'] ?? null;
comprobar('el tablero calcula el reparto (con curules configuradas)', is_array($rep), json_encode($r['reparto_motivo'] ?? null));
comprobar('metodo cifra repartidora', ($rep['metodo'] ?? null) === 'cifra_repartidora');
$curulesRep = array_sum(array_map(static fn (array $l): int => (int) $l['curules_firmes'], $rep['listas'] ?? []));
comprobar('reparte exactamente 15 curules', $curulesRep === 15 && ($rep['curules'] ?? null) === 15, json_encode([$curulesRep, $rep['curules'] ?? null]));
$votosValidos = (float) ($rep['votos_validos'] ?? 0);
comprobar('cociente = votos validos / 15 y umbral = 50 % del cociente', abs((float) ($rep['cociente'] ?? 0) - $votosValidos / 15) < 0.001 && abs((float) ($rep['umbral'] ?? 0) - $votosValidos / 30) < 0.001, json_encode([$votosValidos, $rep['cociente'] ?? null, $rep['umbral'] ?? null]));
$porLista = array_column($rep['listas'] ?? [], 'curules_firmes', 'nombre');
comprobar('reparto A=10, B=4, C=1 y D=0 (100 votos, bajo el umbral del 50 % del cociente)', $porLista === ['Partido A' => 10, 'Partido B' => 4, 'Partido C' => 1, 'Partido D' => 0], json_encode($porLista));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
