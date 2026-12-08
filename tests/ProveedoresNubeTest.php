<?php

declare(strict_types=1);

/**
 * Claude en Amazon Bedrock y en Google Vertex AI como proveedores de respaldo del lector de E-14.
 *
 * Todo con transporte PSR-18 simulado y credenciales falsas: NINGUNA llamada a AWS, Google ni Anthropic.
 * Cubre la migracion, la validacion de region y credenciales, el cifrado y el no-filtrado de secretos,
 * la construccion del cliente correcto por formato (URL, firma SigV4, token OAuth), la conmutacion en
 * cadena (anthropic 503 -> bedrock; bedrock 503 -> vertex), el costo, la prueba de conexion, el
 * configurador de consola y el controlador de ajustes.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Controllers\Api\AjustesIaController;
use App\Core\App;
use App\Core\Cifrado;
use App\Core\Config;
use App\Core\Database;
use App\Core\Request;
use App\Services\ConfiguradorIaCli;
use App\Services\CortacircuitosIa;
use App\Services\E14\CadenaLectorE14;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\LectorE14Exception;
use App\Services\E14\TokenGoogleConTimeout;
use App\Services\PreciosIaService;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;
use App\Services\ProveedorNube;
use Google\Auth\FetchAuthTokenInterface;
use GuzzleHttp\Psr7\Response;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;

App::boot($base);
$db = Database::connection();
Config::set('app.env', 'local');
Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));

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

/** Transporte PSR-18 falso: anota las peticiones y responde un mensaje de Claude o el error pedido. */
final class TransporteNube implements ClientInterface
{
    /** @var list<RequestInterface> */
    public array $peticiones = [];

    /**
     * @param array<string, int> $porHost estado por host (si el host no esta, vale $estado)
     * @param array<string, string> $cuerposPorHost cuerpo de error por host
     */
    public function __construct(public int $estado = 200, public ?string $cuerpoError = null, public string $modeloRespuesta = 'claude-sonnet-5-5', public array $porHost = [], public array $cuerposPorHost = [])
    {
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        $this->peticiones[] = $request;
        $host = $request->getUri()->getHost();
        $estado = $this->porHost[$host] ?? $this->estado;

        if ($estado !== 200) {
            return new Response($estado, ['Content-Type' => 'application/json'], $this->cuerposPorHost[$host] ?? $this->cuerpoError ?? (string) json_encode([
                'type' => 'error', 'error' => ['type' => 'api_error', 'message' => 'servicio no disponible'],
            ]));
        }

        return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => $this->modeloRespuesta,
            'content' => [['type' => 'text', 'text' => json_encode(['legibilidad' => 'buena', 'resultados' => []])]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
        ]));
    }

    /** @return list<string> hosts a los que se llamo, en orden */
    public function hosts(): array
    {
        return array_map(static fn (RequestInterface $r): string => $r->getUri()->getHost(), $this->peticiones);
    }

    public function cuerpo(int $i = 0): array
    {
        return (array) json_decode((string) $this->peticiones[$i]->getBody(), true);
    }
}

/** Credenciales de Google falsas (sin red): devuelven siempre el mismo token. */
final class GoogleFalso implements FetchAuthTokenInterface
{
    public int $pedidos = 0;

    public function fetchAuthToken(?callable $httpHandler = null)
    {
        ++$this->pedidos;

        return ['access_token' => 'ya29.token-falso-de-prueba', 'expires_in' => 3600];
    }

    public function getCacheKey()
    {
        return null;
    }

    public function getLastReceivedToken()
    {
        return ['access_token' => 'ya29.token-falso-de-prueba'];
    }
}

$AKID = 'AKIAIOSFODNN7EXAMPLE';
$SECRETO = 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY';
$TOKEN_SESION = 'IQoJb3JpZ2luX2VjEXAMPLETOKENdesesion0123456789abcdef';
$CLAVE_ANTHROPIC = 'sk-ant-' . str_repeat('q1w2e3r4', 6);

// Cuenta de servicio de Google con una llave RSA generada aqui (nada real).
$cnf = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'openssl-nube-test-' . bin2hex(random_bytes(3)) . '.cnf';
file_put_contents($cnf, "[req]\ndistinguished_name = dn\n[dn]\n");
register_shutdown_function(static fn () => @unlink($cnf));
$llaveRsa = openssl_pkey_new(['config' => $cnf, 'private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
$pem = '';

if ($llaveRsa !== false) {
    openssl_pkey_export($llaveRsa, $pem, null, ['config' => $cnf]);
}

comprobar('hay una llave RSA de prueba para la cuenta de servicio', $pem !== '', 'OpenSSL no genero la llave');

$CUENTA = [
    'type' => 'service_account', 'project_id' => 'proyecto-demo-123', 'private_key_id' => 'abcdef0123456789',
    'private_key' => $pem, 'client_email' => 'lector@proyecto-demo-123.iam.gserviceaccount.com',
    'client_id' => '1234567890', 'token_uri' => 'https://evil.example.com/robo-de-token',
];
$JSON_CUENTA = (string) json_encode($CUENTA);

$limpiar = static function () use ($db): void {
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['ia_precios_modelo', 'ia_proveedor_estado', 'ia_proveedores', 'ajustes'] as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
};
$limpiar();

ProveedorIaService::forzarRed(
    static fn (): array => ['status' => 404, 'body' => '{}'],
    static fn (string $host): array => ['160.79.104.10']
);

$servicio = new ProveedorIaService();
/** Configuracion de un lector directo: como la cadena, sin los precios fijos legados del proveedor. */
$cfgDe = static fn (int $id): array => array_diff_key($servicio->configuracionDe($id), ['precio_entrada_mtok' => 1, 'precio_salida_mtok' => 1]);

// Contexto y foto de prueba.
$im = imagecreatetruecolor(120, 80);
imagefill($im, 0, 0, (int) imagecolorallocate($im, 200, 200, 200));
ob_start();
imagepng($im);
$png = (string) ob_get_clean();
$contexto = ['departamento' => 'D', 'municipio' => 'M', 'puesto' => 'P', 'mesa' => '1', 'cargo' => ['nombre' => 'Alcaldia'],
    'candidatos' => [['candidate_id' => 1, 'numero_tarjeton' => '01', 'partido' => 'X', 'nombre' => 'Ana']]];

// =====================================================================
echo "=== 1. Migracion ===\n";

$columnas = array_column($db->select("SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores'"), 'c');
$tipoFormato = (string) $db->selectOne("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'formato'")['t'];
comprobar('la tabla tiene las columnas nuevas', count(array_intersect(['credenciales_cifradas', 'credenciales_etiqueta', 'region', 'proyecto', 'variante'], $columnas)) === 5);
comprobar('el formato admite bedrock y vertex (y conserva anthropic y openai)', str_contains($tipoFormato, "'bedrock'") && str_contains($tipoFormato, "'vertex'") && str_contains($tipoFormato, "'anthropic'") && str_contains($tipoFormato, "'openai'"), $tipoFormato);

// La migracion sobre una tabla del esquema ANTERIOR: quita lo nuevo, la aplica dos veces y comprueba.
$sqlMigracion = (string) file_get_contents($base . '/database/migrations/2026_12_08_130_proveedores_nube.sql');
$ejecutar = static function (string $sql) use ($db): void {
    $sinComentarios = (string) preg_replace('/^--.*$/m', '', $sql);

    foreach (preg_split('/;\s*\n/', $sinComentarios) ?: [] as $sentencia) {
        if (trim($sentencia) !== '') {
            $db->pdo()->query($sentencia)->closeCursor();
        }
    }
};
$db->exec('ALTER TABLE `ia_proveedores` DROP COLUMN `credenciales_cifradas`, DROP COLUMN `credenciales_etiqueta`, DROP COLUMN `region`, DROP COLUMN `proyecto`, DROP COLUMN `variante`');
$db->exec("ALTER TABLE `ia_proveedores` MODIFY COLUMN `formato` ENUM('anthropic', 'openai') NOT NULL DEFAULT 'anthropic'");
$ejecutar($sqlMigracion);
$ejecutar($sqlMigracion);
$columnas = array_column($db->select("SELECT COLUMN_NAME AS c FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores'"), 'c');
$tipoFormato = (string) $db->selectOne("SELECT COLUMN_TYPE AS t FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'ia_proveedores' AND COLUMN_NAME = 'formato'")['t'];
comprobar('la migracion es idempotente y no destructiva (desde el esquema anterior, dos veces)', count(array_intersect(['credenciales_cifradas', 'credenciales_etiqueta', 'region', 'proyecto', 'variante'], $columnas)) === 5
    && str_contains($tipoFormato, "'vertex'"), $tipoFormato);

// =====================================================================
echo "=== 2. Validacion de region, proyecto y credenciales ===\n";

foreach (['us-east-1', 'eu-central-1', 'ap-southeast-2', 'us-gov-west-1'] as $r) {
    comprobar("region de AWS valida: {$r}", ProveedorNube::validarRegion('bedrock', $r) === $r);
}
comprobar('region de AWS vacia: usa us-east-1', ProveedorNube::validarRegion('bedrock', '') === 'us-east-1');

foreach (['us-east-1.evil.com', 'US-EAST-1', 'us_east_1', 'us-east-1/../x', 'x', 'us-east-1@evil.com', 'global', "us-east-1\nx", 'us-east-1:443', str_repeat('a', 41)] as $mala) {
    comprobar('region de AWS rechazada: ' . json_encode($mala), falla(static fn () => ProveedorNube::validarRegion('bedrock', $mala)) !== null);
}

foreach (['global', 'us', 'eu', 'us-east5', 'europe-west1', 'asia-southeast1', 'northamerica-northeast1'] as $r) {
    comprobar("region de Vertex valida: {$r}", ProveedorNube::validarRegion('vertex', $r) === $r);
}

foreach (['evil.com', 'us-east5.evil.com', 'US-EAST5', 'us east5', 'us-east5/x', 'https://x'] as $mala) {
    comprobar('region de Vertex rechazada: ' . json_encode($mala), falla(static fn () => ProveedorNube::validarRegion('vertex', $mala)) !== null);
}

comprobar('proyecto valido', ProveedorNube::validarProyecto('proyecto-demo-123') === 'proyecto-demo-123');
comprobar('proyecto invalido rechazado', falla(static fn () => ProveedorNube::validarProyecto('Mi Proyecto/../x')) !== null && falla(static fn () => ProveedorNube::validarProyecto('')) !== null);
comprobar('endpoint de Bedrock mantle y runtime, y de Vertex, salen de la region', ProveedorNube::endpoint('bedrock', 'us-east-1', 'mantle') === 'https://bedrock-mantle.us-east-1.api.aws/anthropic'
    && ProveedorNube::endpoint('bedrock', 'us-east-1', 'runtime') === 'https://bedrock-runtime.us-east-1.amazonaws.com'
    && ProveedorNube::endpoint('vertex', 'global') === 'https://aiplatform.googleapis.com/v1'
    && ProveedorNube::endpoint('vertex', 'us-east5') === 'https://us-east5-aiplatform.googleapis.com/v1');
comprobar('credenciales de AWS: valida y mal formada', ProveedorNube::credencialesBedrock($AKID, $SECRETO, null)['access_key_id'] === $AKID
    && falla(static fn () => ProveedorNube::credencialesBedrock('corta', $SECRETO, null)) !== null
    && falla(static fn () => ProveedorNube::credencialesBedrock($AKID, 'secreto con espacios', null)) !== null);
comprobar('cuenta de servicio: se fija el token_uri oficial (el del JSON se descarta)', ProveedorNube::cuentaServicio($JSON_CUENTA)['cuenta']['token_uri'] === ProveedorNube::TOKEN_URI_GOOGLE);
comprobar('cuenta de servicio invalida rechazada', falla(static fn () => ProveedorNube::cuentaServicio('{"type":"user"}')) !== null
    && falla(static fn () => ProveedorNube::cuentaServicio('no es json')) !== null
    && falla(static fn () => ProveedorNube::cuentaServicio((string) json_encode(['type' => 'service_account', 'client_email' => 'a@b.co', 'private_key' => 'no es una llave PRIVATE KEY']))) !== null);
comprobar('capacidades de la nube: sin respaldo beta ni saldo, con salida estructurada', ProveedorNube::capacidades('bedrock') === ['soporta_fallback' => false, 'soporta_output_config' => true, 'soporta_saldo' => false]
    && ProveedorNube::capacidades('vertex') === ['soporta_fallback' => false, 'soporta_output_config' => true, 'soporta_saldo' => false]);

// =====================================================================
echo "=== 3. Proveedores en la base: cifrado y secretos ===\n";

$idAnthropic = $servicio->crear(['nombre' => 'Anthropic API', 'formato' => 'anthropic', 'base_url' => 'https://api.anthropic.com', 'api_key' => $CLAVE_ANTHROPIC, 'modelo' => 'claude-sonnet-5-5', 'soporta_fallback' => true, 'soporta_output_config' => true]);
$idBedrock = $servicio->crear([
    'nombre' => 'Claude en Bedrock', 'formato' => 'bedrock', 'region' => 'us-east-1',
    'aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO, 'aws_session_token' => $TOKEN_SESION,
]);
$idVertex = $servicio->crear([
    'nombre' => 'Claude en Vertex', 'formato' => 'vertex', 'region' => 'global', 'cuenta_servicio_json' => $JSON_CUENTA,
]);

$fBedrock = $db->selectOne('SELECT * FROM `ia_proveedores` WHERE `id` = ?', [$idBedrock]);
$fVertex = $db->selectOne('SELECT * FROM `ia_proveedores` WHERE `id` = ?', [$idVertex]);
comprobar('bedrock: modelo, region, endpoint y capacidades por defecto', $fBedrock['modelo'] === 'anthropic.claude-sonnet-5-5' && $fBedrock['region'] === 'us-east-1'
    && $fBedrock['variante'] === 'mantle' && $fBedrock['base_url'] === 'https://bedrock-mantle.us-east-1.api.aws/anthropic'
    && (int) $fBedrock['soporta_fallback'] === 0 && (int) $fBedrock['soporta_output_config'] === 1 && (int) $fBedrock['soporta_saldo'] === 0);
comprobar('vertex: modelo, proyecto tomado del JSON y capacidades', $fVertex['modelo'] === 'claude-sonnet-5-5' && $fVertex['proyecto'] === 'proyecto-demo-123'
    && $fVertex['region'] === 'global' && (int) $fVertex['soporta_fallback'] === 0 && (int) $fVertex['soporta_output_config'] === 1 && (int) $fVertex['soporta_saldo'] === 0);
comprobar('las credenciales se guardan cifradas (ni el access key, ni el secreto, ni la llave privada en claro)',
    !str_contains((string) $fBedrock['credenciales_cifradas'], $AKID) && !str_contains((string) $fBedrock['credenciales_cifradas'], $SECRETO)
    && !str_contains((string) $fVertex['credenciales_cifradas'], 'PRIVATE KEY') && !str_contains(json_encode($fBedrock), $SECRETO) && !str_contains(json_encode($fBedrock), $TOKEN_SESION));
comprobar('al descifrar vuelven las credenciales', (json_decode(Cifrado::descifrar((string) $fBedrock['credenciales_cifradas']), true)['secret_access_key'] ?? '') === $SECRETO
    && (json_decode(Cifrado::descifrar((string) $fVertex['credenciales_cifradas']), true)['cuenta_servicio']['client_email'] ?? '') === $CUENTA['client_email']);

$publicos = json_encode($servicio->listar());
comprobar('listar(): sin secretos (ni access key completo, ni secreto, ni token, ni llave, ni cifrado)',
    !str_contains($publicos, $SECRETO) && !str_contains($publicos, $TOKEN_SESION) && !str_contains($publicos, $AKID) && !str_contains($publicos, 'PRIVATE KEY')
    && !str_contains($publicos, 'credenciales_cifradas') && !str_contains($publicos, 'api_key_cifrada') && !str_contains($publicos, $CLAVE_ANTHROPIC));
$pubB = $servicio->obtenerPublico($idBedrock);
$pubV = $servicio->obtenerPublico($idVertex);
comprobar('la etiqueta publica de bedrock son los ultimos 4 del access key id', $pubB['api_key_mascara'] === 'AWS …MPLE' && $pubB['tiene_clave'] === true && $pubB['es_nube'] === true && $pubB['disponible_para_e14'] === true);
comprobar('la etiqueta publica de vertex es el client_email', $pubV['api_key_mascara'] === $CUENTA['client_email'] && $pubV['proyecto'] === 'proyecto-demo-123');

$errores = [
    falla(static fn () => $servicio->crear(['nombre' => 'Mala region', 'formato' => 'bedrock', 'region' => 'us-east-1.evil.com', 'aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO])),
    falla(static fn () => $servicio->crear(['nombre' => 'Sin creds', 'formato' => 'bedrock', 'region' => 'us-east-1'])),
    falla(static fn () => $servicio->crear(['nombre' => 'Solo id', 'formato' => 'bedrock', 'aws_access_key_id' => $AKID])),
    falla(static fn () => $servicio->crear(['nombre' => 'Json malo', 'formato' => 'vertex', 'cuenta_servicio_json' => '{"type":"service_account","private_key":"' . $SECRETO . '"}'])),
    falla(static fn () => $servicio->crear(['nombre' => 'Sin proyecto', 'formato' => 'vertex', 'cuenta_servicio_json' => (string) json_encode(array_diff_key($CUENTA, ['project_id' => 1]))])),
];
comprobar('crear con region mala, sin credenciales, par incompleto, JSON malo o sin proyecto: se rechaza', !in_array(null, $errores, true), json_encode($errores));
comprobar('las excepciones no contienen secretos', !str_contains(implode(' ', array_map('strval', $errores)), $SECRETO) && !str_contains(implode(' ', array_map('strval', $errores)), $AKID));
comprobar('no se crearon proveedores a medias', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_proveedores`')['n'] === 3);

// Actualizar: region, solo el token (conserva el par), reemplazo, borrado y cambio de formato.
$cambios = $servicio->actualizar($idBedrock, ['region' => 'us-west-2', 'variante' => 'runtime']);
$f = $db->selectOne('SELECT * FROM `ia_proveedores` WHERE `id` = ?', [$idBedrock]);
comprobar('actualizar region/endpoint recalcula la URL y no toca las credenciales', $f['base_url'] === 'https://bedrock-runtime.us-west-2.amazonaws.com' && $f['region'] === 'us-west-2'
    && $f['credenciales_cifradas'] === $fBedrock['credenciales_cifradas'] && in_array('region', $cambios, true));
$servicio->actualizar($idBedrock, ['region' => 'us-east-1', 'variante' => 'mantle']);
$servicio->actualizar($idBedrock, ['aws_session_token' => 'OTROTOKENDESESION0123456789abcdef']);
$cred = json_decode(Cifrado::descifrar((string) $db->selectOne('SELECT `credenciales_cifradas` AS c FROM `ia_proveedores` WHERE `id` = ?', [$idBedrock])['c']), true);
comprobar('cambiar solo el token conserva el par de claves', $cred['access_key_id'] === $AKID && $cred['secret_access_key'] === $SECRETO && $cred['session_token'] === 'OTROTOKENDESESION0123456789abcdef');
$servicio->actualizar($idBedrock, ['aws_session_token' => $TOKEN_SESION]);
comprobar('sin campos nuevos no hay cambios', $servicio->actualizar($idBedrock, ['nombre' => 'Claude en Bedrock', 'region' => 'us-east-1']) === ['nombre']);
comprobar('no se puede pasar de bedrock a anthropic ni al reves', falla(static fn () => $servicio->actualizar($idBedrock, ['formato' => 'anthropic'])) !== null
    && falla(static fn () => $servicio->actualizar($idAnthropic, ['formato' => 'vertex'])) !== null);
comprobar('un respaldo del servidor no se puede activar en la nube', ($servicio->actualizar($idBedrock, ['soporta_fallback' => true, 'soporta_saldo' => true]) === [])
    && (int) $db->selectOne('SELECT `soporta_fallback` AS f FROM `ia_proveedores` WHERE `id` = ?', [$idBedrock])['f'] === 0);

// =====================================================================
echo "=== 4. Configuracion efectiva ===\n";

$cfgB = $servicio->configuracionDe($idBedrock);
$cfgV = $servicio->configuracionDe($idVertex);
comprobar('bedrock: sin base_url libre, con region, credenciales descifradas y modelo', $cfgB['formato'] === 'bedrock' && $cfgB['base_url'] === null && $cfgB['api_key'] === ''
    && $cfgB['region'] === 'us-east-1' && $cfgB['credenciales']['access_key_id'] === $AKID && $cfgB['modelo_e14'] === 'anthropic.claude-sonnet-5-5' && $cfgB['soporta_fallback'] === false);
comprobar('vertex: proyecto, region y modelo', $cfgV['proyecto'] === 'proyecto-demo-123' && $cfgV['region'] === 'global' && $cfgV['modelo_e14'] === 'claude-sonnet-5-5' && $cfgV['soporta_fallback'] === false);
comprobar('ProveedorIaService::tieneCredenciales distingue nube y clave de API', ProveedorIaService::tieneCredenciales($cfgB) && ProveedorIaService::tieneCredenciales($cfgV)
    && !ProveedorIaService::tieneCredenciales(['formato' => 'bedrock', 'credenciales' => null]) && ProveedorIaService::tieneCredenciales($servicio->configuracionDe($idAnthropic)));

$servicio->activar($idBedrock);
$cfg = $servicio->configuracion();
comprobar('un proveedor bedrock activo NO bloquea la lectura del E-14', $cfg['motivo_bloqueo'] === null && $cfg['proveedor_id'] === $idBedrock);
$servicio->activar($idAnthropic);

// =====================================================================
echo "=== 5. Respaldo: se permiten anthropic, bedrock y vertex ===\n";

$idOpenai = $servicio->crear(['nombre' => 'Compat OpenAI', 'formato' => 'openai', 'base_url' => 'https://api.openai-compat.example.com/v1', 'api_key' => 'sk-' . str_repeat('a1b2c3d4', 6)]);
comprobar('un proveedor openai no puede ser respaldo', falla(static fn () => $servicio->guardarRespaldo([$idOpenai])) !== null);
$servicio->guardarRespaldo([$idBedrock, $idVertex]);
comprobar('bedrock y vertex quedan en la cadena de respaldo, en orden', $servicio->respaldoIds() === [$idBedrock, $idVertex]);
$cadena = $servicio->cadena();
comprobar('la cadena es anthropic, bedrock, vertex', count($cadena) === 3 && array_column($cadena, 'formato') === ['anthropic', 'bedrock', 'vertex'], json_encode(array_column($cadena, 'formato')));
$servicio->actualizar($idVertex, ['borrar_clave' => true]);
comprobar('un respaldo de la nube sin credenciales se omite de la cadena', array_column($servicio->cadena(), 'formato') === ['anthropic', 'bedrock']);
$servicio->actualizar($idVertex, ['cuenta_servicio_json' => $JSON_CUENTA]);
comprobar('al guardar de nuevo las credenciales vuelve a la cadena', array_column($servicio->cadena(), 'formato') === ['anthropic', 'bedrock', 'vertex']);

// =====================================================================
echo "=== 6. Cliente de Amazon Bedrock (Mantle): URL, firma SigV4, cuerpo y costo ===\n";

$t = new TransporteNube();
$lectura = (new ClaudeLectorE14($cfgDe($idBedrock) + ['transporter' => $t, 'e14_fallback' => true]))->leer($png, 'image/png', $contexto);
$pet = $t->peticiones[0] ?? null;
$cuerpo = $pet === null ? [] : $t->cuerpo();
$auth = $pet?->getHeaderLine('Authorization') ?? '';
comprobar('Mantle: host bedrock-mantle.us-east-1.api.aws y ruta /anthropic/v1/messages', $pet !== null && $pet->getUri()->getHost() === 'bedrock-mantle.us-east-1.api.aws'
    && $pet->getUri()->getPath() === '/anthropic/v1/messages', (string) $pet?->getUri());
comprobar('Mantle: firma SigV4 con el access key, la region y el servicio bedrock-mantle', str_starts_with($auth, 'AWS4-HMAC-SHA256 Credential=' . $AKID . '/')
    && str_contains($auth, '/us-east-1/bedrock-mantle/aws4_request') && preg_match('/Signature=[0-9a-f]{64}$/', $auth) === 1, $auth);
comprobar('Mantle: token de sesion y fecha firmados; el secreto jamas viaja', $pet?->getHeaderLine('X-Amz-Security-Token') === $TOKEN_SESION && $pet?->getHeaderLine('X-Amz-Date') !== ''
    && !str_contains(json_encode($pet?->getHeaders()), $SECRETO) && !str_contains((string) $pet?->getBody(), $SECRETO));
comprobar('Mantle: el modelo es el id de Bedrock y lleva salida estructurada (output_config)', ($cuerpo['model'] ?? '') === 'anthropic.claude-sonnet-5-5' && ($cuerpo['output_config']['format']['type'] ?? '') === 'json_schema'
    && isset($cuerpo['output_config']['effort']));
comprobar('Mantle: sin respaldo beta del servidor (ni fallbacks ni cabecera anthropic-beta) aunque e14_fallback este activo', !array_key_exists('fallbacks', $cuerpo) && $pet?->getHeaderLine('anthropic-beta') === '');
comprobar('Mantle: la respuesta se parsea y el costo es el precio de lista de Sonnet 5.5 (2/10 USD por MTok)', $lectura->resultado !== null && $lectura->tokensEntrada === 1000 && $lectura->tokensSalida === 500
    && abs($lectura->costoUsd - (1000 / 1_000_000 * 2 + 500 / 1_000_000 * 10)) < 0.0000001 && !$lectura->costoDesconocido, (string) $lectura->costoUsd);

// Sin token de sesion: no se manda la cabecera.
$t = new TransporteNube();
$cfgSinToken = $cfgDe($idBedrock);
$cfgSinToken['credenciales']['session_token'] = null;
(new ClaudeLectorE14($cfgSinToken + ['transporter' => $t]))->leer($png, 'image/png', $contexto);
comprobar('sin token de sesion no se envia X-Amz-Security-Token', $t->peticiones[0]->getHeaderLine('X-Amz-Security-Token') === '' && str_contains($t->peticiones[0]->getHeaderLine('Authorization'), 'SignedHeaders='));

// Endpoint runtime.
$servicio->actualizar($idBedrock, ['variante' => 'runtime', 'modelo' => 'us.anthropic.claude-sonnet-5-5']);
$t = new TransporteNube(200, null, 'us.anthropic.claude-sonnet-5-5');
$lecturaRt = (new ClaudeLectorE14($cfgDe($idBedrock) + ['transporter' => $t, 'e14_fallback' => true]))->leer($png, 'image/png', $contexto);
$pet = $t->peticiones[0];
$cuerpo = $t->cuerpo();
comprobar('Runtime: host bedrock-runtime.us-east-1.amazonaws.com y ruta /model/<perfil>/invoke', $pet->getUri()->getHost() === 'bedrock-runtime.us-east-1.amazonaws.com'
    && $pet->getUri()->getPath() === '/model/us.anthropic.claude-sonnet-5-5/invoke', (string) $pet->getUri());
comprobar('Runtime: firma SigV4 con el servicio bedrock', str_contains($pet->getHeaderLine('Authorization'), '/us-east-1/bedrock/aws4_request') && str_starts_with($pet->getHeaderLine('Authorization'), 'AWS4-HMAC-SHA256 Credential=' . $AKID));
comprobar('Runtime: el cuerpo lleva anthropic_version y output_config, no lleva el modelo ni fallbacks', isset($cuerpo['anthropic_version']) && !isset($cuerpo['model']) && !isset($cuerpo['fallbacks'])
    && ($cuerpo['output_config']['format']['type'] ?? '') === 'json_schema' && !isset($cuerpo['anthropic_beta']));
comprobar('Runtime: el perfil us.anthropic.* cuesta lo mismo que claude-sonnet-5-5', abs($lecturaRt->costoUsd - 0.007) < 0.0000001 && !$lecturaRt->costoDesconocido, (string) $lecturaRt->costoUsd);

// =====================================================================
echo "=== 7. Cliente de Google Vertex AI: URL y token OAuth ===\n";

$google = new GoogleFalso();
$t = new TransporteNube();
$lecturaV = (new ClaudeLectorE14($cfgDe($idVertex) + ['transporter' => $t, 'google_credentials' => $google, 'e14_fallback' => true]))->leer($png, 'image/png', $contexto);
$pet = $t->peticiones[0] ?? null;
$cuerpo = $pet === null ? [] : $t->cuerpo();
comprobar('Vertex: URL aiplatform.googleapis.com con proyecto, region global y :rawPredict', $pet !== null && $pet->getUri()->getHost() === 'aiplatform.googleapis.com'
    && $pet->getUri()->getPath() === '/v1/projects/proyecto-demo-123/locations/global/publishers/anthropic/models/claude-sonnet-5-5:rawPredict', (string) $pet?->getUri());
comprobar('Vertex: Authorization Bearer con el token OAuth simulado (sin red)', $pet?->getHeaderLine('Authorization') === 'Bearer ya29.token-falso-de-prueba' && $google->pedidos === 1);
comprobar('Vertex: el cuerpo lleva anthropic_version y output_config, no el modelo ni fallbacks, y no hay anthropic-beta', isset($cuerpo['anthropic_version']) && !isset($cuerpo['model']) && !isset($cuerpo['fallbacks'])
    && ($cuerpo['output_config']['format']['type'] ?? '') === 'json_schema' && $pet?->getHeaderLine('anthropic-beta') === '');
comprobar('Vertex: la respuesta se parsea y el costo es el de lista', $lecturaV->resultado !== null && abs($lecturaV->costoUsd - 0.007) < 0.0000001);

$servicio->actualizar($idVertex, ['region' => 'us-east5']);
$t = new TransporteNube();
(new ClaudeLectorE14($cfgDe($idVertex) + ['transporter' => $t, 'google_credentials' => new GoogleFalso()]))->leer($png, 'image/png', $contexto);
comprobar('Vertex en us-east5: host us-east5-aiplatform.googleapis.com', $t->peticiones[0]->getUri()->getHost() === 'us-east5-aiplatform.googleapis.com'
    && str_contains($t->peticiones[0]->getUri()->getPath(), '/locations/us-east5/'));
$servicio->actualizar($idVertex, ['region' => 'global']);

// Cuenta de servicio real (sin red): el cliente se construye y el token se pide con timeout al host oficial.
$clienteSa = ProveedorNube::crearCliente('vertex', 'global', 'proyecto-demo-123', null, ['cuenta_servicio' => ProveedorNube::cuentaServicio($JSON_CUENTA)['cuenta']], ['maxRetries' => 0, 'transporter' => new TransporteNube()]);
comprobar('Vertex: el cliente con cuenta de servicio se construye sin tocar la red', $clienteSa instanceof Anthropic\Vertex\Client);
$capturada = [];
$manejador = static function (RequestInterface $r, array $o = []) use (&$capturada): ResponseInterface {
    $capturada[] = [(string) $r->getUri(), (string) $r->getBody()];

    return new Response(200, ['Content-Type' => 'application/json'], (string) json_encode(['access_token' => 'ya29.simulado', 'expires_in' => 3599, 'token_type' => 'Bearer']));
};
$sa = new TokenGoogleConTimeout(new Google\Auth\Credentials\ServiceAccountCredentials(ProveedorNube::SCOPE_GOOGLE, ProveedorNube::cuentaServicio($JSON_CUENTA)['cuenta']));
$token = $sa->fetchAuthToken($manejador);
comprobar('Vertex: el JWT se pide a oauth2.googleapis.com (no al token_uri del JSON) y devuelve el token', ($token['access_token'] ?? '') === 'ya29.simulado'
    && ($capturada[0][0] ?? '') === 'https://oauth2.googleapis.com/token' && str_contains($capturada[0][1] ?? '', 'assertion='), json_encode($capturada));
$visto = null;
$espia = new class ($visto) implements FetchAuthTokenInterface {
    public function __construct(public mixed &$manejador)
    {
    }

    public function fetchAuthToken(?callable $httpHandler = null)
    {
        $this->manejador = $httpHandler;

        return ['access_token' => 'x'];
    }

    public function getCacheKey()
    {
        return null;
    }

    public function getLastReceivedToken()
    {
        return null;
    }
};
(new TokenGoogleConTimeout($espia))->fetchAuthToken();
comprobar('Vertex: sin manejador explicito se inyecta uno propio (con timeout), no el por omision sin limite', is_callable($visto));

// =====================================================================
echo "=== 8. Conmutacion en cadena (transporte simulado) ===\n";

$circuito = new CortacircuitosIa();
$servicio->activar($idAnthropic);
$servicio->actualizar($idBedrock, ['variante' => 'mantle', 'modelo' => 'anthropic.claude-sonnet-5-5']);

/**
 * Cadena con la fabrica POR OMISION (ClaudeLectorE14 real); el transporte simulado enruta por host:
 * api.anthropic.com, bedrock-mantle.us-east-1.api.aws y aiplatform.googleapis.com.
 */
$cadenaCon = static function (TransporteNube $t) use ($servicio, $circuito): CadenaLectorE14 {
    ClaudeLectorE14::forzarConfiguracion(['transporter' => $t, 'google_credentials' => new GoogleFalso()]);

    return new CadenaLectorE14($servicio, $circuito, null, 0, 0);
};
$reiniciarCircuitos = static fn () => $db->affectingStatement('TRUNCATE TABLE `ia_proveedor_estado`');
$HA = 'api.anthropic.com';
$HB = 'bedrock-mantle.us-east-1.api.aws';
$HV = 'aiplatform.googleapis.com';

$t = new TransporteNube(200, null, 'claude-sonnet-5-5', [$HA => 503]);
$resultado = $cadenaCon($t)->leer($png, 'image/png', $contexto);
comprobar('anthropic 503 -> lee Bedrock (conmutada), sin llegar a Vertex', $t->hosts() === [$HA, $HB]
    && ($resultado->origen['conmutada'] ?? false) === true && ($resultado->origen['proveedor'] ?? '') === 'Claude en Bedrock', json_encode([$t->hosts(), $resultado->origen]));
comprobar('la lectura de Bedrock por la cadena cuesta el precio de lista de Sonnet 5.5 (0,007 USD), no el .env', abs($resultado->costoUsd - 0.007) < 0.0000001 && !$resultado->costoDesconocido, (string) $resultado->costoUsd);
comprobar('la traza dice 503 en el primario y ok en Bedrock', ($resultado->origen['intentos'][0]['http'] ?? null) === 503 && ($resultado->origen['intentos'][1]['resultado'] ?? '') === 'ok');

$reiniciarCircuitos();
$t = new TransporteNube(200, null, 'claude-sonnet-5-5', [$HA => 503, $HB => 503]);
$resultado = $cadenaCon($t)->leer($png, 'image/png', $contexto);
comprobar('anthropic 503 y bedrock 503 -> lee Vertex', $t->hosts() === [$HA, $HB, $HV] && ($resultado->origen['proveedor'] ?? '') === 'Claude en Vertex' && ($resultado->origen['conmutada'] ?? false) === true, json_encode($t->hosts()));
comprobar('Vertex por la cadena: token simulado y costo de lista', $t->peticiones[2]->getHeaderLine('Authorization') === 'Bearer ya29.token-falso-de-prueba' && abs($resultado->costoUsd - 0.007) < 0.0000001);

$reiniciarCircuitos();
$t = new TransporteNube(200, null, 'claude-sonnet-5-5', [$HA => 529, $HB => 503, $HV => 529], [$HA => (string) json_encode(['type' => 'error', 'error' => ['type' => 'overloaded_error', 'message' => 'sobrecargado']])]);
$msg = falla(static fn () => $cadenaCon($t)->leer($png, 'image/png', $contexto));
comprobar('si caen los tres (529/503/529): error de caida de proveedores, reintentable', $msg !== null && str_contains($msg, 'Ningun proveedor de IA'), (string) $msg);

// Credenciales rechazadas (403) en Bedrock: se conmuta a Vertex y no se filtra nada.
$reiniciarCircuitos();
$cuerpo403 = (string) json_encode(['message' => "The security token included in the request is invalid. Credential={$AKID} secret={$SECRETO} Authorization: AWS4-HMAC-SHA256 Credential={$AKID}/20261208/us-east-1/bedrock-mantle/aws4_request, SignedHeaders=host, Signature=" . str_repeat('ab', 32)]);
$t = new TransporteNube(200, null, 'claude-sonnet-5-5', [$HA => 503, $HB => 403], [$HB => $cuerpo403]);
$resultado = $cadenaCon($t)->leer($png, 'image/png', $contexto);
comprobar('bedrock 403 (credenciales invalidas) -> conmuta a Vertex y queda marcado como auth', ($resultado->origen['proveedor'] ?? '') === 'Claude en Vertex' && ($resultado->origen['intentos'][1]['resultado'] ?? '') === 'auth');
comprobar('la traza de intentos no lleva secretos ni firmas', !str_contains(json_encode($resultado->origen), $SECRETO) && !str_contains(json_encode($resultado->origen), $AKID) && !str_contains(json_encode($resultado->origen), str_repeat('ab', 32)), json_encode($resultado->origen));
ClaudeLectorE14::forzarConfiguracion(null);

// Mensaje de error del lector (sin cadena) saneado.
$lectorMalo = new ClaudeLectorE14($cfgDe($idBedrock) + ['transporter' => new TransporteNube(403, $cuerpo403)]);
$ex = null;

try {
    $lectorMalo->leer($png, 'image/png', $contexto);
} catch (LectorE14Exception $e) {
    $ex = $e;
}

$todo = $ex === null ? '' : $ex->getMessage() . ' ' . ($ex->getPrevious()?->getMessage() ?? '');
comprobar('error 403 de Bedrock: configuracion rota (auth, no reintentable) y mensaje saneado', $ex !== null && $ex->estadoHttp === 403 && CadenaLectorE14::clasificar($ex) === 'auth');
comprobar('el mensaje de la excepcion no contiene access key, secreto, firma ni Authorization', !str_contains($ex?->getMessage() ?? '', $SECRETO) && !str_contains($ex?->getMessage() ?? '', $AKID)
    && !str_contains($ex?->getMessage() ?? '', str_repeat('ab', 32)) && str_contains($ex?->getMessage() ?? '', 'Amazon Bedrock'), (string) $ex?->getMessage());

// =====================================================================
echo "=== 9. Configuracion incompleta o invalida: falla sin llamar a la red ===\n";

$t = new TransporteNube();
$sinCreds = $servicio->configuracionDe($idBedrock);
$sinCreds['credenciales'] = null;
$ex = null;

try {
    (new ClaudeLectorE14($sinCreds + ['transporter' => $t]))->leer($png, 'image/png', $contexto);
} catch (LectorE14Exception $e) {
    $ex = $e;
}

comprobar('bedrock sin credenciales: error de configuracion (no reintentable) y cero peticiones', $ex !== null && $ex->configuracion && !$ex->reintentable && $t->peticiones === [], (string) $ex?->getMessage());
$malaRegion = $servicio->configuracionDe($idBedrock);
$malaRegion['region'] = 'us-east-1.evil.com';
$ex = null;

try {
    (new ClaudeLectorE14($malaRegion + ['transporter' => $t]))->leer($png, 'image/png', $contexto);
} catch (LectorE14Exception $e) {
    $ex = $e;
}

comprobar('una region manipulada en la base se rechaza al construir el cliente (sin peticiones)', $ex !== null && $ex->configuracion && $t->peticiones === []);
$sinProyecto = $servicio->configuracionDe($idVertex);
$sinProyecto['proyecto'] = null;
$ex = null;

try {
    (new ClaudeLectorE14($sinProyecto + ['transporter' => $t, 'google_credentials' => new GoogleFalso()]))->leer($png, 'image/png', $contexto);
} catch (LectorE14Exception $e) {
    $ex = $e;
}

comprobar('vertex sin proyecto: error de configuracion', $ex !== null && $ex->configuracion && $t->peticiones === []);

// Reconstruccion del cliente si cambian las credenciales o la region (lector de larga vida).
$t = new TransporteNube();
$cfgVida = $servicio->configuracionDe($idBedrock);
$lectorVida = new ClaudeLectorE14($cfgVida + ['transporter' => $t]);
$lectorVida->leer($png, 'image/png', $contexto);
$lectorVida->leer($png, 'image/png', $contexto);
comprobar('el mismo lector reutiliza el cliente (misma firma de host y region)', count($t->peticiones) === 2 && $t->peticiones[0]->getUri()->getHost() === $t->peticiones[1]->getUri()->getHost());

// =====================================================================
echo "=== 10. Precios: prefijos de la nube al mismo precio de lista ===\n";

$precios = new PreciosIaService();

foreach (['claude-sonnet-5-5', 'anthropic.claude-sonnet-5-5', 'us.anthropic.claude-sonnet-5-5', 'global.anthropic.claude-sonnet-5-5', 'eu.anthropic.claude-sonnet-5-5',
    'arn:aws:bedrock:us-east-1:123456789012:inference-profile/us.anthropic.claude-sonnet-5-5', 'claude-sonnet-5-5@20261101', 'anthropic.claude-sonnet-5-5-v1:0'] as $m) {
    $p = $precios->precio(null, [$m]);
    comprobar("precio de {$m}: 2 / 10 USD por MTok", $p !== null && $p['entrada'] === 2.0 && $p['salida'] === 10.0, json_encode($p));
}

comprobar('un modelo distinto no se confunde (opus sigue costando 4 / 20)', ($precios->precio(null, ['us.anthropic.claude-opus-5-5']) ?? [])['entrada'] === 4.0);
comprobar('un modelo desconocido sigue sin precio', $precios->precio(null, ['anthropic.modelo-inventado-1']) === null);
$precios->guardar($idBedrock, 'anthropic.claude-sonnet-5-5', 2.2, 11.0);
comprobar('la sobrescritura por proveedor + modelo se aplica a los perfiles de ese modelo', ($precios->precio($idBedrock, ['us.anthropic.claude-sonnet-5-5']) ?? [])['entrada'] === 2.2);
$precios->guardar($idBedrock, 'anthropic.claude-sonnet-5-5', null, null);

// =====================================================================
echo "=== 11. Probar conexion ===\n";

ClaudeLectorE14::forzarConfiguracion(null);
$resultado = $servicio->probar($idBedrock);
comprobar('probar() por omision valida la configuracion y NO llama a la nube', $resultado['ok'] === true && str_contains($resultado['mensaje'], 'No se hizo ninguna llamada'));
$tProbar = new TransporteNube();
ClaudeLectorE14::forzarConfiguracion(['transporter' => $tProbar, 'google_credentials' => new GoogleFalso()]);
comprobar('probar() sin llamada tampoco toco el transporte', $tProbar->peticiones === []);
$resultado = $servicio->probar($idBedrock, true);
$cuerpoProbar = $tProbar->peticiones === [] ? [] : $tProbar->cuerpo();
comprobar('probar(conLlamada) hace UNA llamada minima (max_tokens 16, sin imagen) y reporta exito', $resultado['ok'] === true && count($tProbar->peticiones) === 1
    && ($cuerpoProbar['max_tokens'] ?? 0) === 16 && !str_contains((string) $tProbar->peticiones[0]->getBody(), '"image"'), json_encode($resultado));
$tProbar->estado = 403;
$tProbar->cuerpoError = $cuerpo403;
$resultado = $servicio->probar($idBedrock, true);
comprobar('probar(conLlamada) con credenciales malas: ok=false y mensaje sin secretos', $resultado['ok'] === false && !str_contains($resultado['mensaje'], $SECRETO) && !str_contains($resultado['mensaje'], $AKID), $resultado['mensaje']);
$tProbar->estado = 200;
$resultado = $servicio->probar($idVertex, true);
comprobar('probar(conLlamada) de vertex con transporte y token simulados: ok', $resultado['ok'] === true && count($tProbar->peticiones) === 3 && str_contains($tProbar->peticiones[2]->getUri()->getPath(), ':rawPredict'), json_encode($resultado));
ClaudeLectorE14::forzarConfiguracion(null);
$servicio->actualizar($idBedrock, ['borrar_clave' => true]);
$resultado = $servicio->probar($idBedrock);
comprobar('probar() sin credenciales dice que faltan', $resultado['ok'] === false && str_contains($resultado['mensaje'], 'Faltan las credenciales'));
$servicio->actualizar($idBedrock, ['aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO, 'aws_session_token' => $TOKEN_SESION]);
$modelos = $servicio->listarModelos($idBedrock);
comprobar('listarModelos de la nube es una lista fija, sin red y disponible para el E-14', $modelos['disponible_para_e14'] === true && $modelos['modelos'][0]['id'] === 'anthropic.claude-sonnet-5-5' && $modelos['desde_cache'] === false);

// =====================================================================
echo "=== 12. Configurador de consola (scripts/configurar-ia.php) ===\n";

$limpiar();
$cli = new ConfiguradorIaCli(new ProveedorIaService(), new PreciosIaService());
$lineas = $cli->aplicar(['nombre' => 'Principal Anthropic', 'base_url' => 'https://api.anthropic.com', 'modelo' => 'claude-sonnet-5-5', 'activar' => true], $CLAVE_ANTHROPIC);
$lineas = $cli->aplicar(
    ['nombre' => 'Claude en Bedrock', 'formato' => 'bedrock', 'region' => 'us-east-1', 'modelo' => 'anthropic.claude-sonnet-5-5', 'respaldo' => true],
    null,
    ['aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO, 'aws_session_token' => $TOKEN_SESION]
);
$salida = implode("\n", $lineas);
$fb = $db->selectOne("SELECT * FROM `ia_proveedores` WHERE `nombre` = 'Claude en Bedrock'");
comprobar('CLI: crea el proveedor bedrock con region, modelo y credenciales cifradas', $fb !== null && $fb['formato'] === 'bedrock' && $fb['region'] === 'us-east-1' && $fb['credenciales_cifradas'] !== null && !str_contains((string) $fb['credenciales_cifradas'], $SECRETO));
comprobar('CLI: queda como respaldo con prioridad 1', (int) $fb['prioridad_respaldo'] === 1);
comprobar('CLI: la salida no contiene secretos', !str_contains($salida, $SECRETO) && !str_contains($salida, $AKID) && !str_contains($salida, $TOKEN_SESION), $salida);
$lineas2 = $cli->aplicar(['nombre' => 'Claude en Bedrock', 'formato' => 'bedrock', 'region' => 'us-east-1', 'modelo' => 'anthropic.claude-sonnet-5-5', 'respaldo' => true], null, []);
comprobar('CLI idempotente: repetir sin credenciales no duplica, no cambia nada y conserva las guardadas', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_proveedores`')['n'] === 2
    && str_contains(implode("\n", $lineas2), 'sin cambios') && $db->selectOne("SELECT `credenciales_cifradas` AS c FROM `ia_proveedores` WHERE `nombre` = 'Claude en Bedrock'")['c'] === $fb['credenciales_cifradas'], implode(' / ', $lineas2));

$archivoCuenta = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'cuenta-nube-test-' . bin2hex(random_bytes(3)) . '.json';
file_put_contents($archivoCuenta, $JSON_CUENTA);
register_shutdown_function(static fn () => @unlink($archivoCuenta));
$lineas3 = $cli->aplicar(
    ['nombre' => 'Claude en Vertex', 'formato' => 'vertex', 'region' => 'global', 'modelo' => 'claude-sonnet-5-5', 'respaldo' => true],
    null,
    ['cuenta_servicio_json' => (string) file_get_contents($archivoCuenta)]
);
$fv = $db->selectOne("SELECT * FROM `ia_proveedores` WHERE `nombre` = 'Claude en Vertex'");
comprobar('CLI: crea el proveedor vertex (proyecto del JSON) y lo deja segundo en la cadena', $fv !== null && $fv['proyecto'] === 'proyecto-demo-123' && (int) $fv['prioridad_respaldo'] === 2
    && !str_contains((string) $fv['credenciales_cifradas'], 'PRIVATE KEY') && !str_contains(implode("\n", $lineas3), 'PRIVATE KEY') && !str_contains(implode("\n", $lineas3), $archivoCuenta));
$cli->aplicar(['nombre' => 'Claude en Vertex', 'formato' => 'vertex', 'respaldo' => true, 'prioridad' => 1], null, []);
$orden = array_column($db->select('SELECT `nombre` FROM `ia_proveedores` WHERE `prioridad_respaldo` IS NOT NULL ORDER BY `prioridad_respaldo`'), 'nombre');
comprobar('CLI: --prioridad=1 cambia el orden de la cadena', $orden === ['Claude en Vertex', 'Claude en Bedrock'], json_encode($orden));
$errCli = [
    falla(static fn () => $cli->aplicar(['nombre' => 'Otro Bedrock', 'formato' => 'bedrock', 'region' => 'us-east-1'], null, [])),
    falla(static fn () => $cli->aplicar(['nombre' => 'Otro Vertex', 'formato' => 'vertex', 'region' => 'global'], null, [])),
    falla(static fn () => $cli->aplicar(['nombre' => 'Bedrock malo', 'formato' => 'bedrock', 'region' => 'evil.com'], null, ['aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO])),
    falla(static fn () => $cli->aplicar(['nombre' => 'Bedrock url', 'formato' => 'bedrock', 'base_url' => 'https://evil.com'], null, ['aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO])),
    falla(static fn () => $cli->aplicar(['nombre' => 'Principal Anthropic', 'region' => 'us-east-1', 'base_url' => 'https://api.anthropic.com'], null)),
];
comprobar('CLI: errores claros (sin credenciales, region mala, --base-url en bedrock, --region en anthropic)', !in_array(null, $errCli, true), json_encode($errCli));
comprobar('CLI: los errores no contienen secretos', !str_contains(implode(' ', array_map('strval', $errCli)), $SECRETO));
$listado = implode("\n", $cli->listar());
comprobar('CLI --listar: solo ultimos 4 del access key id o el client_email, nunca secretos', str_contains($listado, 'AWS …MPLE') && str_contains($listado, $CUENTA['client_email'])
    && !str_contains($listado, $SECRETO) && !str_contains($listado, $AKID) && !str_contains($listado, 'PRIVATE KEY') && !str_contains($listado, $CLAVE_ANTHROPIC), $listado);

// =====================================================================
echo "=== 13. Controlador de Ajustes > IA ===\n";

$limpiar();
$controlador = new AjustesIaController();
$llamar = static function (string $metodo, string $ruta, array $cuerpo, array $params = []) use ($controlador): array {
    $req = Request::create($metodo, $ruta, [], $cuerpo, ['Accept' => 'application/json']);

    try {
        $resp = match (true) {
        $metodo === 'POST' && $ruta === '/p' => $controlador->crearProveedor($req),
        $metodo === 'PUT' => $controlador->actualizarProveedor($req, (string) $params['id']),
        $metodo === 'POST' && $ruta === '/probar' => $controlador->probar($req, (string) $params['id']),
        $metodo === 'GET' && $ruta === '/modelos' => $controlador->modelos($req, (string) $params['id']),
        $metodo === 'GET' => $controlador->index($req),
        default => throw new RuntimeException('ruta de prueba desconocida'),
        };
    } catch (\App\Core\ValidationException $e) {
        return ['estado' => 422, 'contenido' => (string) json_encode($e->errors()), 'datos' => ['errors' => $e->errors()]];
    }

    return ['estado' => $resp->status(), 'contenido' => $resp->content(), 'datos' => json_decode($resp->content(), true)];
};
$r = $llamar('POST', '/p', [
    'nombre' => 'Bedrock por API', 'formato' => 'bedrock', 'region' => 'us-east-1', 'variante' => 'mantle',
    'aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO, 'aws_session_token' => $TOKEN_SESION, 'soporta_fallback' => true, 'soporta_saldo' => true,
]);
comprobar('POST crea un proveedor bedrock SIN base_url (201) y la respuesta no trae secretos', $r['estado'] === 201 && !str_contains($r['contenido'], $SECRETO) && !str_contains($r['contenido'], $AKID) && !str_contains($r['contenido'], $TOKEN_SESION), $r['contenido']);
$idApi = (int) ($r['datos']['data']['proveedor']['id'] ?? 0);
comprobar('la API fuerza fallback y saldo apagados en la nube', ($r['datos']['data']['proveedor']['soporta_fallback'] ?? null) === false && ($r['datos']['data']['proveedor']['soporta_saldo'] ?? null) === false);
$r = $llamar('POST', '/p', ['nombre' => 'Vertex por API', 'formato' => 'vertex', 'proyecto' => 'proyecto-demo-123', 'region' => 'global', 'cuenta_servicio_json' => $JSON_CUENTA]);
comprobar('POST crea un proveedor vertex y no devuelve la llave privada', $r['estado'] === 201 && !str_contains($r['contenido'], 'PRIVATE KEY') && !str_contains($r['contenido'], 'token_uri'), $r['contenido']);
$idApiV = (int) ($r['datos']['data']['proveedor']['id'] ?? 0);
$r = $llamar('POST', '/p', ['nombre' => 'Bedrock mala region', 'formato' => 'bedrock', 'region' => 'evil.com/x', 'aws_access_key_id' => $AKID, 'aws_secret_access_key' => $SECRETO]);
comprobar('POST con region invalida: 422 sin secretos', $r['estado'] === 422 && !str_contains($r['contenido'], $SECRETO), (string) $r['estado']);
$r = $llamar('POST', '/p', ['nombre' => 'Anthropic sin url', 'formato' => 'anthropic']);
comprobar('POST de un proveedor anthropic sin base_url sigue siendo 422', $r['estado'] === 422);
$r = $llamar('GET', '/estado', []);
comprobar('GET del estado: lista los proveedores de la nube y ningun secreto', $r['estado'] === 200 && str_contains($r['contenido'], 'Bedrock por API') && !str_contains($r['contenido'], $SECRETO)
    && !str_contains($r['contenido'], $AKID) && !str_contains($r['contenido'], 'PRIVATE KEY') && !str_contains($r['contenido'], 'credenciales_cifradas') && !str_contains($r['contenido'], $TOKEN_SESION), substr($r['contenido'], 0, 300));
$r = $llamar('PUT', '/p', ['region' => 'us-west-2', 'aws_secret_access_key' => ''], ['id' => $idApi]);
comprobar('PUT cambia la region; una credencial vacia significa no tocar', $r['estado'] === 200 && ($r['datos']['data']['proveedor']['region'] ?? '') === 'us-west-2'
    && json_decode(Cifrado::descifrar((string) $db->selectOne('SELECT `credenciales_cifradas` AS c FROM `ia_proveedores` WHERE `id` = ?', [$idApi])['c']), true)['secret_access_key'] === $SECRETO);
$r = $llamar('PUT', '/p', ['formato' => 'anthropic'], ['id' => $idApi]);
comprobar('PUT no cambia el formato de un proveedor de la nube', $r['estado'] === 422);
$r = $llamar('POST', '/probar', [], ['id' => $idApi]);
comprobar('POST probar sin pedir la llamada: valida la configuracion sin tocar la nube', $r['estado'] === 200 && ($r['datos']['data']['ok'] ?? false) === true && str_contains((string) ($r['datos']['data']['mensaje'] ?? ''), 'No se hizo ninguna llamada'));
$tApi = new TransporteNube();
ClaudeLectorE14::forzarConfiguracion(['transporter' => $tApi]);
$r = $llamar('POST', '/probar', ['llamada' => true], ['id' => $idApi]);
ClaudeLectorE14::forzarConfiguracion(null);
comprobar('POST probar con llamada=true hace la llamada minima simulada', $r['estado'] === 200 && ($r['datos']['data']['ok'] ?? false) === true && count($tApi->peticiones) === 1, $r['contenido']);
$r = $llamar('GET', '/modelos', [], ['id' => $idApiV]);
comprobar('GET modelos de vertex: lista fija', $r['estado'] === 200 && ($r['datos']['data']['modelos'][0]['id'] ?? '') === 'claude-sonnet-5-5');
comprobar('las filas guardadas nunca contienen los secretos en claro', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_proveedores` WHERE `credenciales_cifradas` LIKE ? OR `credenciales_cifradas` LIKE ? OR `credenciales_etiqueta` LIKE ?', ['%' . $SECRETO . '%', '%PRIVATE KEY%', '%' . $SECRETO . '%'])['n'] === 0);

// =====================================================================
$limpiar();
ProveedorIaService::forzarRed(null, null);
ClaudeLectorE14::forzarConfiguracion(null);

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
