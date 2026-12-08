<?php
/**
 * Listado generico de un catalogo de logistica (vehiculos, conductores, puntos de encuentro).
 *
 * @var App\Core\View $this
 * @var string $titulo
 * @var string $descripcion
 * @var string $base
 * @var string $nuevoTexto
 * @var bool $puedeGestionar
 * @var list<array{titulo: string, clase?: string}> $columnas
 * @var list<list<mixed>> $filas
 * @var array<string, int> $meta
 * @var array<string, string> $filtros
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => $titulo,
    'descripcion' => $descripcion,
    'accionHref' => $puedeGestionar ? $base . '/nuevo' : null,
    'accionTexto' => $nuevoTexto,
])) ?>

<form method="get" action="<?= $this->e($base) ?>" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div class="min-w-0 flex-1 sm:flex-none">
        <label for="q" class="block text-xs text-gray-500">Buscar</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q'] ?? '') ?>"
               class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm sm:w-64">
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <option value="activo" <?= ($filtros['estado'] ?? '') === 'activo' ? 'selected' : '' ?>>Activos</option>
            <option value="inactivo" <?= ($filtros['estado'] ?? '') === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
        </select>
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'Todavia no hay registros',
        'texto' => $puedeGestionar ? 'Crea el primero para poder usarlo en las rutas del dia D.' : 'Cuando la coordinacion los cree, apareceran aqui.',
        'accionHref' => $puedeGestionar ? $base . '/nuevo' : null,
        'accionTexto' => $nuevoTexto,
    ])) ?>
<?php else: ?>
    <?= $this->include('components/tabla', ['columnas' => $columnas, 'filas' => $filas]) ?>
    <?= $this->include('components/paginador', ['meta' => $meta, 'ruta' => $base, 'query' => array_filter($filtros)]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
