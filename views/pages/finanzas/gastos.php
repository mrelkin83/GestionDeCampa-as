<?php
/**
 * Gastos de la campana, con su tope legal y el registro al lado.
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\Gasto>, meta: array<string, int>} $resultado
 * @var list<string> $categorias
 * @var App\Models\TopeLegal|null $tope
 * @var bool $puedeDirigir
 */

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $e): string => match ($e) {
    'aprobado' => 'exito',
    'rechazado' => 'error',
    'pagado' => 'info',
    'reportado_cne' => 'info',
    default => 'aviso',
};

$filas = [];

foreach ($resultado['data'] as $gasto) {
    $id = (int) $gasto->getKey();
    $estado = (string) $gasto->getAttribute('estado');
    $acciones = '—';

    if ($puedeDirigir && in_array($estado, ['pendiente', 'aprobado'], true)) {
        $botones = $estado === 'pendiente'
            ? '<button type="submit" name="accion" value="aprobar" class="text-green-700 hover:text-green-800">Aprobar</button>'
                . '<button type="submit" name="accion" value="rechazar" class="text-red-600 hover:text-red-700">Rechazar</button>'
            : '<button type="submit" name="accion" value="pagar" class="text-primary-600 hover:text-primary-700">Marcar pagado</button>';

        // Si aprobar deja el gasto por encima del tope, hace falta confirmar y dar un motivo (queda en la auditoria).
        $exceso = ($consumo['supera'] ?? false) && $estado === 'pendiente'
            ? '<label class="flex items-center gap-1 text-xs text-red-700"><input type="checkbox" name="confirmar_exceso" value="1" class="h-3.5 w-3.5 rounded border-gray-300"> Supera el tope: confirmo</label>'
                . '<input type="text" name="motivo_exceso" placeholder="Motivo (minimo 10 caracteres)" class="w-56 rounded border border-gray-300 px-2 py-1 text-xs">'
            : '';

        $acciones = '<form method="post" action="/gastos/' . $id . '/resolver" class="flex flex-wrap items-center justify-end gap-2">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">' . $exceso . $botones . '</form>';
    }

    $filas[] = [
        (string) $gasto->getAttribute('descripcion'),
        ucfirst(str_replace('_', ' ', (string) $gasto->getAttribute('categoria'))),
        (string) $gasto->getAttribute('fecha_gasto')?->format('d/m/Y'),
        money($gasto->getAttribute('monto')),
        ['html' => $this->include('components/badge', ['texto' => ucfirst(str_replace('_', ' ', $estado)), 'variante' => $variante($estado)])
            . ((bool) $gasto->getAttribute('requiere_validacion') ? ' <span class="ml-1 text-xs text-amber-700">revisar</span>' : '')],
        ['html' => $acciones],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Gastos',
    'descripcion' => 'Un gasto cuenta para el tope legal cuando se aprueba.',
]) ?>

<?php if (($consumo ?? null) !== null): ?>
    <?= $this->include('components/banda-tope', ['consumo' => $consumo, 'puedeConfigurar' => $usuario !== null && $usuario->hasPermission('finanzas.topes')]) ?>
<?php endif; ?>

<?php if ($tope !== null): ?>
    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <?= $this->include('components/stat', ['titulo' => 'Tope de gastos', 'valor' => money($tope->getAttribute('tope_gastos')), 'icono' => 'alerta']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Gastado aprobado', 'valor' => money($tope->getAttribute('total_gastos_actual')), 'detalle' => 'Usa el ' . $tope->getAttribute('porcentaje_tope_gastos') . '% del tope', 'icono' => 'billetera']) ?>
        <?= $this->include('components/stat', ['titulo' => 'Disponible', 'valor' => money(max(0, (float) $tope->getAttribute('tope_gastos') - (float) $tope->getAttribute('total_gastos_actual'))), 'icono' => 'check']) ?>
    </div>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', ['titulo' => 'Sin gastos', 'texto' => 'Registra el primer gasto con el formulario de al lado.']) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [['titulo' => 'Descripcion'], ['titulo' => 'Categoria'], ['titulo' => 'Fecha'], ['titulo' => 'Monto', 'clase' => 'text-right'], ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right']],
                'filas' => $filas,
            ]) ?>
            <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => '/gastos', 'query' => array_filter($filtros)]) ?>
        <?php endif; ?>
    </div>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Registrar gasto</h2>
        <form method="post" action="/gastos" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'categoria', 'etiqueta' => 'Categoria', 'tipo' => 'select', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'opciones' => array_map(static fn (string $c): array => ['valor' => $c, 'texto' => ucfirst(str_replace('_', ' ', $c))], $categorias)]) ?>
            <?= $this->include('components/campo', ['nombre' => 'descripcion', 'etiqueta' => 'Descripcion', 'tipo' => 'textarea', 'filas' => 2, 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'monto', 'etiqueta' => 'Monto', 'tipo' => 'number', 'paso' => '0.01', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_gasto', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'proveedor', 'etiqueta' => 'Proveedor', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'nit_proveedor', 'etiqueta' => 'NIT del proveedor', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'numero_factura', 'etiqueta' => 'Numero de factura', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'metodo_pago', 'etiqueta' => 'Metodo de pago', 'tipo' => 'select', 'vacio' => 'Sin especificar', 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'efectivo', 'texto' => 'Efectivo'], ['valor' => 'transferencia', 'texto' => 'Transferencia'], ['valor' => 'cheque', 'texto' => 'Cheque'], ['valor' => 'tarjeta', 'texto' => 'Tarjeta']]]) ?>
            <div class="rounded-lg border border-dashed border-gray-300 p-3">
                <p class="mb-2 text-xs text-gray-500">Solo si el gasto supera el tope de gastos: confirma y explica el motivo (queda en la auditoria).</p>
                <?= $this->include('components/campo', ['nombre' => 'confirmar_exceso', 'etiqueta' => 'Confirmacion', 'tipo' => 'checkbox', 'ayuda' => 'Confirmo que este gasto supera el tope', 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'motivo_exceso', 'etiqueta' => 'Motivo', 'tipo' => 'textarea', 'filas' => 2, 'old' => $old, 'errores' => $errores]) ?>
            </div>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Registrar</button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
