<?php
/**
 * Paginador. Conserva los parametros de la consulta actual al cambiar de
 * pagina, de modo que los filtros no se pierden al navegar.
 *
 * @var App\Core\View $this
 * @var array<string, int> $meta
 * @var string $ruta
 * @var array<string, mixed> $query
 */

$pagina = (int) ($meta['current_page'] ?? 1);
$ultima = (int) ($meta['last_page'] ?? 1);

$enlace = static function (int $destino) use ($ruta, $query): string {
    $query['page'] = $destino;

    return $ruta . '?' . http_build_query($query);
};
?>
<?php if ($ultima > 1): ?>
    <nav class="mt-4 flex items-center justify-between border-t border-gray-200 pt-4" aria-label="Paginacion">
        <p class="text-sm text-gray-500">
            <?= (int) ($meta['from'] ?? 0) ?>&ndash;<?= (int) ($meta['to'] ?? 0) ?>
            de <?= (int) ($meta['total'] ?? 0) ?>
        </p>
        <div class="flex gap-2">
            <?php if ($pagina > 1): ?>
                <a href="<?= $this->e($enlace($pagina - 1)) ?>"
                   class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Anterior</a>
            <?php endif; ?>
            <span class="rounded-lg bg-gray-100 px-3 py-1.5 text-sm text-gray-600">
                Pagina <?= $pagina ?> de <?= $ultima ?>
            </span>
            <?php if ($pagina < $ultima): ?>
                <a href="<?= $this->e($enlace($pagina + 1)) ?>"
                   class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Siguiente</a>
            <?php endif; ?>
        </div>
    </nav>
<?php endif; ?>
