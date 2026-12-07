<?php
/**
 * Alta de un testigo. La clave inicial la genera el sistema y se muestra una sola vez.
 *
 * @var App\Core\View $this
 * @var list<string> $estados
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Nuevo testigo',
    'descripcion' => 'La cedula es unica por campana. El testigo entra a la aplicacion con su cedula y una clave que se genera aqui.',
]) ?>

<form method="post" action="/gestion/testigos" class="space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-3">
            <?= $this->include('components/campo', ['nombre' => 'cedula', 'etiqueta' => 'Cedula', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'nombres', 'etiqueta' => 'Nombres', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'apellidos', 'etiqueta' => 'Apellidos', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'telefono', 'etiqueta' => 'Telefono', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'email', 'etiqueta' => 'Correo (opcional)', 'tipo' => 'email', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'estado', 'etiqueta' => 'Estado', 'tipo' => 'select', 'old' => $old, 'errores' => $errores,
                'opciones' => array_map(static fn (string $e): array => ['valor' => $e, 'texto' => ucfirst($e)], $estados),
            ]) ?>
            <?= $this->include('components/campo', ['nombre' => 'observaciones', 'etiqueta' => 'Observaciones', 'tipo' => 'textarea', 'ancho' => 'sm:col-span-3', 'old' => $old, 'errores' => $errores]) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Registrar testigo</button>
        <a href="/gestion/testigos" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
