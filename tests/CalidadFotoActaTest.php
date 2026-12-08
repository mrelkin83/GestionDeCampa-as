<?php

declare(strict_types=1);

/**
 * Calidad de las fotos de celular del E-14 (Fase F1), lado servidor.
 *
 * Parte A: CalidadFotoActa con imagenes generadas por GD (nitida, borrosa, oscura, quemada,
 * pequena, apaisada, escaneo limpio), la clasificacion pura, los umbrales configurables y que
 * los umbrales por defecto coincidan con los del JavaScript de la PWA.
 * Parte B: PrecountController::storeActa acepta con y sin `calidad_fotos`; guarda el resultado en
 * precount_evidence.calidad_foto; alerta FOTO_BAJA_CALIDAD (WARNING) cuando el servidor calcula
 * 'mala' aunque el cliente diga 'ok'; alerta FOTO_RECHAZADA_FORZADA (CRITICAL, deja el acta
 * observada) para la foto enviada por excepcion; y un fallo del analisis NUNCA rompe el envio.
 * Ninguna prueba llama a la IA.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Controllers\Api\PrecountController;
use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Request;
use App\Core\Response;
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountEvidence;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\E14\CalidadFotoActa;
use App\Services\E14\CalidadFotoEnvio;
use App\Services\E14\PoliticaLecturaIa;

$app = App::boot($base);
$db = Database::connection();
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
// Generador de "actas" sinteticas
// ---------------------------------------------------------------------

/** Hoja blanca con renglones de "texto" (rectangulos negros pequenos), determinista. */
function actaSintetica(int $w, int $h, int $fondo = 250, int $tinta = 15): GdImage
{
    mt_srand(77);
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, $fondo, $fondo, $fondo));
    $negro = imagecolorallocate($img, $tinta, $tinta, $tinta);

    for ($y = 20; $y < $h - 20; $y += 18) {
        $x = 20;

        while ($x < $w - 40) {
            $ancho = mt_rand(2, 9);
            imagefilledrectangle($img, $x, $y, $x + $ancho, $y + mt_rand(6, 10), $negro);
            $x += $ancho + mt_rand(2, 8);
        }
    }

    return $img;
}

function comoJpeg(GdImage $img, int $calidad = 85): string
{
    ob_start();
    imagejpeg($img, null, $calidad);

    return (string) ob_get_clean();
}

/** Desenfoque fuerte: gaussiano repetido a media resolucion y vuelta a ampliar. */
function desenfocada(GdImage $img): GdImage
{
    $w = imagesx($img);
    $h = imagesy($img);
    $mitad = imagescale($img, intdiv($w, 2), intdiv($h, 2), IMG_BILINEAR_FIXED);

    for ($i = 0; $i < 30; ++$i) {
        imagefilter($mitad, IMG_FILTER_GAUSSIAN_BLUR);
    }

    $grande = imagecreatetruecolor($w, $h);
    imagecopyresampled($grande, $mitad, 0, 0, 0, 0, $w, $h, imagesx($mitad), imagesy($mitad));

    return $grande;
}

function oscurecida(GdImage $img, float $perdida): GdImage
{
    imagealphablending($img, true);
    imagefilledrectangle($img, 0, 0, imagesx($img), imagesy($img), imagecolorallocatealpha($img, 0, 0, 0, (int) round(127 * (1.0 - $perdida))));

    return $img;
}

$evaluador = new CalidadFotoActa();

echo "=== A. CalidadFotoActa con imagenes de GD ===\n";

$nitida = $evaluador->evaluar(comoJpeg(actaSintetica(900, 1500)));
comprobar('acta nitida: nivel ok', ($nitida['nivel'] ?? null) === 'ok', json_encode($nitida));
comprobar('devuelve las metricas', isset($nitida['metricas']['nitidez'], $nitida['metricas']['brillo'], $nitida['metricas']['contraste'], $nitida['metricas']['lado_corto'], $nitida['metricas']['aspecto']));

$borrosa = $evaluador->evaluar(comoJpeg(desenfocada(actaSintetica(900, 1500))));
comprobar('acta borrosa: mala por borrosa', ($borrosa['nivel'] ?? null) === 'mala' && in_array('borrosa', $borrosa['motivos'] ?? [], true), json_encode($borrosa));

$oscura = $evaluador->evaluar(comoJpeg(oscurecida(actaSintetica(900, 1500), 0.88)));
comprobar('acta oscura: mala por oscura', ($oscura['nivel'] ?? null) === 'mala' && in_array('oscura', $oscura['motivos'] ?? [], true), json_encode($oscura));

$quemada = $evaluador->evaluar(comoJpeg(actaSintetica(900, 1500, 255, 238)));
comprobar('acta quemada (texto lavado): mala por sobreexpuesta', ($quemada['nivel'] ?? null) === 'mala' && in_array('sobreexpuesta', $quemada['motivos'] ?? [], true), json_encode($quemada));

$pequena = $evaluador->evaluar(comoJpeg(actaSintetica(450, 750)));
comprobar('foto de 450 px de lado corto: mala por resolucion', ($pequena['nivel'] ?? null) === 'mala' && in_array('resolucion_baja', $pequena['motivos'] ?? [], true), json_encode($pequena));

$apaisada = $evaluador->evaluar(comoJpeg(actaSintetica(1500, 900)));
comprobar('foto muy apaisada (1.67): mala', ($apaisada['nivel'] ?? null) === 'mala' && in_array('apaisada', $apaisada['motivos'] ?? [], true), json_encode($apaisada));

$algoApaisada = $evaluador->evaluar(comoJpeg(actaSintetica(1300, 1000)));
comprobar('foto algo apaisada (1.3): aviso, no mala', ($algoApaisada['nivel'] ?? null) === 'aviso' && in_array('apaisada', $algoApaisada['motivos'] ?? [], true), json_encode($algoApaisada));

$escaneo = $evaluador->evaluar((string) (function (): string {
    ob_start();
    imagepng(actaSintetica(870, 2600, 255, 0));

    return (string) ob_get_clean();
})());
comprobar('escaneo limpio de 870 x 2600 (formato del banco): no sale mala', ($escaneo['nivel'] ?? 'x') !== 'mala', json_encode($escaneo));

comprobar('contenido que no es imagen: null, sin excepcion', $evaluador->evaluar('esto no es una imagen') === null);

echo "=== A2. Clasificacion pura y umbrales ===\n";

$u = CalidadFotoActa::UMBRALES;
$sana = ['lado_corto' => 3000, 'brillo' => 150, 'p95' => 250, 'contraste' => 70, 'nitidez' => 1500, 'aspecto' => 0.75];
comprobar('metricas sanas: ok y sin motivos', CalidadFotoActa::clasificar($sana, $u)['nivel'] === 'ok' && CalidadFotoActa::clasificar($sana, $u)['motivos'] === []);
$aviso = CalidadFotoActa::clasificar(['nitidez' => 200] + $sana, $u);
comprobar('nitidez entre los dos umbrales: aviso', $aviso['nivel'] === 'aviso' && $aviso['motivos'] === ['borrosa']);
$dos = CalidadFotoActa::clasificar(['nitidez' => 50, 'p95' => 40] + $sana, $u);
comprobar('varios motivos: mala con todos (mala primero)', $dos['nivel'] === 'mala' && in_array('borrosa', $dos['motivos'], true) && in_array('oscura', $dos['motivos'], true));
comprobar('una mesa oscura en el encuadre no cuenta como foto oscura (brillo medio bajo, p95 alto)', CalidadFotoActa::clasificar(['brillo' => 60] + $sana, $u)['nivel'] === 'ok');

Config::set('calidad_foto', ['nitidez_malo' => 5000, 'no_existe' => 1, 'aspecto_malo' => 'texto']);
$sobrescritos = CalidadFotoActa::umbrales();
comprobar('config/calidad_foto.php sobrescribe un umbral conocido', $sobrescritos['nitidez_malo'] === 5000);
comprobar('ignora claves desconocidas y valores no numericos', !isset($sobrescritos['no_existe']) && $sobrescritos['aspecto_malo'] === CalidadFotoActa::UMBRALES['aspecto_malo']);
Config::set('calidad_foto', []);

$js = (string) file_get_contents($base . '/assets/js/testigos-calidad-foto.js');
preg_match('/var UMBRALES = \{(.*?)\};/s', $js, $bloque);
preg_match_all('/(\w+):\s*([0-9.]+)/', $bloque[1] ?? '', $pares, PREG_SET_ORDER);
$umbralesJs = [];

foreach ($pares as $par) {
    $umbralesJs[$par[1]] = (float) $par[2];
}

$distintos = [];

foreach (CalidadFotoActa::UMBRALES as $clave => $valor) {
    if (!isset($umbralesJs[$clave]) || abs($umbralesJs[$clave] - (float) $valor) > 1e-9) {
        $distintos[] = $clave;
    }
}

comprobar('los umbrales por defecto del servidor y del JavaScript coinciden', $distintos === [] && count($umbralesJs) === count(CalidadFotoActa::UMBRALES), implode(',', $distintos));

echo "=== B. Datos para storeActa ===\n";

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections',
    'jobs', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users',
    'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

$depto = Departamento::create(['codigo' => '25', 'nombre' => 'Cundinamarca', 'region' => 'Andina']);
$municipio = Municipio::create([
    'codigo' => '25001', 'codigo_departamento' => '25', 'codigo_municipio' => '001',
    'nombre' => 'Bogota D.C.', 'departamento_id' => $depto->getKey(), 'tipo' => 'distrito',
]);
$puesto = PuestoVotacion::create([
    'codigo' => 'PV-001', 'municipio_id' => $municipio->getKey(),
    'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 8,
]);
$mesas = [];

foreach (range(1, 8) as $n) {
    $mesas[$n] = Mesa::create(['numero' => str_pad((string) $n, 3, '0', STR_PAD_LEFT), 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
}

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales 2027', 'activa' => true]);
$alcaldia = ElectionPosition::create(['election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia', 'nivel' => 'municipal']);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno', 'numero_tarjeton' => '02', 'activo' => true]);

$rolTestigo = Role::where('name', 'testigo')->first();
$testigo = User::create([
    'email' => 'testigo-calidad@plataforma.test', 'password' => Hash::make('ClaveSegura123'),
    'first_name' => 'Nombre', 'last_name' => 'Apellido', 'document_type' => 'CC', 'document_number' => '3333333333',
    'role_id' => $rolTestigo->getKey(), 'is_active' => true,
]);
$cargoCampana = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana C', 'slug' => 'campana-c', 'cargo_electoral_id' => $cargoCampana->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'Candidata', 'estado' => 'activa',
]);
$testigo->campanas()->attach($campana->getKey(), ['role_id' => $rolTestigo->getKey(), 'is_active' => 1]);
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => null, 'tipo' => 'principal', 'is_active' => true,
]);

$buenaB64 = base64_encode(comoJpeg(actaSintetica(900, 1500)));
$malaB64 = base64_encode(comoJpeg(oscurecida(actaSintetica(900, 1500), 0.88)));

/** Acta coherente (200 + 150 + 30 + 20 = 400) en la mesa $n con las imagenes y calidad dadas. */
function cuerpoActa(int $n, array $imagenes, ?array $calidad = null): array
{
    global $mesas, $alcaldia, $candA, $candB;

    $cuerpo = [
        'polling_table_id' => $mesas[$n]->getKey(),
        'election_position_id' => $alcaldia->getKey(),
        'total_sufragantes' => 400,
        'votos_nulos' => 30,
        'votos_no_marcados' => 20,
        'resultados' => [
            ['candidate_id' => $candA->getKey(), 'votos' => 200],
            ['candidate_id' => $candB->getKey(), 'votos' => 150],
        ],
        'imagenes_acta' => $imagenes,
    ];

    if ($calidad !== null) {
        $cuerpo['calidad_fotos'] = $calidad;
    }

    return $cuerpo;
}

/** Envia por el controlador (con el analizador dado) como lo haria el router. */
function enviar(array $cuerpo, ?CalidadFotoEnvio $analizador = null): Response
{
    global $testigo;

    $peticion = Request::create('POST', '/api/internal/preconteo/acta', [], $cuerpo, ['Accept' => 'application/json', 'Content-Type' => 'application/json']);
    $peticion->setUser($testigo);
    $controlador = $analizador === null ? new PrecountController() : new PrecountController(calidadFotos: $analizador);

    return $controlador->storeActa($peticion);
}

function alertasDe(int $recordId, string $tipo): array
{
    return PrecountValidation::where('precount_validations.precount_record_id', '=', $recordId)
        ->where('precount_validations.tipo', '=', $tipo)->get();
}

function evidenciasDe(int $recordId): array
{
    return PrecountEvidence::where('precount_evidence.precount_record_id', '=', $recordId)->get();
}

echo "=== B1. Acta con foto buena, con y sin calidad_fotos ===\n";

$sinCampo = enviar(cuerpoActa(1, [$buenaB64]));
$id1 = (int) ($sinCampo->decoded()['data']['record_id'] ?? 0);
comprobar('un envio SIN calidad_fotos (cliente viejo) se acepta con 201', $sinCampo->status() === 201, $sinCampo->content());
$ev1 = evidenciasDe($id1)[0] ?? null;
$cal1 = $ev1?->getAttribute('calidad_foto');
comprobar('el servidor guarda su propia evaluacion de la foto', is_array($cal1) && ($cal1['servidor']['nivel'] ?? null) === 'ok' && array_key_exists('cliente', $cal1) && $cal1['cliente'] === null, json_encode($cal1));
comprobar('foto buena: ninguna alerta de calidad', alertasDe($id1, 'FOTO_BAJA_CALIDAD') === [] && alertasDe($id1, 'FOTO_RECHAZADA_FORZADA') === []);

$clienteOk = ['version' => 1, 'nivel' => 'aviso', 'motivos' => ['borrosa', 'inventado'], 'metricas' => ['nitidez' => 250.5, 'extra' => 9]];
$conCampo = enviar(cuerpoActa(2, [$buenaB64], [$clienteOk]));
$id2 = (int) ($conCampo->decoded()['data']['record_id'] ?? 0);
comprobar('un envio CON calidad_fotos tambien responde 201', $conCampo->status() === 201, $conCampo->content());
$cal2 = (evidenciasDe($id2)[0] ?? null)?->getAttribute('calidad_foto');
comprobar('guarda lo que declaro el cliente, saneado (sin motivos ni metricas inventados)', is_array($cal2)
    && ($cal2['cliente']['nivel'] ?? null) === 'aviso'
    && ($cal2['cliente']['motivos'] ?? null) === ['borrosa']
    && array_keys($cal2['cliente']['metricas'] ?? []) === ['nitidez']
    && ($cal2['cliente']['forzada'] ?? null) === false, json_encode($cal2));

$basura = enviar(cuerpoActa(3, [$buenaB64], ['esto no es un objeto']));
comprobar('calidad_fotos malformado: se ignora y el acta se acepta', $basura->status() === 201, $basura->content());
$basura2 = enviar(cuerpoActa(3, [$buenaB64], [['nivel' => 'excelente', 'forzada' => 'si']]));
comprobar('un nivel desconocido se descarta (no se guarda cliente)', $basura2->status() === 201
    && (static function () use ($basura2): bool {
        $c = (evidenciasDe((int) $basura2->decoded()['data']['record_id'])[0] ?? null)?->getAttribute('calidad_foto');

        return is_array($c) && array_key_exists('cliente', $c) && $c['cliente'] === null;
    })());

echo "=== B2. Foto mala: alerta WARNING, el acta se recibe ===\n";

$clienteDiceOk = ['version' => 1, 'nivel' => 'ok', 'motivos' => [], 'metricas' => []];
$mala = enviar(cuerpoActa(4, [$malaB64], [$clienteDiceOk]));
$id4 = (int) ($mala->decoded()['data']['record_id'] ?? 0);
comprobar('una foto mala NO se rechaza en el servidor: 201', $mala->status() === 201, $mala->content());
comprobar('la evidencia se guarda igual', count(evidenciasDe($id4)) === 1);
$alerta4 = alertasDe($id4, 'FOTO_BAJA_CALIDAD');
comprobar('crea la alerta FOTO_BAJA_CALIDAD con severidad WARNING', count($alerta4) === 1 && $alerta4[0]->getAttribute('severidad') === 'WARNING', json_encode(array_map(static fn ($a) => $a->toArray(), $alerta4)));
comprobar('aunque el cliente diga ok (cliente viejo o manipulado), alerta y lo anota', count($alerta4) === 1 && str_contains((string) $alerta4[0]->getAttribute('mensaje'), 'no la rechaz'));
comprobar('el mensaje trae el motivo concreto', count($alerta4) === 1 && str_contains((string) $alerta4[0]->getAttribute('mensaje'), 'muy oscura'));
comprobar('WARNING no deja el acta observada', ($mala->decoded()['data']['estado'] ?? null) === PrecountRecord::ESTADO_REPORTADA, json_encode($mala->decoded()['data']['estado'] ?? null));

$sinCliente = enviar(cuerpoActa(5, [$malaB64]));
$alerta5 = alertasDe((int) ($sinCliente->decoded()['data']['record_id'] ?? 0), 'FOTO_BAJA_CALIDAD');
comprobar('foto mala sin calidad_fotos: alerta tambien', count($alerta5) === 1 && str_contains((string) $alerta5[0]->getAttribute('mensaje'), 'no informó'));

$mixta = enviar(cuerpoActa(6, [$malaB64, $buenaB64]));
comprobar('si el acta trae otra foto buena, no hay alerta de calidad', alertasDe((int) ($mixta->decoded()['data']['record_id'] ?? 0), 'FOTO_BAJA_CALIDAD') === []);

echo "=== B3. Foto rechazada enviada por excepcion: alerta CRITICAL ===\n";

$forzada = ['version' => 1, 'nivel' => 'mala', 'motivos' => ['borrosa'], 'metricas' => ['nitidez' => 40], 'forzada' => true, 'intentos' => 3];
$exc = enviar(cuerpoActa(7, [$malaB64], [$forzada]));
$id7 = (int) ($exc->decoded()['data']['record_id'] ?? 0);
comprobar('la foto forzada se recibe (201): la evidencia nunca se pierde', $exc->status() === 201, $exc->content());
$alerta7 = alertasDe($id7, 'FOTO_RECHAZADA_FORZADA');
comprobar('crea FOTO_RECHAZADA_FORZADA con severidad CRITICAL', count($alerta7) === 1 && $alerta7[0]->getAttribute('severidad') === 'CRITICAL');
comprobar('el mensaje es el pedido y trae intentos y motivo', count($alerta7) === 1
    && str_contains((string) $alerta7[0]->getAttribute('mensaje'), 'Foto rechazada por calidad enviada por excepción')
    && str_contains((string) $alerta7[0]->getAttribute('mensaje'), '3')
    && str_contains((string) $alerta7[0]->getAttribute('mensaje'), 'muy oscura'), (string) ($alerta7[0]?->getAttribute('mensaje')));
comprobar('no duplica con la alerta WARNING', alertasDe($id7, 'FOTO_BAJA_CALIDAD') === []);
comprobar('la alerta critica deja el acta OBSERVADA (el coordinador pide otra foto)', ($exc->decoded()['data']['estado'] ?? null) === PrecountRecord::ESTADO_OBSERVADA, json_encode($exc->decoded()['data']['estado'] ?? null));
comprobar('la respuesta incluye la alerta', in_array('FOTO_RECHAZADA_FORZADA', array_column($exc->decoded()['data']['alertas'] ?? [], 'tipo'), true));

echo "=== B4. Un fallo del analisis nunca rompe el envio ===\n";

$roto = new CalidadFotoEnvio(static function (string $crudo): ?array {
    throw new RuntimeException('GD se cayo');
});
$conFallo = enviar(cuerpoActa(8, [$buenaB64], [$clienteDiceOk]), $roto);
$id8 = (int) ($conFallo->decoded()['data']['record_id'] ?? 0);
comprobar('si el analizador lanza una excepcion, el acta se acepta (201)', $conFallo->status() === 201, $conFallo->content());
comprobar('la foto se guarda igual y no hay alerta de calidad', count(evidenciasDe($id8)) === 1 && alertasDe($id8, 'FOTO_BAJA_CALIDAD') === []);
$cal8 = (evidenciasDe($id8)[0] ?? null)?->getAttribute('calidad_foto');
comprobar('queda lo que declaro el cliente aunque el servidor no pudo evaluar', is_array($cal8) && array_key_exists('servidor', $cal8) && $cal8['servidor'] === null && ($cal8['cliente']['nivel'] ?? null) === 'ok', json_encode($cal8));

$devuelveNull = new CalidadFotoEnvio(static fn (string $crudo): ?array => null);
$analizado = $devuelveNull->analizar([0 => $buenaB64], null, static fn (string $b): ?string => base64_decode($b));
comprobar('un analizador sin resultado deja servidor=null', $analizado[0]['servidor'] === null && $analizado[0]['cliente'] === null);
comprobar('una foto que no se decodifica no tumba el analisis', (new CalidadFotoEnvio())->analizar([0 => 'zzz'], null, static fn (string $b): ?string => null)[0]['servidor'] === null);

echo "=== B5. Politica de lectura: la foto mala es senal de riesgo ===\n";

$politica = new PoliticaLecturaIa();
$senalesMala = $politica->senalesDeRiesgo(PrecountRecord::find($id4));
comprobar("acta con FOTO_BAJA_CALIDAD: senal 'foto_mala'", in_array('foto_mala', $senalesMala, true), json_encode($senalesMala));
$senalesBuena = $politica->senalesDeRiesgo(PrecountRecord::find($id1));
comprobar("acta con foto buena: sin senal 'foto_mala'", !in_array('foto_mala', $senalesBuena, true), json_encode($senalesBuena));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
