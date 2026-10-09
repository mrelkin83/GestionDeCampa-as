<?php
/**
 * Etiqueta de estado. Los colores por estado son los mismos que usaba el
 * componente Badge de la interfaz anterior.
 *
 * @var App\Core\View $this
 * @var string $texto
 * @var string $variante exito|error|aviso|info|neutro
 */

$estilos = [
    'exito' => 'bg-green-100 text-green-800',
    'error' => 'bg-red-100 text-red-800',
    'aviso' => 'bg-amber-100 text-amber-800',
    'info' => 'bg-blue-100 text-blue-800',
    'neutro' => 'bg-gray-100 text-gray-700',
];
?>
<span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-medium <?= $estilos[$variante ?? 'neutro'] ?? $estilos['neutro'] ?>">
    <?= $this->e($texto) ?>
</span>
