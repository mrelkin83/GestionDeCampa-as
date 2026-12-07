<?php
/**
 * Listado de testigos de la campana con filtros y busqueda.
 *
 * @var App\Core\View $this
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var array<string, string> $filtros
 * @var list<string> $estados
 * @var bool $puedeGestionar
 */

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $estado): string => match ($estado) {
    'activo', 'acreditado' => 'exito',
    'capacitado' => 'info',
    'retirado' => 'error',
    default => 'neutro',
};

$filas = [];

foreach ($resultado['data'] as $t) {
    $id = (int) $t['id'];
    $filas[] = [
        ['html' => '<a href="/gestion/testigos/' . $id . '" class="font-medium text-gray-900 hover:text-primary-700">'
            . e($t['nombre_completo']) . '</a>'],
        (string) $t['cedula'],
        (string) ($t['telefono'] ?? '—'),
        ['html' => $this->include('components/badge', [
            'texto' => $t['is_active'] ? ucfirst((string) $t['estado']) : 'Inactivo',
            'variante' => $t['is_active'] ? $variante((string) $t['estado']) : 'error',
        ])],
        $t['asignaciones'] > 0 ? (string) $t['asignaciones'] : 'Sin asignar',
        ['html' => '<a href="/gestion/testigos/' . $id . '" class="text-primary-600 hover:text-primary-700">Ver</a>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Testigos',
    'descripcion' => 'Testigos electorales de la campana activa: registro, asignacion a puesto o mesa y acceso a la aplicacion.',
    'accionHref' => $puedeGestionar ? '/gestion/testigos/nuevo' : null,
    'accionTexto' => 'Nuevo testigo',
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <?php if ($puedeGestionar): ?>
        <a href="/gestion/testigos/importar" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Importar desde Excel o CSV</a>
    <?php endif; ?>
    <a href="/gestion/testigos/cobertura" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Cobertura</a>
    <a href="/gestion/testigos/credenciales" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Credenciales</a>
    <a href="/gestion/testigos/exportar/registraduria" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Excel para la Registraduria</a>
</div>

<form method="get" action="/gestion/testigos" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-5">
    <div class="sm:col-span-2">
        <label for="search" class="sr-only">Buscar</label>
        <input type="search" id="search" name="search" value="<?= $this->e($filtros['search'] ?? '') ?>"
               placeholder="Cedula, nombre o telefono"
               class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="estado" class="sr-only">Estado</label>
        <select id="estado" name="estado" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todo estado</option>
            <?php foreach ($estados as $estado): ?>
                <option value="<?= $this->e($estado) ?>" <?= ($filtros['estado'] ?? '') === $estado ? 'selected' : '' ?>>
                    <?= $this->e(ucfirst($estado)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="asignacion" class="sr-only">Asignacion</label>
        <select id="asignacion" name="asignacion" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Con o sin asignacion</option>
            <option value="con" <?= ($filtros['asignacion'] ?? '') === 'con' ? 'selected' : '' ?>>Con asignacion</option>
            <option value="sin" <?= ($filtros['asignacion'] ?? '') === 'sin' ? 'selected' : '' ?>>Sin asignacion</option>
        </select>
    </div>
    <div class="flex items-center gap-3">
        <select name="activo" aria-label="Activos" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Activos e inactivos</option>
            <option value="1" <?= ($filtros['activo'] ?? '') === '1' ? 'selected' : '' ?>>Solo activos</option>
            <option value="0" <?= ($filtros['activo'] ?? '') === '0' ? 'selected' : '' ?>>Solo inactivos</option>
        </select>
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
    </div>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin testigos',
        'texto' => 'No hay testigos que coincidan con el filtro. Registre uno o importe el listado completo desde un archivo.',
        'accionHref' => $puedeGestionar ? '/gestion/testigos/importar' : null,
        'accionTexto' => 'Importar testigos',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Nombre'],
            ['titulo' => 'Cedula'],
            ['titulo' => 'Telefono'],
            ['titulo' => 'Estado'],
            ['titulo' => 'Asignaciones'],
            ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>

    <?= $this->include('components/paginador', [
        'meta' => $resultado['meta'],
        'ruta' => '/gestion/testigos',
        'query' => array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== null),
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
