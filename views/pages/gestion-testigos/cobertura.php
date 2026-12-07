<?php
/**
 * Cobertura de testigos: mesas con testigo principal por departamento,
 * municipio y puesto. Cada fila baja un nivel; el de puesto lleva a su vista.
 *
 * @var App\Core\View $this
 * @var array{nivel: string, totales: array<string, int|float>, filas: list<array<string, mixed>>} $cobertura
 * @var array<string, mixed> $filtros
 * @var array<string, mixed>|null $departamento
 * @var array<string, mixed>|null $municipio
 */

$this->extend('layouts/app');
$this->section('content');

$nivel = $cobertura['nivel'];
$t = $cobertura['totales'];
$formato = static fn (int|float $n): string => number_format((float) $n, 0, ',', '.');
$consulta = array_filter([
    'departamento_id' => $filtros['departamento_id'] ?: null,
    'municipio_id' => $filtros['municipio_id'] ?: null,
    'solo_pendientes' => $filtros['solo_pendientes'] ? '1' : null,
    'orden' => $filtros['orden'] !== 'nombre' ? $filtros['orden'] : null,
]);
$excel = '/gestion/testigos/cobertura/exportar' . ($consulta === [] ? '' : '?' . http_build_query($consulta));

$tituloNivel = ['departamento' => 'Departamentos', 'municipio' => 'Municipios', 'puesto' => 'Puestos de votacion'][$nivel] ?? 'Cobertura';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Cobertura de testigos',
    'descripcion' => 'Una mesa esta cubierta si tiene un testigo principal asignado, directamente o por su puesto completo.',
]) ?>

<nav class="mb-4 flex flex-wrap items-center gap-2 text-sm text-gray-600" aria-label="Ubicacion">
    <a href="/gestion/testigos/cobertura" class="hover:text-primary-700">Todo el pais</a>
    <?php if ($departamento !== null || $municipio !== null): ?>
        <span>/</span>
        <?php $depId = (int) ($departamento['id'] ?? $municipio['departamento_id'] ?? 0); ?>
        <a href="/gestion/testigos/cobertura?departamento_id=<?= $depId ?>" class="hover:text-primary-700">
            <?= $this->e($departamento['nombre'] ?? $municipio['departamento'] ?? '') ?>
        </a>
    <?php endif; ?>
    <?php if ($municipio !== null): ?>
        <span>/</span><span class="font-medium text-gray-900"><?= $this->e($municipio['nombre']) ?></span>
    <?php endif; ?>
    <a href="<?= $this->e($excel) ?>" class="ml-auto rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Exportar a Excel</a>
</nav>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Mesas', 'valor' => $formato($t['total_mesas'] ?? 0), 'detalle' => $formato($t['puestos'] ?? 0) . ' puestos', 'icono' => 'tablero']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Con testigo principal', 'valor' => $formato($t['cubiertas'] ?? 0), 'detalle' => $formato($t['directas'] ?? 0) . ' directas, ' . $formato($t['por_puesto'] ?? 0) . ' por puesto completo', 'icono' => 'check']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Sin cobertura', 'valor' => $formato($t['sin_cobertura'] ?? 0), 'icono' => 'alerta']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Cobertura', 'valor' => number_format((float) ($t['porcentaje'] ?? 0), 1, ',', '.') . ' %', 'icono' => 'grafico']) ?>
</div>

<form method="get" action="/gestion/testigos/cobertura" class="mb-4 flex flex-wrap items-center gap-4 rounded-lg border border-gray-200 bg-white p-4 text-sm">
    <?php if ($filtros['departamento_id']): ?><input type="hidden" name="departamento_id" value="<?= (int) $filtros['departamento_id'] ?>"><?php endif; ?>
    <?php if ($filtros['municipio_id']): ?><input type="hidden" name="municipio_id" value="<?= (int) $filtros['municipio_id'] ?>"><?php endif; ?>
    <label class="flex items-center gap-2">
        <input type="checkbox" name="solo_pendientes" value="1" <?= $filtros['solo_pendientes'] ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300 text-primary-600">
        Solo con mesas sin cobertura
    </label>
    <label class="flex items-center gap-2">
        Orden
        <select name="orden" class="rounded-lg border border-gray-300 px-3 py-1.5">
            <option value="nombre" <?= $filtros['orden'] === 'nombre' ? 'selected' : '' ?>>Por nombre</option>
            <option value="pendientes" <?= $filtros['orden'] === 'pendientes' ? 'selected' : '' ?>>Mas mesas sin cobertura primero</option>
        </select>
    </label>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-1.5 font-medium text-white hover:bg-gray-800">Aplicar</button>
</form>

<?php if ($cobertura['filas'] === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin datos de cobertura',
        'texto' => 'No hay puestos para este filtro. Si es una instalacion nueva, importe antes la DIVIPOL.',
    ]) ?>
<?php else: ?>
    <?php
    $filas = [];

    foreach ($cobertura['filas'] as $f) {
        $enlace = match ($nivel) {
            'departamento' => '/gestion/testigos/cobertura?departamento_id=' . (int) $f['id'],
            'municipio' => '/gestion/testigos/cobertura?municipio_id=' . (int) $f['id'],
            default => '/gestion/puestos/' . (int) $f['id'],
        };
        $pct = (float) $f['porcentaje'];
        $color = $pct >= 100 ? 'bg-green-500' : ($pct >= 50 ? 'bg-amber-500' : 'bg-red-500');
        $detalle = $nivel === 'puesto'
            ? '<span class="block text-xs text-gray-500">' . e($f['codigo'] ?? '') . '</span>'
            : ($nivel === 'municipio' ? '<span class="block text-xs text-gray-500">' . e($f['departamento'] ?? '') . '</span>' : '');

        $filas[] = [
            ['html' => '<a href="' . e($enlace) . '" class="font-medium text-gray-900 hover:text-primary-700">' . e($f['nombre']) . '</a>' . $detalle],
            $formato($f['puestos']),
            $formato($f['total_mesas']),
            $formato($f['cubiertas']),
            $formato($f['sin_cobertura']),
            ['html' => '<div class="flex items-center gap-2"><div class="h-2 w-24 overflow-hidden rounded-full bg-gray-100">'
                . '<div class="h-2 ' . $color . '" style="width: ' . min(100, $pct) . '%"></div></div>'
                . '<span class="text-xs text-gray-700">' . number_format($pct, 1, ',', '.') . ' %</span></div>'],
        ];
    }
    ?>
    <h2 class="mb-2 text-sm font-semibold text-gray-900"><?= $this->e($tituloNivel) ?></h2>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Nombre'],
            ['titulo' => 'Puestos', 'clase' => 'text-right'],
            ['titulo' => 'Mesas', 'clase' => 'text-right'],
            ['titulo' => 'Con testigo', 'clase' => 'text-right'],
            ['titulo' => 'Sin cobertura', 'clase' => 'text-right'],
            ['titulo' => 'Cobertura'],
        ],
        'filas' => $filas,
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
