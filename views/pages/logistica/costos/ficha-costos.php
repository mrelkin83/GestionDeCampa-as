<?php
/**
 * Bloque de costos de una ficha (vehiculo o ruta): cargas de combustible, reembolsos y costo acumulado.
 * Parcial: lo incluyen la edicion del vehiculo y el detalle de la ruta.
 *
 * @var App\Core\View $this
 * @var array{combustible: array{filas: list<array<string, mixed>>, total: float, galones: float}, reembolsos: array{filas: list<array<string, mixed>>, total: float}, acumulado: array{combustible: float, reembolsos: float, total: float}} $costos
 * @var array<string, int> $enlace parametros para prellenar un nuevo registro (vehiculo_id, ruta_id)
 * @var bool $puedeGestionar
 */

use App\Services\Logistica\Formato;
use App\Services\Logistica\ReembolsoMovilizacionService;

$consulta = http_build_query($enlace);
?>
<section class="mt-6 rounded-lg border border-gray-200 bg-white">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4">
        <div>
            <h2 class="text-sm font-semibold text-gray-900">Combustible y reembolsos</h2>
            <p class="text-xs text-gray-500">Costo acumulado (sin rechazados): <strong class="text-gray-900"><?= $this->e(Formato::dinero($costos['acumulado']['total'])) ?></strong>
                &middot; combustible <?= $this->e(Formato::dinero($costos['acumulado']['combustible'])) ?>
                &middot; reembolsos <?= $this->e(Formato::dinero($costos['acumulado']['reembolsos'])) ?></p>
        </div>
        <?php if ($puedeGestionar): ?>
            <div class="flex flex-wrap items-center gap-2">
                <a href="/logistica/combustible/nuevo?<?= $this->e($consulta) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Registrar carga</a>
                <a href="/logistica/reembolsos/nuevo?<?= $this->e($consulta) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Registrar reembolso</a>
            </div>
        <?php endif; ?>
    </header>

    <?php if ($costos['combustible']['filas'] === [] && $costos['reembolsos']['filas'] === []): ?>
        <p class="px-5 py-6 text-center text-sm text-gray-500">Todavia no hay cargas de combustible ni reembolsos registrados.</p>
    <?php else: ?>
        <div class="grid gap-0 divide-y divide-gray-100 lg:grid-cols-2 lg:divide-x lg:divide-y-0">
            <div class="overflow-x-auto p-4">
                <h3 class="mb-2 text-xs font-semibold uppercase text-gray-500">Cargas de combustible (<?= $this->e(Formato::numero($costos['combustible']['galones'])) ?> galones)</h3>
                <?php if ($costos['combustible']['filas'] === []): ?>
                    <p class="text-sm text-gray-400">Ninguna.</p>
                <?php else: ?>
                    <table class="min-w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($costos['combustible']['filas'] as $c): ?>
                                <tr>
                                    <td class="py-1.5 pr-3"><?= $this->e(Formato::fecha((string) $c['fecha'])) ?></td>
                                    <td class="py-1.5 pr-3"><?= $this->e($c['estacion']) ?></td>
                                    <td class="py-1.5 pr-3 text-right"><?= $this->e(Formato::dinero($c['valor'])) ?></td>
                                    <td class="py-1.5"><?= $this->include('components/badge', ['texto' => Formato::etiquetaCosto((string) $c['estado']), 'variante' => Formato::varianteCosto((string) $c['estado'])]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
            <div class="overflow-x-auto p-4">
                <h3 class="mb-2 text-xs font-semibold uppercase text-gray-500">Reembolsos</h3>
                <?php if ($costos['reembolsos']['filas'] === []): ?>
                    <p class="text-sm text-gray-400">Ninguno.</p>
                <?php else: ?>
                    <table class="min-w-full text-sm">
                        <tbody class="divide-y divide-gray-100">
                            <?php foreach ($costos['reembolsos']['filas'] as $r): ?>
                                <tr>
                                    <td class="py-1.5 pr-3"><?= $this->e(Formato::fecha((string) $r['fecha'])) ?></td>
                                    <td class="py-1.5 pr-3"><?= $this->e($r['beneficiario_nombre']) ?> <span class="text-xs text-gray-500">(<?= $this->e(ReembolsoMovilizacionService::ETIQUETAS[(string) $r['concepto']] ?? $r['concepto']) ?>)</span></td>
                                    <td class="py-1.5 pr-3 text-right"><?= $this->e(Formato::dinero($r['valor'])) ?></td>
                                    <td class="py-1.5"><?= $this->include('components/badge', ['texto' => Formato::etiquetaCosto((string) $r['estado']), 'variante' => Formato::varianteCosto((string) $r['estado'])]) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php endif; ?>
            </div>
        </div>
    <?php endif; ?>
</section>
