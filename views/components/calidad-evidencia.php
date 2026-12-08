<?php
/**
 * Calidad de la foto de una novedad (incidencia o reclamacion): nivel y motivos medidos por
 * el servidor y declarados por la app del testigo. Es un indicio para quien revisa; no bloquea.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $calidad {servidor, cliente, mala} de NovedadService::evidencias()
 */

use App\Services\E14\CalidadFotoActa;

$calidad = $calidad ?? null;

if (!is_array($calidad)) {
    ?><p class="mt-1 text-xs text-gray-400">Calidad: sin análisis</p><?php

    return;
}

$servidor = is_array($calidad['servidor'] ?? null) ? $calidad['servidor'] : null;
$cliente = is_array($calidad['cliente'] ?? null) ? $calidad['cliente'] : null;
$nivelTexto = ['ok' => 'buena', 'aviso' => 'mejorable', 'mala' => 'mala'];
$nivelVariante = ['ok' => 'exito', 'aviso' => 'aviso', 'mala' => 'error'];
$nivel = (string) ($servidor['nivel'] ?? $cliente['nivel'] ?? '');
$motivos = array_map(
    static fn ($m): string => CalidadFotoActa::textoMotivo((string) $m),
    (array) ($servidor['motivos'] ?? $cliente['motivos'] ?? [])
);
$forzada = ($cliente['forzada'] ?? false) === true;
?>
<div class="mt-1 space-y-1 text-xs text-gray-600" data-calidad-evidencia>
    <?php if ($nivel !== ''): ?>
        <?= $this->include('components/badge', ['texto' => 'Calidad ' . ($nivelTexto[$nivel] ?? $nivel), 'variante' => $nivelVariante[$nivel] ?? 'neutro']) ?>
    <?php endif; ?>
    <?php if ($motivos !== []): ?>
        <p>Motivos: <?= $this->e(implode(', ', $motivos)) ?></p>
    <?php endif; ?>
    <?php if ($forzada): ?>
        <p class="font-medium text-red-700">El testigo la envió por excepción tras <?= (int) ($cliente['intentos'] ?? 3) ?> rechazos de la app.</p>
    <?php endif; ?>
</div>
