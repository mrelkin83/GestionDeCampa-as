<?php
/**
 * Listado de territorios de puerta a puerta.
 *
 * @var App\Core\View $this
 * @var list<App\Models\TerritorioBrigada> $territorios
 * @var array<string, int> $meta
 * @var array<string, mixed> $filtros
 * @var array<int, string> $equiposNombres
 * @var list<array{valor: string, texto: string}> $municipios
 * @var bool $puedeGestionar
 */

use App\Controllers\Web\LogisticaWebController as L;
use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$tabla = [];

foreach ($territorios as $t) {
    $estado = (string) $t->getAttribute('estado');
    $equipoId = $t->getAttribute('equipo_id');
    $tabla[] = [
        ['html' => '<a href="/brigadas/territorios/' . (int) $t->getKey() . '" class="font-medium text-primary-700 hover:underline">' . e($t->getAttribute('nombre')) . '</a>'],
        trim((string) $t->getAttribute('zona') . ' ' . (string) $t->getAttribute('barrio')) ?: '—',
        $equipoId === null ? 'Sin equipo' : ($equiposNombres[(int) $equipoId] ?? 'Equipo inactivo'),
        number_format((int) $t->getAttribute('viviendas_estimadas'), 0, ',', '.'),
        ['html' => '<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium ' . ($estado === 'terminado' ? 'bg-green-100 text-green-800' : ($estado === 'en_curso' ? 'bg-blue-100 text-blue-800' : 'bg-gray-100 text-gray-700')) . '">' . e(BrigadasSupport::ESTADOS_TERRITORIO[$estado] ?? $estado) . '</span>'],
        L::fechaCorta($t->getAttribute('fecha_inicio') === null ? null : (string) $t->getAttribute('fecha_inicio')) . ' → ' . L::fechaCorta($t->getAttribute('fecha_fin') === null ? null : (string) $t->getAttribute('fecha_fin')),
    ];
}

$consulta = array_filter($filtros, static fn (mixed $v): bool => $v !== '' && $v !== 0);
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => 'Puerta a puerta: territorios',
    'descripcion' => 'Barrios, veredas o zonas que se recorren casa por casa. Cada uno se asigna a un equipo.',
    'accionHref' => $puedeGestionar ? '/brigadas/territorios/nuevo' : null,
    'accionTexto' => 'Nuevo territorio',
])) ?>

<form method="get" action="/brigadas/territorios" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div class="min-w-0 flex-1 sm:flex-none">
        <label for="q" class="block text-xs text-gray-500">Buscar</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm sm:w-64">
    </div>
    <div>
        <label for="equipo_id" class="block text-xs text-gray-500">Equipo</label>
        <select id="equipo_id" name="equipo_id" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($equiposNombres as $id => $nombre): ?>
                <option value="<?= (int) $id ?>" <?= (int) $filtros['equipo_id'] === (int) $id ? 'selected' : '' ?>><?= $this->e($nombre) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="municipio_id" class="block text-xs text-gray-500">Municipio</label>
        <select id="municipio_id" name="municipio_id" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($municipios as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (string) $filtros['municipio_id'] === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach (BrigadasSupport::ESTADOS_TERRITORIO as $k => $v): ?>
                <option value="<?= $this->e($k) ?>" <?= $filtros['estado'] === $k ? 'selected' : '' ?>><?= $this->e($v) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($tabla === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'No hay territorios',
        'texto' => $puedeGestionar ? 'Crea el primero y asígnalo a un equipo.' : 'Cuando la coordinación los cree, aparecerán aquí.',
        'accionHref' => $puedeGestionar ? '/brigadas/territorios/nuevo' : null,
        'accionTexto' => 'Nuevo territorio',
    ])) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Territorio'], ['titulo' => 'Zona y barrio'], ['titulo' => 'Equipo'], ['titulo' => 'Viviendas estimadas'], ['titulo' => 'Estado'], ['titulo' => 'Fechas']],
        'filas' => $tabla,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $meta, 'ruta' => '/brigadas/territorios', 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
