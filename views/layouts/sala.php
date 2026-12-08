<?php
/**
 * Layout de la sala de situacion: pantalla completa, fondo oscuro, sin menu lateral (se proyecta).
 *
 * @var App\Core\View $this
 */
?><!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= $this->e($titulo ?? 'Sala de situación') ?></title>
    <link rel="stylesheet" href="<?= asset('assets/css/app.css') ?>">
</head>
<body class="min-h-screen bg-black text-white antialiased">
    <?= $this->yieldSection('content') ?>
    <?= $this->yieldSection('scripts') ?>
</body>
</html>
