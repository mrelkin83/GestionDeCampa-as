<?php
/**
 * Rutas de transporte, por fecha.
 *
 * @var App\Core\View $this
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var array<string, string> $filtros
 * @var list<string> $estados
 * @var bool $puedeGestionar
 */

use App\Controllers\Web\LogisticaWebController;

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $estado): string => match ($estado) {
    'finalizada' => 'exito',
    'cancelada' => 'error',
    'en_curso' => 'info',
    default => 'neutro',
};

$filas = [];

foreach ($resultado['data'] as $r) {
    $id = (int) $r['id'];
    $filas[] = [
        ['html' => '<a href="/logistica/rutas/' . $id . '" class="font-medium text-gray-900 hover:text-primary-700">' . e($r['nombre']) . '</a>'],
        LogisticaWebController::fechaCorta((string) $r['fecha']) . ' ' . substr((string) $r['hora_inicio'], 0, 5) . ' - ' . substr((string) $r['hora_fin'], 0, 5),
        (string) $r['placa'] . ' (' . (int) $r['capacidad_pasajeros'] . ' cupos)',
        (string) $r['conductor_nombre'],
        (string) $r['puesto_nombre'],
        (string) (int) $r['paradas'],
        (string) (int) $r['pasajeros_movidos'],
        ['html' => $this->include('components/badge', [
            'texto' => ucfirst(str_replace('_', ' ', (string) $r['estado'])),
            'variante' => $variante((string) $r['estado']),
        ])],
    ];
}
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => 'Rutas de transporte',
    'descripcion' => 'Quien lleva a quien, a que hora y a que puesto. Un vehiculo o un conductor no puede estar en dos rutas que se crucen en horario.',
    'accionHref' => $puedeGestionar ? '/logistica/rutas/nueva' : null,
    'accionTexto' => 'Nueva ruta',
])) ?>

<form method="get" action="/logistica/rutas" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="fecha" class="block text-xs text-gray-500">Fecha</label>
        <input type="date" id="fecha" name="fecha" value="<?= $this->e($filtros['fecha'] ?? '') ?>" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($estados as $estado): ?>
                <option value="<?= $this->e($estado) ?>" <?= ($filtros['estado'] ?? '') === $estado ? 'selected' : '' ?>><?= $this->e(ucfirst(str_replace('_', ' ', $estado))) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="min-w-0 flex-1 sm:flex-none">
        <label for="q" class="block text-xs text-gray-500">Buscar (ruta, placa, conductor)</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q'] ?? '') ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm sm:w-56">
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
    <a href="/logistica/rutas?fecha=" class="pb-2 text-sm text-gray-600 hover:text-gray-900">Ver todas las fechas</a>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', array_filter([
        'titulo' => 'No hay rutas con esos filtros',
        'texto' => 'Prueba con otra fecha o crea una ruta nueva.',
        'accionHref' => $puedeGestionar ? '/logistica/rutas/nueva' : null,
        'accionTexto' => 'Nueva ruta',
    ])) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Ruta'], ['titulo' => 'Horario'], ['titulo' => 'Vehiculo'], ['titulo' => 'Conductor'],
            ['titulo' => 'Destino'], ['titulo' => 'Paradas', 'clase' => 'text-center'], ['titulo' => 'Pasajeros', 'clase' => 'text-center'], ['titulo' => 'Estado'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => '/logistica/rutas', 'query' => array_filter($filtros, static fn ($x) => $x !== '')]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
