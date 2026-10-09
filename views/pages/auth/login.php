<?php
/**
 * Pantalla de entrada.
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 */

$this->extend('layouts/auth');
$titulo = 'Entrar - Plataforma Electoral';
$this->section('content');
?>
<form method="post" action="/login" class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <h2 class="mb-1 text-lg font-semibold text-gray-900">Entrar</h2>
    <p class="mb-6 text-sm text-gray-500">Usa el correo con el que te registro la direccion de campana.</p>

    <div class="space-y-4">
        <?= $this->include('components/campo', [
            'nombre' => 'email',
            'etiqueta' => 'Correo electronico',
            'tipo' => 'email',
            'requerido' => true,
            'old' => $old,
            'errores' => $errores,
        ]) ?>

        <?= $this->include('components/campo', [
            'nombre' => 'password',
            'etiqueta' => 'Contrasena',
            'tipo' => 'password',
            'requerido' => true,
            'old' => [],
            'errores' => $errores,
        ]) ?>
    </div>

    <button type="submit"
            class="mt-6 w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
        Entrar
    </button>

    <p class="mt-4 text-center text-xs text-gray-500">
        Tras cinco intentos fallidos en un minuto la entrada se bloquea temporalmente.
    </p>
</form>
<?php $this->endSection(); ?>
