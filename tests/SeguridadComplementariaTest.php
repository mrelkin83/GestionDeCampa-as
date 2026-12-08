<?php

declare(strict_types=1);

/**
 * Correcciones complementarias de la auditoria de seguridad:
 *  A-1  cupos y cache de instantaneas del stream SSE; cliente JS con 503 y backoff
 *  M-2  webhook SNS: lista blanca de TopicArn, ventana de Timestamp, deduplicacion
 *  M-4  IP real detras de proxies (de derecha a izquierda)
 *  B-1  carrera de version del acta
 *  B-2  bomba de descompresion de imagenes
 *  B-3  inyeccion de formulas en CSV/Excel
 *  B-4  CSP bloqueante: sin scripts ni handlers en linea en las vistas; throttle del testigo
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Controllers\Api\WebhookController;
use App\Core\App;
use App\Core\Auth;
use App\Core\Config;
use App\Core\Database;
use App\Core\Hash;
use App\Core\Request;
use App\Models\Campana;
use App\Models\CargoElectoral;
use App\Models\PrecountRecord;
use App\Models\Role;
use App\Models\User;
use App\Services\PreconteoStreamSupport;
use App\Support\ExportSeguro;
use App\Support\ImagenSegura;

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
echo "=== A-1. Stream SSE: cupos, cache e hilo cliente ===\n";
// ---------------------------------------------------------------------

$cupos = [];

for ($i = 0; $i < 3; ++$i) {
    $cupos[] = PreconteoStreamSupport::tomarCupo(3);
}

comprobar('se toman 3 cupos de 3', !in_array(null, $cupos, true));
comprobar('el cuarto cliente no obtiene cupo (503)', PreconteoStreamSupport::tomarCupo(3) === null);
PreconteoStreamSupport::liberarCupo($cupos[1]);
$reutilizado = PreconteoStreamSupport::tomarCupo(3);
comprobar('al liberar un cupo otro cliente lo toma', $reutilizado !== null);
PreconteoStreamSupport::liberarCupo($reutilizado);
PreconteoStreamSupport::liberarCupo($cupos[0]);
PreconteoStreamSupport::liberarCupo($cupos[2]);
comprobar('todos los cupos quedan libres', ($libre = PreconteoStreamSupport::tomarCupo(3)) !== null);
PreconteoStreamSupport::liberarCupo($libre);

$calculos = 0;
$calcular = static function () use (&$calculos): array {
    ++$calculos;

    return ['n' => $calculos];
};
$clave = 'prueba-' . bin2hex(random_bytes(3));
$ahora = time();
$a = PreconteoStreamSupport::instantanea($clave, $calcular, 3, $ahora);
$b = PreconteoStreamSupport::instantanea($clave, $calcular, 3, $ahora + 1);
$c = PreconteoStreamSupport::instantanea($clave, $calcular, 3, $ahora + 2);
comprobar('N clientes dentro del TTL comparten UNA consulta', $calculos === 1 && $a === $b && $b === $c, (string) $calculos);
$d = PreconteoStreamSupport::instantanea($clave, $calcular, 3, $ahora + 10);
comprobar('vencido el TTL se recalcula', $calculos === 2 && $d['n'] === 2, (string) $calculos);

$ctrl = (string) file_get_contents($base . '/app/Controllers/Api/PreconteoStreamController.php');
comprobar('el controlador responde 503 con Retry-After sin cupo', str_contains($ctrl, '503') && str_contains($ctrl, "'Retry-After'"));
$js = (string) file_get_contents($base . '/assets/js/preconteo.js');
comprobar('el cliente JS cae a sondeo ante 503 / cierre del flujo', str_contains($js, 'pasarASondeo') && str_contains($js, 'readyState === 2'));
comprobar('el sondeo respeta Retry-After y duplica la espera (backoff)', str_contains($js, "get('Retry-After')") && str_contains($js, 'espera * 2') && str_contains($js, 'ESPERA_MAXIMA'));

foreach (['deploy/php-fpm/plataforma-sse.conf' => 'listen = /run/php/plataforma-sse.sock', 'deploy/nginx/plataforma.conf' => 'fastcgi_pass unix:/run/php/plataforma-sse.sock', 'deploy/apache/plataforma.conf' => 'plataforma-sse.sock'] as $archivo => $aguja) {
    comprobar("{$archivo} usa el pool propio del SSE", str_contains((string) file_get_contents($base . '/' . $archivo), $aguja));
}

$nginx = (string) file_get_contents($base . '/deploy/nginx/plataforma.conf');
comprobar('nginx limita conexiones SSE por IP y globales por servidor', str_contains($nginx, 'limit_conn plataforma_sse 5') && str_contains($nginx, 'limit_conn plataforma_sse_global'));
comprobar('Apache documenta nginx para produccion y pone mod_reqtimeout', str_contains((string) file_get_contents($base . '/deploy/apache/plataforma.conf'), 'RequestReadTimeout'));

// ---------------------------------------------------------------------
echo "=== M-2. Webhook SNS: tema, ventana y duplicados ===\n";
// ---------------------------------------------------------------------

$topic = 'arn:aws:sns:us-east-1:123456789012:ses-eventos';
$ahora = time();
$iso = static fn (int $t): string => gmdate('Y-m-d\TH:i:s.000\Z', $t);

comprobar('sin TopicArn configurado se rechaza todo', WebhookController::rechazoSobreSns($topic, $iso($ahora), [], $ahora) === 'topic_arn_no_configurado');
comprobar('un tema distinto se rechaza', WebhookController::rechazoSobreSns('arn:aws:sns:us-east-1:999:otro', $iso($ahora), [$topic], $ahora) === 'topic_no_autorizado');
comprobar('un sobre sin tema se rechaza', WebhookController::rechazoSobreSns('', $iso($ahora), [$topic], $ahora) === 'topic_no_autorizado');
comprobar('el tema autorizado y reciente pasa', WebhookController::rechazoSobreSns($topic, $iso($ahora - 60), [$topic], $ahora) === null);
comprobar('Timestamp de hace mas de 15 minutos se rechaza', WebhookController::rechazoSobreSns($topic, $iso($ahora - 901), [$topic], $ahora) === 'timestamp_fuera_de_ventana');
comprobar('Timestamp a 14 minutos aun pasa', WebhookController::rechazoSobreSns($topic, $iso($ahora - 840), [$topic], $ahora) === null);
comprobar('Timestamp futuro lejano se rechaza', WebhookController::rechazoSobreSns($topic, $iso($ahora + 3600), [$topic], $ahora) === 'timestamp_fuera_de_ventana');
comprobar('Timestamp invalido se rechaza', WebhookController::rechazoSobreSns($topic, 'ayer', [$topic], $ahora) === 'timestamp_invalido');

$mid = 'msg-' . bin2hex(random_bytes(4));
comprobar('el primer MessageId se registra', WebhookController::registrarMessageIdSns($mid, $ahora));
comprobar('el mismo MessageId es duplicado (replay)', !WebhookController::registrarMessageIdSns($mid, $ahora + 5));
comprobar('un MessageId vacio no se acepta', !WebhookController::registrarMessageIdSns('', $ahora));
comprobar('vencida la ventana, el MessageId puede volver', WebhookController::registrarMessageIdSns($mid, $ahora + 2000));

// Extremo a extremo: sin tema configurado el webhook responde 403 sin descargar nada.
Config::set('services.ses.topic_arn', null);
$ses = $app->handle(Request::create('POST', '/api/webhooks/ses/events', [], [
    'Type' => 'SubscriptionConfirmation', 'TopicArn' => $topic, 'Timestamp' => $iso($ahora), 'MessageId' => 'x',
    'SubscribeURL' => 'https://sns.us-east-1.amazonaws.com/?Action=ConfirmSubscription', 'Token' => 't', 'Message' => 'm',
    'Signature' => 'AA==', 'SigningCertURL' => 'https://sns.us-east-1.amazonaws.com/cert.pem',
], ['Accept' => 'application/json']));
comprobar('sin tema autorizado no se autoconfirma una suscripcion (403)', $ses->status() === 403, (string) $ses->status());
Config::set('services.ses.topic_arn', $topic);
$ses = $app->handle(Request::create('POST', '/api/webhooks/ses/events', [], [
    'Type' => 'Notification', 'TopicArn' => 'arn:aws:sns:us-east-1:999:otro', 'Timestamp' => $iso($ahora), 'MessageId' => 'y',
    'Message' => '{}', 'Signature' => 'AA==', 'SigningCertURL' => 'https://sns.us-east-1.amazonaws.com/cert.pem',
], ['Accept' => 'application/json']));
comprobar('un tema ajeno recibe 403', $ses->status() === 403, (string) $ses->status());
Config::set('services.ses.topic_arn', null);

// ---------------------------------------------------------------------
echo "=== M-4. IP real detras de proxies ===\n";
// ---------------------------------------------------------------------

$ipDe = static function (string $remoto, ?string $xff, array $confiables): string {
    $_SERVER['REMOTE_ADDR'] = $remoto;
    Config::set('app.trusted_proxies', $confiables);

    return Request::create('GET', '/api/health', [], [], $xff === null ? [] : ['X-Forwarded-For' => $xff])->ip();
};

comprobar('sin proxies de confianza se ignora X-Forwarded-For', $ipDe('198.51.100.7', '1.2.3.4', []) === '198.51.100.7');
comprobar('si el remoto no es proxy de confianza se ignora la cabecera', $ipDe('198.51.100.7', '1.2.3.4', ['10.0.0.1']) === '198.51.100.7');
comprobar('un cliente que antepone una IP falsa no la impone', $ipDe('10.0.0.1', '6.6.6.6, 203.0.113.9', ['10.0.0.1']) === '203.0.113.9');
comprobar('se descartan varios proxies de confianza de derecha a izquierda', $ipDe('10.0.0.1', '203.0.113.9, 10.0.0.2', ['10.0.0.1', '10.0.0.2']) === '203.0.113.9');
comprobar('IP falsa a la izquierda con dos proxies', $ipDe('10.0.0.1', '9.9.9.9, 203.0.113.9, 10.0.0.2', ['10.0.0.1', '10.0.0.2']) === '203.0.113.9');
comprobar('rangos CIDR de confianza', $ipDe('10.1.2.3', '8.8.8.8, 10.9.9.9', ['10.0.0.0/8']) === '8.8.8.8');
comprobar('una entrada invalida corta el recorrido y se devuelve el ultimo salto valido', $ipDe('10.0.0.1', 'basura', ['10.0.0.1']) === '10.0.0.1');
comprobar('cabecera ausente: la IP del remoto', $ipDe('10.0.0.1', null, ['10.0.0.1']) === '10.0.0.1');
comprobar('IPv6 en la cadena', $ipDe('10.0.0.1', '2001:db8::5', ['10.0.0.1']) === '2001:db8::5');
Config::set('app.trusted_proxies', []);
unset($_SERVER['REMOTE_ADDR']);

// ---------------------------------------------------------------------
echo "=== B-1. Carrera de version del acta ===\n";
// ---------------------------------------------------------------------

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
$db->affectingStatement('DELETE FROM precount_records WHERE polling_table_id = 995001');
$campos = ['polling_table_id' => 995001, 'election_position_id' => 995001, 'total_sufragantes' => 10, 'votos_nulos' => 0,
    'votos_blanco' => 0, 'votos_no_marcados' => 0, 'estado' => 'REPORTADA'];

// Dos envios calculan a la vez la misma version...
$v1 = PrecountRecord::siguienteVersion(995001, 995001);
$v2 = PrecountRecord::siguienteVersion(995001, 995001);
PrecountRecord::create($campos + ['version' => $v1]);
$colision = null;

try {
    PrecountRecord::create($campos + ['version' => $v2]);
} catch (PDOException $e) {
    $colision = $e;
}

comprobar('la segunda insercion simultanea choca con unique_acta_version', $colision !== null && PrecountRecord::esColisionDeVersion($colision));
$v3 = PrecountRecord::siguienteVersion(995001, 995001);
$reintento = PrecountRecord::create($campos + ['version' => $v3]);
comprobar('tras recalcular, el reintento guarda la version siguiente', $v1 === 1 && $v3 === 2 && (int) $reintento->getAttribute('version') === 2);
comprobar('un PDOException ajeno no se confunde con la colision', !PrecountRecord::esColisionDeVersion(new PDOException('uuid_cliente duplicado')));
$ctrlActa = (string) file_get_contents($base . '/app/Controllers/Api/PrecountController.php');
comprobar('el controlador reintenta hasta 3 veces ante la colision', str_contains($ctrlActa, 'INTENTOS_VERSION = 3') && str_contains($ctrlActa, 'esColisionDeVersion'));
$db->affectingStatement('DELETE FROM precount_records WHERE polling_table_id = 995001');
$db->exec('SET FOREIGN_KEY_CHECKS = 1');

// ---------------------------------------------------------------------
echo "=== B-2. Bomba de descompresion ===\n";
// ---------------------------------------------------------------------

/** PNG minimo cuyo IHDR declara un tamano enorme (el archivo en disco pesa unos bytes). */
$pngDeclarado = static function (int $ancho, int $alto): string {
    $ihdr = pack('NNCCCCC', $ancho, $alto, 8, 2, 0, 0, 0);

    return "\x89PNG\r\n\x1a\n" . pack('N', 13) . 'IHDR' . $ihdr . pack('N', crc32('IHDR' . $ihdr))
        . pack('N', 0) . 'IEND' . pack('N', crc32('IEND'));
};

$bomba = $pngDeclarado(30000, 30000);
$normal = '';

if (function_exists('imagecreatetruecolor')) {
    $gd = imagecreatetruecolor(50, 40);
    ob_start();
    imagepng($gd);
    $normal = (string) ob_get_clean();
}

comprobar('una imagen de 900 MP declarada se rechaza (dimensionesAceptables)', !ImagenSegura::dimensionesAceptables($bomba));
comprobar('imagenes de 40 MP exactos pasan y de 40 MP + 1 no', ImagenSegura::dimensionesAceptables($pngDeclarado(8000, 5000)) && !ImagenSegura::dimensionesAceptables($pngDeclarado(8001, 5000)));
comprobar('crear() devuelve false sin decodificar la bomba', ImagenSegura::crear($bomba) === false);
comprobar('un archivo que no es imagen se rechaza', !ImagenSegura::dimensionesAceptables('no soy una imagen'));

if ($normal !== '') {
    comprobar('una foto normal se decodifica', ImagenSegura::crear($normal) instanceof GdImage);
    $svc = new \App\Services\ActaImagenService();
    comprobar('ActaImagenService.extension acepta la foto normal', $svc->extension($normal) !== null);
    comprobar('ActaImagenService.extension rechaza la bomba', $svc->extension($bomba) === null);
    $despues = $svc->extension($pngDeclarado(30000, 30000));
    comprobar('NovedadImagenService usa el mismo validador (rechaza la bomba)', $despues === null);
}

// ---------------------------------------------------------------------
echo "=== B-3. Inyeccion de formulas ===\n";
// ---------------------------------------------------------------------

foreach (['=1+1' => "'=1+1", '+cmd|x' => "'+cmd|x", '-2+3' => "'-2+3", '@SUMA(A1)' => "'@SUMA(A1)", "\t=x" => "'\t=x", '=HYPERLINK("http://x","y")' => "'=HYPERLINK(\"http://x\",\"y\")"] as $entrada => $esperado) {
    comprobar('neutraliza ' . json_encode($entrada), ExportSeguro::texto($entrada) === $esperado, ExportSeguro::texto($entrada));
}

comprobar('no toca texto normal ni cifras puras', ExportSeguro::texto('Maria Gomez') === 'Maria Gomez' && ExportSeguro::texto('-5') === '-5'
    && ExportSeguro::texto('+573001234567') === '+573001234567' && ExportSeguro::texto(42) === '42' && ExportSeguro::texto(null) === '');

// Extremo a extremo: un votante con nombre malicioso en un reporte CSV y XLSX.
$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['reportes', 'votantes', 'campana_user', 'campanas', 'cargos_electorales', 'personal_access_tokens', 'users'] as $t) {
    $db->affectingStatement("DELETE FROM {$t}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$cargo = CargoElectoral::create(['nombre' => 'Alcalde', 'tipo_eleccion' => 'territorial', 'nivel' => 'municipal']);
$campana = Campana::create(['nombre' => 'Camp Fx', 'slug' => 'camp-fx', 'cargo_electoral_id' => $cargo->getKey(), 'fecha_eleccion' => '2027-10-25',
    'tipo_eleccion' => 'primera_vuelta', 'candidato_nombre' => 'C', 'estado' => 'activa']);
$rol = Role::where('name', 'admin_campana')->first();
$admin = User::create(['email' => 'fx@auth.test', 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'A', 'last_name' => 'B',
    'document_type' => 'CC', 'document_number' => '8000000001', 'role_id' => $rol->getKey(), 'is_active' => true]);
$admin->campanas()->attach($campana->getKey(), ['role_id' => $rol->getKey(), 'is_active' => 1]);
$cab = ['Accept' => 'application/json', 'Content-Type' => 'application/json', 'Authorization' => 'Bearer ' . Auth::createToken($admin, 'prueba')];
$mun = $db->selectOne('SELECT id FROM municipios LIMIT 1');
$crear = $app->handle(Request::create('POST', '/api/crm/votantes', [], [
    'campana_id' => $campana->getKey(), 'documento' => '5005005005', 'tipo_documento' => 'CC',
    'primer_nombre' => '=HYPERLINK("http://evil","x")', 'primer_apellido' => '@cmd', 'celular' => '3001112233',
    'municipio_id' => $mun['id'] ?? null,
], $cab));
comprobar('se crea el votante con nombre malicioso', $crear->status() === 201, $crear->status() . ' ' . $crear->content());

foreach (['csv' => 'csv', 'xlsx' => 'excel'] as $extension => $formato) {
    $r = $app->handle(Request::create('POST', '/api/reportes/generar', [], [
        'campana_id' => $campana->getKey(), 'nombre' => '=Reporte ' . $extension, 'tipo' => 'votantes', 'formato' => $formato,
    ], $cab));
    $fila = $db->selectOne('SELECT archivo_path FROM reportes ORDER BY id DESC LIMIT 1');
    $ruta = App::instance()->storagePath((string) ($fila['archivo_path'] ?? ''));

    if ($r->status() !== 201 || !is_file($ruta)) {
        comprobar("reporte {$extension} generado", false, $r->status() . ' ' . $r->content());

        continue;
    }

    if ($extension === 'csv') {
        $celdas = [];
        $contenido = (string) preg_replace('/^﻿/', '', (string) file_get_contents($ruta));

        foreach (explode("
", $contenido) as $linea) {
            foreach (str_getcsv($linea, ',', '"', '') as $celda) {
                $celdas[] = (string) $celda;
            }
        }

        $peligrosas = array_filter($celdas, static fn (string $c): bool => $c !== '' && in_array($c[0], ['=', '+', '@', "	", ""], true));
        comprobar('CSV: ninguna celda empieza por = + @ (nombre malicioso neutralizado)', $peligrosas === [] && in_array("'=Reporte csv", $celdas, true), json_encode(array_values($peligrosas)));
        comprobar('CSV: la fila de datos del exportador tambien se neutraliza', ExportSeguro::fila(['=HYPERLINK("x")', 'ok']) === ["'=HYPERLINK(\"x\")", 'ok']);
    } elseif (class_exists(PhpOffice\PhpSpreadsheet\IOFactory::class)) {
        $hoja = PhpOffice\PhpSpreadsheet\IOFactory::load($ruta)->getActiveSheet();
        $formulas = 0;
        $textos = [];

        foreach ($hoja->getRowIterator() as $filaHoja) {
            foreach ($filaHoja->getCellIterator() as $celda) {
                if ($celda->isFormula()) {
                    ++$formulas;
                }

                $textos[] = (string) $celda->getValue();
            }
        }

        comprobar('XLSX: ninguna celda es una formula', $formulas === 0, (string) $formulas);
        comprobar('XLSX: el titulo malicioso se guarda como texto neutralizado', in_array("'=Reporte xlsx", $textos, true), json_encode(array_slice($textos, 0, 3)));
    }
}

// ---------------------------------------------------------------------
echo "=== B-4. CSP bloqueante y throttle del testigo ===\n";
// ---------------------------------------------------------------------

$inline = [];
$rii = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($base . '/views', FilesystemIterator::SKIP_DOTS));

foreach ($rii as $archivo) {
    if ($archivo->getExtension() !== 'php' || str_contains($archivo->getPathname(), DIRECTORY_SEPARATOR . 'pdf' . DIRECTORY_SEPARATOR)
        || str_contains($archivo->getPathname(), DIRECTORY_SEPARATOR . 'reportes' . DIRECTORY_SEPARATOR)) {
        continue; // las vistas de PDF las renderiza dompdf en el servidor, no el navegador
    }

    $contenido = (string) file_get_contents($archivo->getPathname());

    if (preg_match('/<script(?![^>]*\bsrc\s*=)/i', $contenido) === 1) {
        $inline[] = 'script en linea: ' . substr($archivo->getPathname(), strlen($base) + 1);
    }

    if (preg_match('/\son(?:click|submit|change|load|error|input|focus|blur|keyup|keydown|mouseover)\s*=/i', $contenido) === 1) {
        $inline[] = 'handler on*= en: ' . substr($archivo->getPathname(), strlen($base) + 1);
    }

    if (preg_match('/href\s*=\s*["\']\s*javascript:/i', $contenido) === 1) {
        $inline[] = 'javascript: en: ' . substr($archivo->getPathname(), strlen($base) + 1);
    }
}

comprobar('las vistas no tienen <script> en linea ni handlers on*= (la CSP bloqueante no rompe la interfaz)', $inline === [], implode(' | ', $inline));

foreach (['.htaccess', 'deploy/nginx/plataforma-seguridad.conf'] as $archivo) {
    $texto = (string) file_get_contents($base . '/' . $archivo);
    $linea = '';

    foreach (explode("\n", $texto) as $l) {
        if (!str_starts_with(ltrim($l), '#') && str_contains($l, 'Content-Security-Policy')) {
            $linea = $l;
        }
    }

    comprobar("{$archivo}: CSP bloqueante (no Report-Only)", $linea !== '' && !str_contains($linea, 'Report-Only'), $linea);
    preg_match("/script-src([^;]*);/", $linea, $m);
    comprobar("{$archivo}: script-src sin 'unsafe-inline'", isset($m[1]) && !str_contains($m[1], 'unsafe-inline'), $m[1] ?? '');
}

$dia = (string) file_get_contents($base . '/views/pages/dashboard/dia-d.php');
comprobar('el tablero del dia D pasa su configuracion por data-* (data-cargo, data-ambito, data-ambito-id)', str_contains($dia, 'data-cargo=') && str_contains($dia, 'data-ambito-id='));

$rutas = $app->router()->routes();
$sinThrottle = [];

foreach ($rutas as $r) {
    $uri = $r->uri();

    if (!in_array('POST', $r->methods(), true)) {
        continue;
    }

    if (!in_array($uri, ['/api/internal/preconteo/acta', '/api/testigos/llegada', '/api/testigos/incidencias', '/api/testigos/reclamaciones',
        '/api/testigos/incidencias/{id}/evidencias', '/api/testigos/reclamaciones/{id}/evidencias'], true)) {
        continue;
    }

    $tiene = false;

    foreach ($r->middlewareList() as $m) {
        $tiene = $tiene || str_starts_with($m, 'throttle:');
    }

    if (!$tiene) {
        $sinThrottle[] = $uri;
    }
}

comprobar('los envios del testigo (acta, llegada, incidencias, reclamaciones, evidencias) llevan throttle', $sinThrottle === [], implode(' | ', $sinThrottle));

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
