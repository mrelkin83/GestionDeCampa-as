<?php
/**
 * Topes de gasto y limites de donacion.
 *
 * @var App\Core\View $this
 * @var App\Models\TopeLegal|null $tope
 * @var array<string, mixed>|null $gastos
 * @var array<string, mixed>|null $donaciones
 * @var bool $bloqueoDuro
 * @var array{aviso: float, critico: float, tope: float} $umbrales
 */

use App\Services\Finanzas\ControlTopesService as Tope;

$this->extend('layouts/app');
$this->section('content');

$valor = static fn (string $campo): string => $tope === null ? '' : (((float) $tope->getAttribute($campo)) > 0 ? (string) ((float) $tope->getAttribute($campo)) : '');
$fecha = $tope?->getAttribute('fecha_fuente');
$fechaTexto = $fecha instanceof DateTimeInterface ? $fecha->format('Y-m-d') : '';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Topes de gasto y donacion',
    'descripcion' => 'Los valores los digita la campana, con la norma en la que se basan. La plataforma no trae valores ni cita resoluciones.',
]) ?>

<?php if ($gastos !== null): ?>
    <?= $this->include('components/banda-tope', ['consumo' => $gastos, 'puedeConfigurar' => false]) ?>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white p-5 lg:col-span-2">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Definir topes</h2>
        <form method="post" action="/finanzas/topes" class="space-y-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <div class="grid gap-4 sm:grid-cols-2">
                <?= $this->include('components/campo', ['nombre' => 'tope_gastos', 'etiqueta' => 'Tope de gastos de la campana (COP)', 'tipo' => 'number', 'paso' => '0.01', 'valor' => $valor('tope_gastos'), 'old' => $old, 'errores' => $errores, 'ayuda' => 'Vacio o 0 = no configurado.']) ?>
                <?= $this->include('components/campo', ['nombre' => 'tope_donaciones_individuales', 'etiqueta' => 'Limite de donacion por donante (COP)', 'tipo' => 'number', 'paso' => '0.01', 'valor' => $valor('tope_donaciones_individuales'), 'old' => $old, 'errores' => $errores, 'ayuda' => 'Se compara con lo que un mismo donante lleva confirmado.']) ?>
                <?= $this->include('components/campo', ['nombre' => 'limite_efectivo', 'etiqueta' => 'Limite por donacion en efectivo (COP)', 'tipo' => 'number', 'paso' => '0.01', 'valor' => $valor('limite_efectivo'), 'old' => $old, 'errores' => $errores, 'ayuda' => 'Se compara con cada donacion en efectivo, una por una.']) ?>
                <?= $this->include('components/campo', ['nombre' => 'fecha_fuente', 'etiqueta' => 'Fecha de la norma o resolucion', 'tipo' => 'date', 'valor' => $fechaTexto, 'old' => $old, 'errores' => $errores]) ?>
            </div>
            <?= $this->include('components/campo', ['nombre' => 'fuente_normativa', 'etiqueta' => 'Fuente normativa (texto libre)', 'tipo' => 'textarea', 'filas' => 2, 'valor' => (string) ($tope?->getAttribute('fuente_normativa') ?? ''), 'old' => $old, 'errores' => $errores, 'ayuda' => 'Quien digito los valores y en que se basa. Es obligatoria si hay algun valor.']) ?>
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar topes</button>
        </form>
        <p class="mt-4 text-xs text-gray-500">
            Avisos al <?= (int) $umbrales['aviso'] ?> % y al <?= (int) $umbrales['critico'] ?> %. Superar el <?= (int) $umbrales['tope'] ?> % exige
            <?= $bloqueoDuro ? 'nada: con el bloqueo duro activo (FINANZAS_BLOQUEO_DURO) el registro se rechaza.' : 'confirmacion explicita y un motivo, que queda en la auditoria.' ?>
            Los umbrales y el bloqueo duro se configuran en <code>config/finanzas.php</code>.
        </p>
    </section>

    <aside class="space-y-4">
        <?php if ($gastos !== null && $gastos['configurado']): ?>
            <section class="rounded-lg border border-gray-200 bg-white p-5 text-sm">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Gastos por estado</h2>
                <dl class="space-y-1">
                    <?php foreach ($gastos['por_estado'] as $estado => $s): ?>
                        <div class="flex justify-between"><dt class="text-gray-600"><?= $this->e(ucfirst(str_replace('_', ' ', (string) $estado))) ?> (<?= (int) $s['cantidad'] ?>)</dt><dd class="font-medium"><?= $this->e(money($s['total'])) ?></dd></div>
                    <?php endforeach; ?>
                </dl>
                <p class="mt-3 text-xs text-gray-500">Ejecutado = aprobado + pagado. Comprometido = pendiente. Rechazado no cuenta.</p>
                <?php if ($gastos['proyeccion'] !== null): ?>
                    <p class="mt-3 text-xs text-gray-600">
                        Proyeccion simple: <?= $this->e(money($gastos['proyeccion']['ritmo_diario'])) ?> por dia durante <?= (int) $gastos['proyeccion']['dias_transcurridos'] ?> dias;
                        a la eleccion (<?= (int) $gastos['proyeccion']['dias_hasta_eleccion'] ?> dias mas) seria <?= $this->e(money($gastos['proyeccion']['proyectado_a_eleccion'])) ?>.
                        Es una extrapolacion lineal, no una prediccion.
                    </p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <?php if ($donaciones !== null): ?>
            <section class="rounded-lg border border-gray-200 bg-white p-5 text-sm" data-consumo-donaciones="<?= $this->e((string) $donaciones['nivel']) ?>">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Donaciones frente a sus limites</h2>
                <?php if (!$donaciones['configurado']): ?>
                    <p class="text-amber-800">Limite por donante no configurado.</p>
                <?php else: ?>
                    <p>Limite por donante: <strong><?= $this->e(money($donaciones['limite_individual'])) ?></strong>.</p>
                    <p class="mt-1">Mayor acumulado: <?= $this->e(number_format((float) $donaciones['porcentaje_mayor_donante'], 2, ',', '.')) ?> % del limite.</p>
                    <?php if ($donaciones['donantes_en_alerta'] !== []): ?>
                        <ul class="mt-2 list-disc space-y-1 pl-5 text-xs text-gray-700">
                            <?php foreach (array_slice($donaciones['donantes_en_alerta'], 0, 8) as $d): ?>
                                <li><?= $this->e($d['nombre'] !== '' ? $d['nombre'] : 'Donante #' . $d['donante_id']) ?>: <?= $this->e(money($d['acumulado'])) ?> (<?= $this->e((string) $d['porcentaje']) ?> %, <?= $this->e($d['nivel']) ?>)</li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                <?php endif; ?>
                <?php if ($donaciones['limite_efectivo'] === null): ?>
                    <p class="mt-2 text-amber-800">Limite en efectivo no configurado.</p>
                <?php else: ?>
                    <p class="mt-2">Limite en efectivo: <strong><?= $this->e(money($donaciones['limite_efectivo'])) ?></strong> (<?= (int) $donaciones['efectivo_sobre_limite'] ?> donaciones por encima).</p>
                <?php endif; ?>
                <p class="mt-2 text-xs text-gray-500">Confirmado: <?= $this->e(money($donaciones['confirmado'])) ?> &middot; Pendiente: <?= $this->e(money($donaciones['pendiente'])) ?></p>
            </section>
        <?php endif; ?>
    </aside>
</div>
<?php $this->endSection(); ?>
