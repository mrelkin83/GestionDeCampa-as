<?php

declare(strict_types=1);

/**
 * Proceso hijo de tests/CallCenterTest.php (NO es una suite): actua como un operador que pide la siguiente llamada y
 * la resuelve, una y otra vez, hasta que ya no quedan personas. Imprime un votante_id por linea.
 *
 * Uso: php tests/CallCenterProceso.php <campana_id> <user_id> <campana_llamada_id>  (con DB_TEST_DATABASE exportada)
 */

$base = dirname(__DIR__);

require __DIR__ . '/bootstrap.php';
require $base . '/app/Core/Autoloader.php';

(new App\Core\Autoloader())
    ->addNamespace('App', $base . '/app')
    ->addFile($base . '/app/Support/helpers.php')
    ->register();

use App\Core\App;
use App\Services\CallCenter\ColaLlamadasService;

App::boot($base);

[$campanaId, $userId, $clId] = [(int) ($argv[1] ?? 0), (int) ($argv[2] ?? 0), (int) ($argv[3] ?? 0)];
$ahora = new DateTimeImmutable('2026-12-08 10:00:00');
$cola = new ColaLlamadasService();

for ($i = 0; $i < 200; ++$i) {
    $r = $cola->siguiente($campanaId, $userId, $clId, $ahora);

    if ($r['estado'] !== 'asignada') {
        break;
    }

    $d = $cola->detalleParaOperador($campanaId, $userId, (int) $r['llamada_id']);
    echo (int) ($d['votante_id'] ?? 0), "\n";
    $cola->resolver($campanaId, $userId, (int) $r['llamada_id'], ['resultado' => 'contesto'], false, $ahora);
}
