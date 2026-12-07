<?php

declare(strict_types=1);

/**
 * Prueba de la Fase G3: proveedores de IA configurables (Anthropic directo,
 * OneProvider u otro), clave cifrada, carga de modelos, prueba de conexion,
 * proteccion SSRF y uso de la configuracion por el lector del E-14.
 *
 * Cero llamadas reales: el transporte HTTP y el DNS son falsos.
 */

$base = dirname(__DIR__);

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
use App\Models\Role;
use App\Models\User;
use App\Services\E14\ClaudeLectorE14;
use App\Services\E14\LecturaActaService;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;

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

/** Ejecuta $f y devuelve el mensaje de la excepcion (o null si no lanzo). */
function falla(callable $f): ?string
{
    try {
        $f();
    } catch (Throwable $e) {
        return $e->getMessage();
    }

    return null;
}

$db->exec('SET FOREIGN_KEY_CHECKS = 0');
foreach (['personal_access_tokens', 'campana_user', 'users', 'ia_proveedores', 'ajustes'] as $tabla) {
    $db->affectingStatement("DELETE FROM {$tabla}");
}
$db->exec('SET FOREIGN_KEY_CHECKS = 1');
$db->exec('TRUNCATE TABLE `auditoria`');

// Las semillas de la migracion (Anthropic directo y OneProvider), sin clave.
$sembrar = static function () use ($db): void {
    $sql = (string) file_get_contents(dirname(__DIR__) . '/database/migrations/2026_12_08_010_ia_proveedores_ajustes.sql');
    $sql = substr($sql, (int) strpos($sql, 'INSERT INTO `ia_proveedores`'));

    foreach (array_filter(array_map('trim', explode(';', $sql))) as $sentencia) {
        $db->exec($sentencia);
    }
};
$sembrar();

$CLAVE = 'sk-' . str_repeat('a1b2c3d4', 8);
$ID_ANTHROPIC = (int) $db->selectOne("SELECT `id` FROM `ia_proveedores` WHERE `nombre` = 'Anthropic (directo)'")['id'];
$ID_ONE = (int) $db->selectOne("SELECT `id` FROM `ia_proveedores` WHERE `nombre` = 'OneProvider'")['id'];

// Red falsa: respuestas por fragmento de URL y registro de llamadas.
$llamadas = [];
$rutas = [];
$transporte = static function (string $metodo, string $url, array $cabeceras, array $ips) use (&$llamadas, &$rutas): array {
    $llamadas[] = compact('metodo', 'url', 'cabeceras', 'ips');

    foreach ($rutas as $fragmento => $respuesta) {
        if (str_contains($url, (string) $fragmento)) {
            if ($respuesta instanceof Throwable) {
                throw $respuesta;
            }

            return $respuesta;
        }
    }

    return ['status' => 404, 'body' => '{}'];
};
$dns = [
    'api.anthropic.com' => ['160.79.104.10'],
    'api.oneprovider.dev' => ['104.18.20.20'],
    'otro.example.com' => ['93.184.216.34'],
    'malo.example.com' => ['10.0.0.5'],
    'metadatos.example.com' => ['169.254.169.254'],
    'ipv6interno.example.com' => ['::1'],
];
$resolvedor = static fn (string $host): array => $dns[$host] ?? [];
ProveedorIaService::forzarRed($transporte, $resolvedor);
$ok200 = static fn (mixed $cuerpo): array => ['status' => 200, 'body' => (string) json_encode($cuerpo)];

$servicio = new ProveedorIaService();

// =====================================================================
echo "=== 1. Cifrado ===\n";

Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
$cifrado = Cifrado::cifrar($CLAVE);
comprobar('cifra y descifra de ida y vuelta', Cifrado::descifrar($cifrado) === $CLAVE);
comprobar('el texto cifrado no contiene la clave', !str_contains($cifrado, $CLAVE) && !str_contains((string) base64_decode($cifrado), 'a1b2c3d4'));
comprobar('el nonce es aleatorio: dos cifrados difieren', Cifrado::cifrar($CLAVE) !== $cifrado);
comprobar('un dato alterado no se descifra', falla(static fn () => Cifrado::descifrar(substr($cifrado, 0, -4) . 'AAAA')) !== null);
comprobar('un dato corrupto (no base64) falla', falla(static fn () => Cifrado::descifrar('%%%')) !== null);
Config::set('app.key', 'otra-llave-distinta-para-la-prueba');
comprobar('con otra APP_KEY no se descifra', falla(static fn () => Cifrado::descifrar($cifrado)) !== null);
Config::set('app.key', '');
$sinKey = falla(static fn () => Cifrado::cifrar('x'));
comprobar('sin APP_KEY cifrar lanza un error claro', $sinKey !== null && str_contains($sinKey, 'APP_KEY'), (string) $sinKey);
comprobar('sin APP_KEY descifrar tambien', falla(static fn () => Cifrado::descifrar($cifrado)) !== null);
comprobar('disponible() es false sin APP_KEY', Cifrado::disponible() === false);
$sinKeyGuardar = falla(static fn () => $servicio->actualizar($ID_ONE, ['api_key' => $CLAVE]));
comprobar('guardar una clave sin APP_KEY se rechaza con mensaje claro', $sinKeyGuardar !== null && str_contains($sinKeyGuardar, 'APP_KEY'), (string) $sinKeyGuardar);
Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));

// =====================================================================
echo "=== 2. Parseo de /v1/models ===\n";

$ids = static fn (array $m): array => array_column($m, 'id');
$forma1 = ProveedorIaService::parsearModelos(['data' => [['id' => 'claude-a', 'display_name' => 'Claude A'], ['id' => 'claude-b']], 'has_more' => false]);
comprobar('forma {data:[{id,display_name}]}', $ids($forma1) === ['claude-a', 'claude-b'] && $forma1[0]['nombre'] === 'Claude A' && $forma1[1]['nombre'] === 'claude-b', json_encode($forma1));
$forma2 = ProveedorIaService::parsearModelos(['models' => [['id' => 'm1'], ['name' => 'm2']]]);
comprobar('forma {models:[...]} (id o name)', $ids($forma2) === ['m1', 'm2'], json_encode($forma2));
$forma3 = ProveedorIaService::parsearModelos([['id' => 'x1', 'name' => 'Equis'], ['id' => 'x2']]);
comprobar('forma lista de objetos', $ids($forma3) === ['x1', 'x2'] && $forma3[0]['nombre'] === 'Equis', json_encode($forma3));
$forma4 = ProveedorIaService::parsearModelos(['s1', 's2', 's1']);
comprobar('forma lista de textos (sin duplicados)', $ids($forma4) === ['s1', 's2'], json_encode($forma4));
comprobar('basura: vacio, sin id, no JSON', ProveedorIaService::parsearModelos('hola') === [] && ProveedorIaService::parsearModelos(['data' => 'x']) === []
    && ProveedorIaService::parsearModelos(['data' => [['foo' => 1], 7, null, ['id' => '']]]) === []);

// =====================================================================
echo "=== 3. Proteccion SSRF y normalizacion de la URL ===\n";

foreach ([
    'http://api.oneprovider.dev' => 'http',
    'https://127.0.0.1' => '127.0.0.1',
    'https://10.1.2.3' => '10.x',
    'https://172.16.0.9' => '172.16',
    'https://192.168.1.1' => '192.168',
    'https://169.254.169.254/latest' => '169.254',
    'https://localhost' => 'localhost',
    'https://localhost:8443' => 'localhost con puerto',
    'https://[::1]/' => 'IPv6 loopback',
    'https://[::ffff:127.0.0.1]/' => 'IPv4 mapeada',
    'https://100.64.0.1' => 'CGNAT',
    'https://usuario:clave@api.oneprovider.dev' => 'credenciales',
    'https://api.oneprovider.dev?x=1' => 'query',
    'ftp://api.oneprovider.dev' => 'ftp',
    'https://malo.example.com' => 'host que resuelve a 10.x',
    'https://metadatos.example.com' => 'host que resuelve a 169.254',
    'https://ipv6interno.example.com' => 'host que resuelve a ::1',
    'https://no-resuelve.example.com' => 'host que no resuelve',
    'https://intranet' => 'host sin punto',
    '' => 'vacia',
] as $url => $etiqueta) {
    comprobar("se rechaza {$etiqueta}", falla(static fn () => $servicio->validarBaseUrl((string) $url)) !== null, (string) $url);
}

$v = $servicio->validarBaseUrl('https://api.oneprovider.dev///');
comprobar('normaliza la barra final', $v['url'] === 'https://api.oneprovider.dev' && $v['avisos'] === [], json_encode($v));
$v = $servicio->validarBaseUrl('https://api.oneprovider.dev/v1/', 'anthropic');
comprobar('avisa si termina en /v1 con formato anthropic', $v['url'] === 'https://api.oneprovider.dev/v1' && count($v['avisos']) === 1);
$v = $servicio->validarBaseUrl('https://api.oneprovider.dev/v1', 'openai');
comprobar('no avisa en /v1 con formato openai', $v['avisos'] === []);
comprobar('una IP publica literal pasa', $servicio->validarBaseUrl('https://8.8.8.8')['url'] === 'https://8.8.8.8');
comprobar('esIpPublica: 8.8.8.8 si, 10.0.0.1 no', ProveedorIaService::esIpPublica('8.8.8.8') && !ProveedorIaService::esIpPublica('10.0.0.1'));

$crearMalo = falla(static fn () => $servicio->crear(['nombre' => 'Interno', 'formato' => 'anthropic', 'base_url' => 'https://malo.example.com']));
comprobar('no se puede crear un proveedor con URL interna', $crearMalo !== null && $db->selectOne("SELECT COUNT(*) AS n FROM `ia_proveedores` WHERE `nombre` = 'Interno'")['n'] == 0);

// =====================================================================
echo "=== 4. Listado de modelos: formatos, errores y cache ===\n";

$servicio->actualizar($ID_ANTHROPIC, ['api_key' => $CLAVE]);
$fila = $db->selectOne('SELECT * FROM `ia_proveedores` WHERE `id` = ?', [$ID_ANTHROPIC]);
comprobar('la clave se guarda cifrada y con los ultimos 4', $fila['api_key_cifrada'] !== null && !str_contains((string) $fila['api_key_cifrada'], 'a1b2') && $fila['api_key_ultimos4'] === 'c3d4');

$rutas = ['/v1/models' => $ok200(['data' => [['id' => 'claude-opus-5-5', 'display_name' => 'Claude Opus 5.5'], ['id' => 'claude-sonnet-5-5']], 'has_more' => false])];
$llamadas = [];
$r = $servicio->listarModelos($ID_ANTHROPIC);
comprobar('lista los modelos', $ids($r['modelos']) === ['claude-opus-5-5', 'claude-sonnet-5-5'] && $r['desde_cache'] === false && $r['disponible_para_e14'] === true, json_encode($r));
$cab = $llamadas[0]['cabeceras'] ?? [];
comprobar('anthropic: x-api-key y anthropic-version, sin Authorization', ($cab['x-api-key'] ?? '') === $CLAVE && ($cab['anthropic-version'] ?? '') !== '' && !isset($cab['Authorization']));
comprobar('llama a https://api.anthropic.com/v1/models con la IP validada fijada', str_starts_with($llamadas[0]['url'], 'https://api.anthropic.com/v1/models') && $llamadas[0]['ips'] === ['160.79.104.10'], $llamadas[0]['url']);

$r2 = $servicio->listarModelos($ID_ANTHROPIC);
comprobar('la segunda consulta sale de la cache (sin llamada)', $r2['desde_cache'] === true && count($llamadas) === 1 && $ids($r2['modelos']) === $ids($r['modelos']));
$r3 = $servicio->listarModelos($ID_ANTHROPIC, true);
comprobar('refrescar salta la cache', $r3['desde_cache'] === false && count($llamadas) === 2);
$servicio->actualizar($ID_ANTHROPIC, ['api_key' => 'sk-' . str_repeat('9f8e7d6c', 8)]);
$servicio->listarModelos($ID_ANTHROPIC);
comprobar('cambiar la clave invalida la cache', count($llamadas) === 3);
$servicio->actualizar($ID_ANTHROPIC, ['api_key' => $CLAVE]);

// Paginacion de Anthropic (has_more / last_id).
$paginas = 0;
$transportePaginas = static function (string $m, string $url, array $c, array $i) use (&$paginas, $ok200): array {
    ++$paginas;

    return str_contains($url, 'after_id=m2')
        ? $ok200(['data' => [['id' => 'm3']], 'has_more' => false])
        : $ok200(['data' => [['id' => 'm1'], ['id' => 'm2']], 'has_more' => true, 'last_id' => 'm2']);
};
$conPaginas = new ProveedorIaService($transportePaginas, $resolvedor);
$rp = $conPaginas->listarModelos($ID_ANTHROPIC, true);
comprobar('sigue la paginacion has_more/last_id', $ids($rp['modelos']) === ['m1', 'm2', 'm3'] && $paginas === 2, json_encode($rp) . $paginas);
$servicio->listarModelos($ID_ANTHROPIC, true); // restablece la cache con la lista normal

// OneProvider con formato openai: Bearer y /models.
$idOpenai = $servicio->crear([
    'nombre' => 'OneProvider (OpenAI)', 'formato' => 'openai', 'base_url' => 'https://api.oneprovider.dev/v1/',
    'api_key' => $CLAVE, 'soporta_saldo' => true,
]);
$rutas = ['/v1/models' => $ok200(['models' => [['id' => 'gpt-x']]]), '/dashboard/balance' => $ok200(['object' => 'balance', 'balance_usd' => 54.77, 'expires_at' => null, 'is_active' => true])];
$llamadas = [];
$ro = $servicio->listarModelos($idOpenai);
comprobar('openai: Bearer, GET base/models y no esta disponible para el E-14', ($llamadas[0]['cabeceras']['Authorization'] ?? '') === 'Bearer ' . $CLAVE
    && !isset($llamadas[0]['cabeceras']['x-api-key']) && $llamadas[0]['url'] === 'https://api.oneprovider.dev/v1/models' && $ro['disponible_para_e14'] === false, json_encode([$llamadas[0]['url'] ?? null, $ro['disponible_para_e14']]));

$casos = [
    [401, '{"type":"error","error":{"type":"authentication_error","message":"invalid api key"}}', 'invalida'],
    [403, '{"type":"error","error":{"type":"permission_error","message":"key expired"}}', 'vencida'],
    [404, '{"type":"error","error":{"type":"not_found_error","message":"no route"}}', '/v1'],
    [429, '{"type":"error","error":{"type":"insufficient_balance","message":"sin saldo"}}', 'Saldo insuficiente'],
    [429, '{"type":"error","error":{"type":"rate_limit","message":"despacio"}}', 'Limite'],
    [503, 'Bad gateway', 'temporal'],
];

foreach ($casos as [$estado, $cuerpo, $fragmento]) {
    $rutas = ['/v1/models' => ['status' => $estado, 'body' => $cuerpo]];
    $e = null;

    try {
        $servicio->listarModelos($ID_ANTHROPIC, true);
    } catch (ProveedorIaException $x) {
        $e = $x;
    }

    comprobar("error {$estado} traducido ({$fragmento})", $e !== null && str_contains($e->getMessage(), $fragmento) && !str_contains($e->getMessage(), $CLAVE), (string) $e?->getMessage());
    comprobar("error {$estado}: el estado de nuestra API no copia el del proveedor", $e !== null && !in_array($e->estado, [401, 403, 404], true), (string) $e?->estado);
}

$rutas = ['/v1/models' => new RuntimeException('cURL error 6: no resolvio ' . $CLAVE)];
$e = null;

try {
    $servicio->listarModelos($ID_ANTHROPIC, true);
} catch (ProveedorIaException $x) {
    $e = $x;
}

comprobar('un fallo de red da un mensaje claro y 502 sin filtrar la clave', $e !== null && $e->estado === 502 && !str_contains($e->getMessage(), $CLAVE), (string) $e?->getMessage());
$rutas = ['/v1/models' => ['status' => 200, 'body' => '<html>no es json</html>']];
comprobar('una respuesta que no es JSON se informa', falla(static fn () => $servicio->listarModelos($ID_ANTHROPIC, true)) !== null);
comprobar('un proveedor inexistente: 404', (function () use ($servicio) {
    try {
        $servicio->listarModelos(999999);
    } catch (ProveedorIaException $e) {
        return $e->estado === 404;
    }

    return false;
})());
$sinClave = falla(static fn () => $servicio->listarModelos($GLOBALS['ID_ONE']));
comprobar('un proveedor sin clave (no es api.anthropic.com) no hereda la del .env', $sinClave !== null && str_contains($sinClave, 'no tiene clave'), (string) $sinClave);

// =====================================================================
echo "=== 5. Probar conexion ===\n";

$rutas = ['/v1/models' => $ok200(['data' => [['id' => 'a'], ['id' => 'b'], ['id' => 'c']]]), '/dashboard/balance' => $ok200(['object' => 'balance', 'balance_usd' => 54.77, 'expires_at' => '2027-01-01', 'is_active' => true])];
$llamadas = [];
$servicio->actualizar($ID_ONE, ['api_key' => $CLAVE]);
$p = $servicio->probar($ID_ONE);
comprobar('probar: ok, cantidad de modelos y saldo', $p['ok'] === true && $p['modelos'] === 3 && $p['saldo'] === 54.77 && $p['saldo_expira'] === '2027-01-01', json_encode($p));
$saldoLlamada = array_values(array_filter($llamadas, static fn (array $l): bool => str_contains($l['url'], 'balance')))[0] ?? null;
comprobar('el saldo se pide a /v1/dashboard/balance con Bearer', $saldoLlamada !== null && $saldoLlamada['url'] === 'https://api.oneprovider.dev/v1/dashboard/balance'
    && ($saldoLlamada['cabeceras']['Authorization'] ?? '') === 'Bearer ' . $CLAVE, json_encode($saldoLlamada));
$llamadas = [];
$servicio->probar($ID_ANTHROPIC);
comprobar('sin soporta_saldo no se consulta el saldo', count(array_filter($llamadas, static fn (array $l): bool => str_contains($l['url'], 'balance'))) === 0);
$rutas = ['/v1/models' => $ok200(['data' => [['id' => 'a']]]), '/dashboard/balance' => ['status' => 401, 'body' => '{}']];
$p = $servicio->probar($ID_ONE);
comprobar('si el saldo falla, la prueba sigue siendo ok y lo dice', $p['ok'] === true && $p['saldo'] === null && str_contains($p['mensaje'], 'saldo'), json_encode($p));
$rutas = ['/v1/models' => ['status' => 401, 'body' => '{}']];
$p = $servicio->probar($ID_ONE);
comprobar('si los modelos fallan, ok = false con mensaje', $p['ok'] === false && $p['mensaje'] !== '', json_encode($p));

// =====================================================================
echo "=== 6. Precedencia BD > .env y compatibilidad ===\n";

$db->affectingStatement('DELETE FROM `ajustes`');
Config::set('services.anthropic', [
    'api_key' => 'sk-ant-del-env', 'modelo_e14' => 'modelo-env', 'e14_habilitada' => true, 'e14_presupuesto_usd_dia' => 7.5,
    'precio_entrada_mtok' => 3.0, 'precio_salida_mtok' => 15.0, 'e14_fallback' => true, 'e14_lector' => 'claude', 'timeout' => 240.0,
]);
$cfg = $servicio->configuracion();
comprobar('sin filas en ajustes todo viene del .env, igual que antes', $cfg['api_key'] === 'sk-ant-del-env' && $cfg['modelo_e14'] === 'modelo-env'
    && $cfg['e14_habilitada'] === true && $cfg['e14_presupuesto_usd_dia'] === 7.5 && $cfg['precio_entrada_mtok'] === 3.0 && $cfg['precio_salida_mtok'] === 15.0
    && $cfg['base_url'] === null && $cfg['soporta_fallback'] === true && $cfg['soporta_output_config'] === true && $cfg['proveedor_id'] === null && $cfg['motivo_bloqueo'] === null, json_encode($cfg));
$lectura = new LecturaActaService();
comprobar('LecturaActaService sin ajustes: habilitada y tope del .env', $lectura->habilitada() === true && $lectura->motivoBloqueo() === null);

$servicio->guardarGenerales(false, 2.5, null);
$cfg = $servicio->configuracion();
comprobar('ajustes generales: la BD gana sobre el .env (habilitada y tope)', $cfg['e14_habilitada'] === false && $cfg['e14_presupuesto_usd_dia'] === 2.5 && $cfg['api_key'] === 'sk-ant-del-env');
comprobar('LecturaActaService lee el interruptor de la BD', $lectura->habilitada() === false);
$servicio->guardarGenerales(true, null, null);

$servicio->activar($ID_ONE);
$cfg = $servicio->configuracion();
comprobar('proveedor activo: base_url, clave, modelo y precios salen de la BD', $cfg['base_url'] === 'https://api.oneprovider.dev' && $cfg['api_key'] === $CLAVE
    && $cfg['modelo_e14'] === 'claude-sonnet-5-5' && $cfg['precio_entrada_mtok'] === 2.0 && $cfg['precio_salida_mtok'] === 10.0 && $cfg['proveedor_id'] === $ID_ONE, json_encode($cfg));
comprobar('y sus capacidades: sin respaldo beta, con output_config', $cfg['soporta_fallback'] === false && $cfg['soporta_output_config'] === true);
$servicio->actualizar($ID_ONE, ['modelo' => '', 'precio_entrada_millon' => null]);
$cfg = $servicio->configuracion();
comprobar('modelo y precio vacios en el proveedor caen al .env', $cfg['modelo_e14'] === 'modelo-env' && $cfg['precio_entrada_mtok'] === 3.0 && $cfg['precio_salida_mtok'] === 10.0);
$servicio->actualizar($ID_ONE, ['modelo' => 'claude-sonnet-5-5', 'precio_entrada_millon' => 2.0]);

$servicio->actualizar($ID_ONE, ['borrar_clave' => true]);
$cfg = $servicio->configuracion();
comprobar('un proveedor tercero sin clave NO usa la clave del .env', $cfg['api_key'] === '');
$servicio->activar($ID_ANTHROPIC);
$cfg = $servicio->configuracion();
comprobar('Anthropic directo sin clave propia hereda la del .env solo hacia api.anthropic.com', $cfg['api_key'] !== '' && $cfg['base_url'] === 'https://api.anthropic.com');
$servicio->actualizar($ID_ONE, ['api_key' => $CLAVE]);

$servicio->actualizar($ID_ANTHROPIC, ['activo' => false]);
$cfg = $servicio->configuracion();
comprobar('un proveedor desactivado se ignora (vuelve al .env)', $cfg['base_url'] === null && $cfg['api_key'] === 'sk-ant-del-env');
comprobar('activar un proveedor desactivado se rechaza', falla(static fn () => $servicio->activar($GLOBALS['ID_ANTHROPIC'])) !== null);
$servicio->actualizar($ID_ANTHROPIC, ['activo' => true]);

Config::set('app.key', 'una-llave-nueva-que-no-descifra');
$servicio->activar($ID_ONE);
$cfg = $servicio->configuracion();
comprobar('si APP_KEY cambio la clave queda vacia (no revienta) y se avisa al listar', $cfg['api_key'] === '');
Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));

// Sin tablas: el servicio no revienta y manda el .env.
$db->exec('RENAME TABLE `ajustes` TO `ajustes_tmp_g3`');

try {
    $cfg = (new ProveedorIaService())->configuracion();
    comprobar('sin la tabla ajustes manda el .env sin fallar', $cfg['api_key'] === 'sk-ant-del-env' && $cfg['e14_habilitada'] === true);
} finally {
    $db->exec('RENAME TABLE `ajustes_tmp_g3` TO `ajustes`');
}

// =====================================================================
echo "=== 7. API: permisos, mascara de la clave y flujos ===\n";

$usuario = static fn (string $rol, string $correo, string $doc): User => User::create([
    'email' => $correo, 'password' => Hash::make('ClaveSegura123'), 'first_name' => 'N', 'last_name' => 'A',
    'document_type' => 'CC', 'document_number' => $doc,
    'role_id' => Role::where('name', $rol)->first()->getKey(), 'is_active' => true,
]);
$admin = $usuario('admin_campana', 'g3-admin@plataforma.test', '4111111111');
$coord = $usuario('coordinador', 'g3-coord@plataforma.test', '4222222222');
$superAdmin = $usuario('super_admin', 'g3-super@plataforma.test', '4333333333');
$json = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$cab = static fn (User $u): array => $json + ['Authorization' => 'Bearer ' . Auth::createToken($u, 'prueba')];
$cabAdmin = $cab($admin);
$cabCoord = $cab($coord);
$cabSuper = $cab($superAdmin);
$llamar = static fn (string $metodo, string $ruta, array $cabeceras, array $cuerpo = [], array $query = []) => $app->handle(Request::create($metodo, $ruta, $query, $cuerpo, $cabeceras));
$B = '/api/internal/ajustes/ia';

$db->affectingStatement('DELETE FROM `ajustes`');
$servicio->actualizar($ID_ANTHROPIC, ['api_key' => $CLAVE]);

comprobar('sin token: 401', $llamar('GET', $B, $json)->status() === 401);
foreach ([
    ['GET', $B, []], ['PUT', $B . '/general', ['e14_habilitada' => true]],
    ['POST', $B . '/proveedores', ['nombre' => 'X', 'formato' => 'anthropic', 'base_url' => 'https://otro.example.com']],
    ['PUT', $B . "/proveedores/{$ID_ONE}", ['nombre' => 'Y']], ['POST', $B . "/proveedores/{$ID_ONE}/activar", []],
    ['GET', $B . "/proveedores/{$ID_ONE}/modelos", []], ['POST', $B . "/proveedores/{$ID_ONE}/probar", []],
] as [$metodo, $ruta, $cuerpo]) {
    comprobar("coordinador sin ajustes.ia: 403 en {$metodo} " . substr($ruta, strlen($B)), $llamar($metodo, $ruta, $cabCoord, $cuerpo)->status() === 403);
}

$get = $llamar('GET', $B, $cabAdmin);
comprobar('admin_campana consulta los ajustes: 200', $get->status() === 200, $get->content());
comprobar('GET: la clave real nunca aparece en la respuesta', !str_contains($get->content(), $CLAVE) && !str_contains($get->content(), 'a1b2c3d4a1b2') && !str_contains($get->content(), 'api_key_cifrada'));
$prov = array_values(array_filter($get->decoded()['data']['proveedores'] ?? [], static fn (array $p): bool => $p['id'] === $ID_ANTHROPIC))[0] ?? [];
comprobar('GET: trae la clave enmascarada y tiene_clave', ($prov['api_key_mascara'] ?? '') === 'sk-…c3d4' && ($prov['tiene_clave'] ?? false) === true, json_encode($prov));
comprobar('super_admin tambien entra (comodin)', $llamar('GET', $B, $cabSuper)->status() === 200);

$crear = $llamar('POST', $B . '/proveedores', $cabAdmin, [
    'nombre' => 'Otro proveedor', 'formato' => 'anthropic', 'base_url' => 'https://otro.example.com/', 'api_key' => $CLAVE,
    'modelo' => 'm-1', 'precio_entrada_millon' => 1.5, 'precio_salida_millon' => 7, 'soporta_output_config' => true, 'soporta_fallback' => false,
]);
comprobar('crear un proveedor: 201', $crear->status() === 201, $crear->content());
comprobar('crear: la respuesta no trae la clave', !str_contains($crear->content(), $CLAVE) && ($crear->decoded()['data']['proveedor']['api_key_mascara'] ?? '') === 'sk-…c3d4');
$idNuevo = (int) ($crear->decoded()['data']['proveedor']['id'] ?? 0);
comprobar('crear: la URL queda normalizada', ($crear->decoded()['data']['proveedor']['base_url'] ?? '') === 'https://otro.example.com');
comprobar('crear con URL interna: 422', $llamar('POST', $B . '/proveedores', $cabAdmin, ['nombre' => 'Malo', 'formato' => 'anthropic', 'base_url' => 'https://malo.example.com'])->status() === 422);
comprobar('crear con http://: 422', $llamar('POST', $B . '/proveedores', $cabAdmin, ['nombre' => 'Malo2', 'formato' => 'anthropic', 'base_url' => 'http://otro.example.com'])->status() === 422);
comprobar('crear con nombre repetido: 422', $llamar('POST', $B . '/proveedores', $cabAdmin, ['nombre' => 'Otro proveedor', 'formato' => 'anthropic', 'base_url' => 'https://otro.example.com'])->status() === 422);
comprobar('crear con formato invalido: 422', $llamar('POST', $B . '/proveedores', $cabAdmin, ['nombre' => 'F', 'formato' => 'xml', 'base_url' => 'https://otro.example.com'])->status() === 422);

$cifradoAntes = (string) $db->selectOne('SELECT `api_key_cifrada` AS c FROM `ia_proveedores` WHERE `id` = ?', [$idNuevo])['c'];
$act = $llamar('PUT', $B . "/proveedores/{$idNuevo}", $cabAdmin, ['nombre' => 'Otro proveedor 2', 'api_key' => '', 'modelo' => 'm-2']);
$cifradoDespues = (string) $db->selectOne('SELECT `api_key_cifrada` AS c FROM `ia_proveedores` WHERE `id` = ?', [$idNuevo])['c'];
comprobar('PUT con clave vacia la conserva', $act->status() === 200 && $cifradoAntes === $cifradoDespues && ($act->decoded()['data']['proveedor']['modelo'] ?? '') === 'm-2', $act->content());
$llamar('PUT', $B . "/proveedores/{$idNuevo}", $cabAdmin, ['api_key' => 'sk-' . str_repeat('0f0f0f0f', 8)]);
$cifradoNuevo = (string) $db->selectOne('SELECT `api_key_cifrada` AS c FROM `ia_proveedores` WHERE `id` = ?', [$idNuevo])['c'];
comprobar('PUT con clave nueva la reemplaza', $cifradoNuevo !== $cifradoDespues && Cifrado::descifrar($cifradoNuevo) === 'sk-' . str_repeat('0f0f0f0f', 8));
$borrar = $llamar('PUT', $B . "/proveedores/{$idNuevo}", $cabAdmin, ['borrar_clave' => true]);
comprobar('borrar la clave exige el flag explicito', $borrar->status() === 200 && ($borrar->decoded()['data']['proveedor']['tiene_clave'] ?? true) === false
    && $db->selectOne('SELECT `api_key_cifrada` AS c FROM `ia_proveedores` WHERE `id` = ?', [$idNuevo])['c'] === null);
comprobar('PUT a un proveedor inexistente: 404', $llamar('PUT', $B . '/proveedores/999999', $cabAdmin, ['nombre' => 'Z'])->status() === 404);
$llamar('PUT', $B . "/proveedores/{$idNuevo}", $cabAdmin, ['api_key' => $CLAVE]);

// Modelos y probar por la API (red falsa).
$rutas = ['/v1/models' => $ok200(['data' => [['id' => 'mod-1', 'display_name' => 'Modelo 1']]])];
$llamadas = [];
$mod = $llamar('GET', $B . "/proveedores/{$idNuevo}/modelos", $cabAdmin);
comprobar('GET modelos: 200 con la lista', $mod->status() === 200 && ($mod->decoded()['data']['modelos'][0]['id'] ?? '') === 'mod-1', $mod->content());
comprobar('GET modelos: la respuesta no trae la clave', !str_contains($mod->content(), $CLAVE));
$mod2 = $llamar('GET', $B . "/proveedores/{$idNuevo}/modelos", $cabAdmin);
comprobar('GET modelos otra vez: sale de la cache', ($mod2->decoded()['data']['desde_cache'] ?? false) === true && count($llamadas) === 1);
$mod3 = $llamar('GET', $B . "/proveedores/{$idNuevo}/modelos", $cabAdmin, [], ['refrescar' => '1']);
comprobar('GET modelos?refrescar=1 salta la cache', ($mod3->decoded()['data']['desde_cache'] ?? true) === false && count($llamadas) === 2);
$rutas = ['/v1/models' => ['status' => 401, 'body' => '{}']];
$mod4 = $llamar('GET', $B . "/proveedores/{$idNuevo}/modelos", $cabAdmin, [], ['refrescar' => '1']);
comprobar('un 401 del proveedor NO devuelve 401 a nuestra API (seria sesion caducada)', $mod4->status() === 422 && str_contains($mod4->content(), 'invalida'), (string) $mod4->status());
$rutas = ['/v1/models' => $ok200(['data' => [['id' => 'mod-1']]])];
$pr = $llamar('POST', $B . "/proveedores/{$idNuevo}/probar", $cabAdmin);
comprobar('POST probar: 200 con ok y cantidad', $pr->status() === 200 && ($pr->decoded()['data']['ok'] ?? false) === true && ($pr->decoded()['data']['modelos'] ?? 0) === 1, $pr->content());

// Throttle de modelos: 10 por minuto.
$ultimo = 200;

for ($i = 0; $i < 12; ++$i) {
    $ultimo = $llamar('GET', $B . "/proveedores/{$ID_ANTHROPIC}/modelos", $cabAdmin)->status();
}

comprobar('modelos limitado a 10 por minuto: la 12a da 429', $ultimo === 429, (string) $ultimo);

// Activar.
$act = $llamar('POST', $B . "/proveedores/{$ID_ONE}/activar", $cabAdmin);
comprobar('activar OneProvider: 200 y queda como activo', $act->status() === 200 && ($act->decoded()['data']['generales']['proveedor_activo_id'] ?? 0) === $ID_ONE, $act->content());
comprobar('activar: la respuesta no trae ninguna clave', !str_contains($act->content(), $CLAVE));

$idOpenai2 = (int) $db->selectOne("SELECT `id` FROM `ia_proveedores` WHERE `nombre` = 'OneProvider (OpenAI)'")['id'];
$llamar('PUT', $B . '/general', $cabAdmin, ['e14_habilitada' => true, 'tope_diario_usd' => 12.5]);
$gen = $llamar('GET', $B, $cabAdmin)->decoded()['data']['generales'] ?? [];
comprobar('PUT general guarda habilitada y tope', ($gen['e14_habilitada'] ?? false) === true && ($gen['tope_diario_usd'] ?? 0) === 12.5, json_encode($gen));
comprobar('PUT general con tope negativo: 422', $llamar('PUT', $B . '/general', $cabAdmin, ['tope_diario_usd' => -1])->status() === 422);

$act = $llamar('POST', $B . "/proveedores/{$idOpenai2}/activar", $cabAdmin);
$e14 = $act->decoded()['data']['generales']['e14'] ?? [];
comprobar('activar un proveedor openai deshabilita el E-14 con motivo', $act->status() === 200 && ($e14['habilitada'] ?? true) === false && str_contains((string) ($e14['motivo_bloqueo'] ?? ''), 'OpenAI'), json_encode($e14));
$lectura = new LecturaActaService();
comprobar('LecturaActaService: habilitada() es false y expone el motivo', $lectura->habilitada() === false && str_contains((string) $lectura->motivoBloqueo(), 'OpenAI'));
comprobar('con la lectura bloqueada no se encola nada', $lectura->encolar([123]) === 0);
$servicioNuevo = new ProveedorIaService();
comprobar('el interruptor guardado sigue en true (solo queda bloqueado por el proveedor)', ($servicioNuevo->ajustes()[ProveedorIaService::AJUSTE_HABILITADA] ?? '') === '1');
$llamar('POST', $B . "/proveedores/{$ID_ONE}/activar", $cabAdmin);
comprobar('al volver a un proveedor anthropic la lectura se habilita de nuevo', (new LecturaActaService())->habilitada() === true && (new LecturaActaService())->motivoBloqueo() === null);
comprobar('activar un proveedor inexistente: 404', $llamar('POST', $B . '/proveedores/999999/activar', $cabAdmin)->status() === 404);

// =====================================================================
echo "=== 8. El lector usa la configuracion del proveedor ===\n";

$mock = new class () implements Psr\Http\Client\ClientInterface {
    /** @var list<Psr\Http\Message\RequestInterface> */
    public array $peticiones = [];

    public function sendRequest(Psr\Http\Message\RequestInterface $request): Psr\Http\Message\ResponseInterface
    {
        $this->peticiones[] = $request;

        return new GuzzleHttp\Psr7\Response(200, ['Content-Type' => 'application/json'], (string) json_encode([
            'id' => 'msg_test', 'type' => 'message', 'role' => 'assistant', 'model' => 'claude-sonnet-5-5',
            'content' => [['type' => 'text', 'text' => json_encode(['legibilidad' => 'buena', 'resultados' => []])]],
            'stop_reason' => 'end_turn', 'stop_sequence' => null,
            'usage' => ['input_tokens' => 1000, 'output_tokens' => 500],
        ]));
    }
};
$im = imagecreatetruecolor(120, 80);
imagefill($im, 0, 0, (int) imagecolorallocate($im, 200, 200, 200));
ob_start();
imagepng($im);
$png = (string) ob_get_clean();
$contexto = ['departamento' => 'D', 'municipio' => 'M', 'puesto' => 'P', 'mesa' => '1', 'cargo' => ['nombre' => 'Alcaldia'],
    'candidatos' => [['candidate_id' => 1, 'numero_tarjeton' => '01', 'partido' => 'X', 'nombre' => 'Ana']]];

$db->affectingStatement('DELETE FROM `ajustes`');
$servicio->activar($ID_ONE);
$mock->peticiones = [];
// 'e14_fallback' => true: aun asi no debe usar el beta porque OneProvider no lo soporta.
$lector = new ClaudeLectorE14(['transporter' => $mock, 'e14_fallback' => true]);
$lector->leer($png, 'image/png', $contexto);
$pet = $mock->peticiones[0] ?? null;
$cuerpo = $pet === null ? [] : (array) json_decode((string) $pet->getBody(), true);
comprobar('usa la base_url del proveedor (host y /v1/messages)', $pet !== null && $pet->getUri()->getHost() === 'api.oneprovider.dev' && $pet->getUri()->getPath() === '/v1/messages', (string) $pet?->getUri());
comprobar('usa la clave del proveedor y su modelo', str_contains(json_encode($pet?->getHeaders()), $CLAVE) && ($cuerpo['model'] ?? '') === 'claude-sonnet-5-5', (string) ($cuerpo['model'] ?? ''));
comprobar('sin soporta_fallback: no manda el beta ni fallbacks', !array_key_exists('fallbacks', $cuerpo) && $pet?->getHeaderLine('anthropic-beta') === '');
comprobar('con soporta_output_config manda output_config', ($cuerpo['output_config']['format']['type'] ?? '') === 'json_schema');

$servicio->actualizar($ID_ONE, ['soporta_output_config' => false]);
$mock->peticiones = [];
(new ClaudeLectorE14(['transporter' => $mock]))->leer($png, 'image/png', $contexto);
$cuerpo = (array) json_decode((string) $mock->peticiones[0]->getBody(), true);
comprobar('sin soporta_output_config: no manda output_config (el prompt y el parser validan el JSON)', !array_key_exists('output_config', $cuerpo) && isset($cuerpo['messages']) && isset($cuerpo['system']));
$servicio->actualizar($ID_ONE, ['soporta_output_config' => true]);

Config::set('services.anthropic.api_key', 'sk-ant-del-env');
$servicio->activar($ID_ANTHROPIC);
$mock->peticiones = [];
(new ClaudeLectorE14(['transporter' => $mock, 'e14_fallback' => true]))->leer($png, 'image/png', $contexto);
$pet = $mock->peticiones[0];
$cuerpo = (array) json_decode((string) $pet->getBody(), true);
comprobar('Anthropic directo con respaldo: host api.anthropic.com, fallbacks y beta', $pet->getUri()->getHost() === 'api.anthropic.com'
    && ($cuerpo['fallbacks'] ?? null) === 'default' && str_contains($pet->getHeaderLine('anthropic-beta'), 'server-side-fallback'));

$costoLector = new ClaudeLectorE14(['transporter' => $mock]);
$servicio->actualizar($ID_ANTHROPIC, ['precio_entrada_millon' => 10, 'precio_salida_millon' => 20]);
$resultado = $costoLector->leer($png, 'image/png', $contexto);
comprobar('el costo se calcula con los precios del proveedor activo', abs($resultado->costoUsd - (1000 / 1_000_000 * 10 + 500 / 1_000_000 * 20)) < 0.000001, (string) $resultado->costoUsd);

// El cliente se reconstruye si cambia la URL base.
$mock->peticiones = [];
$mismo = new ClaudeLectorE14(['transporter' => $mock]);
$mismo->leer($png, 'image/png', $contexto);
$servicio->activar($ID_ONE);
$mismo->leer($png, 'image/png', $contexto);
comprobar('un lector de larga vida sigue el cambio de proveedor (reconstruye el cliente)', $mock->peticiones[0]->getUri()->getHost() === 'api.anthropic.com'
    && $mock->peticiones[1]->getUri()->getHost() === 'api.oneprovider.dev');

$sinProveedor = new ClaudeLectorE14(['transporter' => $mock, 'api_key' => '']);
comprobar('una clave vacia falla sin llamar a la red', falla(static fn () => $sinProveedor->leer($png, 'image/png', $contexto)) !== null);
comprobar('hay una sola constante del modelo por omision', ClaudeLectorE14::MODELO_DEFECTO === ProveedorIaService::MODELO_DEFECTO
    && substr_count((string) file_get_contents(dirname(__DIR__) . '/app/Services/E14/ClaudeLectorE14.php'), "'claude-opus-5-5'") === 0);

// =====================================================================
echo "=== 8b. Pantalla web y rutas de sesion ===\n";

$html = ['Accept' => 'text/html'];
$jsonWeb = ['Accept' => 'application/json', 'Content-Type' => 'application/json'];
$entrar = static function (User $u): void {
    $_SESSION = [];
    Session::login((int) $u->getKey());
};

$_SESSION = [];
comprobar('sin sesion /ajustes/ia redirige a la entrada', $app->handle(Request::create('GET', '/ajustes/ia', [], [], $html))->status() === 302);
$entrar($coord);
comprobar('coordinador sin permiso: 403 en la pantalla', $app->handle(Request::create('GET', '/ajustes/ia', [], [], $html))->status() === 403);
comprobar('coordinador sin permiso: 403 en los datos', $app->handle(Request::create('GET', '/ajustes/ia/datos', [], [], $jsonWeb))->status() === 403);
$dashCoord = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
comprobar('el menu no muestra el enlace sin el permiso', !str_contains($dashCoord->content(), '/ajustes/ia'));
$entrar($admin);
$pagina = $app->handle(Request::create('GET', '/ajustes/ia', [], [], $html));
comprobar('admin_campana ve la pantalla con su script', $pagina->status() === 200 && str_contains($pagina->content(), 'assets/js/ajustes-ia.js') && str_contains($pagina->content(), 'data-ajustes-ia'), (string) $pagina->status());
comprobar('la pantalla no lleva ninguna clave', !str_contains($pagina->content(), $CLAVE));
comprobar('el menu muestra el enlace con el permiso', str_contains($app->handle(Request::create('GET', '/dashboard', [], [], $html))->content(), 'href="/ajustes/ia"'));
$datosWeb = $app->handle(Request::create('GET', '/ajustes/ia/datos', [], [], $jsonWeb));
comprobar('/ajustes/ia/datos devuelve JSON sin la clave', $datosWeb->status() === 200 && !str_contains($datosWeb->content(), $CLAVE) && isset($datosWeb->decoded()['data']['proveedores']));
$sinCsrf = $app->handle(Request::create('PUT', '/ajustes/ia/datos/general', [], ['e14_habilitada' => false], $jsonWeb));
comprobar('un cambio sin token CSRF no pasa (redirige)', $sinCsrf->status() === 302 && ($db->selectOne("SELECT `valor` AS v FROM `ajustes` WHERE `clave` = 'ia.e14_habilitada'")['v'] ?? '1') !== '0');
$conCsrf = $app->handle(Request::create('PUT', '/ajustes/ia/datos/general', [], ['e14_habilitada' => false], $jsonWeb + ['X-CSRF-Token' => Session::token()]));
comprobar('con token CSRF el cambio se guarda', $conCsrf->status() === 200 && ($conCsrf->decoded()['data']['generales']['e14_habilitada'] ?? true) === false, $conCsrf->content());
$_SESSION = [];

// =====================================================================
echo "=== 9. Auditoria ===\n";

$acciones = array_column($db->select("SELECT `accion` FROM `auditoria` WHERE `accion` LIKE 'ia.%'"), 'accion');
foreach (['ia.proveedor.crear', 'ia.proveedor.actualizar', 'ia.proveedor.activar', 'ia.proveedor.probar', 'ia.general.actualizar'] as $accion) {
    comprobar("queda auditada la accion {$accion}", in_array($accion, $acciones, true));
}

$todo = (string) json_encode($db->select('SELECT `accion`, `datos` FROM `auditoria`'));
comprobar('la auditoria no contiene la clave en ningun momento', !str_contains($todo, $CLAVE) && !str_contains($todo, 'a1b2c3d4a1b2'));
$quien = $db->selectOne("SELECT `user_id`, `rol` FROM `auditoria` WHERE `accion` = 'ia.proveedor.crear' LIMIT 1");
comprobar('la auditoria registra quien actuo', (int) ($quien['user_id'] ?? 0) === (int) $admin->getKey() && ($quien['rol'] ?? '') === 'admin_campana', json_encode($quien));

// =====================================================================
echo "=== 10. Permisos en el seed y la migracion ===\n";

$rol = Role::where('name', 'admin_campana')->first();
comprobar('admin_campana tiene ajustes.ia', in_array('ajustes.ia', (array) $rol->getAttribute('permissions'), true));
comprobar('coordinador y testigo no lo tienen', !in_array('ajustes.ia', (array) Role::where('name', 'coordinador')->first()->getAttribute('permissions'), true)
    && !in_array('ajustes.ia', (array) Role::where('name', 'testigo')->first()->getAttribute('permissions'), true));
comprobar('existe la fila del permiso', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `permissions` WHERE `name` = 'ajustes.ia'")['n'] === 1);

// Limpieza: deja la base como la dejan las migraciones.
ProveedorIaService::forzarRed(null, null);
$db->affectingStatement('DELETE FROM `ajustes`');
$db->affectingStatement('DELETE FROM `ia_proveedores`');
$sembrar();

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
