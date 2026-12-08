<?php
/**
 * Contrasena temporal: se muestra UNA sola vez, en la respuesta del POST (no se guarda en ningun sitio).
 *
 * @var App\Core\View $this
 * @var App\Models\User $usuarioClave
 * @var string $temporal
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', ['titulo' => $titulo]) ?>

<section class="max-w-xl rounded-lg border border-amber-300 bg-amber-50 p-6">
    <p class="text-sm text-amber-900">
        Contrasena temporal de <strong><?= $this->e($usuarioClave->getAttribute('full_name')) ?></strong>
        (<?= $this->e($usuarioClave->getAttribute('email')) ?>):
    </p>
    <p class="my-4 select-all rounded-lg border border-amber-400 bg-white px-4 py-3 text-center font-mono text-xl tracking-wider text-gray-900"
       data-clave-temporal><?= $this->e($temporal) ?></p>
    <ul class="list-disc space-y-1 pl-5 text-sm text-amber-900">
        <li>Es la unica vez que se muestra: no se guarda ni se puede consultar despues. Si se pierde, se restablece otra.</li>
        <li>Entregala por un canal privado. Al entrar, la persona debera cambiarla.</li>
        <li>Sus sesiones anteriores ya se cerraron.</li>
    </ul>
    <a href="/ajustes/usuarios" class="mt-5 inline-block rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Volver a usuarios</a>
</section>
<?php $this->endSection(); ?>
