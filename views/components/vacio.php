<?php
/**
 * Estado vacio de una tabla o listado, con su accion sugerida.
 *
 * @var App\Core\View $this
 * @var string $titulo
 * @var string $texto
 * @var string|null $accionHref
 * @var string|null $accionTexto
 */
?>
<div class="rounded-lg border border-dashed border-gray-300 bg-white px-6 py-12 text-center">
    <div class="mx-auto mb-3 flex h-10 w-10 items-center justify-center rounded-full bg-gray-100 text-gray-400">
        <?= $this->include('components/icono', ['nombre' => 'buscar', 'clase' => 'h-5 w-5']) ?>
    </div>
    <h3 class="text-sm font-semibold text-gray-900"><?= $this->e($titulo) ?></h3>
    <p class="mx-auto mt-1 max-w-sm text-sm text-gray-500"><?= $this->e($texto) ?></p>
    <?php if (!empty($accionHref)): ?>
        <a href="<?= $this->e($accionHref) ?>"
           class="mt-4 inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
            <?= $this->include('components/icono', ['nombre' => 'mas', 'clase' => 'h-4 w-4']) ?>
            <?= $this->e($accionTexto ?? 'Crear') ?>
        </a>
    <?php endif; ?>
</div>
