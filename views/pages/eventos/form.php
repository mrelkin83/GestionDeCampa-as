<?php
/**
 * Formulario de evento.
 *
 * @var App\Core\View $this
 * @var list<string> $tipos
 * @var list<array{valor: string, texto: string}> $municipios
 */

$this->extend('layouts/app');
$this->section('content');

$opcionesTipo = array_map(static fn (string $t): array => [
    'valor' => $t, 'texto' => ucfirst(str_replace('_', ' ', $t)),
], $tipos);
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Nuevo evento',
    'descripcion' => 'El token del codigo QR para el check-in se genera solo al crear el evento.',
]) ?>

<form method="post" action="/eventos" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre del evento', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'opciones' => $opcionesTipo, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_inicio', 'etiqueta' => 'Inicio', 'tipo' => 'datetime-local', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_fin', 'etiqueta' => 'Fin', 'tipo' => 'datetime-local', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'municipio_id', 'etiqueta' => 'Municipio', 'tipo' => 'select', 'vacio' => 'Sin especificar', 'opciones' => $municipios, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'ubicacion_nombre', 'etiqueta' => 'Lugar', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'direccion', 'etiqueta' => 'Direccion', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'capacidad_maxima', 'etiqueta' => 'Capacidad maxima', 'tipo' => 'number', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'meta_asistentes', 'etiqueta' => 'Meta de asistentes', 'tipo' => 'number', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'presupuesto_estimado', 'etiqueta' => 'Presupuesto estimado', 'tipo' => 'number', 'paso' => '0.01', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'descripcion', 'etiqueta' => 'Descripcion', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">Crear evento</button>
        <a href="/eventos" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
