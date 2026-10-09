<?php
/**
 * Cuenta del testigo.
 *
 * @var App\Core\View $this
 */

$this->extend('layouts/testigos');
$this->section('content');
?>
<div class="rounded-xl border border-gray-200 bg-white p-5">
    <p class="text-xs uppercase tracking-wide text-gray-500">Sesion</p>
    <p data-usuario class="mt-1 text-base font-medium text-gray-900">&nbsp;</p>

    <p class="mt-4 text-xs text-gray-500">
        Actas sin enviar: <span data-pendientes-contador class="font-medium text-gray-900">0</span>
    </p>

    <button type="button" data-salir
            class="mt-5 w-full rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-base font-medium text-red-700">
        Salir
    </button>

    <p class="mt-4 text-xs text-gray-500">
        Al salir se borra el token del dispositivo. Las actas que esten en la
        cola se quedan guardadas: vuelve a entrar y se envian.
    </p>
</div>
<?php $this->endSection(); ?>
