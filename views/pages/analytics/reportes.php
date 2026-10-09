<?php
/**
 * Reportes exportables.
 *
 * @var App\Core\View $this
 * @var list<App\Models\Reporte> $reportes
 */

$this->extend('layouts/app');
$this->section('content');

$filas = [];

foreach ($reportes as $reporte) {
    $id = (int) $reporte->getKey();
    $estado = (string) $reporte->getAttribute('estado');
    $listo = $estado === 'completado';

    $acciones = '<div class="flex justify-end gap-3">';

    if ($listo) {
        $acciones .= '<a href="/analytics/reportes/' . $id . '/descargar" class="text-primary-600 hover:text-primary-700">Descargar</a>';
    }

    $acciones .= '<form method="post" action="/analytics/reportes/' . $id . '/borrar"'
        . ' data-confirmar="Se borrara el registro y su archivo.">'
        . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
        . '<button type="submit" class="text-red-600 hover:text-red-700">Eliminar</button></form></div>';

    $filas[] = [
        (string) $reporte->getAttribute('nombre'),
        ucfirst((string) $reporte->getAttribute('tipo')),
        strtoupper((string) $reporte->getAttribute('formato')),
        (string) ($reporte->getAttribute('created_at')?->format('d/m/Y H:i') ?? '—'),
        ['html' => $this->include('components/badge', [
            'texto' => ucfirst($estado),
            'variante' => $listo ? 'exito' : ($estado === 'error' ? 'error' : 'aviso'),
        ]) . ($estado === 'error'
            ? '<p class="mt-1 text-xs text-red-600">' . e($reporte->getAttribute('mensaje_error')) . '</p>'
            : '')],
        ['html' => $acciones],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Reportes',
    'descripcion' => 'PDF con dompdf, Excel con PhpSpreadsheet y CSV con marca de orden de bytes para Excel.',
]) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', [
                'titulo' => 'Sin reportes',
                'texto' => 'Genera el primero con el formulario de al lado.',
            ]) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [
                    ['titulo' => 'Nombre'], ['titulo' => 'Tipo'], ['titulo' => 'Formato'],
                    ['titulo' => 'Generado'], ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right'],
                ],
                'filas' => $filas,
            ]) ?>
        <?php endif; ?>
    </div>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Generar reporte</h2>
        <form method="post" action="/analytics/reportes" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
                'opciones' => [
                    ['valor' => 'general', 'texto' => 'General'],
                    ['valor' => 'votantes', 'texto' => 'Votantes'],
                    ['valor' => 'financiero', 'texto' => 'Financiero'],
                    ['valor' => 'comunicacion', 'texto' => 'Comunicacion'],
                    ['valor' => 'eventos', 'texto' => 'Eventos'],
                ],
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'formato', 'etiqueta' => 'Formato', 'tipo' => 'select', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
                'opciones' => [
                    ['valor' => 'pdf', 'texto' => 'PDF'],
                    ['valor' => 'excel', 'texto' => 'Excel'],
                    ['valor' => 'csv', 'texto' => 'CSV'],
                ],
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'fecha_inicio', 'etiqueta' => 'Desde', 'tipo' => 'date',
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'fecha_fin', 'etiqueta' => 'Hasta', 'tipo' => 'date',
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
                Generar
            </button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
