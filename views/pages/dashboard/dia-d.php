<?php
/**
 * Tablero del dia D: resultados del preconteo en vivo.
 *
 * El estado inicial se renderiza en el servidor y el flujo de eventos
 * (SSE) lo va actualizando sin recargar la pagina. Si el navegador no
 * soporta EventSource, la pagina sigue sirviendo: basta recargarla.
 *
 * @var App\Core\View $this
 * @var list<array<string, mixed>> $cargos
 * @var int $cargoId
 * @var string $ambito
 * @var int $ambitoId
 * @var array<string, mixed>|null $resultados
 * @var array<string, mixed>|null $info
 * @var list<array<string, mixed>> $alertas
 * @var list<string> $ambitos
 * @var bool $puedeRevisar
 * @var bool $iaPresupuestoSuperado
 * @var array<string, mixed>|null $iaSalud estado de la IA (Fase D4): alerta, motivos, cola
 * @var array<string, mixed>|null $testigos cobertura y llegadas (null sin permiso testigos.view)
 * @var array<string, mixed>|null $novedades contadores de incidencias y reclamaciones (null sin permisos .view)
 * @var array<string, mixed>|null $anomalias resumen de anomalias y conciliacion (Fase K)
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Dia D',
    'descripcion' => 'Resultados del preconteo en vivo. Se actualizan solos.',
]) ?>

<?php if (!empty($iaPresupuestoSuperado)): ?>
    <div class="mb-4 rounded-lg border border-amber-300 bg-amber-50 px-4 py-3 text-sm text-amber-800">
        Se alcanzo el presupuesto diario de lectura de actas con IA: las fotos nuevas ya no se leen
        automaticamente y requieren revision humana.
    </div>
<?php endif; ?>

<?php if (!empty($iaSalud['alerta'])): ?>
    <div class="mb-4 rounded-lg border border-red-300 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert" data-alerta-ia>
        <strong>La lectura de actas con IA esta degradada.</strong>
        <?php if (in_array('primario_abierto', (array) ($iaSalud['motivos'] ?? []), true) || in_array('primario_en_prueba', (array) ($iaSalud['motivos'] ?? []), true)): ?>
            El proveedor principal no responde<?= ($iaSalud['respaldos_disponibles'] ?? 0) > 0 ? ' y se esta usando un proveedor de respaldo.' : ' y no hay respaldo disponible: las fotos esperan en la cola y requieren revision humana mientras tanto.' ?>
        <?php endif; ?>
        <?php if (in_array('cola_ia_alta', (array) ($iaSalud['motivos'] ?? []), true)): ?>
            Hay <?= (int) ($iaSalud['cola_pendiente'] ?? 0) ?> lecturas esperando en la cola de IA (umbral <?= (int) ($iaSalud['cola_umbral'] ?? 0) ?>).
        <?php endif; ?>
        Las actas de los testigos se siguen recibiendo y validando; solo se retrasa el segundo lector.
    </div>
<?php endif; ?>

<?php if (!empty($testigos)): ?>
    <?php
    $cob = $testigos['cobertura'];
    $lleg = $testigos['llegadas_totales'];
    $nf = static fn (int|float $n): string => number_format((float) $n, 0, ',', '.');
    ?>
    <section class="mb-6 rounded-lg border border-gray-200 bg-white p-5" aria-label="Testigos">
        <div class="mb-4 flex flex-wrap items-center justify-between gap-2">
            <h2 class="text-sm font-semibold text-gray-900">Testigos</h2>
            <a href="/gestion/testigos/cobertura" class="text-sm text-primary-600 hover:text-primary-700">Ver cobertura por municipio y puesto</a>
        </div>

        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="text-xs text-gray-500">Cobertura de mesas</p>
                <p class="text-2xl font-semibold text-gray-900"><?= number_format((float) ($cob['porcentaje'] ?? 0), 1, ',', '.') ?> %</p>
                <p class="text-xs text-gray-500"><?= $nf($cob['cubiertas'] ?? 0) ?> de <?= $nf($cob['total_mesas'] ?? 0) ?> mesas con testigo principal</p>
                <p class="text-xs text-amber-700"><?= $nf($cob['sin_cobertura'] ?? 0) ?> sin cobertura</p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Llegaron a su puesto</p>
                <p class="text-2xl font-semibold text-green-700"><?= $nf($lleg['llegaron'] ?? 0) ?></p>
                <p class="text-xs text-gray-500">de <?= $nf($lleg['asignados'] ?? 0) ?> testigos principales</p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Faltan por llegar</p>
                <p class="text-2xl font-semibold text-amber-700"><?= $nf($lleg['faltan'] ?? 0) ?></p>
            </div>
            <div>
                <p class="text-xs text-gray-500">Fuera de rango (mas de <?= (int) $testigos['radio_m'] ?> m)</p>
                <p class="text-2xl font-semibold text-red-700"><?= $nf($lleg['fuera_de_rango'] ?? 0) ?></p>
                <?php if (($lleg['sin_gps'] ?? 0) > 0): ?>
                    <p class="text-xs text-gray-500"><?= $nf($lleg['sin_gps']) ?> llegaron sin ubicacion</p>
                <?php endif; ?>
            </div>
        </div>

        <?php if ($testigos['llegadas_pendientes'] !== []): ?>
            <div class="mt-5 overflow-x-auto">
                <table class="min-w-full divide-y divide-gray-200 text-sm">
                    <caption class="mb-2 text-left text-xs font-medium uppercase text-gray-500">Puestos con pendientes</caption>
                    <thead class="text-left text-xs uppercase text-gray-500">
                        <tr>
                            <th class="py-2 pr-4">Puesto</th>
                            <th class="px-3 py-2 text-right">Llegaron</th>
                            <th class="px-3 py-2 text-right">Faltan</th>
                            <th class="px-3 py-2 text-right">Fuera de rango</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-gray-100">
                    <?php foreach ($testigos['llegadas_pendientes'] as $p): ?>
                        <tr>
                            <td class="py-2 pr-4">
                                <a href="/gestion/puestos/<?= (int) $p['puesto_id'] ?>" class="hover:text-primary-700"><?= $this->e($p['puesto']) ?></a>
                                <span class="block text-xs text-gray-500"><?= $this->e($p['municipio']) ?></span>
                            </td>
                            <td class="px-3 py-2 text-right"><?= (int) $p['llegaron'] ?></td>
                            <td class="px-3 py-2 text-right <?= $p['faltan'] > 0 ? 'font-medium text-amber-700' : '' ?>"><?= (int) $p['faltan'] ?></td>
                            <td class="px-3 py-2 text-right <?= $p['fuera_de_rango'] > 0 ? 'font-medium text-red-700' : '' ?>"><?= (int) $p['fuera_de_rango'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
<?php endif; ?>
<?php if (!empty($anomalias)): ?>
    <?php $nfA = static fn (int|float $n): string => number_format((float) $n, 0, ',', '.'); ?>
    <section class="mb-6 rounded-lg border border-gray-200 bg-white p-5" aria-label="Anomalías y conciliación">
        <h2 class="mb-1 text-sm font-semibold text-gray-900">Anomalías y conciliación de resultados</h2>
        <p class="mb-4 text-xs text-gray-500">Reglas deterministas (sin IA): indicios para revisión humana, no pruebas.</p>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <div>
                <p class="text-xs text-gray-500">Anomalías críticas abiertas</p>
                <p class="text-2xl font-semibold <?= $anomalias['criticas'] > 0 ? 'text-red-700' : 'text-gray-900' ?>"><?= $nfA($anomalias['criticas']) ?></p>
                <p class="text-xs text-gray-500"><?= $nfA($anomalias['warning']) ?> advertencias · <?= $nfA($anomalias['info']) ?> informativas</p>
                <a href="/dia-d/anomalias" class="text-xs text-primary-600 hover:text-primary-700">Ver anomalías</a>
            </div>
            <div>
                <p class="text-xs text-gray-500">Mesas discrepantes entre fuentes</p>
                <p class="text-2xl font-semibold <?= $anomalias['conciliacion']['discrepante'] > 0 ? 'text-red-700' : 'text-gray-900' ?>"><?= $nfA($anomalias['conciliacion']['discrepante']) ?></p>
                <a href="/dia-d/conciliacion" class="text-xs text-primary-600 hover:text-primary-700">Ver conciliación</a>
            </div>
            <div>
                <p class="text-xs text-gray-500">Mesas conciliadas</p>
                <p class="text-2xl font-semibold text-green-700"><?= $nfA($anomalias['conciliacion']['conciliada']) ?></p>
                <p class="text-xs text-gray-500"><?= $nfA($anomalias['conciliacion']['una_fuente']) ?> con una sola fuente</p>
            </div>
        </div>
    </section>
<?php endif; ?>
<?php if (!empty($novedades)): ?>
    <?php $nfN = static fn (int|float $n): string => number_format((float) $n, 0, ',', '.'); ?>
    <section class="mb-6 rounded-lg border border-gray-200 bg-white p-5" aria-label="Incidencias y reclamaciones">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Incidencias y reclamaciones</h2>
        <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
            <?php if (!empty($novedades['incidencias'])): ?>
                <div>
                    <p class="text-xs text-gray-500">Incidencias abiertas</p>
                    <p class="text-2xl font-semibold text-gray-900"><?= $nfN($novedades['incidencias_abiertas_total']) ?></p>
                    <p class="text-xs text-gray-500">
                        <?= $nfN($novedades['incidencias_abiertas']['critica']) ?> críticas ·
                        <?= $nfN($novedades['incidencias_abiertas']['alta']) ?> altas ·
                        <?= $nfN($novedades['incidencias_abiertas']['media']) ?> medias ·
                        <?= $nfN($novedades['incidencias_abiertas']['baja']) ?> bajas
                    </p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Críticas sin atender</p>
                    <p class="text-2xl font-semibold <?= $novedades['criticas_sin_atender'] > 0 ? 'text-red-700' : 'text-gray-900' ?>"><?= $nfN($novedades['criticas_sin_atender']) ?></p>
                    <a href="/dia-d/incidencias?gravedad=critica&amp;estado=abierta" class="text-xs text-primary-600 hover:text-primary-700">Ver incidencias</a>
                </div>
            <?php endif; ?>
            <?php if (!empty($novedades['reclamaciones'])): ?>
                <div>
                    <p class="text-xs text-gray-500">Reclamaciones abiertas</p>
                    <p class="text-2xl font-semibold text-gray-900"><?= $nfN($novedades['reclamaciones_abiertas']) ?></p>
                </div>
                <div>
                    <p class="text-xs text-gray-500">Pendientes de respuesta del jurado</p>
                    <p class="text-2xl font-semibold <?= $novedades['reclamaciones_pendientes_respuesta'] > 0 ? 'text-amber-700' : 'text-gray-900' ?>"><?= $nfN($novedades['reclamaciones_pendientes_respuesta']) ?></p>
                    <a href="/dia-d/reclamaciones?respuesta_jurado=pendiente" class="text-xs text-primary-600 hover:text-primary-700">Ver reclamaciones</a>
                </div>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>
<form method="get" action="/dia-d" class="mb-6 grid gap-4 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-4">
    <div>
        <label for="election_position_id" class="block text-sm font-medium text-gray-700">Cargo</label>
        <select id="election_position_id" name="election_position_id" data-autoenviar
                class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <?php foreach ($cargos as $cargo): ?>
                <option value="<?= (int) $cargo['id'] ?>" <?= $cargoId === (int) $cargo['id'] ? 'selected' : '' ?>>
                    <?= $this->e($cargo['nombre']) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="scope_type" class="block text-sm font-medium text-gray-700">Ambito</label>
        <select id="scope_type" name="scope_type" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <?php foreach ($ambitos as $opcion): ?>
                <option value="<?= $this->e($opcion) ?>" <?= $ambito === $opcion ? 'selected' : '' ?>>
                    <?= $this->e(ucfirst(mb_strtolower($opcion))) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="scope_id" class="block text-sm font-medium text-gray-700">Id del ambito</label>
        <input type="number" id="scope_id" name="scope_id" value="<?= $ambitoId ?>"
               class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div class="flex items-end">
        <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
            Ver
        </button>
    </div>
</form>

<?php if ($resultados === null): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin eleccion activa',
        'texto' => 'Para seguir el preconteo hace falta una eleccion activa con sus cargos y un ambito territorial.',
    ]) ?>
<?php else: ?>
    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
        <?= $this->include('components/stat', [
            'titulo' => 'Ambito',
            'valor' => (string) ($info['nombre'] ?? '—'),
            'detalle' => ucfirst(mb_strtolower($ambito)),
            'icono' => 'bandera',
        ]) ?>
        <?= $this->include('components/stat', [
            'titulo' => 'Mesas reportadas',
            'valor' => (int) ($info['mesas_reportadas'] ?? 0) . ' / ' . (int) ($info['total_mesas'] ?? 0),
            'detalle' => 'Avance del ' . ($info['porcentaje_avance'] ?? 0) . '%',
            'icono' => 'check',
        ]) ?>
        <?= $this->include('components/stat', [
            'titulo' => 'Votos contados',
            'valor' => number_format((int) $resultados['total_votos'], 0, ',', '.'),
            'icono' => 'grafico',
        ]) ?>
        <?= $this->include('components/stat', [
            'titulo' => 'Alertas sin resolver',
            'valor' => (string) count($alertas),
            'detalle' => 'Criticas primero',
            'icono' => 'alerta',
        ]) ?>
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
            <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-gray-900">Resultados</h2>
                <span class="flex items-center gap-2 text-xs text-gray-500">
                    <span data-latido class="h-2 w-2 rounded-full bg-green-500"></span>
                    <span data-actualizado>En vivo</span>
                </span>
            </header>

            <div class="space-y-4 p-5" data-resultados
                 data-cargo="<?= (int) $cargoId ?>" data-ambito="<?= $this->e((string) $ambito) ?>" data-ambito-id="<?= (int) $ambitoId ?>">
                <?php if ($resultados['resultados'] === []): ?>
                    <p class="py-6 text-center text-sm text-gray-500">Todavia no hay actas validadas en este ambito.</p>
                <?php endif; ?>

                <?php foreach ($resultados['resultados'] as $fila): ?>
                    <div class="<?= $fila['es_ganador'] ? 'rounded-lg border-2 border-primary-500 p-3' : 'p-3' ?>">
                        <div class="mb-1 flex items-baseline justify-between gap-3">
                            <div>
                                <span class="text-sm font-medium text-gray-900"><?= $this->e($fila['candidate_nombre']) ?></span>
                                <?php if ($fila['es_ganador']): ?>
                                    <?= $this->include('components/badge', ['texto' => 'Lidera', 'variante' => 'info']) ?>
                                <?php endif; ?>
                                <?php if (!empty($fila['partido_politico'])): ?>
                                    <span class="block text-xs text-gray-500"><?= $this->e($fila['partido_politico']) ?></span>
                                <?php endif; ?>
                            </div>
                            <span class="whitespace-nowrap text-sm text-gray-700">
                                <?= number_format((int) $fila['votos'], 0, ',', '.') ?>
                                <span class="text-gray-400">(<?= $this->e($fila['porcentaje']) ?>%)</span>
                            </span>
                        </div>
                        <div class="h-2.5 w-full rounded-full bg-gray-100">
                            <div class="h-2.5 rounded-full <?= $fila['es_ganador'] ? 'bg-primary-600' : 'bg-primary-300' ?>"
                                 style="width: <?= (float) $fila['porcentaje'] ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white">
            <header class="border-b border-gray-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-gray-900">Alertas</h2>
            </header>
            <?php if ($alertas === []): ?>
                <p class="px-5 py-8 text-center text-sm text-gray-500">Ninguna alerta pendiente.</p>
            <?php else: ?>
                <ul class="divide-y divide-gray-100">
                    <?php foreach ($alertas as $alerta): ?>
                        <li class="px-5 py-3">
                            <div class="flex items-center gap-2">
                                <?= $this->include('components/badge', [
                                    'texto' => (string) $alerta['severidad'],
                                    'variante' => $alerta['severidad'] === 'CRITICAL' ? 'error' : 'aviso',
                                ]) ?>
                                <span class="text-xs text-gray-500">Mesa <?= $this->e($alerta['mesa'] ?? '?') ?></span>
                            </div>
                            <p class="mt-1 text-sm text-gray-700"><?= $this->e($alerta['mensaje']) ?></p>
                            <?php if (!empty($puedeRevisar) && !empty($alerta['acta_id'])): ?>
                                <a href="/dia-d/acta/<?= (int) $alerta['acta_id'] ?>"
                                   class="mt-1 inline-block text-xs font-medium text-primary-600 hover:underline">Revisar acta</a>
                            <?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>
    </div>
<?php endif; ?>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<?php // Sin script en linea (CSP bloqueante): assets/js/preconteo.js lee data-cargo, data-ambito y data-ambito-id de [data-resultados]. ?>
<script src="<?= asset('assets/js/preconteo.js') ?>" defer></script>
<?php $this->endSection(); ?>
