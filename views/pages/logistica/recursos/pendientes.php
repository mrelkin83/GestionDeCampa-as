<?php
/**
 * Equipos pendientes de devolver. Los vencidos (compromiso pasado o no devueltos) van primero y resaltados.
 *
 * @var App\Core\View $this
 * @var list<array<string, mixed>> $pendientes
 * @var bool $puedeGestionar
 */

use App\Services\Logistica\Formato;

$this->extend('layouts/app');
$this->section('content');

$vencidos = count(array_filter($pendientes, static fn (array $p): bool => $p['vencido']));
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Pendientes de devolver',
    'descripcion' => 'Equipos prestados o asignados que siguen fuera de bodega. Los vencidos aparecen primero.',
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="/logistica/recursos/pendientes.csv" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar (CSV)</a>
    <a href="/logistica/recursos" class="text-sm text-gray-600 hover:text-gray-900">Volver al inventario</a>
    <span class="text-sm font-medium text-gray-700"><?= count($pendientes) ?> fuera de bodega, <?= $vencidos ?> vencidos</span>
</div>

<?php if ($pendientes === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Todo esta en bodega', 'texto' => 'No hay equipos prestados ni asignados en este momento.']) ?>
<?php else: ?>
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-5 py-3 text-left">Equipo</th>
                    <th class="px-5 py-3 text-left">Lo tiene</th>
                    <th class="px-5 py-3 text-left">Puesto</th>
                    <th class="px-5 py-3 text-left">Debe devolverlo</th>
                    <th class="px-5 py-3 text-left">Estado</th>
                    <th class="px-5 py-3 text-left"></th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($pendientes as $p): ?>
                    <tr class="<?= $p['vencido'] ? 'bg-red-50' : '' ?>">
                        <td class="px-5 py-3"><a href="/logistica/recursos/<?= (int) $p['id'] ?>" class="font-semibold text-gray-900 hover:underline"><?= $this->e($p['nombre']) ?></a>
                            <br><span class="text-xs text-gray-500"><?= $this->e($p['codigo_interno']) ?></span></td>
                        <td class="px-5 py-3"><?= $this->e($p['responsable_nombre'] ?? '—') ?>
                            <br><span class="text-xs text-gray-500"><?= $this->e(trim((string) $p['responsable_telefono'] . ' ' . (string) $p['responsable_documento'])) ?></span></td>
                        <td class="px-5 py-3"><?= $this->e($p['puesto_nombre'] ?? '—') ?></td>
                        <td class="px-5 py-3"><?= $p['fecha_compromiso'] === null ? 'Sin fecha' : $this->e(Formato::fecha((string) $p['fecha_compromiso'])) ?></td>
                        <td class="px-5 py-3">
                            <?= $this->include('components/badge', ['texto' => Formato::etiquetaRecurso((string) $p['estado']), 'variante' => Formato::varianteRecurso((string) $p['estado'])]) ?>
                            <?php if ($p['vencido'] && $p['dias_vencido'] > 0): ?>
                                <?= $this->include('components/badge', ['texto' => 'Vencido hace ' . $p['dias_vencido'] . ' d', 'variante' => 'error']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3">
                            <a href="/logistica/recursos/<?= (int) $p['id'] ?>" class="text-sm font-medium text-primary-700 hover:underline"><?= $puedeGestionar ? 'Registrar devolucion' : 'Ver ficha' ?></a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
<?php endif; ?>
<?php $this->endSection(); ?>
