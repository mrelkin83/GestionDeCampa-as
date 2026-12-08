<?php
/**
 * Acta de entrega (o devolucion) de un recurso. Pagina completa y limpia, sin menu, con espacio de firma.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $movimiento
 * @var string $campanaNombre
 */

use App\Services\Logistica\Formato;

$tipo = (string) $movimiento['tipo'];
$titulos = ['prestamo' => 'Acta de entrega de equipo', 'entrega_consumible' => 'Acta de entrega de material', 'devolucion' => 'Acta de devolucion'];
$consumible = (int) $movimiento['es_consumible'] === 1;
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($titulos[$tipo] ?? 'Acta') ?> #<?= (int) $movimiento['id'] ?></title>
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="bg-white text-gray-900">
<main class="mx-auto max-w-3xl p-6">
    <div class="mb-4 flex items-center justify-between print:hidden">
        <a href="/logistica/recursos/<?= (int) $movimiento['recurso_id'] ?>" class="text-sm text-gray-600 hover:text-gray-900">&larr; Volver al recurso</a>
        <button type="button" data-imprimir class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Imprimir</button>
    </div>

    <header class="border-b-2 border-gray-900 pb-3">
        <p class="text-xs uppercase tracking-wide text-gray-500"><?= e($campanaNombre) ?></p>
        <h1 class="text-2xl font-bold"><?= e($titulos[$tipo] ?? 'Acta') ?> N.º <?= (int) $movimiento['id'] ?></h1>
        <p class="text-base">Fecha: <?= e(Formato::fecha((string) $movimiento['created_at'])) ?>, <?= e(substr((string) $movimiento['created_at'], 11, 5)) ?></p>
    </header>

    <section class="mt-5 text-sm">
        <h2 class="text-xs font-semibold uppercase text-gray-500">Recurso</h2>
        <table class="mt-1 w-full border border-gray-300">
            <tbody>
                <tr><th class="w-40 border border-gray-300 bg-gray-50 px-3 py-2 text-left">Nombre</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['recurso_nombre']) ?> (<?= e(Formato::legible((string) $movimiento['recurso_tipo'])) ?>)</td></tr>
                <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Codigo interno</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['codigo_interno']) ?></td></tr>
                <?php if ($movimiento['serial'] !== null): ?>
                    <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Serial o IMEI</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['serial']) ?></td></tr>
                <?php endif; ?>
                <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Cantidad</th><td class="border border-gray-300 px-3 py-2"><?= (int) $movimiento['cantidad'] ?><?= $consumible ? ' unidades' : ' unidad' ?></td></tr>
                <?php if ($movimiento['valor_estimado'] !== null): ?>
                    <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Valor estimado</th><td class="border border-gray-300 px-3 py-2"><?= e(Formato::dinero($movimiento['valor_estimado'])) ?> por unidad</td></tr>
                <?php endif; ?>
            </tbody>
        </table>
    </section>

    <section class="mt-5 text-sm">
        <h2 class="text-xs font-semibold uppercase text-gray-500"><?= $tipo === 'devolucion' ? 'Quien devuelve' : 'Quien recibe' ?></h2>
        <table class="mt-1 w-full border border-gray-300">
            <tbody>
                <tr><th class="w-40 border border-gray-300 bg-gray-50 px-3 py-2 text-left">Nombre</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['responsable_nombre'] ?? '') ?></td></tr>
                <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Documento</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['responsable_documento'] ?? '') ?></td></tr>
                <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Telefono</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['responsable_telefono'] ?? '') ?></td></tr>
                <?php if ($movimiento['puesto_nombre'] !== null): ?>
                    <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Puesto</th><td class="border border-gray-300 px-3 py-2"><?= e($movimiento['puesto_nombre']) ?></td></tr>
                <?php endif; ?>
                <?php if ($movimiento['fecha_compromiso_devolucion'] !== null): ?>
                    <tr><th class="border border-gray-300 bg-gray-50 px-3 py-2 text-left">Compromiso de devolucion</th><td class="border border-gray-300 px-3 py-2"><?= e(Formato::fecha((string) $movimiento['fecha_compromiso_devolucion'])) ?></td></tr>
                <?php endif; ?>
            </tbody>
        </table>
        <?php if (!empty($movimiento['observaciones'])): ?><p class="mt-3"><strong>Observaciones:</strong> <?= e($movimiento['observaciones']) ?></p><?php endif; ?>
    </section>

    <section class="mt-5 rounded border border-gray-300 p-3 text-sm">
        <?php if ($tipo === 'devolucion'): ?>
            Quien firma confirma que devolvio el recurso descrito en el estado indicado en las observaciones.
        <?php else: ?>
            Quien firma recibe el recurso descrito, se compromete a cuidarlo, a usarlo solo para las actividades de la campana
            <?= $tipo === 'prestamo' ? 'y a devolverlo en la fecha acordada. ' : '. ' ?>
            En caso de dano o perdida debe avisar de inmediato a la coordinacion.
        <?php endif; ?>
    </section>

    <section class="mt-16 grid grid-cols-2 gap-10 text-sm">
        <div>
            <div class="border-t border-gray-900 pt-2"><?= $tipo === 'devolucion' ? 'Firma de quien devuelve' : 'Firma de quien recibe' ?><br>
                <span class="text-xs text-gray-500">C.C. ____________________</span></div>
        </div>
        <div>
            <div class="border-t border-gray-900 pt-2">Firma de quien entrega por la campana<br>
                <span class="text-xs text-gray-500">Registro: <?= e(trim((string) $movimiento['registrado_por_nombre']) ?: '____________________') ?></span></div>
        </div>
    </section>
</main>
<script src="<?= asset('assets/js/logistica-hoja.js') ?>" defer></script>
</body>
</html>
