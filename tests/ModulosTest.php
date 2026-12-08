<?php

declare(strict_types=1);

/**
 * Modulos activables (MODULOS_ACTIVOS): valor por defecto, claves invalidas, menu, 404 de rutas web y API,
 * nucleo no desactivable y aviso en el verificador del .env de produccion.
 *
 * Usa la BD de pruebas privada:  export DB_TEST_DATABASE=gestion_campanas_cc_test
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

require __DIR__ . '/LogisticaEscenario.php';

use App\Core\App;
use App\Core\Config;
use App\Core\Request;
use App\Core\Session;
use App\Support\Modulos;
use App\Support\VerificadorEnvProduccion;

$app = App::boot($base);
$_SESSION = [];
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

$e = logisticaEscenario();
$todas = array_keys(Modulos::catalogo());
$html = ['Accept' => 'text/html'];
$H = $e['cabeceras']['admin_campana'];

/** Carga config/modulos.php con un valor de MODULOS_ACTIVOS (sin tocar la configuracion en uso). */
$cargar = static function (?string $valor) use ($base): array {
    $antes = getenv('MODULOS_ACTIVOS');
    $valor === null ? putenv('MODULOS_ACTIVOS') : putenv('MODULOS_ACTIVOS=' . $valor);
    $c = require $base . '/config/modulos.php';
    $antes === false ? putenv('MODULOS_ACTIVOS') : putenv('MODULOS_ACTIVOS=' . $antes);

    return $c;
};
$aplicar = static function (?array $activos): void {
    Config::set('modulos.activos', $activos ?? array_keys(Modulos::catalogo()));
};
$entrar = static function () use ($e): void {
    $_SESSION = [];
    Session::login((int) $e['usuarios']['admin_campana']->getKey());
};

echo "=== 1. Valor por defecto y claves invalidas ===\n";

comprobar('el catalogo trae los 10 modulos opcionales', count($todas) === 10 && in_array('voluntarios_brigadas', $todas, true) && in_array('callcenter', $todas, true), json_encode($todas));
comprobar('sin la variable, todos los modulos estan activos', $cargar(null)['activos'] === $todas);
comprobar('con la variable vacia, todos activos', $cargar('')['activos'] === $todas);
comprobar('con espacios y comas sueltas, todos activos', $cargar(' , ,')['activos'] === $todas);
$c = $cargar('crm, Eventos ,crm');
comprobar('una lista valida se respeta (sin espacios, minusculas, sin repetidos)', $c['activos'] === ['crm', 'eventos'], json_encode($c['activos']));
$c = $cargar('crm,inventado,otro');
comprobar('las claves invalidas se ignoran y se reportan', $c['activos'] === ['crm'] && $c['invalidos'] === ['inventado', 'otro'], json_encode($c));
$c = $cargar('solo_basura');
comprobar('si NINGUNA clave es valida se activan todas (un error de tecleo no apaga la plataforma)', $c['activos'] === $todas && $c['invalidos'] === ['solo_basura']);

echo "=== 2. Clasificacion de rutas ===\n";

comprobar('prefijos del catalogo (web y API)', Modulos::moduloDe('/callcenter/campanas') === 'callcenter' && Modulos::moduloDe('/api/comunicacion/campanas') === 'comunicacion' && Modulos::moduloDe('/voluntarios/5') === 'voluntarios_brigadas' && Modulos::moduloDe('/equipos') === 'voluntarios_brigadas' && Modulos::moduloDe('/brigadas/1') === 'voluntarios_brigadas' && Modulos::moduloDe('/api/brigadas/x') === 'voluntarios_brigadas');
comprobar('un prefijo parecido NO es del modulo (/votantesX)', Modulos::moduloDe('/votantesX') === null && Modulos::moduloDe('/callcenters') === null);
foreach (['/', '/login', '/dashboard', '/perfil', '/configuracion', '/baja/abc', '/api/webhooks/twilio/entrante', '/api/auth/login', '/api/catalogos/municipios'] as $nucleo) {
    comprobar("{$nucleo} es nucleo (no pertenece a ningun modulo)", Modulos::moduloDe($nucleo) === null, (string) Modulos::moduloDe($nucleo));
}

echo "=== 3. Con todos activos nada cambia ===\n";

$aplicar(null);
$entrar();
$dash = $app->handle(Request::create('GET', '/dashboard', [], [], $html));
$cuerpo = $dash->content();
comprobar('el dashboard abre', $dash->status() === 200, (string) $dash->status());

foreach (['/votantes', '/eventos', '/comunicacion/templates', '/dia-d', '/callcenter', '/voluntarios'] as $href) {
    comprobar("el menu trae {$href}", str_contains($cuerpo, 'href="' . $href . '"'));
}

foreach (['/callcenter', '/votantes', '/dia-d', '/comunicacion/campanas'] as $ruta) {
    $x = $app->handle(Request::create('GET', $ruta, [], [], $html));
    comprobar("GET {$ruta} no es 404", $x->status() !== 404, (string) $x->status());
}

echo "=== 4. Un modulo inactivo desaparece del menu y responde 404 ===\n";

$aplicar(array_values(array_diff($todas, ['callcenter', 'comunicacion'])));
$entrar();
$cuerpo = $app->handle(Request::create('GET', '/dashboard', [], [], $html))->content();
comprobar('el menu ya no trae Call center ni Comunicacion', !str_contains($cuerpo, 'href="/callcenter"') && !str_contains($cuerpo, 'href="/comunicacion/templates"') && !str_contains($cuerpo, 'Mi cola'));
comprobar('pero conserva los demas modulos', str_contains($cuerpo, 'href="/votantes"') && str_contains($cuerpo, 'href="/dia-d"'));
$bajasHijo = str_contains($cuerpo, 'href="/votantes/bajas"');
comprobar('y el hijo "Bajas" de Votantes sigue (es del CRM)', $bajasHijo);

foreach (['/callcenter', '/callcenter/campanas', '/callcenter/supervision', '/comunicacion/campanas'] as $ruta) {
    $x = $app->handle(Request::create('GET', $ruta, [], [], $html));
    comprobar("GET {$ruta} responde 404", $x->status() === 404, (string) $x->status());
}

$_SESSION = [];
Session::login((int) $e['usuarios']['admin_campana']->getKey());
$tok = Session::token();
$x = $app->handle(Request::create('POST', '/callcenter/siguiente', [], ['_token' => $tok], ['Accept' => 'application/json', 'Content-Type' => 'application/x-www-form-urlencoded']));
comprobar('un POST a un modulo inactivo tambien es 404 (no 405 ni 403)', $x->status() === 404, (string) $x->status());
$x = $app->handle(Request::create('GET', '/api/comunicacion/campanas', ['campana_id' => (string) $e['campanaA']], [], $H));
comprobar('la API del modulo inactivo responde 404', $x->status() === 404, $x->status() . ' ' . substr($x->content(), 0, 120));
$x = $app->handle(Request::create('GET', '/api/crm/votantes/estadisticas', ['campana_id' => (string) $e['campanaA']], [], $H));
comprobar('la API de un modulo activo sigue respondiendo', $x->status() === 200, (string) $x->status());

echo "=== 5. El nucleo no se puede desactivar ===\n";

$aplicar(['crm']);
$_SESSION = [];
$login = $app->handle(Request::create('GET', '/login', [], [], $html));
comprobar('/login sigue abierto', $login->status() === 200, (string) $login->status());
$entrar();
foreach (['/dashboard', '/perfil', '/configuracion'] as $ruta) {
    $x = $app->handle(Request::create('GET', $ruta, [], [], $html));
    comprobar("{$ruta} sigue abierto con un solo modulo activo", $x->status() === 200, (string) $x->status());
}

$_SESSION = [];
$baja = $app->handle(Request::create('GET', '/baja/token-invalido', [], [], $html));
comprobar('la baja publica del titular sigue activa aunque comunicacion este apagada (responde 400, no 404)', $baja->status() === 400, (string) $baja->status());
$wh = $app->handle(Request::create('POST', '/api/webhooks/twilio/entrante', [], ['From' => '+573000000000', 'Body' => 'STOP'], ['Accept' => 'application/json']));
comprobar('los webhooks siguen activos (403 por firma, no 404)', $wh->status() === 403, (string) $wh->status());
$x = $app->handle(Request::create('GET', '/api/crm/votantes/estadisticas', ['campana_id' => (string) $e['campanaA']], [], $H));
comprobar('y el modulo activo responde', $x->status() === 200);
$entrar();
$cuerpo = $app->handle(Request::create('GET', '/dashboard', [], [], $html))->content();
comprobar('con solo CRM, el menu no trae Dia D, Logistica ni Call center', !str_contains($cuerpo, 'href="/dia-d"') && !str_contains($cuerpo, 'href="/logistica') && !str_contains($cuerpo, 'href="/callcenter"') && str_contains($cuerpo, 'href="/votantes"'));
$aplicar(null);

echo "=== 6. Aviso en el verificador del .env de produccion ===\n";

$ver = new VerificadorEnvProduccion($base);
$busca = static fn (array $r): ?array => array_values(array_filter($r, static fn (array $f): bool => $f['variable'] === 'MODULOS_ACTIVOS'))[0] ?? null;
$f = $busca($ver->verificar(['MODULOS_ACTIVOS' => 'crm,callcenter']));
comprobar('claves validas: OK', $f !== null && $f['nivel'] === VerificadorEnvProduccion::OK, json_encode($f));
$f = $busca($ver->verificar([]));
comprobar('sin la variable: OK (todos activos)', $f !== null && $f['nivel'] === VerificadorEnvProduccion::OK, json_encode($f));
$f = $busca($ver->verificar(['MODULOS_ACTIVOS' => 'crm,inventado']));
comprobar('clave desconocida: AVISO que la nombra', $f !== null && $f['nivel'] === VerificadorEnvProduccion::AVISO && str_contains($f['motivo'], 'inventado'), json_encode($f));
comprobar('y un aviso no es un error (la variable no bloquea el despliegue)', $f !== null && $f['nivel'] !== VerificadorEnvProduccion::ERROR);

echo "\n=== RESULTADO: {$pasa} correctas, {$falla} fallidas ===\n";

exit($falla === 0 ? 0 : 1);
