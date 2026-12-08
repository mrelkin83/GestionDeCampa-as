<?php

declare(strict_types=1);

/**
 * Prueba de la Fase G5: autenticidad del E-14 (anti-fraude) en el preconteo.
 *
 * Lectura del QR sobre actas reales de Arauca 2023 (tests/fixtures/e14 y
 * e14-control, fuera de git: si no estan en disco esas partes se omiten con
 * aviso), huella perceptual, alertas de autenticidad, cotejo con el E-14
 * publicado, cola de trabajos, exposicion de las alertas y adjuntar fotos a
 * una novedad ya registrada.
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
use App\Core\Queue;
use App\Core\Request;
use App\Core\Response;
use App\Core\Session;
use App\Core\Worker;
use App\Models\Campana;
use App\Models\Candidato;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Election;
use App\Models\ElectionPosition;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\Autenticidad\AutenticidadService;
use App\Services\Autenticidad\CodigosE14Service;
use App\Services\Autenticidad\CotejoOficialService;
use App\Services\Autenticidad\HuellaImagen;

$app = App::boot($base);
$db = Database::connection();
Config::set('app.env', 'local');

// Las fotos de esta prueba van a un directorio temporal, no a storage/.
$directorioActas = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'actas-g5-test-' . bin2hex(random_bytes(4));
mkdir($directorioActas, 0775, true);
Config::set('app.actas_path', $directorioActas);
Config::set('app.novedades_path', $directorioActas . DIRECTORY_SEPARATOR . 'novedades');

register_shutdown_function(static function () use ($directorioActas): void {
    foreach (array_merge(glob($directorioActas . '/novedades/*') ?: [], glob($directorioActas . '/*') ?: []) as $archivo) {
        @unlink($archivo);
    }

    @rmdir($directorioActas . '/novedades');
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

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'e14_oficiales', 'acta_autenticidad', 'novedad_evidencias', 'reclamaciones_mesa', 'incidencias_mesa',
    'precount_aggregate_totales', 'precount_aggregates', 'precount_validations', 'precount_metadata',
    'precount_lecturas_ia', 'precount_evidence', 'precount_votes', 'precount_records',
    'mesa_cargo_status', 'candidates', 'election_positions', 'elections', 'jobs',
    'testigo_importaciones', 'testigo_perfiles', 'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
    'personal_access_tokens', 'users', 'mesas', 'puestos_votacion', 'zonas_electorales', 'municipios', 'departamentos',
] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$db->exec('TRUNCATE TABLE `auditoria`');

// ---------------------------------------------------------------------
// Datos: un municipio de Arauca con codigo de la Registraduria, un puesto con
// coordenadas, muchas mesas y una alcaldia (corporacion ALC)
// ---------------------------------------------------------------------
$depto = Departamento::create(['codigo' => '81', 'nombre' => 'Arauca', 'region' => 'Orinoquia']);
$muni = Municipio::create([
    'codigo' => '81001', 'codigo_departamento' => '81', 'codigo_municipio' => '001',
    'nombre' => 'Arauca', 'departamento_id' => $depto->getKey(), 'tipo' => 'municipio',
]);
$db->affectingStatement("UPDATE municipios SET codigo_registraduria = '40001' WHERE id = ?", [$muni->getKey()]);
$puesto = PuestoVotacion::create([
    'codigo' => '810010101', 'municipio_id' => $muni->getKey(), 'nombre' => 'Colegio A', 'direccion' => 'C1', 'numero_mesas' => 20,
    'latitud' => 7.0888, 'longitud' => -70.7591,
]);

/** @var array<int, Mesa> $mesas */
$mesas = [];

for ($i = 1; $i <= 24; ++$i) {
    $mesas[$i] = Mesa::create(['numero' => sprintf('%03d', $i), 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 300]);
}

$eleccion = Election::create(['year' => 2027, 'tipo' => 'territorial', 'fecha' => '2027-10-24', 'nombre' => 'Territoriales', 'activa' => true]);
$alcaldia = ElectionPosition::create([
    'election_id' => $eleccion->getKey(), 'tipo' => 'alcaldia', 'nombre' => 'Alcaldia de Arauca', 'nivel' => 'municipal',
    'departamento_id' => $depto->getKey(), 'municipio_id' => $muni->getKey(),
]);
$candA = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Ana', 'numero_tarjeton' => '01', 'activo' => true]);
$candB = Candidato::create(['election_position_id' => $alcaldia->getKey(), 'nombre' => 'Bruno', 'numero_tarjeton' => '02', 'activo' => true]);

function usuarioDe(string $rol, string $correo, string $doc): User
{
    return User::create([
        'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N' . $doc, 'last_name' => 'A',
        'document_type' => 'CC', 'document_number' => $doc,
        'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
    ]);
}

$testigo = usuarioDe('testigo', 'g5-testigo@plataforma.test', '5111111111');
$testigoB = usuarioDe('testigo', 'g5-testigob@plataforma.test', '5222222222');
$coord = usuarioDe('coordinador', 'g5-coord@plataforma.test', '5444444444');

$cargoC = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana G5', 'slug' => 'campana-g5', 'cargo_electoral_id' => $cargoC->getKey(),
    'fecha_eleccion' => '2027-10-24', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C', 'estado' => 'activa',
]);
$rolTestigo = Role::where('name', 'testigo')->first();
foreach ([$testigo, $testigoB] as $u) {
    $u->campanas()->attach($campana->getKey(), ['role_id' => $rolTestigo->getKey(), 'is_active' => 1]);
}
// testigo: mesa 1; testigoB: mesa 2.
foreach ([[$testigo, $mesas[1]], [$testigoB, $mesas[2]]] as [$u, $m]) {
    TestigoAsignacion::asignar([
        'campana_id' => $campana->getKey(), 'user_id' => $u->getKey(),
        'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => $m->getKey(), 'tipo' => 'principal', 'is_active' => true,
    ]);
}

$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cab = static fn (User $u): array => $json + ['Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$cabs = ['testigo' => $cab($testigo), 'testigoB' => $cab($testigoB), 'coord' => $cab($coord)];

$llamar = static fn (string $metodo, string $ruta, ?string $quien, array $cuerpo = [], array $query = []): Response => $GLOBALS['app']->handle(
    Request::create($metodo, $ruta, $query, $cuerpo, $quien === null ? $GLOBALS['json'] : $GLOBALS['cabs'][$quien])
);
$cuenta = static fn (string $tabla, string $donde = '1 = 1', array $bind = []): int => (int) $GLOBALS['db']->selectOne(
    "SELECT COUNT(*) AS n FROM {$tabla} WHERE {$donde}",
    $bind
)['n'];
$fila = static fn (string $sql, array $bind = []): ?array => $GLOBALS['db']->selectOne($sql, $bind);
$uuid = static fn (): string => sprintf('%08x-%04x-4%03x-a%03x-%012x', random_int(0, 0xffffffff), random_int(0, 0xffff), random_int(0, 0xfff), random_int(0, 0xfff), random_int(0, 0xffffffffffff));

/** tipo => severidad de las alertas del acta. */
$alertasDe = static fn (int $recordId): array => array_column($GLOBALS['db']->select(
    'SELECT `tipo`, `severidad` FROM `precount_validations` WHERE `precount_record_id` = ?',
    [$recordId]
), 'severidad', 'tipo');
$estadoDe = static fn (int $recordId): string => (string) $GLOBALS['db']->selectOne('SELECT `estado` FROM `precount_records` WHERE `id` = ?', [$recordId])['estado'];

$dataUrl = static fn (string $binario, string $mime = 'image/png'): string => 'data:' . $mime . ';base64,' . base64_encode($binario);
$unPixel = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==', true);

/** PNG distinto por cada n (para probar limites sin repetir foto). */
$pngDistinto = static function (int $n): string {
    $im = imagecreatetruecolor(8 + $n, 8);
    imagefill($im, 0, 0, imagecolorallocate($im, ($n * 40) % 255, ($n * 70) % 255, ($n * 110) % 255));
    ob_start();
    imagepng($im);

    return (string) ob_get_clean();
};

/** JPEG con un bloque EXIF minimo (Model, Software y DateTime de IFD0). */
$jpegConExif = static function (string $imagenBinaria, array $tags): string {
    $im = imagecreatefromstring($imagenBinaria);
    ob_start();
    imagejpeg($im, null, 85);
    $jpeg = (string) ob_get_clean();
    ksort($tags);
    $n = count($tags);
    $desplazamiento = 8 + 2 + $n * 12 + 4;
    $datos = '';
    $ifd = pack('v', $n);

    foreach ($tags as $tag => $valor) {
        $valor .= "\0";
        $largo = strlen($valor);
        $ifd .= pack('vvV', $tag, 2, $largo);

        if ($largo <= 4) {
            $ifd .= str_pad($valor, 4, "\0");
        } else {
            $ifd .= pack('V', $desplazamiento + strlen($datos));
            $datos .= $valor;
        }
    }

    $app1 = "Exif\0\0" . 'II' . pack('v', 42) . pack('V', 8) . $ifd . pack('V', 0) . $datos;

    return substr($jpeg, 0, 2) . "\xFF\xE1" . pack('n', strlen($app1) + 2) . $app1 . substr($jpeg, 2);
};

/** Reescala una imagen a la fraccion indicada (PNG). */
$reescalar = static function (string $binario, float $factor): string {
    $im = imagecreatefromstring($binario);
    $nuevo = imagecreatetruecolor((int) (imagesx($im) * $factor), (int) (imagesy($im) * $factor));
    imagecopyresampled($nuevo, $im, 0, 0, 0, 0, imagesx($nuevo), imagesy($nuevo), imagesx($im), imagesy($im));
    ob_start();
    imagepng($nuevo);

    return (string) ob_get_clean();
};

$subir = static function (int $mesaId, array $imagenes, string $quien = 'coord', array $extra = []) use ($llamar, $alcaldia, $candA, $candB, $uuid): array {
    $r = $llamar('POST', '/api/internal/preconteo/acta', $quien, $extra + [
        'polling_table_id' => $mesaId, 'election_position_id' => $alcaldia->getKey(), 'total_sufragantes' => 100,
        'votos_nulos' => 20, 'votos_no_marcados' => 10, 'uuid_cliente' => $uuid(),
        'resultados' => [['candidate_id' => $candA->getKey(), 'votos' => 60], ['candidate_id' => $candB->getKey(), 'votos' => 10]],
        'imagenes_acta' => $imagenes,
    ]);
    $recordId = (int) ($r->decoded()['data']['record_id'] ?? 0);

    return [
        'status' => $r->status(),
        'record' => $recordId,
        'evidencias' => array_map('intval', array_column($GLOBALS['db']->select(
            'SELECT `id` FROM `precount_evidence` WHERE `precount_record_id` = ? ORDER BY `id`',
            [$recordId]
        ), 'id')),
    ];
};
$correr = static fn (): int => (new Worker())->trabajar(AutenticidadService::COLA);

// Imagenes reales (fuera de git).
$fixtures = glob($base . '/tests/fixtures/e14/*.png') ?: [];
sort($fixtures);
$control = glob($base . '/tests/fixtures/e14-control/*.png') ?: [];
sort($control);
$hayFixtures = count($fixtures) >= 6 && count($control) >= 8;

if (!$hayFixtures) {
    echo "AVISO: faltan las imagenes reales de tests/fixtures/e14 y e14-control (estan fuera de git): se omiten las pruebas que las usan.\n";
}

$leerFixture = static fn (string $ruta): string => (string) file_get_contents($ruta);

// =====================================================================
echo "=== 1. Lectura del QR (CodigosE14Service) ===\n";

$codigos = new CodigosE14Service();

if ($hayFixtures) {
    $leidos = [];

    foreach (array_slice($fixtures, 0, 5) as $ruta) {
        $r = $codigos->leer($leerFixture($ruta));
        $leidos[] = $r;
        comprobar(basename($ruta) . ': QR valido y huella de 32 hex', $r['qr_valido'] === true
            && preg_match('/^[0-9a-f]{32}$/', (string) $r['huella_formulario']) === 1
            && preg_match('/^[0-9a-f]{32}$/', (string) $r['huella_copia']) === 1, json_encode($r));
    }

    comprobar('las huellas de actas distintas son distintas', count(array_unique(array_column($leidos, 'huella_formulario'))) === 5);
    comprobar('el resultado trae estrategia, ms y codigo_barras nulo (pendiente)', $leidos[0]['estrategia'] !== '' && is_int($leidos[0]['ms'])
        && array_key_exists('codigo_barras', $leidos[0]) && $leidos[0]['codigo_barras'] === null);
}

$sinQr = $codigos->leer($unPixel);
comprobar('una imagen sin QR: nada detectado', $sinQr['qr_texto'] === null && $sinQr['qr_valido'] === false && $sinQr['huella_formulario'] === null);
$basura = $codigos->leer('esto no es una imagen');
comprobar('un binario que no es imagen no revienta', $basura['qr_valido'] === false && $basura['estrategia'] === 'imagen_ilegible');

// Dos copias fisicas de la misma mesa: 16 primeros bytes iguales, 16 ultimos distintos.
$formulario = random_bytes(16);
$copiaClaveros = base64_encode($formulario . random_bytes(16));
$copiaDelegados = base64_encode($formulario . random_bytes(16));
[$hfClaveros, $hcClaveros] = CodigosE14Service::huellas($copiaClaveros);
[$hfDelegados, $hcDelegados] = CodigosE14Service::huellas($copiaDelegados);
comprobar('dos copias de la misma mesa: misma huella de formulario y distinta huella de copia', $hfClaveros === $hfDelegados && $hcClaveros !== $hcDelegados && $hfClaveros === bin2hex($formulario));
comprobar('formato oficial: base64 de exactamente 32 bytes', CodigosE14Service::esFormatoOficial($copiaClaveros)
    && !CodigosE14Service::esFormatoOficial('hola mundo') && !CodigosE14Service::esFormatoOficial(base64_encode(random_bytes(31)))
    && !CodigosE14Service::esFormatoOficial(base64_encode(random_bytes(33))) && !CodigosE14Service::esFormatoOficial(''));

// =====================================================================
echo "=== 2. Huella perceptual, EXIF y distancia ===\n";

comprobar('hamming: 0 entre iguales, 8 entre 00 y ff, no comparable con otro largo', HuellaImagen::hamming('abcd', 'abcd') === 0
    && HuellaImagen::hamming('00', 'ff') === 8 && HuellaImagen::hamming('ab', 'abc') === PHP_INT_MAX);
comprobar('distancia haversine: 0 m en el mismo punto y ~111 km por grado de latitud', HuellaImagen::distanciaMetros(7.0, -70.0, 7.0, -70.0) === 0
    && abs(HuellaImagen::distanciaMetros(7.0, -70.0, 8.0, -70.0) - 111195) < 300);
comprobar('dhash de algo que no es imagen: null', HuellaImagen::dhash('no es imagen') === null);

if ($hayFixtures) {
    $original = $leerFixture($fixtures[0]);
    $h0 = (string) HuellaImagen::dhash($original);
    comprobar('dhash de 256 bits en hex (64 caracteres)', preg_match('/^[0-9a-f]{64}$/', $h0) === 1);
    $maximo = (int) Config::get('autenticidad.hamming_max', 8);
    $estable = true;

    foreach ([0.5, 0.7, 1.3] as $factor) {
        $estable = $estable && HuellaImagen::hamming($h0, (string) HuellaImagen::dhash($reescalar($original, $factor))) <= $maximo;
    }

    comprobar('dhash estable ante reescalado (50 %, 70 % y 130 %)', $estable);

    $minimo = PHP_INT_MAX;
    $hashes = array_map(static fn (string $r): string => (string) HuellaImagen::dhash((string) file_get_contents($r)), array_slice($fixtures, 0, 12));

    for ($i = 0; $i < count($hashes); ++$i) {
        for ($j = $i + 1; $j < count($hashes); ++$j) {
            $minimo = min($minimo, HuellaImagen::hamming($hashes[$i], $hashes[$j]));
        }
    }

    comprobar("dhash distinto entre actas distintas (minimo {$minimo} bits, umbral {$maximo})", $minimo > $maximo);
}

$jpegEditado = $jpegConExif($pngDistinto(1), [0x0110 => 'Pixel 8', 0x0131 => 'Adobe Photoshop 24.0', 0x0132 => '2027:10:20 10:00:00']);
$exif = HuellaImagen::exif($jpegEditado);
comprobar('EXIF: lee software, modelo y fecha', $exif['disponible'] && $exif['software'] === 'Adobe Photoshop 24.0'
    && $exif['modelo'] === 'Pixel 8' && $exif['fecha'] === '2027-10-20 10:00:00', json_encode($exif));
comprobar('EXIF: un PNG no trae EXIF y no es error', HuellaImagen::exif($pngDistinto(2))['disponible'] === false);

// =====================================================================
echo "=== 3. Alertas de autenticidad (actas reales) ===\n";

$antesJobs = $cuenta('jobs', 'queue = ?', [AutenticidadService::COLA]);

if ($hayFixtures) {
    $imgBase = $leerFixture($fixtures[0]);

    // Baseline: el testigo de la mesa 1 envia una foto con QR oficial.
    $a1 = $subir((int) $mesas[1]->getKey(), [$dataUrl($imgBase)], 'testigo');
    comprobar('acta con foto: 201', $a1['status'] === 201 && count($a1['evidencias']) === 1);
    comprobar('se encolan un trabajo por foto y uno de cotejo en la cola autenticidad', $cuenta('jobs', 'queue = ?', [AutenticidadService::COLA]) === $antesJobs + 2);
    comprobar('no hay trabajos de autenticidad en otras colas', $cuenta('jobs', 'queue <> ? AND payload LIKE ?', [AutenticidadService::COLA, '%autenticidad%']) === 0);
    $hechos = $correr();
    comprobar('el trabajador procesa los 2 trabajos y la cola queda vacia', $hechos === 2 && Queue::pending(AutenticidadService::COLA) === 0, "hechos={$hechos}");

    $aut1 = $fila('SELECT * FROM acta_autenticidad WHERE precount_evidence_id = ?', [$a1['evidencias'][0]]);
    comprobar('acta_autenticidad: procesada, QR valido, huella y phash guardados', $aut1 !== null && $aut1['estado'] === 'procesada'
        && (int) $aut1['qr_valido'] === 1 && strlen((string) $aut1['huella_formulario']) === 32 && strlen((string) $aut1['phash']) === 64
        && (int) $aut1['mesa_id'] === (int) $mesas[1]->getKey());
    comprobar('un acta limpia no genera alertas de autenticidad', array_intersect(array_keys($alertasDe($a1['record'])), PrecountValidation::TIPOS_AUTENTICIDAD) === []
        && $estadoDe($a1['record']) === PrecountRecord::ESTADO_REPORTADA);

    // Idempotencia: reprocesar no duplica ni la fila ni las alertas.
    Queue::push(AutenticidadService::TRABAJO, ['evidence_id' => $a1['evidencias'][0]], AutenticidadService::COLA);
    $correr();
    comprobar('reprocesar la misma foto no duplica la fila (UNIQUE por evidencia)', $cuenta('acta_autenticidad', 'precount_evidence_id = ?', [$a1['evidencias'][0]]) === 1);

    // La misma foto (mismo formulario) enviada para OTRA mesa.
    $a2 = $subir((int) $mesas[3]->getKey(), [$dataUrl($imgBase)]);
    $correr();
    $al = $alertasDe($a2['record']);
    comprobar('QR_DUPLICADO_OTRA_MESA: CRITICAL cuando el formulario ya esta en otra mesa', ($al['QR_DUPLICADO_OTRA_MESA'] ?? '') === 'CRITICAL', json_encode($al));
    comprobar('FOTO_DUPLICADA: CRITICAL por foto identica (SHA-256) en otra mesa', ($al['FOTO_DUPLICADA'] ?? '') === 'CRITICAL');
    comprobar('las alertas criticas pasan el acta a OBSERVADA', $estadoDe($a2['record']) === PrecountRecord::ESTADO_OBSERVADA);
    $detalle = (string) $fila('SELECT mensaje FROM precount_validations WHERE precount_record_id = ? AND tipo = ?', [$a2['record'], 'QR_DUPLICADO_OTRA_MESA'])['mensaje'];
    comprobar('el detalle nombra la otra mesa', str_contains($detalle, 'mesa 001'), $detalle);
    comprobar('la mesa 1 original no se tocó: la ultima en llegar es la sospechosa del lado nuevo', $estadoDe($a1['record']) === PrecountRecord::ESTADO_REPORTADA
        && !isset($alertasDe($a1['record'])['FOTO_DUPLICADA']));

    // Otro formulario en la MISMA mesa y corporacion.
    $a3 = $subir((int) $mesas[1]->getKey(), [$dataUrl($leerFixture($fixtures[1]))]);
    $correr();
    $al = $alertasDe($a3['record']);
    comprobar('QR_CAMBIA_EN_MESA: CRITICAL si otra version de la mesa trae otro formulario', ($al['QR_CAMBIA_EN_MESA'] ?? '') === 'CRITICAL', json_encode($al));
    comprobar('la nueva version queda OBSERVADA', $estadoDe($a3['record']) === PrecountRecord::ESTADO_OBSERVADA);

    // Mismo formulario en dos versiones de la misma mesa (otra foto de la misma acta): sin alertas.
    $imgMisma = $leerFixture($fixtures[3]);
    $m1 = $subir((int) $mesas[16]->getKey(), [$dataUrl($imgMisma)]);
    $m2 = $subir((int) $mesas[16]->getKey(), [$dataUrl($reescalar($imgMisma, 0.8))]);
    $correr();
    $alm = $alertasDe($m2['record']);
    comprobar('misma mesa y mismo formulario en una version nueva: sin cambio, duplicado ni foto duplicada', !isset($alm['QR_CAMBIA_EN_MESA'])
        && !isset($alm['QR_DUPLICADO_OTRA_MESA']) && !isset($alm['FOTO_DUPLICADA']), json_encode($alm));

    // Foto reutilizada pero re-escalada (huella perceptual).
    $imgPerceptual = $leerFixture($fixtures[2]);
    $a4 = $subir((int) $mesas[4]->getKey(), [$dataUrl($imgPerceptual)]);
    $a5 = $subir((int) $mesas[5]->getKey(), [$dataUrl($reescalar($imgPerceptual, 0.7))]);
    $correr();
    $al = $alertasDe($a5['record']);
    $msg = (string) ($fila('SELECT mensaje FROM precount_validations WHERE precount_record_id = ? AND tipo = ?', [$a5['record'], 'FOTO_DUPLICADA'])['mensaje'] ?? '');
    comprobar('FOTO_DUPLICADA por huella perceptual (misma foto reescalada, otra mesa)', ($al['FOTO_DUPLICADA'] ?? '') === 'CRITICAL' && str_contains($msg, 'perceptual'), json_encode($al) . ' ' . $msg);
    comprobar('la foto distinta de otra mesa no es duplicada', !isset($alertasDe($a4['record'])['FOTO_DUPLICADA']));

    // EXIF editor + fuera de jornada + lejos del puesto.
    $imgExif = $leerFixture($control[0]);
    $editada = $jpegConExif($imgExif, [0x0110 => 'SM-A515F', 0x0131 => 'Adobe Photoshop 24.0', 0x0132 => '2027:10:20 10:00:00']);
    $a6 = $subir((int) $mesas[6]->getKey(), [$dataUrl($editada, 'image/jpeg')], 'coord', ['gps' => ['lat' => 7.2, 'lng' => -70.7]]);
    $correr();
    $al = $alertasDe($a6['record']);
    comprobar('FOTO_EDITADA (WARNING): el EXIF dice Photoshop', ($al['FOTO_EDITADA'] ?? '') === 'WARNING', json_encode($al));
    comprobar('FOTO_FUERA_DE_JORNADA (WARNING): EXIF del 20 con eleccion el 24', ($al['FOTO_FUERA_DE_JORNADA'] ?? '') === 'WARNING');
    comprobar('CAPTURA_LEJOS_DEL_PUESTO (WARNING): GPS a mas de 500 m', ($al['CAPTURA_LEJOS_DEL_PUESTO'] ?? '') === 'WARNING');
    $aut6 = $fila('SELECT * FROM acta_autenticidad WHERE precount_record_id = ?', [$a6['record']]);
    comprobar('se guardan EXIF y distancia', $aut6 !== null && $aut6['exif_software'] === 'Adobe Photoshop 24.0' && $aut6['exif_modelo'] === 'SM-A515F'
        && $aut6['exif_fecha'] === '2027-10-20 10:00:00' && (int) $aut6['distancia_puesto_m'] > 500);
    comprobar('solo WARNING: el acta no pasa a OBSERVADA por esto', $estadoDe($a6['record']) === PrecountRecord::ESTADO_REPORTADA);

    $limpia = $jpegConExif($leerFixture($control[1]), [0x0110 => 'SM-A515F', 0x0131 => 'A515FXXU', 0x0132 => '2027:10:24 14:30:00']);
    $a7 = $subir((int) $mesas[7]->getKey(), [$dataUrl($limpia, 'image/jpeg')], 'coord', ['gps' => ['lat' => 7.0890, 'lng' => -70.7592]]);
    $correr();
    $al = $alertasDe($a7['record']);
    comprobar('foto de la jornada, sin editor y a menos de 500 m: ninguna de las tres alertas', !isset($al['FOTO_EDITADA'], $al['FOTO_FUERA_DE_JORNADA'], $al['CAPTURA_LEJOS_DEL_PUESTO'])
        && !isset($al['FOTO_EDITADA']) && !isset($al['FOTO_FUERA_DE_JORNADA']) && !isset($al['CAPTURA_LEJOS_DEL_PUESTO']), json_encode($al));
    $aut7 = $fila('SELECT distancia_puesto_m FROM acta_autenticidad WHERE precount_record_id = ?', [$a7['record']]);
    comprobar('distancia al puesto calculada (pocos metros)', $aut7 !== null && $aut7['distancia_puesto_m'] !== null && (int) $aut7['distancia_puesto_m'] < 100);
}

// Sin QR en ninguna foto -> QR_NO_DETECTADO (WARNING).
$a8 = $subir((int) $mesas[8]->getKey(), [$dataUrl($unPixel)]);
$correr();
$al = $alertasDe($a8['record']);
comprobar('QR_NO_DETECTADO (WARNING) cuando ninguna foto tiene QR', ($al['QR_NO_DETECTADO'] ?? '') === 'WARNING', json_encode($al));
comprobar('sin QR no se observa el acta (puede ser una foto mala)', $estadoDe($a8['record']) === PrecountRecord::ESTADO_REPORTADA);
$aut8 = $fila('SELECT estado, qr_texto FROM acta_autenticidad WHERE precount_record_id = ?', [$a8['record']]);
comprobar('la foto sin QR queda procesada con qr_texto nulo', $aut8 !== null && $aut8['estado'] === 'procesada' && $aut8['qr_texto'] === null);

// QR que no es base64 de 32 bytes -> QR_INVALIDO (CRITICAL). Lector falso, sin un generador de QR.
$codigosFalsos = new class () extends CodigosE14Service {
    public function leer(string $binarioImagen): array
    {
        return ['qr_texto' => 'https://sitio-falso.example/e14', 'qr_valido' => false, 'huella_formulario' => null, 'huella_copia' => null,
            'codigo_barras' => null, 'estrategia' => 'falso', 'ms' => 1];
    }
};
$a9 = $subir((int) $mesas[9]->getKey(), [$dataUrl($unPixel)]);
$db->affectingStatement('DELETE FROM jobs');
(new AutenticidadService($codigosFalsos))->procesar($a9['evidencias'][0]);
$al = $alertasDe($a9['record']);
comprobar('QR_INVALIDO (CRITICAL): hay QR pero no tiene el formato oficial', ($al['QR_INVALIDO'] ?? '') === 'CRITICAL' && !isset($al['QR_NO_DETECTADO']), json_encode($al));
comprobar('QR_INVALIDO pasa el acta a OBSERVADA', $estadoDe($a9['record']) === PrecountRecord::ESTADO_OBSERVADA);

// Una foto fallida no tumba nada.
$a10 = $subir((int) $mesas[10]->getKey(), [$dataUrl($unPixel)]);
$db->affectingStatement('DELETE FROM jobs');
$db->affectingStatement("UPDATE precount_evidence SET imagen_url = '/storage/uploads/actas/no-existe.png' WHERE id = ?", [$a10['evidencias'][0]]);
$res = (new AutenticidadService())->procesar($a10['evidencias'][0]);
// La foto de 1 pixel de esta prueba si dispara FOTO_BAJA_CALIDAD al recibirse (F1): no es del procesamiento de autenticidad.
comprobar('archivo inexistente: la fila queda fallida, sin excepcion ni alertas de autenticidad', $res !== null && $res['estado'] === 'fallida' && array_diff_key($alertasDe($a10['record']), ['FOTO_BAJA_CALIDAD' => 1]) === []);
comprobar('una evidencia que no existe devuelve null', (new AutenticidadService())->procesar(999999) === null);

// =====================================================================
echo "=== 3b. Metadatos de la foto que aporta el telefono (EXIF perdido al recomprimir) ===\n";

use App\Services\Autenticidad\MetadatosCliente;

/** PNG de ruido determinista por n: huella perceptual distinta en cada n (los de un solo color son todos iguales). */
$pngRuido = static function (int $n): string {
    mt_srand($n * 7919);
    $im = imagecreatetruecolor(64, 64);

    for ($x = 0; $x < 64; ++$x) {
        for ($y = 0; $y < 64; ++$y) {
            imagesetpixel($im, $x, $y, imagecolorallocate($im, mt_rand(0, 255), mt_rand(0, 255), mt_rand(0, 255)));
        }
    }

    ob_start();
    imagepng($im);

    return (string) ob_get_clean();
};
$aut = static fn (int $recordId): ?array => $GLOBALS['db']->selectOne('SELECT * FROM acta_autenticidad WHERE precount_record_id = ? ORDER BY id LIMIT 1', [$recordId]);
$resultadoDe = static fn (?array $f): array => is_array($f) ? (array) json_decode((string) $f['resultado'], true) : [];

// Saneamiento: lo malformado se descarta, nunca lanza.
$sano = MetadatosCliente::sanear([
    'origen' => 'camara', 'file_last_modified' => '2027-10-24T19:30:10.000Z', 'hack' => 'x',
    'exif' => ['fecha' => '2027-10-24 14:30:05', 'software' => "  Snapseed\x00\x07 ", 'make' => 'Samsung', 'model' => 'SM-A515F', 'gps_lat' => 7.0888, 'gps_lng' => -70.7591, 'otro' => 1],
]);
comprobar('sanear: conserva solo campos conocidos y normaliza la fecha del archivo a la zona de la app', $sano !== null
    && array_keys($sano) === ['origen', 'file_last_modified', 'exif'] && $sano['origen'] === 'camara'
    && $sano['file_last_modified'] === '2027-10-24 14:30:10' && $sano['exif']['software'] === 'Snapseed'
    && array_keys($sano['exif']) === ['fecha', 'software', 'make', 'model', 'gps_lat', 'gps_lng'], json_encode($sano));
$basura = MetadatosCliente::sanear([
    'origen' => 'luna', 'file_last_modified' => 'ayer por la tarde', 'exif' => ['fecha' => '0000:00:00 00:00:00', 'gps_lat' => 999, 'gps_lng' => 'x', 'software' => ['a']],
]);
comprobar('sanear: origen invalido, fechas no parseables, GPS fuera de rango y tipos raros se descartan (queda null)', $basura === null, json_encode($basura));
comprobar('sanear: lo que no es arreglo da null y el software se corta a 100 caracteres', MetadatosCliente::sanear('texto') === null && MetadatosCliente::sanear(null) === null
    && mb_strlen((string) MetadatosCliente::sanear(['exif' => ['software' => str_repeat('x', 500)]])['exif']['software']) === 100);

// 1. Metadatos del telefono: editor + fecha fuera de la jornada (la foto es PNG, sin EXIF).
$m1 = $subir((int) $mesas[17]->getKey(), [$dataUrl($pngRuido(31))], 'coord', ['metadatos_imagenes' => [[
    'origen' => 'galeria', 'file_last_modified' => '2027-10-20T10:00:00-05:00',
    'exif' => ['fecha' => '2027-10-20 10:00:00', 'software' => 'Adobe Photoshop 24.0', 'make' => 'Samsung', 'model' => 'SM-A515F'],
]]]);
comprobar('acta con metadatos_imagenes: 201', $m1['status'] === 201 && count($m1['evidencias']) === 1);
$fm1 = $aut($m1['record']);
comprobar('antes de procesar, los metadatos ya estan guardados en acta_autenticidad (pendiente)', $fm1 !== null && $fm1['estado'] === 'pendiente'
    && str_contains((string) $fm1['metadatos_cliente'], 'Photoshop'), json_encode($fm1));
$correr();
$al = $alertasDe($m1['record']);
$fm1 = $aut($m1['record']);
comprobar('metadatos_cliente: FOTO_EDITADA (WARNING) por el software declarado', ($al['FOTO_EDITADA'] ?? '') === 'WARNING', json_encode($al));
comprobar('metadatos_cliente: FOTO_FUERA_DE_JORNADA (WARNING) por la fecha declarada', ($al['FOTO_FUERA_DE_JORNADA'] ?? '') === 'WARNING');
comprobar('el resultado marca la fuente "cliente" y el origen', $fm1['estado'] === 'procesada' && ($resultadoDe($fm1)['exif']['fuente'] ?? null) === 'cliente'
    && ($resultadoDe($fm1)['exif']['origen'] ?? null) === 'galeria', (string) $fm1['resultado']);
comprobar('exif_fecha/exif_software/exif_modelo se rellenan con lo declarado y metadatos_cliente se conserva tras procesar', $fm1['exif_software'] === 'Adobe Photoshop 24.0'
    && $fm1['exif_fecha'] === '2027-10-20 10:00:00' && $fm1['exif_modelo'] === 'SM-A515F' && str_contains((string) $fm1['metadatos_cliente'], 'galeria'));
comprobar('el mensaje aclara que lo declaro el telefono (indicio, no prueba)', str_contains((string) $fila(
    'SELECT mensaje FROM precount_validations WHERE precount_record_id = ? AND tipo = ?',
    [$m1['record'], 'FOTO_EDITADA']
)['mensaje'], 'teléfono'));
comprobar('solo WARNING: el acta no pasa a OBSERVADA', $estadoDe($m1['record']) === PrecountRecord::ESTADO_REPORTADA);

// 2. Metadatos limpios dentro de la jornada: ninguna alerta de foto.
$m2 = $subir((int) $mesas[18]->getKey(), [$dataUrl($pngRuido(32))], 'coord', ['metadatos_imagenes' => [[
    'origen' => 'camara', 'exif' => ['fecha' => '2027-10-24 14:30:00', 'software' => 'A515FXXU', 'model' => 'SM-A515F'],
]]]);
$correr();
$al = $alertasDe($m2['record']);
comprobar('metadatos limpios dentro de la jornada: sin FOTO_EDITADA, FUERA_DE_JORNADA ni ANTIGUA', !isset($al['FOTO_EDITADA']) && !isset($al['FOTO_FUERA_DE_JORNADA']) && !isset($al['FOTO_ANTIGUA']), json_encode($al));

// La eleccion pasa a hace 3 dias para probar la antiguedad por horas sin que la foto quede "antes de la jornada".
$db->affectingStatement('UPDATE elections SET fecha = ? WHERE id = ?', [date('Y-m-d', time() - 3 * 86400), $eleccion->getKey()]);

// 3. FOTO_ANTIGUA por la fecha del archivo (foto de galeria sin EXIF, guardada hace 20 h).
$m3 = $subir((int) $mesas[19]->getKey(), [$dataUrl($pngRuido(33))], 'coord', ['metadatos_imagenes' => [[
    'origen' => 'galeria', 'file_last_modified' => date('c', time() - 20 * 3600),
]]]);
$correr();
$al = $alertasDe($m3['record']);
$msg = (string) ($fila('SELECT mensaje FROM precount_validations WHERE precount_record_id = ? AND tipo = ?', [$m3['record'], 'FOTO_ANTIGUA'])['mensaje'] ?? '');
comprobar('FOTO_ANTIGUA (WARNING): foto de galeria guardada hace 20 h (limite 12 h)', ($al['FOTO_ANTIGUA'] ?? '') === 'WARNING' && !isset($al['FOTO_EDITADA']) && str_contains($msg, 'galería'), json_encode($al) . ' ' . $msg);
comprobar('sin fecha EXIF no hay FOTO_FUERA_DE_JORNADA (la fecha del archivo no cuenta como captura)', !isset($al['FOTO_FUERA_DE_JORNADA']));
comprobar('FOTO_ANTIGUA es un tipo reservado: no se ve fuera de quien valida', in_array('FOTO_ANTIGUA', PrecountValidation::TIPOS_RESERVADOS, true)
    && in_array('FOTO_ANTIGUA', PrecountValidation::TIPOS_AUTENTICIDAD, true));

// 3b. El limite es configurable.
Config::set('autenticidad.foto_antigua_horas', 48);
$m3b = $subir((int) $mesas[20]->getKey(), [$dataUrl($pngRuido(34))], 'coord', ['metadatos_imagenes' => [[
    'origen' => 'galeria', 'file_last_modified' => date('c', time() - 20 * 3600),
]]]);
$correr();
comprobar('con el limite en 48 h, una foto de 20 h ya no es antigua', !isset($alertasDe($m3b['record'])['FOTO_ANTIGUA']));

// 3c. Antes del inicio de la jornada tambien es antigua, aunque este dentro del limite de horas.
Config::set('autenticidad.foto_antigua_horas', 1000);
$m3c = $subir((int) $mesas[20]->getKey(), [$dataUrl($pngRuido(38))], 'coord', ['metadatos_imagenes' => [[
    'origen' => 'galeria', 'file_last_modified' => date('c', time() - 5 * 86400),
]]]);
$correr();
$msg = (string) ($fila('SELECT mensaje FROM precount_validations WHERE precount_record_id = ? AND tipo = ?', [$m3c['record'], 'FOTO_ANTIGUA'])['mensaje'] ?? '');
comprobar('FOTO_ANTIGUA: foto de antes del inicio de la jornada aunque este dentro del limite de horas', str_contains($msg, 'inicio de la jornada'), $msg);
Config::set('autenticidad.foto_antigua_horas', 12);
$db->affectingStatement('UPDATE elections SET fecha = ? WHERE id = ?', ['2027-10-24', $eleccion->getKey()]);

// 4. El EXIF del archivo manda sobre lo que declara el telefono.
$conExif = $jpegConExif($pngRuido(35), [0x0110 => 'SM-A515F', 0x0131 => 'A515FXXU', 0x0132 => '2027:10:24 14:30:00']);
$m4 = $subir((int) $mesas[21]->getKey(), [$dataUrl($conExif, 'image/jpeg')], 'coord', ['metadatos_imagenes' => [[
    'origen' => 'camara', 'exif' => ['fecha' => '2027-10-20 10:00:00', 'software' => 'Adobe Photoshop 24.0'],
]]]);
$correr();
$al = $alertasDe($m4['record']);
$f4 = $aut($m4['record']);
comprobar('EXIF del archivo presente: se usa y gana al telefono (sin FOTO_EDITADA ni FUERA_DE_JORNADA)', !isset($al['FOTO_EDITADA']) && !isset($al['FOTO_FUERA_DE_JORNADA'])
    && ($resultadoDe($f4)['exif']['fuente'] ?? null) === 'exif_archivo' && $f4['exif_software'] === 'A515FXXU', json_encode($al) . ' ' . $f4['resultado']);

// 5. Indice: metadatos_imagenes[i] es de imagenes_acta[i].
$m5 = $subir((int) $mesas[22]->getKey(), [$dataUrl($pngRuido(36)), $dataUrl($pngRuido(37))], 'coord', ['metadatos_imagenes' => [
    1 => ['exif' => ['software' => 'GIMP 2.10']],
]]);
$filas5 = $db->select('SELECT precount_evidence_id, metadatos_cliente FROM acta_autenticidad WHERE precount_record_id = ? ORDER BY precount_evidence_id', [$m5['record']]);
comprobar('solo la segunda foto lleva metadatos (mismo indice que imagenes_acta)', count($filas5) === 1 && (int) $filas5[0]['precount_evidence_id'] === $m5['evidencias'][1], json_encode($filas5));

// 6. Malformados: el acta NUNCA se rechaza por metadatos.
$malformados = [
    'cadena en vez de arreglo' => 'esto no es un arreglo',
    'elementos que no son objetos' => ['texto', 5, null, [1, 2]],
    'campos con tipos raros y desconocidos' => [['origen' => ['x'], 'file_last_modified' => 12345, 'exif' => 'no', 'inyeccion' => '<script>']],
    'valores absurdos' => [['origen' => 'luna', 'file_last_modified' => str_repeat('9', 5000), 'exif' => ['fecha' => 'mañana', 'gps_lat' => 1e9, 'gps_lng' => 'N', 'software' => str_repeat('é', 5000)]]],
];
$k = 40;

foreach ($malformados as $nombre => $meta) {
    $r = $subir((int) $mesas[23]->getKey(), [$dataUrl($pngRuido(++$k))], 'coord', ['metadatos_imagenes' => $meta]);
    $correr();
    comprobar("metadatos malformados ({$nombre}): el acta se acepta (201) y la foto se procesa", $r['status'] === 201 && count($r['evidencias']) === 1
        && ($aut($r['record'])['estado'] ?? null) === 'procesada');
}

$ultimo = $aut($r['record']);
comprobar('de lo absurdo solo sobrevive lo valido: software cortado a 100 y sin fecha ni GPS', $ultimo !== null
    && mb_strlen((string) $ultimo['exif_software']) === 100 && $ultimo['exif_fecha'] === null);
$sinMeta = $subir((int) $mesas[24]->getKey(), [$dataUrl($pngRuido(60))]);
$correr();
comprobar('sin metadatos_imagenes todo funciona como antes (fila procesada, metadatos_cliente nulo, fuente nula)', $sinMeta['status'] === 201
    && array_key_exists('metadatos_cliente', $aut($sinMeta['record'])) && $aut($sinMeta['record'])['metadatos_cliente'] === null
    && array_key_exists('fuente', $resultadoDe($aut($sinMeta['record']))['exif']) && $resultadoDe($aut($sinMeta['record']))['exif']['fuente'] === null);

// =====================================================================
echo "=== 4. Las alertas de autenticidad no se exponen ===\n";

$pendientes = $cuenta('precount_validations', 'resuelta = 0 AND tipo IN (' . implode(',', array_map(static fn (string $t): string => "'{$t}'", PrecountValidation::TIPOS_AUTENTICIDAD)) . ')');
comprobar('hay alertas de autenticidad pendientes en la base (precondicion)', $pendientes > 0, (string) $pendientes);
comprobar('TIPOS_AUTENTICIDAD son 11 (incluye FOTO_ANTIGUA) y estan dentro de TIPOS_RESERVADOS, junto con los de IA',
    count(PrecountValidation::TIPOS_AUTENTICIDAD) === 11 && in_array('FOTO_ANTIGUA', PrecountValidation::TIPOS_RESERVADOS, true)
    && array_diff(PrecountValidation::TIPOS_AUTENTICIDAD, PrecountValidation::TIPOS_RESERVADOS) === []
    && array_diff(PrecountValidation::TIPOS_IA, PrecountValidation::TIPOS_RESERVADOS) === []);
$sqlSin = PrecountValidation::sqlSinIa();
$todasEnSql = true;

foreach (PrecountValidation::TIPOS_AUTENTICIDAD as $t) {
    $todasEnSql = $todasEnSql && str_contains($sqlSin, "'{$t}'");
}

comprobar('sqlSinIa() oculta tambien los tipos de autenticidad', $todasEnSql);

$publica = $llamar('GET', '/api/preconteo/alertas', null, [], ['election_position_id' => $alcaldia->getKey()]);
$sale = false;

foreach (PrecountValidation::TIPOS_AUTENTICIDAD as $t) {
    $sale = $sale || str_contains($publica->content(), $t);
}

comprobar('la ruta publica /api/preconteo/alertas no devuelve alertas de autenticidad', $publica->status() === 200 && !$sale, $publica->content());

if ($hayFixtures) {
    $listaTestigo = $llamar('GET', '/api/internal/preconteo/actas', 'testigo');
    comprobar('el testigo no ve alertas de autenticidad en sus actas', $listaTestigo->status() === 200 && !str_contains($listaTestigo->content(), 'QR_CAMBIA_EN_MESA')
        && !str_contains($listaTestigo->content(), 'FOTO_DUPLICADA') && str_contains($listaTestigo->content(), '"estado"'), substr($listaTestigo->content(), 0, 300));
    $listaCoord = $llamar('GET', '/api/internal/preconteo/actas', 'coord');
    comprobar('quien valida si las ve', str_contains($listaCoord->content(), 'QR_DUPLICADO_OTRA_MESA'));
}

// =====================================================================
echo "=== 5. Cotejo con el E-14 publicado ===\n";

comprobar('nombre de archivo de la Registraduria: corporacion, municipio, zona, puesto y mesa',
    CotejoOficialService::parsearNombre('E14_GOB_X_40_001_001_01_001_X_XXX.pdf') === [
        'corporacion' => 'GOB', 'depto' => '40', 'municipio' => '001', 'zona' => '01', 'puesto' => '01', 'mesa' => '001',
    ] && CotejoOficialService::parsearNombre('E14_GOB_0_40_001_001_01_001_0_000.pdf') === null && CotejoOficialService::parsearNombre('otro.pdf') === null);
comprobar('corporaciones: gobernacion = GOB, alcaldia = ALC, concejo no cubierto', CotejoOficialService::corporacionDeTipo('gobernacion') === 'GOB'
    && CotejoOficialService::corporacionDeTipo('alcaldia') === 'ALC' && CotejoOficialService::corporacionDeTipo('concejo') === null);

$cotejo = new CotejoOficialService();
$mesaResuelta = $cotejo->resolverMesa(['corporacion' => 'ALC', 'depto' => '40', 'municipio' => '001', 'zona' => '01', 'puesto' => '01', 'mesa' => '003']);
comprobar('la mesa se resuelve por codigo Registraduria, puesto (DANE+zona+puesto) y numero', $mesaResuelta === (int) $mesas[3]->getKey());
comprobar('un codigo que no existe no resuelve mesa', $cotejo->resolverMesa(['corporacion' => 'ALC', 'depto' => '40', 'municipio' => '999', 'zona' => '01', 'puesto' => '01', 'mesa' => '003']) === null);
comprobar('el cargo de la mesa para ALC es la alcaldia del municipio', $cotejo->cargoDeMesa((int) $mesas[3]->getKey(), 'ALC') === (int) $alcaldia->getKey());

$votosOficial = static fn (int $votosAna): array => [
    'resultados' => [
        ['candidate_id' => $GLOBALS['candA']->getKey(), 'votos' => $votosAna, 'legible' => true],
        ['candidate_id' => $GLOBALS['candB']->getKey(), 'votos' => 10, 'legible' => true],
    ],
    'sufragantes_e11' => 100, 'votos_nulos' => 20, 'votos_no_marcados' => 10,
];
$qrOficial = static fn (?string $huella): array => ['qr_texto' => null, 'qr_valido' => $huella !== null, 'huella_formulario' => $huella, 'huella_copia' => null];

if ($hayFixtures) {
    // (a) Coincide: misma huella y mismos votos.
    $imgC = $leerFixture($control[2]);
    $huellaC = $codigos->leer($imgC)['huella_formulario'];
    $c1 = $subir((int) $mesas[11]->getKey(), [$dataUrl($imgC)]);
    $correr();
    $g = $cotejo->guardarOficial((int) $mesas[11]->getKey(), 'ALC', 'E14_ALC_X_40_001_001_01_011_X_XXX.pdf', str_repeat('a', 64), $qrOficial($huellaC), $votosOficial(60));
    $autC = $fila('SELECT cotejo_estado, resultado FROM acta_autenticidad WHERE precount_record_id = ?', [$c1['record']]);
    $resC = json_decode((string) ($autC['resultado'] ?? ''), true);
    comprobar('cotejo: huella y votos iguales -> coincide y cotejado_ok', $g['nuevo'] && $g['cotejadas'] === 1 && $autC['cotejo_estado'] === 'coincide'
        && ($resC['cotejado_ok'] ?? false) === true && !isset($alertasDe($c1['record'])['E14_NO_COINCIDE_OFICIAL']) && !isset($alertasDe($c1['record'])['VOTOS_DIFIEREN_PUBLICACION']), json_encode($autC));

    // (b) Huella distinta: la foto del testigo no es el formulario publicado.
    $imgD = $leerFixture($control[3]);
    $c2 = $subir((int) $mesas[12]->getKey(), [$dataUrl($imgD)]);
    $correr();
    $cotejo->guardarOficial((int) $mesas[12]->getKey(), 'ALC', 'E14_ALC_X_40_001_001_01_012_X_XXX.pdf', str_repeat('b', 64), $qrOficial(str_repeat('ab', 16)), $votosOficial(60));
    $al = $alertasDe($c2['record']);
    comprobar('cotejo: huella distinta -> E14_NO_COINCIDE_OFICIAL CRITICAL y acta OBSERVADA', ($al['E14_NO_COINCIDE_OFICIAL'] ?? '') === 'CRITICAL'
        && $estadoDe($c2['record']) === PrecountRecord::ESTADO_OBSERVADA && $fila('SELECT cotejo_estado FROM acta_autenticidad WHERE precount_record_id = ?', [$c2['record']])['cotejo_estado'] === 'difiere', json_encode($al));
}

// (c) Votos distintos, sin foto con QR (el cotejo de votos no depende de la foto).
$c3 = $subir((int) $mesas[13]->getKey(), [$dataUrl($unPixel)]);
$cotejo->guardarOficial((int) $mesas[13]->getKey(), 'ALC', 'E14_ALC_X_40_001_001_01_013_X_XXX.pdf', str_repeat('c', 64), $qrOficial(null), $votosOficial(61));
$al = $alertasDe($c3['record']);
$msg = (string) ($fila('SELECT mensaje FROM precount_validations WHERE precount_record_id = ? AND tipo = ?', [$c3['record'], 'VOTOS_DIFIEREN_PUBLICACION'])['mensaje'] ?? '');
comprobar('cotejo: votos distintos -> VOTOS_DIFIEREN_PUBLICACION CRITICAL con el detalle de la casilla', ($al['VOTOS_DIFIEREN_PUBLICACION'] ?? '') === 'CRITICAL'
    && str_contains($msg, 'testigo 60, publicado 61') && $estadoDe($c3['record']) === PrecountRecord::ESTADO_OBSERVADA, $msg);

// (d) El oficial ya estaba y llega el acta despues: lo coteja el trabajo 'autenticidad:cotejar'.
$cotejo->guardarOficial((int) $mesas[14]->getKey(), 'ALC', 'E14_ALC_X_40_001_001_01_014_X_XXX.pdf', str_repeat('d', 64), $qrOficial(null), $votosOficial(62));
$c4 = $subir((int) $mesas[14]->getKey(), [$dataUrl($unPixel)]);
$correr();
comprobar('cotejo: un acta que llega despues de importar el oficial tambien se coteja', isset($alertasDe($c4['record'])['VOTOS_DIFIEREN_PUBLICACION']));

// (e) Reimportar es idempotente y las alertas no se duplican; sin votos oficiales la casilla no se compara.
$g2 = $cotejo->guardarOficial((int) $mesas[14]->getKey(), 'ALC', 'E14_ALC_X_40_001_001_01_014_X_XXX.pdf', str_repeat('d', 64), $qrOficial(null), null);
comprobar('reimportar actualiza por mesa y corporacion (UNIQUE), conserva los votos ya leidos del mismo PDF y no duplica alertas',
    !$g2['nuevo'] && $cuenta('e14_oficiales', 'mesa_id = ?', [(int) $mesas[14]->getKey()]) === 1
    && $cuenta('precount_validations', 'precount_record_id = ? AND tipo = ?', [$c4['record'], 'VOTOS_DIFIEREN_PUBLICACION']) === 1
    && (int) $fila('SELECT leido_ia FROM e14_oficiales WHERE mesa_id = ?', [(int) $mesas[14]->getKey()])['leido_ia'] === 1);

$c5 = $subir((int) $mesas[15]->getKey(), [$dataUrl($unPixel)]);
$cotejo->guardarOficial((int) $mesas[15]->getKey(), 'ALC', 'E14_ALC_X_40_001_001_01_015_X_XXX.pdf', str_repeat('e', 64), $qrOficial(null), null);
comprobar('oficial sin votos leidos ni huella: no hay nada que comparar (sin alertas)', array_intersect(array_keys($alertasDe($c5['record'])), ['E14_NO_COINCIDE_OFICIAL', 'VOTOS_DIFIEREN_PUBLICACION']) === []);

// =====================================================================
echo "=== 6. Pagina de autenticidad y bloque en la revision ===\n";

$form = ['Accept' => 'text/html', 'Content-Type' => 'application/x-www-form-urlencoded'];
$entrar = static function (User $usuario): void {
    $_SESSION = [];
    Session::login((int) $usuario->getKey());
};
$web = static fn (string $metodo, string $ruta, array $query = []): Response => $GLOBALS['app']->handle(
    Request::create($metodo, $ruta, $query, [], ['Accept' => 'text/html'])
);

$_SESSION = [];
comprobar('sin sesion redirige al login', $web('GET', '/dia-d/autenticidad')->status() === 302);
$entrar($testigo);
comprobar('el testigo se redirige a /testigos', redirigeATestigos($web('GET', '/dia-d/autenticidad')));
$entrar($coord);
$pagina = $web('GET', '/dia-d/autenticidad');
comprobar('quien valida actas ve el resumen', $pagina->status() === 200 && str_contains($pagina->content(), 'Autenticidad del E-14')
    && str_contains($pagina->content(), 'Difieren de la publicación') && str_contains($pagina->content(), 'Con QR válido'));
comprobar('la lista enlaza a la revision del acta', str_contains($pagina->content(), '/dia-d/acta/' . $c3['record']));
$filtrada = $web('GET', '/dia-d/autenticidad', ['filtro' => 'discrepancias']);
comprobar('filtro discrepancias: el acta con votos distintos si, la limpia no', str_contains($filtrada->content(), '/dia-d/acta/' . $c3['record'])
    && (!$hayFixtures || !str_contains($filtrada->content(), 'href="/dia-d/acta/' . $a1['record'] . '"')));
comprobar('filtro sin_qr lista el acta sin QR', str_contains($web('GET', '/dia-d/autenticidad', ['filtro' => 'sin_qr'])->content(), '/dia-d/acta/' . $a8['record']));
comprobar('un filtro desconocido no rompe la pagina', $web('GET', '/dia-d/autenticidad', ['filtro' => "x' OR 1=1 --"])->status() === 200);
$revision = $web('GET', '/dia-d/acta/' . $c3['record']);
comprobar('la revision del acta muestra el bloque Autenticidad con el E-14 oficial', $revision->status() === 200 && str_contains($revision->content(), 'data-autenticidad')
    && str_contains($revision->content(), 'E-14 oficial importado'));

// =====================================================================
echo "=== 7. Adjuntar fotos a una novedad ya registrada ===\n";

$rec = $llamar('POST', '/api/testigos/reclamaciones', 'testigo', [
    'mesa_id' => $mesas[1]->getKey(), 'causal' => 'error_aritmetico', 'hechos' => 'Las sumas del acta no cuadran con el total.', 'uuid_cliente' => $uuid(),
]);
$recId = (int) ($rec->decoded()['data']['id'] ?? 0);
comprobar('reclamacion creada sin fotos', $rec->status() === 201 && $cuenta('novedad_evidencias', "entidad = 'reclamacion' AND entidad_id = ?", [$recId]) === 0, $rec->content());

$ruta = "/api/testigos/reclamaciones/{$recId}/evidencias";
$r = $llamar('POST', $ruta, 'testigo', ['imagenes' => [$dataUrl($pngDistinto(1))]]);
comprobar('el autor adjunta una foto: 201', $r->status() === 201 && ($r->decoded()['data']['adjuntadas'] ?? 0) === 1 && ($r->decoded()['data']['total'] ?? 0) === 1, $r->content());
$r = $llamar('POST', $ruta, 'testigo', ['imagenes' => [$dataUrl($pngDistinto(1))]]);
comprobar('reenviar la misma foto es inocuo (idempotente por SHA-256)', $r->status() === 200 && ($r->decoded()['data']['repetidas'] ?? 0) === 1
    && $cuenta('novedad_evidencias', "entidad = 'reclamacion' AND entidad_id = ?", [$recId]) === 1, $r->content());
comprobar('otro testigo: 403', $llamar('POST', $ruta, 'testigoB', ['imagenes' => [$dataUrl($pngDistinto(2))]])->status() === 403);
comprobar('ni siquiera coordinacion adjunta a lo que reporto otro: 403', $llamar('POST', $ruta, 'coord', ['imagenes' => [$dataUrl($pngDistinto(2))]])->status() === 403);
comprobar('sin token: 401', $llamar('POST', $ruta, null, ['imagenes' => [$dataUrl($pngDistinto(2))]])->status() === 401);
comprobar('novedad inexistente: 404', $llamar('POST', '/api/testigos/reclamaciones/999999/evidencias', 'testigo', ['imagenes' => [$dataUrl($pngDistinto(2))]])->status() === 404);
comprobar('sin imagenes: 422', $llamar('POST', $ruta, 'testigo', ['imagenes' => []])->status() === 422);
$r = $llamar('POST', $ruta, 'testigo', ['imagenes' => ['esto-no-es-base64!!']]);
comprobar('una imagen invalida se cuenta como rechazada', ($r->decoded()['data']['rechazadas'] ?? 0) === 1 && ($r->decoded()['data']['adjuntadas'] ?? -1) === 0, $r->content());

$r = $llamar('POST', $ruta, 'testigo', ['imagenes' => array_map(static fn (int $n): string => $GLOBALS['dataUrl']($GLOBALS['pngDistinto']($n)), [2, 3, 4, 5, 6, 7])]);
comprobar('limite de 5 fotos en total: adjunta 4 y excede 2', ($r->decoded()['data']['adjuntadas'] ?? 0) === 4 && ($r->decoded()['data']['excedidas'] ?? 0) === 2
    && ($r->decoded()['data']['total'] ?? 0) === 5 && $cuenta('novedad_evidencias', "entidad = 'reclamacion' AND entidad_id = ?", [$recId]) === 5, $r->content());
comprobar('con 5 fotos ya no se adjunta mas: 422', $llamar('POST', $ruta, 'testigo', ['imagenes' => [$dataUrl($pngDistinto(9))]])->status() === 422);
comprobar('la adjuncion queda en la auditoria', $cuenta('auditoria', "accion = 'reclamacion.adjuntar' AND entidad_id = ?", [$recId]) === 2);

$inc = $llamar('POST', '/api/testigos/incidencias', 'testigo', [
    'tipo' => 'compra_votos', 'mesa_id' => $mesas[1]->getKey(), 'descripcion' => 'Se ofrece dinero a la salida de la mesa.', 'uuid_cliente' => $uuid(),
]);
$incId = (int) ($inc->decoded()['data']['id'] ?? 0);
$r = $llamar('POST', "/api/testigos/incidencias/{$incId}/evidencias", 'testigo', ['imagenes' => [$dataUrl($pngDistinto(11))]]);
comprobar('incidencia: el autor adjunta (201) y otro testigo recibe 403', $r->status() === 201
    && $llamar('POST', "/api/testigos/incidencias/{$incId}/evidencias", 'testigoB', ['imagenes' => [$dataUrl($pngDistinto(12))]])->status() === 403, $r->content());
$mias = $llamar('GET', '/api/testigos/novedades', 'testigo');
comprobar('"Mis novedades" devuelve el numero de fotos para el boton Adjuntar', str_contains($mias->content(), '"fotos":5') && str_contains($mias->content(), '"fotos":1'), substr($mias->content(), 0, 200));

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
