<?php
/**
 * Mensajes de un solo uso. Los colores siguen el mismo criterio que los
 * avisos del frontend anterior: verde para lo que salio bien, rojo para
 * lo que fallo, ambar para lo que exige atencion.
 *
 * @var App\Core\View $this
 * @var list<array{tipo: string, mensaje: string}> $flash
 */

$estilos = [
    'exito' => 'border-green-200 bg-green-50 text-green-800',
    'error' => 'border-red-200 bg-red-50 text-red-800',
    'aviso' => 'border-amber-200 bg-amber-50 text-amber-800',
];
?>
<?php foreach ($flash as $mensaje): ?>
    <div class="mb-4 rounded-lg border px-4 py-3 text-sm <?= $estilos[$mensaje['tipo']] ?? $estilos['aviso'] ?>" role="alert">
        <?= $this->e($mensaje['mensaje']) ?>
    </div>
<?php endforeach; ?>
