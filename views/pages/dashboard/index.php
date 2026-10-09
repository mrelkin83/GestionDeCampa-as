<?php
/**
 * Tablero general.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $resumen
 * @var list<array<string, mixed>> $proximosEventos
 * @var list<array<string, mixed>> $ultimasDonaciones
 */

$this->extend('layouts/app');
$this->section('content');

$votantes = $resumen['votantes'] ?? [];
$financiero = $resumen['financiero'] ?? [];
$comunicacion = $resumen['comunicacion'] ?? [];
$eventos = $resumen['eventos'] ?? [];
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Tablero',
    'descripcion' => $campana === null
        ? null
        : 'Resumen de ' . $campana->getAttribute('nombre') . ' en los ultimos tres meses.',
]) ?>

<?php if ($resumen === null): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin campana asignada',
        'texto' => 'Cuando la direccion te asigne una campana, aqui veras su resumen.',
    ]) ?>
<?php else: ?>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <?= $this->include('components/stat', [
            'titulo' => 'Votantes',
            'valor' => number_format((int) ($votantes['total_votantes'] ?? 0), 0, ',', '.'),
            'detalle' => 'Nuevos este mes: ' . number_format((int) ($votantes['nuevos_mes_actual'] ?? 0), 0, ',', '.'),
            'icono' => 'usuarios',
        ]) ?>
        <?= $this->include('components/stat', [
            'titulo' => 'Recaudado',
            'valor' => money($financiero['total_ingresos'] ?? 0),
            'detalle' => 'Balance: ' . money($financiero['balance_actual'] ?? 0),
            'icono' => 'regalo',
        ]) ?>
        <?= $this->include('components/stat', [
            'titulo' => 'Mensajes enviados',
            'valor' => number_format((int) ($comunicacion['total_mensajes_enviados'] ?? 0), 0, ',', '.'),
            'detalle' => 'Entrega: ' . ($comunicacion['tasa_entrega_promedio'] ?? 0) . '%',
            'icono' => 'mensaje',
        ]) ?>
        <?= $this->include('components/stat', [
            'titulo' => 'Eventos',
            'valor' => number_format((int) ($eventos['total_eventos'] ?? 0), 0, ',', '.'),
            'detalle' => 'Proximos: ' . number_format((int) ($eventos['eventos_proximos'] ?? 0), 0, ',', '.'),
            'icono' => 'calendario',
        ]) ?>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-gray-200 bg-white">
            <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-gray-900">Votantes por rango de edad</h2>
                <a href="/analytics/votantes" class="text-xs font-medium text-primary-600 hover:text-primary-700">Ver detalle</a>
            </header>
            <div class="space-y-3 p-5">
                <?php foreach (($votantes['distribucion_por_rango_edad'] ?? []) as $rango): ?>
                    <div>
                        <div class="mb-1 flex justify-between text-xs text-gray-600">
                            <span><?= $this->e($rango['nombre']) ?> anos</span>
                            <span><?= (int) $rango['valor'] ?> (<?= $this->e($rango['porcentaje']) ?>%)</span>
                        </div>
                        <div class="h-2 w-full rounded-full bg-gray-100">
                            <div class="h-2 rounded-full bg-primary-600" style="width: <?= (float) $rango['porcentaje'] ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>

                <?php $generos = $votantes['distribucion_por_genero'] ?? []; ?>
                <?php if ($generos !== []): ?>
                    <p class="pt-2 text-xs text-gray-500">
                        Por genero:
                        <?php foreach ($generos as $i => $genero): ?>
                            <?= $i > 0 ? ' &middot; ' : '' ?><?= $this->e($genero['nombre']) ?> <?= (int) $genero['valor'] ?>
                        <?php endforeach; ?>
                    </p>
                <?php endif; ?>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white">
            <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-gray-900">Proximos eventos</h2>
                <a href="/eventos" class="text-xs font-medium text-primary-600 hover:text-primary-700">Ver todos</a>
            </header>
            <?php if (($proximosEventos ?? []) === []): ?>
                <p class="px-5 py-8 text-center text-sm text-gray-500">No hay eventos programados.</p>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($proximosEventos as $evento): ?>
                        <li class="flex items-center justify-between px-5 py-3">
                            <div>
                                <a href="/eventos/<?= (int) $evento['id'] ?>" class="text-sm font-medium text-gray-900 hover:text-primary-700">
                                    <?= $this->e($evento['nombre']) ?>
                                </a>
                                <p class="text-xs text-gray-500">
                                    <?= $this->e(date('d/m/Y H:i', (int) strtotime((string) $evento['fecha_inicio']))) ?>
                                    &middot; <?= $this->e(str_replace('_', ' ', (string) $evento['tipo'])) ?>
                                </p>
                            </div>
                            <span class="text-xs text-gray-500">
                                <?= (int) $evento['total_confirmados'] ?>/<?= (int) $evento['meta_asistentes'] ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>

    <section class="mt-6 rounded-lg border border-gray-200 bg-white">
        <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
            <h2 class="text-sm font-semibold text-gray-900">Ultimas donaciones</h2>
            <a href="/donaciones" class="text-xs font-medium text-primary-600 hover:text-primary-700">Ver todas</a>
        </header>
        <?php if (($ultimasDonaciones ?? []) === []): ?>
            <p class="px-5 py-8 text-center text-sm text-gray-500">Todavia no hay donaciones registradas.</p>
        <?php else: ?>
            <div class="overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <thead class="bg-gray-50 text-xs uppercase text-gray-500">
                        <tr>
                            <th class="px-5 py-3 text-left">Donante</th>
                            <th class="px-5 py-3 text-left">Fecha</th>
                            <th class="px-5 py-3 text-left">Tipo</th>
                            <th class="px-5 py-3 text-right">Monto</th>
                            <th class="px-5 py-3 text-left">Estado</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($ultimasDonaciones as $donacion): ?>
                            <tr>
                                <td class="px-5 py-3 text-gray-900">
                                    <?= $this->e($donacion['razon_social'] ?: trim(((string) $donacion['nombres']) . ' ' . ((string) $donacion['apellidos']))) ?>
                                </td>
                                <td class="px-5 py-3 text-gray-500"><?= $this->e(date('d/m/Y', (int) strtotime((string) $donacion['fecha_donacion']))) ?></td>
                                <td class="px-5 py-3 text-gray-500"><?= $this->e(ucfirst((string) $donacion['tipo'])) ?></td>
                                <td class="px-5 py-3 text-right font-medium text-gray-900">
                                    <?= money($donacion['valor_estimado_especie'] ?? $donacion['monto']) ?>
                                </td>
                                <td class="px-5 py-3">
                                    <?= $this->include('components/badge', [
                                        'texto' => ucfirst((string) $donacion['estado']),
                                        'variante' => match ((string) $donacion['estado']) {
                                            'confirmada' => 'exito',
                                            'rechazada' => 'error',
                                            'reportada_cne' => 'info',
                                            default => 'aviso',
                                        },
                                    ]) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php $this->endSection(); ?>
