<?php
/**
 * Listado de equipos.
 *
 * @var App\Core\View $this
 * @var list<array{equipo: App\Models\Equipo, miembros: int, territorios: int}> $filas
 * @var array<string, int> $meta
 * @var array<string, string> $filtros
 * @var bool $puedeGestionar
 */

use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$tabla = [];

foreach ($filas as $f) {
    $e = $f['equipo'];
    $activo = (string) $e->getAttribute('estado') === 'activo';
    $tabla[] = [
        ['html' => '<a href="/equipos/' . (int) $e->getKey() . '" class="font-medium text-primary-700 hover:underline">' . e($e->getAttribute('nombre')) . '</a>'],
        BrigadasSupport::TIPOS_EQUIPO[(string) $e->getAttribute('tipo')] ?? (string) $e->getAttribute('tipo'),
        trim((string) $e->getAttribute('zona') . ' ' . (string) $e->getAttribute('barrio')) ?: '—',
        (string) $f['miembros'],
        (string) $f['territorios'],
        ['html' => '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ' . ($activo ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800') . '">' . ($activo ? 'Activo' : 'Inactivo') . '</span>'],
    ];
}

$consulta = array_filter($filtros, static fn (mixed $v): bool => $v !== '');
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => 'Equipos',
    'descripcion' => 'Grupos de trabajo de la campaña. Un voluntario puede estar en varios.',
    'accionHref' => $puedeGestionar ? '/equipos/nuevo' : null,
    'accionTexto' => 'Nuevo equipo',
])) ?>

<form method="get" action="/equipos" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div class="min-w-0 flex-1 sm:flex-none">
        <label for="q" class="block text-xs text-gray-500">Buscar</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm sm:w-64">
    </div>
    <div>
        <label for="tipo" class="block text-xs text-gray-500">Tipo</label>
        <select id="tipo" name="tipo" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach (BrigadasSupport::TIPOS_EQUIPO as $k => $t): ?>
                <option value="<?= $this->e($k) ?>" <?= $filtros['tipo'] === $k ? 'selected' : '' ?>><?= $this->e($t) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <option value="activo" <?= $filtros['estado'] === 'activo' ? 'selected' : '' ?>>Activos</option>
            <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
        </select>
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($tabla === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'Todavía no hay equipos',
        'texto' => $puedeGestionar ? 'Crea el primero y agrégale voluntarios.' : 'Cuando la coordinación los cree, aparecerán aquí.',
        'accionHref' => $puedeGestionar ? '/equipos/nuevo' : null,
        'accionTexto' => 'Nuevo equipo',
    ])) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Equipo'], ['titulo' => 'Tipo'], ['titulo' => 'Cobertura'], ['titulo' => 'Miembros'], ['titulo' => 'Territorios'], ['titulo' => 'Estado']],
        'filas' => $tabla,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $meta, 'ruta' => '/equipos', 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
