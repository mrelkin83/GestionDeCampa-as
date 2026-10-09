<?php
/**
 * Pagina no encontrada.
 *
 * @var App\Core\View $this
 */

$this->extend('layouts/auth');
$titulo = 'Pagina no encontrada';
$this->section('content');
?>
<div class="rounded-xl border border-gray-200 bg-white p-8 text-center">
    <p class="text-4xl font-bold text-primary-600">404</p>
    <h2 class="mt-2 text-lg font-semibold text-gray-900">Esa pagina no existe</h2>
    <p class="mt-1 text-sm text-gray-500">Puede que el enlace este viejo o que la direccion tenga una errata.</p>
    <a href="/dashboard" class="mt-6 inline-block rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
        Ir al tablero
    </a>
</div>
<?php $this->endSection(); ?>
