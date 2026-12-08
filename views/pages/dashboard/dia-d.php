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
 * @var array<string, mixed>|null $info
 * @var array<string, int|null> $cadena ancestros del ambito (departamento, municipio, comuna, puesto, mesa)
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
<form method="get" action="/dia-d" class="mb-6 rounded-lg border border-gray-200 bg-white p-4">
    <div class="grid gap-4 md:grid-cols-6">
        <div class="md:col-span-2">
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
        <?php // Los cinco niveles del selector se llenan por JS (assets/js/tablero-territorio.js); no llevan name: cambiar de cargo abre su circunscripcion. ?>
        <div class="grid gap-4 md:col-span-4 md:grid-cols-5" data-territorio data-cargo="<?= (int) $cargoId ?>"
             data-cadena="<?= $this->e((string) json_encode($cadena ?? [])) ?>">
            <?php foreach (['departamento' => 'Departamento', 'municipio' => 'Municipio', 'comuna' => 'Comuna', 'puesto' => 'Puesto', 'mesa' => 'Mesa'] as $nivel => $etiqueta): ?>
                <div data-nivel-caja="<?= $nivel ?>">
                    <label for="territorio-<?= $nivel ?>" class="block text-sm font-medium text-gray-700"><?= $etiqueta ?></label>
                    <select id="territorio-<?= $nivel ?>" data-nivel="<?= $nivel ?>"
                            class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></select>
                </div>
            <?php endforeach; ?>
        </div>
    </div>
    <p class="mt-3 flex flex-wrap items-center gap-4 text-xs text-gray-500">
        <span>Abre en la circunscripci&oacute;n del cargo: el reparto de curules solo se calcula all&iacute;.</span>
        <a href="/dia-d/sala<?= $ambitoId > 0 ? '?scope_type=' . $this->e($ambito) . '&amp;scope_id=' . (int) $ambitoId : '' ?>"
           class="font-medium text-primary-600 hover:text-primary-700">Abrir la sala de situaci&oacute;n</a>
    </p>
</form>

<?php if ($cargos === [] || $ambitoId <= 0): ?>
    <?= $this->include('components/vacio', [
        'titulo' => $cargos === [] ? 'Sin eleccion activa' : 'Elige un territorio',
        'texto' => $cargos === []
            ? 'Para seguir el preconteo hace falta una eleccion activa con sus cargos y un ambito territorial.'
            : 'El cargo no tiene un territorio propio: elige el departamento (y, si quieres, el municipio, la comuna, el puesto o la mesa).',
    ]) ?>
<?php endif; ?>

<?php if ($cargos !== [] && $ambitoId > 0): ?>
    <div class="grid gap-6 lg:grid-cols-3">
        <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
            <header class="flex flex-wrap items-center justify-between gap-2 border-b border-gray-200 px-5 py-4">
                <h2 class="text-sm font-semibold text-gray-900">Resultados <span class="font-normal text-gray-500" data-nombre-ambito><?= $this->e((string) ($info['nombre'] ?? '')) ?></span></h2>
                <span class="flex items-center gap-2 text-xs text-gray-500">
                    <span data-latido class="h-2 w-2 rounded-full bg-green-500"></span>
                    <span data-actualizado role="status">En vivo</span>
                </span>
            </header>

            <div class="flex flex-wrap items-center gap-4 border-b border-gray-100 px-5 py-3 text-sm" data-controles>
                <label class="hidden items-center gap-2" data-control-segundo>
                    <input type="checkbox" data-segundo class="h-4 w-4 rounded border-gray-300 text-primary-600">
                    Simular curul del segundo (art. 112)
                </label>
                <button type="button" data-ver-traza
                        class="hidden rounded-lg border border-gray-300 px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">
                    Ver traza del c&aacute;lculo
                </button>
            </div>

            <div class="p-5" data-resultados
                 data-cargo="<?= (int) $cargoId ?>" data-ambito="<?= $this->e((string) $ambito) ?>" data-ambito-id="<?= (int) $ambitoId ?>">
                <div data-cuerpo><p class="py-6 text-center text-sm text-gray-500">Cargando resultados...</p></div>
                <div data-traza class="mt-6 hidden rounded-lg border border-gray-200 bg-gray-50 p-4" aria-live="polite"></div>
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
<?php // Sin script en linea (CSP bloqueante): assets/js/tablero.js lee data-cargo, data-ambito y data-ambito-id de [data-resultados]. ?>
<script src="<?= asset('assets/js/tablero-vista.js') ?>" defer></script>
<script src="<?= asset('assets/js/tablero-territorio.js') ?>" defer></script>
<script src="<?= asset('assets/js/tablero.js') ?>" defer></script>
<?php $this->endSection(); ?>
