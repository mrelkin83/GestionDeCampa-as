<?php
/**
 * Banda de control del tope de gastos (Finanzas, Gastos, Topes).
 *
 * Verde/gris por debajo del 80 %, amarilla desde el 80 %, naranja desde el 90 %, roja al llegar al 100 %
 * o superarlo. Sin tope configurado avisa "Tope no configurado" (no asume cero ni infinito).
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $consumo resultado de ControlTopesService::consumoGastos()/evaluarAprobacion()
 * @var bool|null $puedeConfigurar si se muestra el enlace a /finanzas/topes
 */

use App\Services\Finanzas\ControlTopesService as Tope;

$nivel = (string) ($consumo['nivel'] ?? Tope::NIVEL_SIN_TOPE);

$estilos = [
    Tope::NIVEL_SIN_TOPE => 'border-amber-300 bg-amber-50 text-amber-900',
    Tope::NIVEL_NORMAL => 'border-green-200 bg-green-50 text-green-900',
    Tope::NIVEL_AVISO => 'border-yellow-300 bg-yellow-50 text-yellow-900',
    Tope::NIVEL_CRITICO => 'border-orange-300 bg-orange-50 text-orange-900',
    Tope::NIVEL_TOPE => 'border-red-300 bg-red-50 text-red-900',
    Tope::NIVEL_EXCEDIDO => 'border-red-400 bg-red-100 text-red-900',
];

$titulos = [
    Tope::NIVEL_SIN_TOPE => 'Tope no configurado',
    Tope::NIVEL_NORMAL => 'Gasto dentro del tope',
    Tope::NIVEL_AVISO => 'Atencion: mas del 80 % del tope de gastos',
    Tope::NIVEL_CRITICO => 'Alerta: mas del 90 % del tope de gastos',
    Tope::NIVEL_TOPE => 'Tope de gastos alcanzado',
    Tope::NIVEL_EXCEDIDO => 'Tope de gastos superado',
];
?>
<div class="mb-6 rounded-lg border px-4 py-3 text-sm <?= $estilos[$nivel] ?? $estilos[Tope::NIVEL_NORMAL] ?>" role="status" data-banda-tope="<?= $this->e($nivel) ?>">
    <p class="font-semibold"><?= $this->e($titulos[$nivel] ?? $titulos[Tope::NIVEL_NORMAL]) ?></p>
    <?php if (!($consumo['configurado'] ?? false)): ?>
        <p class="mt-1">
            Todavia no se definio el tope de gastos de la campana, asi que el sistema no puede avisar cuando se acerque.
            <?php if (!empty($puedeConfigurar)): ?><a href="/finanzas/topes" class="font-medium underline">Definirlo en Finanzas &gt; Topes</a>.<?php endif; ?>
        </p>
        <p class="mt-1 text-xs">Ejecutado: <?= $this->e(money($consumo['ejecutado'] ?? 0)) ?> &middot; Comprometido (pendiente): <?= $this->e(money($consumo['comprometido'] ?? 0)) ?></p>
    <?php else: ?>
        <p class="mt-1">
            Ejecutado <strong><?= $this->e(money($consumo['ejecutado'])) ?></strong>
            + comprometido <strong><?= $this->e(money($consumo['comprometido'])) ?></strong>
            = <strong><?= $this->e(money($consumo['total'])) ?></strong>
            de <?= $this->e(money($consumo['tope'])) ?>
            (<strong><?= $this->e(number_format((float) $consumo['porcentaje'], 2, ',', '.')) ?> %</strong>).
            Saldo: <?= $this->e(money($consumo['saldo'])) ?>.
        </p>
        <progress class="mt-2 block h-2 w-full" max="100" value="<?= $this->e((string) min(100, (float) $consumo['porcentaje'])) ?>"></progress>
        <?php if (($consumo['proyeccion']['supera_tope_proyectado'] ?? false) === true): ?>
            <p class="mt-2 text-xs">Al ritmo actual (<?= $this->e(money($consumo['proyeccion']['ritmo_diario'])) ?> por dia), el gasto llegaria a
                <?= $this->e(money($consumo['proyeccion']['proyectado_a_eleccion'])) ?> para la eleccion: por encima del tope.</p>
        <?php endif; ?>
    <?php endif; ?>
    <?php if ((int) ($consumo['otras_monedas'] ?? 0) > 0): ?>
        <p class="mt-1 text-xs">Hay <?= (int) $consumo['otras_monedas'] ?> gasto(s) en otra moneda que no se suman al tope (solo COP).</p>
    <?php endif; ?>
</div>
