<?php
/**
 * Encabezado de pagina: titulo, descripcion y accion principal.
 *
 * @var App\Core\View $this
 * @var string $titulo
 * @var string|null $descripcion
 * @var string|null $accionHref
 * @var string|null $accionTexto
 */
?>
<div class="mb-6 flex flex-wrap items-start justify-between gap-4">
    <div>
        <h1 class="text-2xl font-semibold text-gray-900"><?= $this->e($titulo) ?></h1>
        <?php if (!empty($descripcion)): ?>
            <p class="mt-1 text-sm text-gray-500"><?= $this->e($descripcion) ?></p>
        <?php endif; ?>
    </div>
    <?php if (!empty($accionHref)): ?>
        <a href="<?= $this->e($accionHref) ?>"
           class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
            <?= $this->include('components/icono', ['nombre' => 'mas', 'clase' => 'h-4 w-4']) ?>
            <?= $this->e($accionTexto ?? 'Crear') ?>
        </a>
    <?php endif; ?>
</div>
