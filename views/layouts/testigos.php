<?php
/**
 * Layout de la PWA de testigos.
 *
 * Pensado para un telefono con una mano: navegacion abajo, objetivos
 * grandes y el estado de la red siempre visible, que es el dato que mas
 * importa en un puesto de votacion.
 *
 * @var App\Core\View $this
 * @var string $vista
 * @var string $version
 */

$navegacion = [
    '' => ['texto' => 'Mesas', 'icono' => 'tablero'],
    'acta' => ['texto' => 'Acta', 'icono' => 'editar'],
    'novedades' => ['texto' => 'Novedades', 'icono' => 'bandera'],
    'pendientes' => ['texto' => 'Pendientes', 'icono' => 'alerta'],
    'perfil' => ['texto' => 'Cuenta', 'icono' => 'usuarios'],
];
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#2563eb">
    <title><?= $this->e($titulo ?? 'Testigos Electorales') ?></title>
    <link rel="manifest" href="/testigos/manifest.webmanifest">
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="min-h-screen bg-gray-50 pb-20 text-gray-900 antialiased" data-calidad-foto="<?= $this->e((string) json_encode(\App\Services\E14\CalidadFotoActa::umbrales())) ?>">

<header class="sticky top-0 z-10 border-b border-gray-200 bg-white">
    <div class="flex h-14 items-center justify-between px-4">
        <div class="flex items-center gap-2">
            <span class="flex h-8 w-8 items-center justify-center rounded-lg bg-primary-600 text-xs font-bold text-white">PE</span>
            <span class="font-semibold"><?= $this->e($titulo ?? 'Testigos') ?></span>
        </div>
        <span data-red class="rounded-full bg-gray-100 px-2 py-0.5 text-xs text-gray-600">&nbsp;</span>
    </div>
</header>

<main class="px-4 py-4">
    <p data-datos-cache class="mb-3 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>

    <div data-sin-sesion class="hidden">
        <?= $this->include('pages/testigos/entrada') ?>
    </div>

    <div data-si-sesion data-requiere-sesion>
        <?= $this->yieldSection('content') ?>
    </div>

    <p data-aviso class="hidden"></p>
</main>

<nav class="fixed bottom-0 left-0 right-0 z-10 border-t border-gray-200 bg-white" data-si-sesion>
    <ul class="grid grid-cols-5">
        <?php foreach ($navegacion as $clave => $item): ?>
            <?php $activo = $vista === $clave; ?>
            <li>
                <a href="/testigos/<?= $this->e($clave) ?>"
                   class="flex flex-col items-center gap-1 py-2 text-xs <?= $activo ? 'text-primary-700' : 'text-gray-500' ?>">
                    <?= $this->include('components/icono', [
                        'nombre' => $item['icono'],
                        'clase' => 'h-5 w-5 ' . ($activo ? 'text-primary-600' : 'text-gray-400'),
                    ]) ?>
                    <span><?= $this->e($item['texto']) ?></span>
                    <?php if ($clave === 'pendientes'): ?>
                        <span data-pendientes-contador class="sr-only">0</span>
                    <?php endif; ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>
</nav>

<script src="<?= asset('assets/js/testigos-cola.js') ?>" defer></script>
<script src="<?= asset('assets/js/testigos-cargos.js') ?>" defer></script>
<script src="<?= asset('assets/js/testigos-listas.js') ?>" defer></script>
<script src="<?= asset('assets/js/testigos-calidad-foto.js') ?>" defer></script>
<script src="<?= asset('assets/js/testigos.js') ?>?v=<?= $this->e($version) ?>" defer></script>
</body>
</html>
