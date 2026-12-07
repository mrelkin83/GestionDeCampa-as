<?php
/**
 * Mis mesas: lo primero que ve un testigo al abrir la aplicacion.
 *
 * @var App\Core\View $this
 */

$this->extend('layouts/testigos');
$this->section('content');
?>
<p class="mb-3 text-sm text-gray-600">
    Mesas de tu puesto asignado. Toca "Capturar" para registrar un acta.
</p>

<div data-llegadas class="mb-3 space-y-2"></div>

<ul data-mesas class="overflow-hidden rounded-xl border border-gray-200 bg-white">
    <li class="px-4 py-8 text-center text-sm text-gray-500">Cargando mesas...</li>
</ul>
<?php $this->endSection(); ?>
