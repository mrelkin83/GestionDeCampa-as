<?php
/**
 * Baja del titular desde el enlace de un correo (publica; la firma del enlace es la autenticacion).
 *
 * @var App\Core\View $this
 * @var string $estado confirmar | hecho | invalido
 * @var string $token
 * @var string|null $nombre
 */

$this->extend('layouts/auth');
$titulo = 'Darme de baja - Plataforma Electoral';
$this->section('content');
?>
<div class="rounded-xl border border-gray-200 bg-white p-6 shadow-sm">
    <?php if ($estado === 'confirmar'): ?>
        <h2 class="mb-1 text-lg font-semibold text-gray-900">Darme de baja</h2>
        <p class="mb-6 text-sm text-gray-600">
            <?= $this->e(($nombre ?? '') !== '' ? $nombre . ', ' : '') ?>si confirmas, dejaremos de enviarte mensajes de la campana por correo, SMS y WhatsApp.
            Puedes volver a autorizarlos cuando quieras comunicandote con la campana.
        </p>
        <form method="post" action="/baja/<?= $this->e($token) ?>">
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
                Confirmar mi baja
            </button>
        </form>
    <?php elseif ($estado === 'hecho'): ?>
        <h2 class="mb-1 text-lg font-semibold text-gray-900">Listo, quedaste dado de baja</h2>
        <p class="text-sm text-gray-600">No volveremos a escribirte desde la campana. Gracias por avisarnos.</p>
    <?php else: ?>
        <h2 class="mb-1 text-lg font-semibold text-gray-900">Enlace no valido</h2>
        <p class="text-sm text-gray-600">Este enlace de baja no es valido o ya vencio. Comunicate con la campana para pedir tu baja.</p>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
