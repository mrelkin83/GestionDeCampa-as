<?php
/**
 * Formulario de carga de combustible (alta y edicion). Unidad: galones; valor en pesos colombianos.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $registro
 * @var array<string, mixed> $prefill
 * @var string $base
 * @var list<array{valor: string, texto: string}> $vehiculos
 * @var list<array{valor: string, texto: string}> $conductores
 * @var list<array{valor: string, texto: string}> $rutas
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $registro !== null;
$accion = $editando ? $base . '/' . (int) $registro['id'] : $base;
$v = static fn (string $campo, mixed $porDefecto = ''): mixed => $registro[$campo] ?? $prefill[$campo] ?? $porDefecto;
$fecha = substr((string) $v('fecha', \App\Core\Dates::today()), 0, 10);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar carga de combustible' : 'Registrar carga de combustible',
    'descripcion' => 'Los galones y el valor salen del recibo de la estacion. Conserva el recibo fisico: en esta version no se adjunta la foto.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Vehiculo y ruta</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'vehiculo_id', 'etiqueta' => 'Vehiculo', 'tipo' => 'select', 'requerido' => true, 'vacio' => 'Elige un vehiculo', 'opciones' => $vehiculos, 'old' => $old, 'errores' => $errores, 'valor' => $v('vehiculo_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'conductor_id', 'etiqueta' => 'Conductor', 'tipo' => 'select', 'vacio' => 'Sin conductor', 'opciones' => $conductores, 'old' => $old, 'errores' => $errores, 'valor' => $v('conductor_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'ruta_id', 'etiqueta' => 'Ruta (si aplica)', 'tipo' => 'select', 'vacio' => 'Sin ruta', 'opciones' => $rutas, 'old' => $old, 'errores' => $errores, 'valor' => $v('ruta_id'), 'ayuda' => 'La ruta debe ser del mismo vehiculo.', 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Recibo de la estacion</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'fecha', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $fecha]) ?>
            <?= $this->include('components/campo', ['nombre' => 'estacion', 'etiqueta' => 'Estacion de servicio', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('estacion')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'galones', 'etiqueta' => 'Galones', 'tipo' => 'number', 'paso' => '0.01', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('galones')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'valor', 'etiqueta' => 'Valor pagado (COP)', 'tipo' => 'number', 'paso' => '1', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('valor')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'numero_recibo', 'etiqueta' => 'Numero del recibo', 'old' => $old, 'errores' => $errores, 'valor' => $v('numero_recibo'), 'ayuda' => 'No se puede repetir en la misma estacion.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'kilometraje', 'etiqueta' => 'Kilometraje del vehiculo', 'tipo' => 'number', 'paso' => '1', 'old' => $old, 'errores' => $errores, 'valor' => $v('kilometraje')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Registrar carga' ?></button>
        <a href="<?= $this->e($base) ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
