<?php
/**
 * El usuario no existe o no esta dentro de lo que el actor puede administrar.
 *
 * @var App\Core\View $this
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', ['titulo' => 'Sin acceso']) ?>
<div class="max-w-xl rounded-lg border border-red-200 bg-red-50 p-5 text-sm text-red-800">
    Ese usuario no existe o no pertenece a tus campanas. Solo puedes administrar usuarios de tus campanas y con
    permisos iguales o menores a los tuyos.
    <a href="/ajustes/usuarios" class="mt-3 block font-medium underline">Volver a usuarios</a>
</div>
<?php $this->endSection(); ?>
