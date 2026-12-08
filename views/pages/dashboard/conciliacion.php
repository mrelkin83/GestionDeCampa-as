<?php
/**
 * Conciliacion de resultados por mesa (Fase K): digitado del testigo, lectura de IA y
 * E-14 oficial. Solo informa; no cambia el resultado del preconteo.
 *
 * @var App\Core\View $this
 * @var array<string, int> $resumen
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var array<string, mixed> $filtros
 * @var list<array{id: int, nombre: string}> $municipios
 * @var string $ruta
 */

use App\Services\Anomalias\AnomaliasConsultaService;

$this->extend('layouts/app');
$this->section('content');

$estadoTexto = ['discrepante' => ['Discrepante', 'error'], 'una_fuente' => ['Una fuente', 'neutro'], 'conciliada' => ['Conciliada', 'exito']];
$nf = static fn (int $n): string => number_format($n, 0, ',', '.');
$consulta = $filtros;

$filas = [];

foreach ($resultado['data'] as $c) {
    [$etiqueta, $variante] = $estadoTexto[$c['estado']] ?? [(string) $c['estado'], 'neutro'];
    $fuentes = implode(', ', array_map(static fn (array $f): string => (string) ($f['etiqueta'] ?? ''), $c['fuentes']));

    $filas[] = [
        ['html' => $this->include('components/badge', ['texto' => $etiqueta, 'variante' => $variante])],
        'Mesa ' . $c['mesa'] . ' · ' . $c['puesto'] . ' (' . $c['municipio'] . ')',
        (string) $c['cargo'],
        ['html' => '<span class="block max-w-xs text-xs text-gray-600">' . $this->e($fuentes) . '</span>'],
        ['html' => '<span class="block max-w-md text-xs text-gray-700">' . $this->e((string) $c['resumen']) . '</span>'],
        ['html' => $c['precount_record_id'] !== null
            ? '<a href="/dia-d/acta/' . (int) $c['precount_record_id'] . '" class="text-primary-600 hover:text-primary-700">Revisar acta</a>'
            : '<span class="text-gray-400">&mdash;</span>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Conciliación de resultados',
    'descripcion' => 'Compara por mesa lo digitado por el testigo, la lectura de IA de la foto y el E-14 oficial de la Registraduría. Solo informa: no cambia el resultado del preconteo.',
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/dia-d" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">&larr; Tablero</a>
    <a href="/dia-d/anomalias" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Anomalías</a>
    <a href="/dia-d/conciliacion/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Exportar a Excel</a>
</div>

<div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Mesas conciliadas', 'valor' => $nf($resumen['conciliada']), 'detalle' => 'Todas las fuentes coinciden']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Con una sola fuente', 'valor' => $nf($resumen['una_fuente']), 'detalle' => 'Solo el digitado del testigo']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Discrepantes', 'valor' => $nf($resumen['discrepante']), 'detalle' => 'Revisar contra la foto']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Mesas evaluadas', 'valor' => $nf($resumen['total'])]) ?>
</div>

<form method="get" action="<?= $this->e($ruta) ?>" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-3">
    <select name="estado" aria-label="Estado" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo estado</option>
        <?php foreach (AnomaliasConsultaService::ESTADOS_CONCILIACION as $e): ?>
            <option value="<?= $this->e($e) ?>" <?= $filtros['estado'] === $e ? 'selected' : '' ?>><?= $this->e($estadoTexto[$e][0]) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="municipio_id" aria-label="Municipio" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo municipio</option>
        <?php foreach ($municipios as $m): ?>
            <option value="<?= (int) $m['id'] ?>" <?= (int) $filtros['municipio_id'] === $m['id'] ? 'selected' : '' ?>><?= $this->e($m['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin mesas',
        'texto' => 'No hay mesas conciliadas que coincidan con el filtro.',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Estado'], ['titulo' => 'Mesa'], ['titulo' => 'Cargo'], ['titulo' => 'Fuentes'],
            ['titulo' => 'Diferencias'], ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => $ruta, 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
