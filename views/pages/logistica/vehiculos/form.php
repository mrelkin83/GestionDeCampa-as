<?php
/**
 * Formulario de vehiculo (alta y edicion).
 *
 * @var App\Core\View $this
 * @var App\Models\Vehiculo|null $registro
 * @var string $base
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $registro !== null;
$accion = $editando ? $base . '/' . $registro->getKey() : $base;
$v = static fn (string $campo) => $registro?->getAttribute($campo) ?? '';
$opciones = static fn (array $valores): array => array_map(
    static fn (string $x): array => ['valor' => $x, 'texto' => ucfirst($x)],
    $valores
);
$fechaDe = static fn (string $campo): string => $registro === null || $registro->getAttribute($campo) === null ? '' : substr((string) $registro->getAttribute($campo), 0, 10);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar vehiculo' : 'Nuevo vehiculo',
    'descripcion' => 'La placa se guarda en mayusculas y sin espacios, y no se puede repetir dentro de la campana.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Vehiculo</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'placa', 'etiqueta' => 'Placa', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('placa')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'opciones' => $opciones(App\Services\Logistica\VehiculoService::TIPOS), 'old' => $old, 'errores' => $errores, 'valor' => $v('tipo')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'capacidad_pasajeros', 'etiqueta' => 'Cupos para pasajeros', 'tipo' => 'number', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('capacidad_pasajeros') ?: 4, 'ayuda' => 'Sin contar al conductor.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'tenencia', 'etiqueta' => 'El vehiculo es', 'tipo' => 'select', 'requerido' => true, 'opciones' => $opciones(App\Services\Logistica\VehiculoService::TENENCIAS), 'old' => $old, 'errores' => $errores, 'valor' => $v('tenencia')]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Propietario y costo</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'propietario_nombre', 'etiqueta' => 'Nombre del propietario', 'old' => $old, 'errores' => $errores, 'valor' => $v('propietario_nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'propietario_telefono', 'etiqueta' => 'Telefono del propietario', 'old' => $old, 'errores' => $errores, 'valor' => $v('propietario_telefono')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'costo_dia', 'etiqueta' => 'Costo del dia (si lo hay)', 'tipo' => 'number', 'paso' => '0.01', 'old' => $old, 'errores' => $errores, 'valor' => $v('costo_dia'), 'ayuda' => 'Todo transporte que se pague debe registrarse tambien como gasto de campana.']) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Documentos</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'soat_vence', 'etiqueta' => 'El SOAT vence', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $fechaDe('soat_vence')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'tecnomecanica_vence', 'etiqueta' => 'La tecnomecanica vence', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $fechaDe('tecnomecanica_vence')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            <?= $editando ? 'Guardar cambios' : 'Crear vehiculo' ?>
        </button>
        <a href="<?= $this->e($base) ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>

<?php if (isset($costos)): ?>
    <div class="max-w-3xl">
        <?= $this->include('pages/logistica/costos/ficha-costos', ['costos' => $costos, 'enlace' => ['vehiculo_id' => (int) $registro->getKey()], 'puedeGestionar' => true]) ?>
    </div>
<?php endif; ?>
<?php $this->endSection(); ?>
