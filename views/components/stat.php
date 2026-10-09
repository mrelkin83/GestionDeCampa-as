<?php
/**
 * Tarjeta de indicador. Equivale al StatCard del tablero anterior.
 *
 * @var App\Core\View $this
 * @var string $titulo
 * @var string $valor
 * @var string|null $detalle
 * @var string|null $icono
 */
?>
<div class="rounded-lg border border-gray-200 bg-white p-5">
    <div class="flex items-start justify-between">
        <div>
            <p class="text-sm font-medium text-gray-500"><?= $this->e($titulo) ?></p>
            <p class="mt-2 text-2xl font-semibold text-gray-900"><?= $this->e($valor) ?></p>
            <?php if (!empty($detalle)): ?>
                <p class="mt-1 text-xs text-gray-500"><?= $this->e($detalle) ?></p>
            <?php endif; ?>
        </div>
        <?php if (!empty($icono)): ?>
            <span class="flex h-10 w-10 items-center justify-center rounded-lg bg-primary-50 text-primary-600">
                <?= $this->include('components/icono', ['nombre' => $icono, 'clase' => 'h-5 w-5']) ?>
            </span>
        <?php endif; ?>
    </div>
</div>
