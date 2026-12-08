<?php

declare(strict_types=1);

/**
 * Calidad de las fotos de NOVEDADES (incidencias y reclamaciones), lado servidor.
 *
 * NovedadService evalua cada foto con CalidadFotoActa, la compara con lo que declaro la PWA
 * (`calidad_fotos`, opcional), lo deja en la auditoria de la novedad ('<entidad>.calidad_fotos'),
 * lo expone por evidencias() y marca requiere_revision cuando la foto es mala o forzada.
 * NUNCA bloquea la recepcion: un fallo del analisis no impide guardar la evidencia.
 * Ninguna prueba llama a la IA.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\View;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\Departamento;
use App\Models\Mesa;
use App\Models\Municipio;
use App\Models\PuestoVotacion;
use App\Models\Role;
use App\Models\TestigoAsignacion;
use App\Models\User;
use App\Services\E14\CalidadFotoEnvio;
use App\Services\NovedadImagenService;
use App\Services\NovedadService;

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

echo "=== Datos ===\n";

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach ([
    'novedad_evidencias', 'incidencias_mesa', 'reclamaciones_mesa',
    'testigo_asignaciones', 'campana_user', 'campanas', 'cargos_electorales',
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
    'nombre' => 'Colegio Nacional', 'direccion' => 'Calle 1', 'numero_mesas' => 2,
]);
$mesa = Mesa::create(['numero' => '001', 'puesto_votacion_id' => $puesto->getKey(), 'votantes_habilitados' => 350]);
$rolTestigo = Role::where('name', 'testigo')->first();
$testigo = User::create([
    'email' => 'testigo-novedad@plataforma.test', 'password' => Hash::make('ClaveSegura123'),
    'first_name' => 'Nombre', 'last_name' => 'Apellido', 'document_type' => 'CC', 'document_number' => '4444444444',
    'role_id' => $rolTestigo->getKey(), 'is_active' => true,
]);
$cargoCampana = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create([
    'nombre' => 'Campana N', 'slug' => 'campana-n', 'cargo_electoral_id' => $cargoCampana->getKey(),
    'fecha_eleccion' => '2027-10-25', 'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'Candidata', 'estado' => 'activa',
]);
$testigo->campanas()->attach($campana->getKey(), ['role_id' => $rolTestigo->getKey(), 'is_active' => 1]);
TestigoAsignacion::asignar([
    'campana_id' => $campana->getKey(), 'user_id' => $testigo->getKey(),
    'puesto_votacion_id' => $puesto->getKey(), 'mesa_id' => null, 'tipo' => 'principal', 'is_active' => true,
]);

$buenaB64 = base64_encode(comoJpeg(actaSintetica(900, 1500)));
$malaB64 = base64_encode(comoJpeg(oscurecida(actaSintetica(900, 1500), 0.88)));
$servicio = new NovedadService();

function uuidNuevo(): string
{
    $b = random_bytes(16);
    $b[6] = chr((ord($b[6]) & 0x0f) | 0x40);
    $b[8] = chr((ord($b[8]) & 0x3f) | 0x80);
    $h = bin2hex($b);

    return substr($h, 0, 8) . '-' . substr($h, 8, 4) . '-' . substr($h, 12, 4) . '-' . substr($h, 16, 4) . '-' . substr($h, 20, 12);
}

function incidencia(NovedadService $s, array $imagenes, mixed $calidad = null): array
{
    global $testigo, $puesto, $mesa;

    return $s->crearIncidencia($testigo, [
        'tipo' => 'irregularidad_conteo', 'puesto_id' => $puesto->getKey(), 'mesa_id' => $mesa->getKey(),
        'descripcion' => 'Los jurados contaron dos veces la misma urna.', 'uuid_cliente' => uuidNuevo(),
    ], $imagenes, $calidad);
}

/** @return list<array<string, mixed>> entradas de calidad de la auditoria (decodificadas) */
function entradasCalidad(string $entidad, int $id): array
{
    global $db;

    return array_map(
        static fn (array $f): array => json_decode((string) $f['datos'], true),
        $db->select('SELECT `datos` FROM `auditoria` WHERE `entidad` = ? AND `entidad_id` = ? AND `accion` = ? ORDER BY `id`', [$entidad, $id, $entidad . '.calidad_fotos'])
    );
}

$urlFoto = static fn (int $id): string => '/f/' . $id;

echo "=== 1. Incidencia con foto buena ===\n";

$r1 = incidencia($servicio, [$buenaB64]);
$id1 = (int) $r1['registro']['id'];
comprobar('la incidencia se crea con su foto', $r1['creada'] === true && $r1['imagenes_rechazadas'] === 0);
$e1 = entradasCalidad('incidencia', $id1);
comprobar('queda una entrada de calidad con el analisis del servidor', count($e1) === 1 && ($e1[0]['fotos'][0]['servidor']['nivel'] ?? null) !== null, json_encode($e1));
comprobar('foto buena: no requiere revision', ($e1[0]['requiere_revision'] ?? null) === false && $e1[0]['fotos'][0]['mala'] === false, json_encode($e1));
comprobar('sin calidad_fotos del cliente: cliente = null (cliente viejo)', $e1[0]['fotos'][0]['cliente'] === null);

echo "=== 2. Incidencia con foto mala: no se bloquea, se marca ===\n";

$r2 = incidencia($servicio, [$malaB64], [['nivel' => 'ok', 'motivos' => [], 'metricas' => ['brillo' => 120]]]);
$id2 = (int) $r2['registro']['id'];
comprobar('la foto mala se guarda igual (201 logico)', $r2['creada'] === true && $r2['imagenes_rechazadas'] === 0);
$e2 = entradasCalidad('incidencia', $id2);
comprobar('el servidor la clasifica mala aunque el cliente dijera ok', ($e2[0]['fotos'][0]['servidor']['nivel'] ?? '') === 'mala' && ($e2[0]['fotos'][0]['cliente']['nivel'] ?? '') === 'ok', json_encode($e2));
comprobar('requiere_revision = true', ($e2[0]['requiere_revision'] ?? null) === true);
$ev2 = $servicio->evidencias('incidencia', $id2, $urlFoto);
comprobar('evidencias() expone la calidad de la foto', count($ev2) === 1 && ($ev2[0]['calidad']['mala'] ?? null) === true && ($ev2[0]['calidad']['servidor']['nivel'] ?? '') === 'mala', json_encode($ev2));
$hist2 = array_column($servicio->historial('incidencia', $id2), 'accion');
comprobar('el historial de la novedad incluye la accion de calidad', in_array('incidencia.calidad_fotos', $hist2, true), json_encode($hist2));

echo "=== 3. Foto forzada por el cliente ===\n";

$r3 = incidencia($servicio, [$buenaB64], [['nivel' => 'mala', 'motivos' => ['borrosa'], 'forzada' => true, 'intentos' => 3, 'basura' => 'x']]);
$id3 = (int) $r3['registro']['id'];
$e3 = entradasCalidad('incidencia', $id3);
comprobar('forzada: requiere revision aunque el servidor la vea buena', ($e3[0]['requiere_revision'] ?? null) === true && ($e3[0]['fotos'][0]['cliente']['forzada'] ?? null) === true, json_encode($e3));
comprobar('lo declarado por el cliente se sanea (sin claves desconocidas)', !array_key_exists('basura', $e3[0]['fotos'][0]['cliente']) && ($e3[0]['fotos'][0]['cliente']['intentos'] ?? 0) === 3);

echo "=== 4. Reclamacion ===\n";

$r4 = $servicio->crearReclamacion($testigo, [
    'mesa_id' => $mesa->getKey(), 'causal' => 'error_aritmetico', 'hechos' => 'Las sumas del acta no cuadran con el total.', 'uuid_cliente' => uuidNuevo(),
], [$malaB64, $buenaB64], null);
$id4 = (int) $r4['registro']['id'];
$e4 = entradasCalidad('reclamacion', $id4);
comprobar('reclamacion con dos fotos: una entrada con dos fotos', count($e4) === 1 && count($e4[0]['fotos']) === 2, json_encode($e4));
comprobar('una mala y una buena: requiere revision y solo la primera es mala', ($e4[0]['requiere_revision'] ?? null) === true && $e4[0]['fotos'][0]['mala'] === true && $e4[0]['fotos'][1]['mala'] === false);

echo "=== 5. Adjuntar evidencias ===\n";

$a5 = $servicio->adjuntarEvidencias('incidencia', $id1, $testigo, [$malaB64], [['nivel' => 'mala', 'forzada' => true, 'intentos' => 3]]);
comprobar('adjuntar acepta la foto mala', $a5['adjuntadas'] === 1);
$e5 = entradasCalidad('incidencia', $id1);
comprobar('adjuntar deja otra entrada de calidad que requiere revision', count($e5) === 2 && ($e5[1]['requiere_revision'] ?? null) === true, json_encode($e5));
$ev5 = $servicio->evidencias('incidencia', $id1, $urlFoto);
comprobar('evidencias(): la foto nueva trae calidad y la primera conserva la suya', count($ev5) === 2 && ($ev5[0]['calidad']['mala'] ?? null) === false && ($ev5[1]['calidad']['mala'] ?? null) === true);
$rep5 = $servicio->adjuntarEvidencias('incidencia', $id1, $testigo, [$malaB64], null);
comprobar('reenviar la misma foto no duplica ni crea otra entrada', $rep5['repetidas'] === 1 && count(entradasCalidad('incidencia', $id1)) === 2);

echo "=== 6. Un fallo del analisis NUNCA rompe la recepcion ===\n";

$roto = new NovedadService(new NovedadImagenService(), new CalidadFotoEnvio(static function (string $crudo): ?array {
    throw new RuntimeException('GD reventó');
}));
$r6 = incidencia($roto, [$buenaB64]);
$id6 = (int) $r6['registro']['id'];
comprobar('analisis que lanza: la incidencia y su foto se guardan', $r6['creada'] === true && $r6['imagenes_rechazadas'] === 0 && count($roto->evidencias('incidencia', $id6, $urlFoto)) === 1);
$e6 = entradasCalidad('incidencia', $id6);
comprobar('la entrada queda con servidor = null', count($e6) === 1 && $e6[0]['fotos'][0]['servidor'] === null && $e6[0]['requiere_revision'] === false, json_encode($e6));

$r7 = incidencia($servicio, [$buenaB64], 'no-es-un-arreglo');
comprobar('calidad_fotos con formato invalido se ignora sin romper', $r7['creada'] === true && array_key_exists('cliente', entradasCalidad('incidencia', (int) $r7['registro']['id'])[0]['fotos'][0]) && entradasCalidad('incidencia', (int) $r7['registro']['id'])[0]['fotos'][0]['cliente'] === null);

$r8 = incidencia($servicio, []);
comprobar('sin fotos no se escribe entrada de calidad', $r8['creada'] === true && entradasCalidad('incidencia', (int) $r8['registro']['id']) === []);

$r9 = incidencia($servicio, ['esto-no-es-una-imagen!!']);
comprobar('una imagen invalida se cuenta como rechazada y no escribe calidad', $r9['imagenes_rechazadas'] === 1 && entradasCalidad('incidencia', (int) $r9['registro']['id']) === []);

echo "=== 7. Calidad consultable: columnas, insignia y filtro ===\n";

$flag = static fn (string $tabla, int $id): int => (int) ($db->selectOne("SELECT `requiere_revision_foto` AS f FROM `{$tabla}` WHERE `id` = ?", [$id])['f'] ?? -1);
comprobar('foto buena: requiere_revision_foto = 0', $flag('incidencias_mesa', $id6) === 0 && $flag('incidencias_mesa', (int) $r7['registro']['id']) === 0);
comprobar('foto mala: requiere_revision_foto = 1 en la incidencia', $flag('incidencias_mesa', $id2) === 1);
comprobar('foto forzada (servidor la ve buena): requiere_revision_foto = 1', $flag('incidencias_mesa', $id3) === 1);
comprobar('reclamacion con una foto mala: requiere_revision_foto = 1', $flag('reclamaciones_mesa', $id4) === 1);
comprobar('adjuntar una foto mala marca una incidencia que estaba limpia', $flag('incidencias_mesa', $id1) === 1);

$col = $db->select('SELECT `id`, `calidad_foto` FROM `novedad_evidencias` WHERE `entidad` = ? AND `entidad_id` = ? ORDER BY `id`', ['incidencia', $id2]);
$jsonCol = json_decode((string) ($col[0]['calidad_foto'] ?? ''), true);
comprobar('la calidad queda en novedad_evidencias.calidad_foto (JSON)', is_array($jsonCol) && ($jsonCol['servidor']['nivel'] ?? '') === 'mala' && ($jsonCol['mala'] ?? null) === true, json_encode($col));

// evidencias() da prioridad a la columna (la auditoria es solo de insercion y queda como respaldo).
$db->affectingStatement('UPDATE `novedad_evidencias` SET `calidad_foto` = ? WHERE `id` = ?', [json_encode(['servidor' => ['nivel' => 'aviso', 'motivos' => []], 'cliente' => null, 'mala' => false]), (int) $col[0]['id']]);
$ev7 = $servicio->evidencias('incidencia', $id2, $urlFoto);
comprobar('evidencias() lee la columna', ($ev7[0]['calidad']['servidor']['nivel'] ?? '') === 'aviso' && ($ev7[0]['calidad']['mala'] ?? null) === false, json_encode($ev7[0]['calidad'] ?? null));

$lista = $servicio->listarIncidencias(['foto_revisar' => '1']);
$ids = array_column($lista['data'], 'id');
comprobar('filtro foto_revisar en incidencias: solo las marcadas', in_array($id3, $ids, true) && in_array($id1, $ids, true) && !in_array($id6, $ids, true) && !in_array((int) $r7['registro']['id'], $ids, true), json_encode($ids));
comprobar('el listado expone requiere_revision_foto', ($lista['data'][0]['requiere_revision_foto'] ?? null) === true);
comprobar('sin filtro: salen todas', count($servicio->listarIncidencias([])['data']) > count($ids));
$listaR = $servicio->listarReclamaciones(['foto_revisar' => '1']);
comprobar('filtro foto_revisar en reclamaciones', array_column($listaR['data'], 'id') === [$id4], json_encode($listaR['data']));

echo "=== 8. Vistas: insignia y calidad por evidencia ===\n";

$htmlCal = View::render('components/calidad-evidencia', ['calidad' => ['servidor' => ['nivel' => 'mala', 'motivos' => ['borrosa', 'oscura']], 'cliente' => ['nivel' => 'mala', 'forzada' => true, 'intentos' => 3], 'mala' => true]]);
comprobar('detalle de evidencia: nivel, motivos y envio por excepcion', str_contains($htmlCal, 'Calidad mala') && str_contains($htmlCal, 'borrosa, muy oscura') && str_contains($htmlCal, 'por excepción'), $htmlCal);
comprobar('sin calidad: indica "sin análisis"', str_contains(View::render('components/calidad-evidencia', ['calidad' => null]), 'sin análisis'));

$db->exec('DELETE FROM novedad_evidencias');

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
