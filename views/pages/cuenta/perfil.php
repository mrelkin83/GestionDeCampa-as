<?php
/**
 * Perfil del usuario.
 *
 * @var App\Core\View $this
 * @var App\Core\Model|null $usuario
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', ['titulo' => 'Mi perfil']) ?>

<div class="grid max-w-4xl gap-6 lg:grid-cols-2">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Datos</h2>
        <form method="post" action="/perfil" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'first_name', 'etiqueta' => 'Nombre', 'requerido' => true, 'valor' => $usuario?->getAttribute('first_name'), 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'last_name', 'etiqueta' => 'Apellido', 'requerido' => true, 'valor' => $usuario?->getAttribute('last_name'), 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'phone', 'etiqueta' => 'Telefono', 'valor' => $usuario?->getAttribute('phone'), 'old' => $old, 'errores' => $errores]) ?>
            <p class="text-xs text-gray-500">El correo y el rol los cambia la direccion de campana.</p>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar</button>
        </form>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Contrasena</h2>
        <form method="post" action="/perfil/clave" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'password_actual', 'etiqueta' => 'Contrasena actual', 'tipo' => 'password', 'requerido' => true, 'old' => [], 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'password', 'etiqueta' => 'Contrasena nueva', 'tipo' => 'password', 'requerido' => true, 'ayuda' => 'Minimo ocho caracteres', 'old' => [], 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'password_confirmation', 'etiqueta' => 'Repite la nueva', 'tipo' => 'password', 'requerido' => true, 'old' => [], 'errores' => $errores]) ?>
            <button type="submit" class="w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Cambiar contrasena</button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
