<?php
/**
 * Listado generico de un costo de logistica (combustible, reembolsos, refrigerios) con filtros, totales y acciones.
 *
 * @var App\Core\View $this
 * @var string $titulo
 * @var string $descripcion
 * @var string $base
 * @var string $nuevoTexto
 * @var string $vacioTexto
 * @var bool $puedeGestionar
 * @var string|null $aviso
 * @var list<array{href: string, texto: string}> $pestanas
 * @var string $rutaActual
 * @var string $extra HTML ya escapado (bloques propios de la pantalla)
 * @var list<array{nombre: string, etiqueta: string, tipo: string, opciones?: list<array{valor: string, texto: string}>}> $filtrosDef
 * @var array<string, string> $filtros
 * @var list<array{titulo: string, clase?: string}> $columnas
 * @var list<list<mixed>> $filas
 * @var array<string, int> $meta
 * @var list<string> $totales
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

<?php if ($pestanas !== []): ?>
    <nav class="mb-4 flex flex-wrap gap-2" aria-label="Secciones">
        <?php foreach ($pestanas as $p): ?>
            <a href="<?= $this->e($p['href']) ?>" class="rounded-lg px-4 py-2 text-sm font-medium <?= $p['href'] === $rutaActual ? 'bg-gray-900 text-white' : 'border border-gray-300 bg-white text-gray-700 hover:bg-gray-50' ?>"><?= $this->e($p['texto']) ?></a>
        <?php endforeach; ?>
    </nav>
<?php endif; ?>

<?php if (!empty($aviso)): ?>
    <div class="mb-4 rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">
        <?= $this->e($aviso) ?>
    </div>
<?php endif; ?>

<?= $extra ?>

<form method="get" action="<?= $this->e($base) ?>" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
    <?php foreach ($filtrosDef as $campo): ?>
        <div>
            <label for="f-<?= $this->e($campo['nombre']) ?>" class="block text-xs text-gray-500"><?= $this->e($campo['etiqueta']) ?></label>
            <?php if ($campo['tipo'] === 'select'): ?>
                <select id="f-<?= $this->e($campo['nombre']) ?>" name="<?= $this->e($campo['nombre']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option value="">Todos</option>
                    <?php foreach (($campo['opciones'] ?? []) as $o): ?>
                        <option value="<?= $this->e($o['valor']) ?>" <?= (string) ($filtros[$campo['nombre']] ?? '') === (string) $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
                    <?php endforeach; ?>
                </select>
            <?php else: ?>
                <input type="<?= $campo['tipo'] === 'date' ? 'date' : 'search' ?>" id="f-<?= $this->e($campo['nombre']) ?>" name="<?= $this->e($campo['nombre']) ?>"
                       value="<?= $this->e($filtros[$campo['nombre']] ?? '') ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <?php endif; ?>
        </div>
    <?php endforeach; ?>
    <div class="flex items-end gap-2">
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
        <a href="<?= $this->e($base) ?>" class="px-2 py-2 text-sm text-gray-600 hover:text-gray-900">Limpiar</a>
    </div>
</form>

<?php if ($totales !== []): ?>
    <p class="mb-3 text-sm font-medium text-gray-700"><?= $this->e(implode('  |  ', $totales)) ?></p>
<?php endif; ?>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'Sin registros',
        'texto' => $vacioTexto,
        'accionHref' => $puedeGestionar ? $base . '/nuevo' : null,
        'accionTexto' => $nuevoTexto,
    ])) ?>
<?php else: ?>
    <?= $this->include('components/tabla', ['columnas' => $columnas, 'filas' => $filas]) ?>
    <?= $this->include('components/paginador', ['meta' => $meta, 'ruta' => $base, 'query' => array_filter($filtros, static fn ($v) => $v !== '')]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
