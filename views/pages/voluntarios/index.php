<?php
/**
 * Listado de voluntarios con busqueda y filtros.
 *
 * @var App\Core\View $this
 * @var list<App\Models\Voluntario> $voluntarios
 * @var array<string, int> $meta
 * @var array<string, mixed> $filtros
 * @var array<int, list<string>> $equiposDe
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $equipos
 * @var bool $puedeGestionar
 */

use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$filas = [];

foreach ($voluntarios as $v) {
    $id = (int) $v->getKey();
    $activo = (string) $v->getAttribute('estado') === 'activo';
    $filas[] = [
        ['html' => '<a href="/voluntarios/' . $id . '" class="font-medium text-primary-700 hover:underline">' . e($v->getAttribute('nombre')) . '</a>'],
        (string) ($v->getAttribute('documento') ?? '—'),
        (string) ($v->getAttribute('telefono') ?? '—'),
        (string) ($v->getAttribute('barrio') ?? '—'),
        BrigadasSupport::etiquetaHabilidades((string) $v->getAttribute('habilidades')),
        implode(', ', $equiposDe[$id] ?? []) ?: '—',
        ['html' => '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ' . ($activo ? 'bg-green-100 text-green-800' : 'bg-red-100 text-red-800') . '">' . ($activo ? 'Activo' : 'Inactivo') . '</span>'],
    ];
}

$consulta = array_filter($filtros, static fn (mixed $v): bool => $v !== '' && $v !== 0 && $v !== null);
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => 'Voluntarios',
    'descripcion' => 'Personas que trabajan para la campaña. Cada una queda con su autorización de tratamiento de datos (fecha y medio).',
    'accionHref' => $puedeGestionar ? '/voluntarios/nuevo' : null,
    'accionTexto' => 'Nuevo voluntario',
])) ?>

<form method="get" action="/voluntarios" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
    <div class="sm:col-span-2">
        <label for="q" class="block text-xs text-gray-500">Buscar (nombre, documento, teléfono, correo, barrio)</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="habilidad" class="block text-xs text-gray-500">Habilidad</label>
        <select id="habilidad" name="habilidad" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todas</option>
            <?php foreach (BrigadasSupport::HABILIDADES as $clave => $etiqueta): ?>
                <option value="<?= $this->e($clave) ?>" <?= $filtros['habilidad'] === $clave ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="equipo_id" class="block text-xs text-gray-500">Equipo</label>
        <select id="equipo_id" name="equipo_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($equipos as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (string) $filtros['equipo_id'] === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="municipio_id" class="block text-xs text-gray-500">Municipio</label>
        <select id="municipio_id" name="municipio_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($municipios as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (string) $filtros['municipio_id'] === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <option value="activo" <?= $filtros['estado'] === 'activo' ? 'selected' : '' ?>>Activos</option>
            <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
        </select>
    </div>
    <div class="flex flex-wrap items-end gap-2 sm:col-span-2 lg:col-span-6">
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
        <?php if ($puedeGestionar): ?>
            <a href="/voluntarios/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar CSV</a>
            <a href="/voluntarios/importar" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Importar CSV</a>
        <?php endif; ?>
    </div>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'No hay voluntarios con esos filtros',
        'texto' => $puedeGestionar ? 'Crea el primero, impórtalos desde un CSV o conviértelos desde la ficha de un votante.' : 'Cuando la coordinación los cree, aparecerán aquí.',
        'accionHref' => $puedeGestionar ? '/voluntarios/nuevo' : null,
        'accionTexto' => 'Nuevo voluntario',
    ])) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Nombre'], ['titulo' => 'Documento'], ['titulo' => 'Teléfono'], ['titulo' => 'Barrio o vereda'], ['titulo' => 'Habilidades'], ['titulo' => 'Equipos'], ['titulo' => 'Estado']],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $meta, 'ruta' => '/voluntarios', 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
