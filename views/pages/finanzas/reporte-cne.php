<?php
/**
 * Libro de ingresos y gastos de campana (preparacion del reporte para el CNE).
 *
 * @var App\Core\View $this
 * @var string $desde
 * @var string $hasta
 * @var array<string, mixed>|null $libro
 * @var array{data: list<App\Models\ReporteCne>, meta: array<string, int>} $historial
 * @var bool $esSuperAdmin
 */

$this->extend('layouts/app');
$this->section('content');

$entrada = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500';
$etiqueta = static fn (string $t): string => ucfirst(str_replace('_', ' ', $t));

$filas = [];

foreach ($historial['data'] as $r) {
    $id = (int) $r->getKey();
    $marcado = $r->estaMarcado();
    $resumen = (array) $r->getAttribute('resumen');
    $pendientes = (int) ($resumen['pendientes_de_completar'] ?? 0);

    $acciones = '<a href="/finanzas/reporte-cne/' . $id . '/descargar" class="text-primary-600 hover:text-primary-700">Descargar</a>';

    if (!$marcado) {
        $acciones .= '<form method="post" action="/finanzas/reporte-cne/' . $id . '/marcar" class="mt-1" data-confirmar="Se marcaran como reportados al CNE los registros de este libro. Solo un super administrador puede revertirlo.">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<button type="submit" class="text-left text-xs text-amber-700 hover:text-amber-800">Marcar como reportados los ' . ((int) $r->getAttribute('total_gastos') + (int) $r->getAttribute('total_donaciones')) . ' registros de este reporte</button></form>';
    } elseif ($esSuperAdmin) {
        $acciones .= '<form method="post" action="/finanzas/reporte-cne/' . $id . '/desmarcar" class="mt-1 space-y-1" data-confirmar="Los registros vuelven a quedar sin reportar.">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<input type="text" name="motivo" placeholder="Motivo de la reversion" required class="w-44 rounded border border-gray-300 px-2 py-1 text-xs">'
            . '<button type="submit" class="block text-xs text-red-600 hover:text-red-700">Revertir la marca</button></form>';
    }

    $estado = $marcado
        ? $this->include('components/badge', ['texto' => 'Marcado: ' . (int) $r->getAttribute('marcados_gastos') . ' gastos, ' . (int) $r->getAttribute('marcados_donaciones') . ' donaciones', 'variante' => 'info'])
        : ($r->getAttribute('desmarcado_at') !== null
            ? $this->include('components/badge', ['texto' => 'Marca revertida', 'variante' => 'neutro'])
            : $this->include('components/badge', ['texto' => 'Sin marcar', 'variante' => 'aviso']));

    $filas[] = [
        (string) $r->getAttribute('created_at')?->format('d/m/Y H:i'),
        ($r->getAttribute('fecha_inicio_periodo')?->format('d/m/Y') ?? '') . ' - ' . ($r->getAttribute('fecha_fin_periodo')?->format('d/m/Y') ?? ''),
        $etiqueta((string) $r->getAttribute('tipo')) . ' / ' . strtoupper((string) $r->getAttribute('formato')),
        money($r->getAttribute('monto_total_donaciones')) . ' / ' . money($r->getAttribute('monto_total_gastos')),
        ['html' => '<span class="break-all font-mono text-xs text-gray-600">' . e($r->getAttribute('archivo_hash')) . '</span>'
            . ($pendientes > 0 ? '<br><span class="text-xs text-amber-700">' . $pendientes . ' pendientes de completar</span>' : '')],
        (string) ($r->generadoPor?->getAttribute('full_name') ?? '—'),
        ['html' => $estado],
        ['html' => $acciones],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Libro de ingresos y gastos (reporte CNE)',
    'descripcion' => 'Respaldo ordenado de lo registrado en la plataforma. NO es el formato oficial de Cuentas Claras: el contador debe transcribirlo al formulario vigente.',
]) ?>

<form method="get" action="/finanzas/reporte-cne" class="mb-5 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-4">
    <div>
        <label for="desde" class="block text-xs font-medium text-gray-700">Periodo desde</label>
        <input type="date" id="desde" name="desde" value="<?= $this->e($desde) ?>" class="<?= $entrada ?>">
    </div>
    <div>
        <label for="hasta" class="block text-xs font-medium text-gray-700">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= $this->e($hasta) ?>" class="<?= $entrada ?>">
    </div>
    <div class="flex items-end sm:col-span-2">
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Ver vista previa</button>
    </div>
</form>

<?php if ($libro === null): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Sin campana', 'texto' => 'No tienes una campana activa.']) ?>
<?php else: ?>
    <?php $t = $libro['totales']; $pend = $libro['pendientes_de_completar']; $ex = $libro['excluidos']; ?>
    <div class="mb-6 grid gap-4 sm:grid-cols-4">
        <?= $this->include('components/stat', ['titulo' => 'Ingresos del periodo', 'valor' => money($t['ingresos']), 'detalle' => (int) $t['cantidad_ingresos'] . ' donaciones confirmadas', 'icono' => 'regalo']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Gastos del periodo', 'valor' => money($t['gastos']), 'detalle' => (int) $t['cantidad_gastos'] . ' gastos aprobados o pagados', 'icono' => 'billetera']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Saldo', 'valor' => money($t['saldo']), 'icono' => 'check']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Pendientes de completar', 'valor' => (string) count($pend), 'detalle' => 'antes de reportar', 'icono' => 'alerta']) ?>
    </div>

    <div class="mb-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-lg border border-gray-200 bg-white p-5 text-sm lg:col-span-2" data-vista-previa>
            <h2 class="mb-3 text-sm font-semibold text-gray-900">Comparacion con el tope de gastos</h2>
            <dl class="space-y-1">
                <?php foreach ((new App\Services\Finanzas\LibroIngresosGastosService())->filasTope($libro) as [$clave, $valor]): ?>
                    <div class="flex justify-between gap-4"><dt class="text-gray-600"><?= $this->e($clave) ?></dt><dd class="text-right font-medium"><?= $this->e(is_numeric($valor) ? money($valor) : $valor) ?></dd></div>
                <?php endforeach; ?>
            </dl>

            <h3 class="mb-2 mt-5 text-sm font-semibold text-gray-900">Subtotales de gastos por categoria</h3>
            <?php if ($libro['subtotales_gastos'] === []): ?>
                <p class="text-gray-500">Sin gastos aprobados en el periodo.</p>
            <?php else: ?>
                <dl class="space-y-1">
                    <?php foreach ($libro['subtotales_gastos'] as $categoria => $s): ?>
                        <div class="flex justify-between"><dt class="text-gray-600"><?= $this->e($etiqueta((string) $categoria)) ?> (<?= (int) $s['cantidad'] ?>)</dt><dd class="font-medium"><?= $this->e(money($s['total'])) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
            <?php endif; ?>

            <p class="mt-4 text-xs text-gray-500">
                No entran al libro: <?= (int) $ex['gastos_pendientes'] ?> gastos pendientes, <?= (int) $ex['gastos_rechazados'] ?> rechazados,
                <?= (int) $ex['donaciones_pendientes'] ?> donaciones pendientes y <?= (int) $ex['donaciones_rechazadas'] ?> rechazadas
                <?= (int) $ex['otras_monedas'] > 0 ? ', y ' . (int) $ex['otras_monedas'] . ' en otra moneda (solo COP)' : '' ?>.
            </p>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5 text-sm">
            <h2 class="mb-3 text-sm font-semibold text-gray-900">Generar el libro</h2>
            <form method="post" action="/finanzas/reporte-cne" class="space-y-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <input type="hidden" name="desde" value="<?= $this->e($desde) ?>">
                <input type="hidden" name="hasta" value="<?= $this->e($hasta) ?>">
                <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo de reporte', 'tipo' => 'select', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'parcial', 'texto' => 'Parcial'], ['valor' => 'inicial', 'texto' => 'Inicial'], ['valor' => 'final', 'texto' => 'Final'], ['valor' => 'extraordinario', 'texto' => 'Extraordinario']]]) ?>
                <?= $this->include('components/campo', ['nombre' => 'formato', 'etiqueta' => 'Formato', 'tipo' => 'select', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'xlsx', 'texto' => 'Excel (.xlsx)'], ['valor' => 'csv', 'texto' => 'CSV'], ['valor' => 'pdf', 'texto' => 'PDF']]]) ?>
                <?= $this->include('components/campo', ['nombre' => 'incluir_codigo', 'etiqueta' => 'Columna opcional', 'tipo' => 'checkbox', 'ayuda' => 'Incluir "Codigo/concepto CNE (por diligenciar)"', 'old' => $old, 'errores' => $errores]) ?>
                <p class="text-xs text-gray-500">La tabla de correspondencia (<code>config/reporte_cne.php</code>) la diligencia el contador o gerente con el formulario oficial vigente; hoy viene vacia<?= $libro['correspondencia_vacia'] ? '' : ' (ya tiene algunos codigos)' ?>.</p>
                <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Generar libro</button>
                <p class="text-xs text-gray-500">Generar NO marca nada como reportado.</p>
            </form>
        </section>
    </div>

    <section class="mb-8">
        <h2 class="mb-2 text-sm font-semibold text-gray-900">Pendientes de completar antes de reportar (<?= count($pend) ?>)</h2>
        <?php if ($pend === []): ?>
            <p class="rounded-lg border border-green-200 bg-green-50 px-4 py-3 text-sm text-green-800">Todos los registros del periodo tienen sus datos completos.</p>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [['titulo' => 'Tipo'], ['titulo' => 'Fecha'], ['titulo' => 'Registro'], ['titulo' => 'Falta']],
                'filas' => array_map(fn (array $p): array => [$etiqueta($p['tipo']), $p['fecha'], $p['descripcion'], implode('; ', $p['faltantes'])], array_slice($pend, 0, 100)),
            ]) ?>
            <?php if (count($pend) > 100): ?><p class="mt-1 text-xs text-gray-500">Se muestran 100 de <?= count($pend) ?>; la lista completa va en el libro.</p><?php endif; ?>
        <?php endif; ?>
    </section>

    <section>
        <h2 class="mb-2 text-sm font-semibold text-gray-900">Historial de libros generados</h2>
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', ['titulo' => 'Sin libros', 'texto' => 'Todavia no se genero ningun libro para esta campana.']) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [['titulo' => 'Generado'], ['titulo' => 'Periodo'], ['titulo' => 'Tipo / formato'], ['titulo' => 'Ingresos / gastos'], ['titulo' => 'SHA-256'], ['titulo' => 'Por'], ['titulo' => 'Reportado'], ['titulo' => '']],
                'filas' => $filas,
            ]) ?>
            <?= $this->include('components/paginador', ['meta' => $historial['meta'], 'ruta' => '/finanzas/reporte-cne', 'query' => ['desde' => $desde, 'hasta' => $hasta]]) ?>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php $this->endSection(); ?>
