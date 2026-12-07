<?php
/**
 * Ficha de un testigo: datos, acceso a la aplicacion, asignaciones y
 * formulario para asignarlo a un puesto o a una mesa.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $testigo
 * @var list<string> $estados
 * @var list<string> $tipos
 * @var bool $puedeGestionar
 * @var bool $esTecnico el correo de acceso es el generado (el testigo no tiene correo)
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$id = (int) $testigo['id'];
$activo = (bool) $testigo['is_active'];
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $testigo['nombre_completo'],
    'descripcion' => 'Cedula ' . $testigo['cedula'] . ($activo ? '' : ' - testigo inactivo (dado de baja)'),
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/gestion/testigos" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Volver al listado</a>
    <a href="/gestion/testigos/<?= $id ?>/credencial" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Credencial PDF</a>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white p-5 lg:col-span-2">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Datos</h2>

        <?php if ($puedeGestionar): ?>
            <form method="post" action="/gestion/testigos/<?= $id ?>" class="grid gap-4 sm:grid-cols-2">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <?= $this->include('components/campo', ['nombre' => 'nombres', 'etiqueta' => 'Nombres', 'requerido' => true, 'valor' => $testigo['nombres'], 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'apellidos', 'etiqueta' => 'Apellidos', 'requerido' => true, 'valor' => $testigo['apellidos'], 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'telefono', 'etiqueta' => 'Telefono', 'valor' => $testigo['telefono'], 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'email', 'etiqueta' => 'Correo', 'tipo' => 'email', 'valor' => $testigo['correo'], 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'estado', 'etiqueta' => 'Estado', 'tipo' => 'select', 'valor' => $testigo['estado'], 'old' => $old, 'errores' => $errores,
                    'opciones' => array_map(static fn (string $e): array => ['valor' => $e, 'texto' => ucfirst($e)], $estados),
                ]) ?>
                <?= $this->include('components/campo', ['nombre' => 'observaciones', 'etiqueta' => 'Observaciones', 'tipo' => 'textarea', 'valor' => $testigo['observaciones'], 'ancho' => 'sm:col-span-2', 'old' => $old, 'errores' => $errores]) ?>
                <div class="sm:col-span-2">
                    <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar cambios</button>
                </div>
            </form>
        <?php else: ?>
            <dl class="grid gap-3 text-sm sm:grid-cols-2">
                <div><dt class="text-gray-500">Telefono</dt><dd><?= $this->e($testigo['telefono'] ?? '—') ?></dd></div>
                <div><dt class="text-gray-500">Correo</dt><dd><?= $this->e($testigo['correo'] ?? '—') ?></dd></div>
                <div><dt class="text-gray-500">Estado</dt><dd><?= $this->e(ucfirst((string) $testigo['estado'])) ?></dd></div>
            </dl>
        <?php endif; ?>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Acceso a la aplicacion</h2>
        <p class="text-sm text-gray-600">
            Entra a <span class="font-medium">/testigos</span> con su cedula
            <span class="font-mono"><?= $this->e($testigo['cedula']) ?></span> y su clave.
            <?php if ($esTecnico): ?>Como no tiene correo, el sistema le genero uno tecnico que no recibe mensajes.<?php endif; ?>
        </p>
        <p class="mt-2 text-xs text-gray-500">
            Ultimo acceso: <?= $this->e($testigo['ultimo_acceso'] ?? 'nunca') ?>
        </p>

        <?php if ($puedeGestionar): ?>
            <form method="post" action="/gestion/testigos/<?= $id ?>/clave" class="mt-4"
                  onsubmit="return confirm('Se emitira un codigo nuevo y el anterior dejara de servir. Continuar?');">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <button type="submit" class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50">Emitir codigo de acceso nuevo</button>
            </form>

            <?php if ($activo): ?>
                <form method="post" action="/gestion/testigos/<?= $id ?>/baja" class="mt-3"
                      onsubmit="return confirm('Se desactivan el testigo y todas sus asignaciones. Continuar?');">
                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                    <button type="submit" class="rounded-lg border border-red-300 px-3 py-1.5 text-sm text-red-700 hover:bg-red-50">Dar de baja</button>
                </form>
            <?php else: ?>
                <form method="post" action="/gestion/testigos/<?= $id ?>/reactivar" class="mt-3">
                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                    <button type="submit" class="rounded-lg border border-green-300 px-3 py-1.5 text-sm text-green-700 hover:bg-green-50">Reactivar</button>
                </form>
            <?php endif; ?>
        <?php endif; ?>
    </section>
</div>

<section class="mt-6 rounded-lg border border-gray-200 bg-white p-5">
    <h2 class="mb-4 text-sm font-semibold text-gray-900">Asignaciones</h2>

    <?php if ($testigo['asignaciones'] === []): ?>
        <p class="text-sm text-gray-500">Todavia no tiene puesto ni mesa asignada.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="text-left text-xs uppercase text-gray-500">
                    <tr>
                        <th class="py-2 pr-4">Puesto</th>
                        <th class="px-3 py-2">Municipio</th>
                        <th class="px-3 py-2">Mesa</th>
                        <th class="px-3 py-2">Tipo</th>
                        <th class="px-3 py-2">Llegada</th>
                        <th class="px-3 py-2"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                <?php foreach ($testigo['asignaciones'] as $a): ?>
                    <tr class="<?= $a['is_active'] ? '' : 'text-gray-400' ?>">
                        <td class="py-2 pr-4">
                            <a href="/gestion/puestos/<?= (int) $a['puesto_votacion_id'] ?>" class="hover:text-primary-700"><?= $this->e($a['puesto']) ?></a>
                            <span class="block text-xs text-gray-500"><?= $this->e($a['puesto_codigo']) ?></span>
                        </td>
                        <td class="px-3 py-2"><?= $this->e($a['municipio']) ?></td>
                        <td class="px-3 py-2"><?= $a['mesa'] === null ? 'Todo el puesto' : $this->e($a['mesa']) ?></td>
                        <td class="px-3 py-2"><?= $this->e(ucfirst($a['tipo'])) ?><?= $a['is_active'] ? '' : ' (inactiva)' ?></td>
                        <td class="px-3 py-2">
                            <?= $a['llegada_at'] === null ? '—' : $this->e($a['llegada_at']) . ($a['llegada_distancia_m'] === null ? '' : ' (' . (int) $a['llegada_distancia_m'] . ' m)') ?>
                        </td>
                        <td class="px-3 py-2 text-right">
                            <?php if ($puedeGestionar): ?>
                                <form method="post" action="/gestion/testigos/<?= $id ?>/asignaciones/<?= (int) $a['id'] ?>/quitar"
                                      onsubmit="return confirm('Quitar esta asignacion?');">
                                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                    <button type="submit" class="text-red-600 hover:text-red-700">Quitar</button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>

    <?php if ($puedeGestionar && $activo): ?>
        <form method="post" action="/gestion/testigos/<?= $id ?>/asignaciones" data-asignar
              class="mt-6 grid gap-4 border-t border-gray-100 pt-5 sm:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="puesto_votacion_id" data-puesto-id>

            <div class="sm:col-span-2">
                <label for="puesto-buscar" class="block text-sm font-medium text-gray-700">Puesto (busque por nombre, codigo o municipio)</label>
                <input id="puesto-buscar" type="search" list="puestos-sugeridos" autocomplete="off" data-puesto-buscar
                       class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                <datalist id="puestos-sugeridos" data-puestos-lista></datalist>
                <p class="mt-1 text-xs text-gray-500" data-puesto-elegido>Ningun puesto elegido.</p>
            </div>
            <div>
                <label for="mesa_id" class="block text-sm font-medium text-gray-700">Mesa</label>
                <select id="mesa_id" name="mesa_id" data-mesas class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option value="">Todo el puesto</option>
                </select>
            </div>
            <div>
                <label for="tipo" class="block text-sm font-medium text-gray-700">Tipo</label>
                <select id="tipo" name="tipo" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <?php foreach ($tipos as $tipo): ?>
                        <option value="<?= $this->e($tipo) ?>"><?= $this->e(ucfirst($tipo)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="sm:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Asignar</button>
            </div>
        </form>
    <?php endif; ?>
</section>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/testigos-gestion.js') ?>" defer></script>
<?php $this->endSection(); ?>
