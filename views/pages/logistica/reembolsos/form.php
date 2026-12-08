<?php
/**
 * Formulario de reembolso de movilizacion (alta y edicion). Valor en pesos colombianos.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $registro
 * @var array<string, mixed> $prefill
 * @var string $base
 * @var list<array{valor: string, texto: string}> $conceptos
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
    'titulo' => $editando ? 'Editar reembolso' : 'Registrar reembolso de movilizacion',
    'descripcion' => 'Pago a un conductor o propietario por alquiler del dia, un viaje, un peaje o un viatico. Al aprobarlo pasa a Gastos.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">A quien se le paga</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'beneficiario_nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('beneficiario_nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'beneficiario_documento', 'etiqueta' => 'Documento (cedula o NIT)', 'old' => $old, 'errores' => $errores, 'valor' => $v('beneficiario_documento')]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Concepto y valor</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'concepto', 'etiqueta' => 'Concepto', 'tipo' => 'select', 'requerido' => true, 'opciones' => $conceptos, 'old' => $old, 'errores' => $errores, 'valor' => $v('concepto', 'viaje')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $fecha]) ?>
            <?= $this->include('components/campo', ['nombre' => 'valor', 'etiqueta' => 'Valor (COP)', 'tipo' => 'number', 'paso' => '1', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('valor'), 'ayuda' => 'Si el vehiculo es alquilado y aqui registras su "alquiler por dia", el costo del dia del vehiculo no se cuenta otra vez en el resumen.']) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Relacionado con (opcional)</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'vehiculo_id', 'etiqueta' => 'Vehiculo', 'tipo' => 'select', 'vacio' => 'Ninguno', 'opciones' => $vehiculos, 'old' => $old, 'errores' => $errores, 'valor' => $v('vehiculo_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'conductor_id', 'etiqueta' => 'Conductor', 'tipo' => 'select', 'vacio' => 'Ninguno', 'opciones' => $conductores, 'old' => $old, 'errores' => $errores, 'valor' => $v('conductor_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'ruta_id', 'etiqueta' => 'Ruta', 'tipo' => 'select', 'vacio' => 'Ninguna', 'opciones' => $rutas, 'old' => $old, 'errores' => $errores, 'valor' => $v('ruta_id'), 'ayuda' => 'Si eliges vehiculo y ruta, la ruta debe ser de ese vehiculo.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Registrar reembolso' ?></button>
        <a href="<?= $this->e($base) ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
