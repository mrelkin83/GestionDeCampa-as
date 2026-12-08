<?php

declare(strict_types=1);

/**
 * scripts/configurar-ia.php: la logica (App\Services\ConfiguradorIaCli) contra la base de pruebas.
 * Creacion, idempotencia, respaldo con prioridad 1, precios por modelo, clave conservada, listado sin
 * clave y errores claros. Cero llamadas reales: el DNS es falso y no se prueba la conexion.
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Core\Cifrado;
use App\Core\Config;
use App\Core\Database;
use App\Services\ConfiguradorIaCli;
use App\Services\PreciosIaService;
use App\Services\ProveedorIaException;
use App\Services\ProveedorIaService;

App::boot($base);
$db = Database::connection();
$APP_KEY_REAL = (string) Config::get('app.key', '');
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

$limpiar = static function () use ($db): void {
    $db->exec('SET FOREIGN_KEY_CHECKS = 0');
    foreach (['ia_precios_modelo', 'ia_proveedores', 'ajustes'] as $tabla) {
        $db->affectingStatement("DELETE FROM {$tabla}");
    }
    $db->exec('SET FOREIGN_KEY_CHECKS = 1');
};
$limpiar();

ProveedorIaService::forzarRed(
    static fn (): array => ['status' => 404, 'body' => '{}'],
    static fn (string $host): array => ['104.18.20.20']
);

$CLAVE = 'sk-' . str_repeat('z9y8x7w6', 8);
$URL = 'https://api.proveedor-generico.example.com';
$cli = new ConfiguradorIaCli(new ProveedorIaService(), new PreciosIaService());
$contar = static fn (): int => (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_proveedores`')['n'];
$fila = static fn (string $nombre): ?array => $db->selectOne('SELECT * FROM `ia_proveedores` WHERE `nombre` = ?', [$nombre]);

echo "Creacion\n";
$opts = [
    'nombre' => 'ProvX', 'base_url' => $URL, 'modelo' => 'claude-sonnet-5-5', 'activar' => true,
    'respaldo_modelo' => 'claude-opus-5-5',
    'precio_entrada' => 3.0, 'precio_salida' => 15.0, 'precio_respaldo_entrada' => 15.0, 'precio_respaldo_salida' => 75.0,
];
$lineas = $cli->aplicar($opts, $CLAVE);
$p = $fila('ProvX');
$r = $fila('ProvX (respaldo claude-opus-5-5)');
comprobar('se crean el principal y el respaldo (2 filas)', $contar() === 2 && $p !== null && $r !== null);
comprobar('el principal usa el modelo pedido y queda activo', $p !== null && $p['modelo'] === 'claude-sonnet-5-5'
    && (string) $db->selectOne("SELECT `valor` FROM `ajustes` WHERE `clave` = 'ia.proveedor_activo_id'")['valor'] === (string) $p['id']);
comprobar('el respaldo tiene el modelo, la misma URL y prioridad 1', $r !== null && $r['modelo'] === 'claude-opus-5-5'
    && $r['base_url'] === $p['base_url'] && (int) $r['prioridad_respaldo'] === 1);
comprobar('el principal no es respaldo', $p !== null && $p['prioridad_respaldo'] === null);
comprobar('la clave se guarda cifrada (no en claro) en ambos', $p !== null && $r !== null
    && $p['api_key_cifrada'] !== $CLAVE && !str_contains((string) $p['api_key_cifrada'], $CLAVE)
    && Cifrado::descifrar((string) $p['api_key_cifrada']) === $CLAVE && Cifrado::descifrar((string) $r['api_key_cifrada']) === $CLAVE);
comprobar('ultimos 4 de la clave guardados', $p !== null && $p['api_key_ultimos4'] === substr($CLAVE, -4));
$pr = $db->select('SELECT `proveedor_id`, `modelo`, `precio_entrada_millon` AS e, `precio_salida_millon` AS s FROM `ia_precios_modelo` ORDER BY `proveedor_id`');
comprobar('precios override guardados para principal y respaldo', count($pr) === 2
    && (int) $pr[0]['proveedor_id'] === (int) $p['id'] && $pr[0]['modelo'] === 'claude-sonnet-5-5' && (float) $pr[0]['e'] === 3.0 && (float) $pr[0]['s'] === 15.0
    && (int) $pr[1]['proveedor_id'] === (int) $r['id'] && $pr[1]['modelo'] === 'claude-opus-5-5' && (float) $pr[1]['e'] === 15.0 && (float) $pr[1]['s'] === 75.0);
comprobar('la salida no contiene la clave', !str_contains(implode("\n", $lineas), $CLAVE));

echo "Idempotencia y clave conservada\n";
$ids = [(int) $p['id'], (int) $r['id']];
$cifradaAntes = (string) $p['api_key_cifrada'];
$lineas2 = $cli->aplicar($opts, null);
comprobar('segunda ejecucion (sin clave) no duplica proveedores', $contar() === 2);
comprobar('mismos ids', (int) $fila('ProvX')['id'] === $ids[0] && (int) $fila('ProvX (respaldo claude-opus-5-5)')['id'] === $ids[1]);
comprobar('la clave existente se conserva sin tocar', (string) $fila('ProvX')['api_key_cifrada'] === $cifradaAntes
    && Cifrado::descifrar((string) $fila('ProvX (respaldo claude-opus-5-5)')['api_key_cifrada']) === $CLAVE);
comprobar('el precio no se duplica', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_precios_modelo`')['n'] === 2);
comprobar('un solo respaldo con prioridad 1', (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_proveedores` WHERE `prioridad_respaldo` = 1')['n'] === 1
    && (int) $db->selectOne('SELECT COUNT(*) AS n FROM `ia_proveedores` WHERE `prioridad_respaldo` IS NOT NULL')['n'] === 1);
comprobar('la segunda ejecucion informa "sin cambios"', str_contains(implode("\n", $lineas2), 'sin cambios'), implode(" / ", $lineas2));

echo "Cambio de modelo, precio y clave nueva\n";
$cli->aplicar(['nombre' => 'ProvX', 'modelo' => 'claude-sonnet-5-6', 'precio_entrada' => 4.0, 'precio_salida' => 20.0], null);
comprobar('cambiar el modelo actualiza la misma fila', $contar() === 2 && $fila('ProvX')['modelo'] === 'claude-sonnet-5-6');
comprobar('precio override nuevo para el nuevo modelo', (int) $db->selectOne("SELECT COUNT(*) AS n FROM `ia_precios_modelo` WHERE `modelo` = 'claude-sonnet-5-6' AND `precio_entrada_millon` = 4")['n'] === 1);
$NUEVA = 'sk-' . str_repeat('q1w2e3r4', 8);
$cli->aplicar(['nombre' => 'ProvX', 'respaldo_modelo' => 'claude-opus-5-5'], $NUEVA);
comprobar('clave nueva reemplaza la guardada (principal y respaldo)', Cifrado::descifrar((string) $fila('ProvX')['api_key_cifrada']) === $NUEVA
    && Cifrado::descifrar((string) $fila('ProvX (respaldo claude-opus-5-5)')['api_key_cifrada']) === $NUEVA);

echo "Respaldo reutiliza la clave guardada del principal\n";
$cli->aplicar(['nombre' => 'ProvY', 'base_url' => $URL], $CLAVE);
$cli->aplicar(['nombre' => 'ProvY', 'respaldo_modelo' => 'claude-opus-5-5'], null);
$ry = $fila('ProvY (respaldo claude-opus-5-5)');
comprobar('el respaldo de ProvY se crea con la clave del principal', $ry !== null && Cifrado::descifrar((string) $ry['api_key_cifrada']) === $CLAVE);
comprobar('ProvY usa el modelo por defecto', $fila('ProvY')['modelo'] === ProveedorIaService::MODELO_DEFECTO);
comprobar('ProvY respaldo pasa a prioridad 1 y el anterior queda detras (2)', (int) $ry['prioridad_respaldo'] === 1
    && (int) $fila('ProvX (respaldo claude-opus-5-5)')['prioridad_respaldo'] === 2);

echo "Listado\n";
$texto = implode("\n", $cli->listar());
comprobar('--listar muestra nombres y modelos', str_contains($texto, 'ProvX') && str_contains($texto, 'claude-sonnet-5-6') && str_contains($texto, 'ProvY'));
comprobar('--listar no imprime ninguna clave', !str_contains($texto, $CLAVE) && !str_contains($texto, $NUEVA) && !str_contains($texto, 'sk-q1w2') && !str_contains($texto, (string) $fila('ProvX')['api_key_cifrada']));
comprobar('--listar muestra solo los ultimos 4', str_contains($texto, substr($NUEVA, -4)));

echo "Errores\n";
$m = falla(fn () => $cli->aplicar(['nombre' => 'Nuevo'], $CLAVE));
comprobar('crear sin --base-url da error claro', $m !== null && str_contains($m, '--base-url'), (string) $m);
$m = falla(fn () => $cli->aplicar(['nombre' => 'Nuevo', 'base_url' => $URL], null));
comprobar('crear sin clave da error claro', $m !== null && str_contains($m, 'IA_API_KEY'), (string) $m);
comprobar('no se creo nada en los intentos fallidos', $fila('Nuevo') === null);
Config::set('app.key', '');
$m = falla(fn () => $cli->aplicar(['nombre' => 'Nuevo', 'base_url' => $URL], $CLAVE));
comprobar('sin APP_KEY se niega a guardar la clave', $m !== null && str_contains($m, 'APP_KEY') && $fila('Nuevo') === null, (string) $m);
Config::set('app.key', 'base64:' . base64_encode(str_repeat('k', 32)));
$m = falla(fn () => $cli->aplicar(['nombre' => 'ProvX', 'precio_respaldo_entrada' => 1.0], null));
comprobar('precios de respaldo sin --respaldo-modelo dan error', $m !== null && str_contains($m, '--respaldo-modelo'), (string) $m);
$m = falla(fn () => $cli->aplicar(['nombre' => 'ProvX', 'precio_entrada' => 1.0], null));
comprobar('un solo precio (entrada sin salida) se rechaza', $m !== null, (string) $m);
$m = falla(fn () => $cli->aplicar(['nombre' => 'Op', 'base_url' => $URL, 'formato' => 'openai', 'respaldo_modelo' => 'm'], $CLAVE));
comprobar('respaldo con formato openai se rechaza', $m !== null && str_contains($m, 'anthropic'), (string) $m);

// Limpieza: deja la base como la dejan las migraciones.
ProveedorIaService::forzarRed(null, null);
Config::set('app.key', $APP_KEY_REAL);
$limpiar();
$sql = (string) file_get_contents($base . '/database/migrations/2026_12_08_010_ia_proveedores_ajustes.sql');
$sql = substr($sql, (int) strpos($sql, 'INSERT INTO `ia_proveedores`'));
foreach (array_filter(array_map('trim', explode(';', $sql))) as $sentencia) {
    $db->exec($sentencia);
}

echo "\nRESULTADO: {$pasa} correctas, {$falla} fallidas\n";
exit($falla === 0 ? 0 : 1);
