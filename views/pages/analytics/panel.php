<?php
/**
 * Panel de analitica. La misma pagina sirve las tres vistas; cambia lo
 * que el servicio devuelve.
 *
 * @var App\Core\View $this
 * @var string $vista
 * @var array<string, mixed>|null $datos
 * @var array<string, string> $filtros
 */

$this->extend('layouts/app');
$this->section('content');

$pestanas = [
    'resumen' => ['texto' => 'Resumen', 'href' => '/analytics'],
    'votantes' => ['texto' => 'Votantes', 'href' => '/analytics/votantes'],
    'financiero' => ['texto' => 'Financiero', 'href' => '/analytics/financiero'],
];

/** Dibuja una serie como barras, sin libreria de graficos. */
$barras = static function (array $serie, bool $dinero = false): string {
    if ($serie === []) {
        return '<p class="py-4 text-sm text-gray-500">Sin datos en el periodo.</p>';
    }

    $valores = array_map(static fn (array $p): float => (float) ($p['valor'] ?? 0), $serie);
    $maximo = max($valores) ?: 1.0;
    $html = '<div class="space-y-2">';

    foreach ($serie as $punto) {
        $valor = (float) ($punto['valor'] ?? 0);
        $etiqueta = (string) ($punto['nombre'] ?? $punto['fecha'] ?? '');
        $texto = $dinero ? money($valor) : number_format($valor, 0, ',', '.');
        $ancho = round($valor / $maximo * 100, 1);

        $html .= '<div><div class="mb-1 flex justify-between text-xs text-gray-600">'
            . '<span>' . e($etiqueta) . '</span><span>' . e($texto) . '</span></div>'
            . '<div class="h-2 w-full rounded-full bg-gray-100">'
            . '<div class="h-2 rounded-full bg-primary-600" style="width: ' . $ancho . '%"></div>'
            . '</div></div>';
    }

    return $html . '</div>';
};

$votantes = $vista === 'resumen' ? ($datos['votantes'] ?? []) : ($vista === 'votantes' ? ($datos ?? []) : []);
$financiero = $vista === 'resumen' ? ($datos['financiero'] ?? []) : ($vista === 'financiero' ? ($datos ?? []) : []);
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Analitica',
    'descripcion' => 'Sin fechas, los ultimos tres meses.',
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-2 border-b border-gray-200 pb-2">
    <?php foreach ($pestanas as $clave => $pestana): ?>
        <a href="<?= $this->e($pestana['href']) ?>"
           class="rounded-lg px-3 py-1.5 text-sm <?= $vista === $clave ? 'bg-primary-50 font-medium text-primary-700' : 'text-gray-600 hover:bg-gray-100' ?>">
            <?= $this->e($pestana['texto']) ?>
        </a>
    <?php endforeach; ?>
    <a href="/analytics/reportes" class="ml-auto text-sm text-primary-600 hover:text-primary-700">Reportes exportables</a>
</div>

<form method="get" class="mb-6 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="fecha_inicio" class="block text-xs text-gray-500">Desde</label>
        <input type="date" id="fecha_inicio" name="fecha_inicio" value="<?= $this->e($filtros['fecha_inicio'] ?? '') ?>"
               class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="fecha_fin" class="block text-xs text-gray-500">Hasta</label>
        <input type="date" id="fecha_fin" name="fecha_fin" value="<?= $this->e($filtros['fecha_fin'] ?? '') ?>"
               class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Aplicar</button>
</form>

<?php if ($datos === null): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin campana asignada',
        'texto' => 'La analitica se calcula sobre una campana.',
    ]) ?>
<?php else: ?>
    <?php if ($vista === 'resumen'): ?>
        <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <?php foreach (($datos['resumen_ejecutivo'] ?? []) as $clave => $comparativa): ?>
                <?= $this->include('components/stat', [
                    'titulo' => ucfirst(str_replace('_', ' ', (string) $clave)),
                    'valor' => number_format((float) $comparativa['periodo_actual'], 0, ',', '.'),
                    'detalle' => ucfirst((string) $comparativa['tendencia']) . ' ' . $comparativa['cambio_porcentual'] . '%'
                        . ' frente al periodo anterior',
                    'icono' => 'grafico',
                ]) ?>
            <?php endforeach; ?>
        </div>
    <?php endif; ?>

    <?php if ($votantes !== []): ?>
        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Votantes por departamento</h2>
                <?= $barras($votantes['distribucion_por_departamento'] ?? []) ?>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Votantes por rango de edad</h2>
                <?= $barras($votantes['distribucion_por_rango_edad'] ?? []) ?>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Evolucion mensual</h2>
                <?= $barras($votantes['evolucion_mensual'] ?? []) ?>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Segmentos mas grandes</h2>
                <?= $barras(array_map(
                    static fn (array $s): array => ['nombre' => $s['nombre'], 'valor' => $s['total_votantes']],
                    $votantes['segmentos_mas_grandes'] ?? []
                )) ?>
            </section>
        </div>
    <?php endif; ?>

    <?php if ($financiero !== []): ?>
        <div class="mt-6 grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
            <?= $this->include('components/stat', ['titulo' => 'Ingresos', 'valor' => money($financiero['total_ingresos']), 'icono' => 'regalo']) ?>
            <?= $this->include('components/stat', ['titulo' => 'Egresos', 'valor' => money($financiero['total_egresos']), 'icono' => 'billetera']) ?>
            <?= $this->include('components/stat', ['titulo' => 'Balance', 'valor' => money($financiero['balance_actual']), 'icono' => 'grafico']) ?>
            <?= $this->include('components/stat', [
                'titulo' => 'Ritmo de quema',
                'valor' => money($financiero['tasa_quemado']),
                'detalle' => $financiero['proyeccion_agotamiento'] === null
                    ? 'Sin proyeccion de agotamiento'
                    : 'Se agota hacia ' . $financiero['proyeccion_agotamiento'],
                'icono' => 'alerta',
            ]) ?>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-2">
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Ingresos por mes</h2>
                <?= $barras($financiero['ingresos_por_mes'] ?? [], true) ?>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Egresos por mes</h2>
                <?= $barras($financiero['egresos_por_mes'] ?? [], true) ?>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Gastos por categoria</h2>
                <?= $barras($financiero['gastos_por_categoria'] ?? [], true) ?>
            </section>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Mayores donantes</h2>
                <?= $barras(array_map(
                    static fn (array $d): array => ['nombre' => $d['nombre'], 'valor' => $d['total_donado']],
                    $financiero['top_donantes'] ?? []
                ), true) ?>
            </section>
        </div>
    <?php endif; ?>
<?php endif; ?>
<?php $this->endSection(); ?>
