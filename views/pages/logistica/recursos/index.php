<?php
/**
 * Inventario de recursos: cifras, filtros y existencias por recurso.
 *
 * @var App\Core\View $this
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var array<string, int> $resumen
 * @var array<string, string> $filtros
 * @var list<string> $tipos
 * @var list<string> $estados
 * @var bool $puedeGestionar
 */

use App\Services\Logistica\Formato;

$this->extend('layouts/app');
$this->section('content');

$consulta = array_filter($filtros, static fn ($v) => $v !== '');
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => 'Recursos y equipos',
    'descripcion' => 'Celulares, radios, carpas, chalecos, kits y otros recursos de la campana: que hay, quien lo tiene y que falta devolver.',
    'accionHref' => $puedeGestionar ? '/logistica/recursos/nuevo' : null,
    'accionTexto' => 'Nuevo recurso',
])) ?>

<div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-5">
    <?= $this->include('components/stat', ['titulo' => 'Recursos', 'valor' => (string) $resumen['recursos'], 'detalle' => $resumen['consumibles'] . ' son consumibles']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Disponibles', 'valor' => (string) $resumen['disponibles'], 'detalle' => 'Equipos en bodega']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Fuera de bodega', 'valor' => (string) $resumen['fuera'], 'detalle' => 'Prestados, asignados o sin devolver']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Vencidos', 'valor' => (string) $resumen['vencidos'], 'detalle' => 'Pasaron su fecha de devolucion']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Danados o perdidos', 'valor' => (string) ($resumen['danados'] + $resumen['perdidos']), 'detalle' => $resumen['danados'] . ' danados, ' . $resumen['perdidos'] . ' perdidos']) ?>
</div>

<div class="mb-4 flex flex-wrap items-center gap-3">
    <a href="/logistica/recursos/pendientes" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
        Pendientes de devolver<?= $resumen['vencidos'] > 0 ? ' (' . $resumen['vencidos'] . ' vencidos)' : '' ?></a>
    <a href="/logistica/recursos/exportar.csv?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar inventario (CSV)</a>
</div>

<form method="get" action="/logistica/recursos" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-5">
    <div>
        <label for="f-q" class="block text-xs text-gray-500">Buscar (nombre, codigo, serial)</label>
        <input type="search" id="f-q" name="q" value="<?= $this->e($filtros['q']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="f-tipo" class="block text-xs text-gray-500">Tipo</label>
        <select id="f-tipo" name="tipo" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($tipos as $t): ?>
                <option value="<?= $this->e($t) ?>" <?= $filtros['tipo'] === $t ? 'selected' : '' ?>><?= $this->e(Formato::legible($t)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="f-estado" class="block text-xs text-gray-500">Estado</label>
        <select id="f-estado" name="estado" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($estados as $e): ?>
                <option value="<?= $this->e($e) ?>" <?= $filtros['estado'] === $e ? 'selected' : '' ?>><?= $this->e(Formato::etiquetaRecurso($e)) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="f-consumible" class="block text-xs text-gray-500">Modo</label>
        <select id="f-consumible" name="consumible" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <option value="0" <?= $filtros['consumible'] === '0' ? 'selected' : '' ?>>Equipos (unidad unica)</option>
            <option value="1" <?= $filtros['consumible'] === '1' ? 'selected' : '' ?>>Consumibles y lotes</option>
        </select>
    </div>
    <div class="flex items-end gap-2">
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
        <a href="/logistica/recursos" class="px-2 py-2 text-sm text-gray-600 hover:text-gray-900">Limpiar</a>
    </div>
</form>

<?php if ($resultado['data'] === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'Todavia no hay recursos',
        'texto' => $puedeGestionar ? 'Registra el primer recurso para controlar quien lo tiene.' : 'Cuando la coordinacion los registre, apareceran aqui.',
        'accionHref' => $puedeGestionar ? '/logistica/recursos/nuevo' : null,
        'accionTexto' => 'Nuevo recurso',
    ])) ?>
<?php else: ?>
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th scope="col" class="px-5 py-3 text-left">Recurso</th>
                    <th scope="col" class="px-5 py-3 text-left">Tipo</th>
                    <th scope="col" class="px-5 py-3 text-right">Existencias</th>
                    <th scope="col" class="px-5 py-3 text-left">Estado</th>
                    <th scope="col" class="px-5 py-3 text-left">Lo tiene</th>
                    <th scope="col" class="px-5 py-3 text-left">Acciones</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($resultado['data'] as $r): ?>
                    <tr class="<?= $r['vencido'] ? 'bg-red-50' : 'hover:bg-gray-50' ?>">
                        <td class="px-5 py-3">
                            <a href="/logistica/recursos/<?= (int) $r['id'] ?>" class="font-semibold text-gray-900 hover:underline"><?= $this->e($r['nombre']) ?></a>
                            <br><span class="text-xs text-gray-500"><?= $this->e($r['codigo_interno']) ?><?= $r['serial'] !== null ? ' · ' . $this->e($r['serial']) : '' ?></span>
                        </td>
                        <td class="px-5 py-3"><?= $this->e(Formato::legible((string) $r['tipo'])) ?></td>
                        <td class="px-5 py-3 text-right">
                            <?php if ((int) $r['es_consumible'] === 1): ?>
                                <span class="font-semibold"><?= (int) $r['existencias'] ?></span> <span class="text-xs text-gray-500">de <?= (int) $r['cantidad_total'] ?></span>
                            <?php else: ?>
                                <?= (int) $r['existencias'] === 1 ? '1 en bodega' : '<span class="text-gray-400">fuera</span>' ?>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3">
                            <?php if ((int) $r['es_consumible'] === 1): ?>
                                <?= $r['estado'] === 'baja' ? $this->include('components/badge', ['texto' => 'Baja', 'variante' => 'neutro']) : $this->include('components/badge', ['texto' => 'Consumible', 'variante' => (int) $r['existencias'] === 0 ? 'error' : 'neutro']) ?>
                            <?php else: ?>
                                <?= $this->include('components/badge', ['texto' => Formato::etiquetaRecurso((string) $r['estado']), 'variante' => Formato::varianteRecurso((string) $r['estado'])]) ?>
                            <?php endif; ?>
                            <?php if ($r['vencido']): ?>
                                <?= $this->include('components/badge', ['texto' => $r['dias_vencido'] > 0 ? 'Vencido hace ' . $r['dias_vencido'] . ' d' : 'Sin devolver', 'variante' => 'error']) ?>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3 text-sm">
                            <?php if ($r['fuera']): ?>
                                <?= $this->e($r['ultimo_responsable'] ?? '—') ?>
                                <?php if ($r['fecha_compromiso'] !== null): ?><br><span class="text-xs text-gray-500">Devuelve el <?= $this->e(Formato::fecha((string) $r['fecha_compromiso'])) ?></span><?php endif; ?>
                            <?php else: ?>
                                <span class="text-gray-400"><?= $this->e($r['ubicacion'] ?? '—') ?></span>
                            <?php endif; ?>
                        </td>
                        <td class="px-5 py-3">
                            <a href="/logistica/recursos/<?= (int) $r['id'] ?>" class="text-sm font-medium text-primary-700 hover:underline">Ficha</a>
                            <?php if ($puedeGestionar): ?> <a href="/logistica/recursos/<?= (int) $r['id'] ?>/editar" class="ml-3 text-sm text-gray-600 hover:underline">Editar</a><?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => '/logistica/recursos', 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
