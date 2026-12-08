<?php
/**
 * Detalle de una ruta: datos, avisos de documentos, paradas ordenadas, viajes y cambio de estado.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $rutaTransporte
 * @var list<array{valor: string, texto: string}> $puntos
 * @var bool $puedeGestionar
 * @var string $ahora
 */

use App\Controllers\Web\LogisticaWebController;

$this->extend('layouts/app');
$this->section('content');

$id = (int) $rutaTransporte['id'];
$estado = (string) $rutaTransporte['estado'];
$editable = in_array($estado, ['planeada', 'en_curso'], true);
$vehiculo = $rutaTransporte['vehiculo'] ?? [];
$conductor = $rutaTransporte['conductor'] ?? [];
$etiquetaTransicion = ['en_curso' => 'Iniciar la ruta', 'finalizada' => 'Finalizar la ruta', 'cancelada' => 'Cancelar la ruta', 'planeada' => 'Reactivar (volver a planeada)'];
$hhmm = static fn (mixed $h): string => substr((string) $h, 0, 5);
$fechaHora = static fn (mixed $x): string => $x === null || $x === '' ? '—' : LogisticaWebController::fechaCorta((string) $x) . ' ' . substr((string) $x, 11, 5);
$total = count($rutaTransporte['paradas']);
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $rutaTransporte['nombre'],
    'descripcion' => LogisticaWebController::fechaCorta((string) $rutaTransporte['fecha']) . ', de ' . $hhmm($rutaTransporte['hora_inicio']) . ' a ' . $hhmm($rutaTransporte['hora_fin']) . ' hacia ' . (string) $rutaTransporte['puesto_nombre'] . '.',
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
    <?= $this->include('components/badge', ['texto' => ucfirst(str_replace('_', ' ', $estado)), 'variante' => match ($estado) { 'finalizada' => 'exito', 'cancelada' => 'error', 'en_curso' => 'info', default => 'neutro' }]) ?>
    <a href="/logistica/rutas/<?= $id ?>/hoja" target="_blank" rel="noopener"
       class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Hoja de ruta para imprimir</a>
    <?php if ($puedeGestionar && $editable): ?>
        <a href="/logistica/rutas/<?= $id ?>/editar" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Editar</a>
    <?php endif; ?>
    <a href="/logistica/rutas?fecha=<?= $this->e(substr((string) $rutaTransporte['fecha'], 0, 10)) ?>" class="text-sm text-gray-600 hover:text-gray-900">Volver a las rutas</a>
</div>

<?php foreach ($rutaTransporte['avisos'] as $aviso): ?>
    <div class="mb-3 rounded-lg border px-4 py-3 text-sm <?= $aviso['estado'] === 'vencido' ? 'border-red-200 bg-red-50 text-red-800' : 'border-amber-200 bg-amber-50 text-amber-800' ?>" role="alert">
        <?= $aviso['estado'] === 'vencido' ? 'Atencion, documento vencido el dia de la ruta: ' : 'Aviso: ' ?><?= $this->e($aviso['texto']) ?>.
    </div>
<?php endforeach; ?>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
        <header class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-sm font-semibold text-gray-900">Paradas (en orden de recogida)</h2>
        </header>
        <?php if ($rutaTransporte['paradas'] === []): ?>
            <p class="px-5 py-8 text-center text-sm text-gray-500">Todavia no hay paradas. Agrega los puntos de encuentro donde el vehiculo recogera a la gente.</p>
        <?php else: ?>
            <ol class="divide-y divide-gray-100">
                <?php foreach ($rutaTransporte['paradas'] as $i => $p): ?>
                    <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3">
                        <div class="min-w-0">
                            <p class="text-sm font-medium text-gray-900"><?= (int) $p['orden'] ?>. <?= $this->e($p['nombre']) ?>
                                <?php if ($p['hora_estimada'] !== null): ?><span class="ml-2 text-xs text-gray-500">hacia las <?= $this->e($hhmm($p['hora_estimada'])) ?></span><?php endif; ?>
                            </p>
                            <p class="text-xs text-gray-500">
                                <?= $this->e(trim((string) $p['direccion'] . ' ' . (string) $p['barrio_vereda'])) ?>
                                <?php if ($p['responsable_nombre'] !== null): ?> &middot; Responsable: <?= $this->e($p['responsable_nombre']) ?> <?= $this->e($p['responsable_telefono'] ?? '') ?><?php endif; ?>
                            </p>
                        </div>
                        <?php if ($puedeGestionar && $editable): ?>
                            <div class="flex items-center gap-2">
                                <?php foreach (['subir' => ['Subir', $i > 0], 'bajar' => ['Bajar', $i < $total - 1]] as $dir => [$texto, $activo]): ?>
                                    <form method="post" action="/logistica/rutas/<?= $id ?>/paradas/<?= (int) $p['id'] ?>/mover">
                                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                        <input type="hidden" name="direccion" value="<?= $dir ?>">
                                        <button type="submit" <?= $activo ? '' : 'disabled' ?>
                                                class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-40"><?= $texto ?></button>
                                    </form>
                                <?php endforeach; ?>
                                <form method="post" action="/logistica/rutas/<?= $id ?>/paradas/<?= (int) $p['id'] ?>/quitar" data-confirmar="Quitar esta parada de la ruta?">
                                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                    <button type="submit" class="rounded-lg border border-red-200 px-3 py-2 text-sm text-red-600 hover:bg-red-50">Quitar</button>
                                </form>
                            </div>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php endif; ?>

        <?php if ($puedeGestionar && $editable): ?>
            <form method="post" action="/logistica/rutas/<?= $id ?>/paradas" class="grid gap-3 border-t border-gray-200 p-5 sm:grid-cols-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <?= $this->include('components/campo', ['nombre' => 'punto_encuentro_id', 'etiqueta' => 'Agregar parada', 'tipo' => 'select', 'vacio' => 'Elige un punto', 'opciones' => $puntos, 'old' => [], 'errores' => []]) ?>
                <?= $this->include('components/campo', ['nombre' => 'hora_estimada', 'etiqueta' => 'Hora estimada', 'tipo' => 'time', 'old' => [], 'errores' => []]) ?>
                <div class="flex items-end">
                    <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Agregar</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <aside class="space-y-4">
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-3 text-sm font-semibold text-gray-900">Responsables</h2>
            <dl class="space-y-2 text-sm">
                <div><dt class="text-xs uppercase text-gray-500">Vehiculo</dt>
                    <dd><?= $this->e($vehiculo['placa'] ?? '—') ?> &middot; <?= $this->e(ucfirst((string) ($vehiculo['tipo'] ?? ''))) ?> &middot; <?= (int) ($vehiculo['capacidad_pasajeros'] ?? 0) ?> cupos</dd></div>
                <div><dt class="text-xs uppercase text-gray-500">Conductor</dt>
                    <dd><?= $this->e($conductor['nombre'] ?? '—') ?> <?= $this->e($conductor['telefono'] ?? '') ?></dd></div>
                <div><dt class="text-xs uppercase text-gray-500">Coordinador</dt>
                    <dd><?= $this->e($rutaTransporte['coordinador_completo'] ?: '—') ?> <?= $this->e($rutaTransporte['coordinador_telefono'] ?? '') ?></dd></div>
            </dl>
        </section>

        <?php if ($puedeGestionar && $rutaTransporte['transiciones'] !== []): ?>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Cambiar el estado</h2>
                <div class="space-y-2">
                    <?php foreach ($rutaTransporte['transiciones'] as $siguiente): ?>
                        <form method="post" action="/logistica/rutas/<?= $id ?>/estado"
                              <?= $siguiente === 'cancelada' ? 'data-confirmar="Cancelar esta ruta? El vehiculo y el conductor quedan libres."' : '' ?>>
                            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                            <input type="hidden" name="estado" value="<?= $this->e($siguiente) ?>">
                            <button type="submit" class="w-full rounded-lg border px-4 py-2 text-sm font-medium <?= $siguiente === 'cancelada' ? 'border-red-200 text-red-600 hover:bg-red-50' : 'border-gray-300 text-gray-700 hover:bg-gray-50' ?>">
                                <?= $this->e($etiquetaTransicion[$siguiente] ?? $siguiente) ?>
                            </button>
                        </form>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>
    </aside>
</div>

<section class="mt-6 rounded-lg border border-gray-200 bg-white">
    <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
        <h2 class="text-sm font-semibold text-gray-900">Viajes del dia</h2>
        <p class="text-xs text-gray-500">Pasajeros movidos: <strong><?= (int) $rutaTransporte['pasajeros_movidos'] ?></strong></p>
    </header>
    <?php if ($rutaTransporte['viajes'] === []): ?>
        <p class="px-5 py-8 text-center text-sm text-gray-500">Todavia no se ha registrado ningun viaje.</p>
    <?php else: ?>
        <ul class="divide-y divide-gray-100">
            <?php foreach ($rutaTransporte['viajes'] as $viaje): ?>
                <li class="flex flex-wrap items-center justify-between gap-3 px-5 py-3 text-sm">
                    <div>
                        <p class="font-medium text-gray-900">Salio <?= $this->e($fechaHora($viaje['salida_at'])) ?> &middot; Llego <?= $this->e($fechaHora($viaje['llegada_at'])) ?> &middot; <?= (int) $viaje['pasajeros'] ?> pasajeros</p>
                        <?php if ($viaje['observaciones'] !== null): ?><p class="text-xs text-gray-500"><?= $this->e($viaje['observaciones']) ?></p><?php endif; ?>
                    </div>
                    <?php if ($puedeGestionar && $viaje['llegada_at'] === null && $editable): ?>
                        <form method="post" action="/logistica/rutas/<?= $id ?>/viajes/<?= (int) $viaje['id'] ?>/llegada">
                            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                            <button type="submit" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">Registrar llegada ahora</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <?php if ($puedeGestionar && $editable): ?>
        <form method="post" action="/logistica/rutas/<?= $id ?>/viajes" class="grid gap-3 border-t border-gray-200 p-5 sm:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'salida_at', 'etiqueta' => 'Salida', 'tipo' => 'datetime-local', 'old' => [], 'errores' => [], 'valor' => $ahora, 'ayuda' => 'Vacio = ahora.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'llegada_at', 'etiqueta' => 'Llegada (si ya llego)', 'tipo' => 'datetime-local', 'old' => [], 'errores' => []]) ?>
            <?= $this->include('components/campo', ['nombre' => 'pasajeros', 'etiqueta' => 'Pasajeros', 'tipo' => 'number', 'requerido' => true, 'old' => [], 'errores' => [], 'valor' => 0]) ?>
            <?= $this->include('components/campo', ['nombre' => 'observaciones', 'etiqueta' => 'Observaciones', 'old' => [], 'errores' => []]) ?>
            <div class="sm:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Registrar viaje</button>
            </div>
        </form>
    <?php endif; ?>
</section>

<?php if (isset($costos)): ?>
    <?= $this->include('pages/logistica/costos/ficha-costos', ['costos' => $costos, 'enlace' => ['vehiculo_id' => (int) $rutaTransporte['vehiculo_id'], 'ruta_id' => $id, 'fecha' => substr((string) $rutaTransporte['fecha'], 0, 10)], 'puedeGestionar' => $puedeGestionar]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
