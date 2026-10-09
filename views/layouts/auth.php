<?php
/**
 * Layout de las pantallas sin sesion: entrada y errores.
 *
 * @var App\Core\View $this
 * @var list<array{tipo: string, mensaje: string}> $flash
 */
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e($titulo ?? 'Plataforma Electoral') ?></title>
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="min-h-screen bg-gray-50 text-gray-900 antialiased">
    <main class="flex min-h-screen items-center justify-center px-4 py-12">
        <div class="w-full max-w-md">
            <div class="mb-8 text-center">
                <div class="mx-auto mb-4 flex h-12 w-12 items-center justify-center rounded-xl bg-primary-600 text-xl font-bold text-white">PE</div>
                <h1 class="text-2xl font-bold text-gray-900">Plataforma Electoral</h1>
                <p class="mt-1 text-sm text-gray-500">Gestion de campanas politicas</p>
            </div>

            <?= $this->include('components/alertas', ['flash' => $flash ?? []]) ?>

            <?= $this->yieldSection('content') ?>

            <p class="mt-8 text-center text-xs text-gray-400">
                Colombia &middot; Datos protegidos por la Ley 1581 de 2012
            </p>
        </div>
    </main>
</body>
</html>
