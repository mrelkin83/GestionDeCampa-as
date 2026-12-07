<?php
/**
 * Actas guardadas en el dispositivo que todavia no salieron.
 *
 * @var App\Core\View $this
 */

$this->extend('layouts/testigos');
$this->section('content');
?>
<div class="mb-4 rounded-xl border border-gray-200 bg-white p-4">
    <p class="text-sm text-gray-600">
        Las actas se guardan en el telefono antes de enviarse. Si no hay red,
        esperan aqui y salen solas cuando vuelva, incluso con la app cerrada
        en los celulares que lo permiten.
    </p>
    <button type="button" data-sincronizar
            class="mt-3 w-full rounded-lg bg-primary-600 px-4 py-3 text-base font-medium text-white disabled:opacity-60">
        Enviar ahora
    </button>
</div>

<div data-avisos-lista class="mb-4 space-y-2"></div>

<ul data-pendientes-lista class="overflow-hidden rounded-xl border border-gray-200 bg-white">
    <li class="px-4 py-8 text-center text-sm text-gray-500">Revisando la cola...</li>
</ul>
<?php $this->endSection(); ?>
