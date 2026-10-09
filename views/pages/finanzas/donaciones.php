<?php
/**
 * Donaciones de la campana, con su tope legal y el registro al lado.
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\Donacion>, meta: array<string, int>} $resultado
 * @var list<array{valor: string, texto: string}> $donantes
 * @var App\Models\TopeLegal|null $tope
 * @var bool $puedeDirigir
 */

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $e): string => match ($e) {
    'confirmada' => 'exito',
    'rechazada' => 'error',
    'reportada_cne' => 'info',
    default => 'aviso',
};

$filas = [];

foreach ($resultado['data'] as $donacion) {
    $id = (int) $donacion->getKey();
    $estado = (string) $donacion->getAttribute('estado');
    $acciones = '—';

    if ($puedeDirigir && $estado === 'pendiente') {
        $acciones = '<form method="post" action="/donaciones/' . $id . '/resolver" class="flex items-center justify-end gap-2">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<input type="text" name="numero_comprobante" placeholder="Comprobante" class="w-28 rounded border border-gray-300 px-2 py-1 text-xs">'
            . '<button type="submit" name="accion" value="confirmar" class="text-green-700 hover:text-green-800">Confirmar</button>'
            . '<button type="submit" name="accion" value="rechazar" class="text-red-600 hover:text-red-700">Rechazar</button>'
            . '</form>';
    }

    $filas[] = [
        (string) ($donacion->donante?->getAttribute('nombre_completo') ?? '—'),
        (string) $donacion->getAttribute('fecha_donacion')?->format('d/m/Y'),
        ucfirst((string) $donacion->getAttribute('tipo')),
        money($donacion->getAttribute('valor_estimado_especie') ?? $donacion->getAttribute('monto')),
        ['html' => $this->include('components/badge', ['texto' => ucfirst(str_replace('_', ' ', $estado)), 'variante' => $variante($estado)])
            . ((bool) $donacion->getAttribute('excede_tope_individual')
                ? ' <span class="ml-1 text-xs text-amber-700">excede tope</span>' : '')],
        ['html' => $acciones],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Donaciones',
    'descripcion' => 'Una donacion solo cuenta para el tope legal cuando se confirma.',
]) ?>

<?php if ($tope !== null): ?>
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <?= $this->include('components/stat', ['titulo' => 'Tope individual', 'valor' => money($tope->getAttribute('tope_donaciones_individuales')), 'icono' => 'alerta']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Recaudado confirmado', 'valor' => money($tope->getAttribute('total_donaciones_actual')), 'detalle' => 'Usa el ' . $tope->getAttribute('porcentaje_tope_donaciones') . '% del tope', 'icono' => 'regalo']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Alertas', 'valor' => (bool) $tope->getAttribute('alerta_excedido') ? 'Tope excedido' : ((bool) $tope->getAttribute('alerta_80_porciento') ? 'Sobre el 80%' : 'Dentro del tope'), 'icono' => 'check']) ?>
    </div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', ['titulo' => 'Sin donaciones', 'texto' => 'Registra la primera donacion con el formulario de al lado.']) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [['titulo' => 'Donante'], ['titulo' => 'Fecha'], ['titulo' => 'Tipo'], ['titulo' => 'Monto', 'clase' => 'text-right'], ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right']],
                'filas' => $filas,
            ]) ?>
            <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => '/donaciones', 'query' => array_filter($filtros)]) ?>
        <?php endif; ?>
    </div>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Registrar donacion</h2>
        <form method="post" action="/donaciones" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'donante_id', 'etiqueta' => 'Donante', 'tipo' => 'select', 'requerido' => true, 'vacio' => 'Elige un donante', 'opciones' => $donantes, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'efectivo', 'texto' => 'Efectivo'], ['valor' => 'transferencia', 'texto' => 'Transferencia'], ['valor' => 'cheque', 'texto' => 'Cheque'], ['valor' => 'especie', 'texto' => 'En especie'], ['valor' => 'servicio', 'texto' => 'Servicio']]]) ?>
            <?= $this->include('components/campo', ['nombre' => 'monto', 'etiqueta' => 'Monto', 'tipo' => 'number', 'paso' => '0.01', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_donacion', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'valor_estimado_especie', 'etiqueta' => 'Valor estimado (especie)', 'tipo' => 'number', 'paso' => '0.01', 'ayuda' => 'Obligatorio si es en especie o servicio', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'descripcion_especie', 'etiqueta' => 'Descripcion de la especie', 'tipo' => 'textarea', 'filas' => 2, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'concepto', 'etiqueta' => 'Concepto', 'old' => $old, 'errores' => $errores]) ?>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Registrar</button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
