<?php
/**
 * Hoja de ruta imprimible para el conductor. Pagina completa y limpia, sin menu: paradas, horas y telefonos.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $rutaTransporte
 * @var string $campanaNombre
 */

use App\Controllers\Web\LogisticaWebController;

$hhmm = static fn (mixed $h): string => $h === null ? '' : substr((string) $h, 0, 5);
$vehiculo = $rutaTransporte['vehiculo'] ?? [];
$conductor = $rutaTransporte['conductor'] ?? [];
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Hoja de ruta - <?= e($rutaTransporte['nombre']) ?></title>
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="bg-white text-gray-900">
<main class="mx-auto max-w-3xl p-6">
    <div class="mb-4 flex items-center justify-between print:hidden">
        <a href="/logistica/rutas/<?= (int) $rutaTransporte['id'] ?>" class="text-sm text-gray-600 hover:text-gray-900">&larr; Volver a la ruta</a>
        <button type="button" data-imprimir class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Imprimir</button>
    </div>

    <header class="border-b-2 border-gray-900 pb-3">
        <p class="text-xs uppercase tracking-wide text-gray-500"><?= e($campanaNombre) ?> &middot; Hoja de ruta</p>
        <h1 class="text-2xl font-bold"><?= e($rutaTransporte['nombre']) ?></h1>
        <p class="text-base">
            <?= e(LogisticaWebController::fechaCorta((string) $rutaTransporte['fecha'])) ?>, de <?= e($hhmm($rutaTransporte['hora_inicio'])) ?> a <?= e($hhmm($rutaTransporte['hora_fin'])) ?>
        </p>
    </header>

    <section class="mt-4 grid grid-cols-2 gap-4 text-sm">
        <div>
            <h2 class="text-xs font-semibold uppercase text-gray-500">Vehiculo</h2>
            <p class="text-lg font-bold"><?= e($vehiculo['placa'] ?? '') ?></p>
            <p><?= e(ucfirst((string) ($vehiculo['tipo'] ?? ''))) ?> &middot; <?= (int) ($vehiculo['capacidad_pasajeros'] ?? 0) ?> cupos</p>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase text-gray-500">Conductor</h2>
            <p class="text-lg font-bold"><?= e($conductor['nombre'] ?? '') ?></p>
            <p>Tel. <?= e($conductor['telefono'] ?? '—') ?></p>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase text-gray-500">Coordinador de la ruta</h2>
            <p class="font-semibold"><?= e($rutaTransporte['coordinador_completo'] ?: '—') ?></p>
            <p>Tel. <?= e($rutaTransporte['coordinador_telefono'] ?? '—') ?></p>
        </div>
        <div>
            <h2 class="text-xs font-semibold uppercase text-gray-500">Destino</h2>
            <p class="font-semibold"><?= e($rutaTransporte['puesto_nombre']) ?></p>
            <p><?= e($rutaTransporte['puesto_direccion'] ?? '') ?> <?= e($rutaTransporte['puesto_municipio'] ?? '') ?></p>
        </div>
    </section>

    <section class="mt-6">
        <h2 class="mb-2 text-sm font-semibold uppercase text-gray-500">Paradas en orden</h2>
        <?php if ($rutaTransporte['paradas'] === []): ?>
            <p class="text-sm text-gray-500">Esta ruta aun no tiene paradas.</p>
        <?php else: ?>
            <table class="w-full border border-gray-300 text-sm">
                <thead class="bg-gray-100 text-left text-xs uppercase">
                    <tr><th class="border border-gray-300 px-2 py-2">#</th><th class="border border-gray-300 px-2 py-2">Hora</th><th class="border border-gray-300 px-2 py-2">Punto de encuentro</th><th class="border border-gray-300 px-2 py-2">Responsable en el punto</th><th class="border border-gray-300 px-2 py-2">Subieron</th></tr>
                </thead>
                <tbody>
                    <?php foreach ($rutaTransporte['paradas'] as $p): ?>
                        <tr>
                            <td class="border border-gray-300 px-2 py-3 font-bold"><?= (int) $p['orden'] ?></td>
                            <td class="border border-gray-300 px-2 py-3"><?= e($hhmm($p['hora_estimada'])) ?></td>
                            <td class="border border-gray-300 px-2 py-3">
                                <strong><?= e($p['nombre']) ?></strong><br>
                                <span class="text-xs"><?= e(trim((string) $p['direccion'] . ' ' . (string) $p['barrio_vereda'])) ?></span>
                            </td>
                            <td class="border border-gray-300 px-2 py-3"><?= e($p['responsable_nombre'] ?? '') ?><br><?= e($p['responsable_telefono'] ?? '') ?></td>
                            <td class="border border-gray-300 px-2 py-3"></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </section>

    <section class="mt-6 text-sm">
        <p class="rounded border border-gray-300 p-3">
            Recordatorio: el transporte es un servicio para que las personas puedan ir a votar. No se le pregunta ni se le exige a nadie por quien va a votar.
        </p>
        <?php if (!empty($rutaTransporte['notas'])): ?><p class="mt-3"><strong>Notas:</strong> <?= e($rutaTransporte['notas']) ?></p><?php endif; ?>
    </section>
</main>
<script src="<?= asset('assets/js/logistica-hoja.js') ?>" defer></script>
</body>
</html>
