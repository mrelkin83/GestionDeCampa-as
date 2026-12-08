<?php
/**
 * Ficha del equipo: datos, cobertura, miembros y avance de sus territorios.
 *
 * @var App\Core\View $this
 * @var App\Models\Equipo $equipo
 * @var list<array<string, mixed>> $miembros
 * @var array<string, mixed> $avance
 * @var string|null $coordinador
 * @var string|null $municipio
 * @var list<array{valor: string, texto: string}> $candidatos
 * @var bool $puedeGestionar
 * @var bool $puedeVerTerritorios
 */

use App\Controllers\Web\LogisticaWebController as L;
use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$id = (int) $equipo->getKey();
$activo = (string) $equipo->getAttribute('estado') === 'activo';
$t = $avance['totales'];
$cobertura = trim(implode(' · ', array_filter([$municipio, $equipo->getAttribute('zona'), $equipo->getAttribute('barrio')]))) ?: 'Sin cobertura definida';
$pct = static fn (mixed $v): string => $v === null ? '—' : number_format((float) $v, 1, ',', '.') . ' %';
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => (string) $equipo->getAttribute('nombre'),
    'descripcion' => (BrigadasSupport::TIPOS_EQUIPO[(string) $equipo->getAttribute('tipo')] ?? '') . ' · ' . $cobertura . ($activo ? '' : ' · INACTIVO'),
    'accionHref' => $puedeGestionar ? '/equipos/' . $id . '/editar' : null,
    'accionTexto' => 'Editar',
])) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Territorios', 'valor' => (string) $t['territorios'], 'detalle' => 'Viviendas estimadas: ' . number_format((int) $t['viviendas_estimadas'], 0, ',', '.')]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Cobertura', 'valor' => $pct($t['cobertura_pct']), 'detalle' => number_format((int) $t['viviendas_visitadas'], 0, ',', '.') . ' viviendas visitadas']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Visitas', 'valor' => number_format((int) $t['visitas'], 0, ',', '.'), 'detalle' => $t['contactados'] . ' contactados · ' . $t['ausentes'] . ' ausentes · ' . $t['rechazos'] . ' rechazos']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Fichas nuevas', 'valor' => (string) $t['fichas_nuevas'], 'detalle' => 'Con consentimiento de la persona']) ?>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
        <header class="flex items-center justify-between border-b border-gray-200 px-5 py-4">
            <h2 class="text-sm font-semibold text-gray-900">Miembros</h2>
            <span class="text-xs text-gray-500">Coordina: <?= $this->e($coordinador ?? 'sin definir') ?></span>
        </header>
        <?php if ($miembros === []): ?>
            <p class="p-5 text-sm text-gray-500">Este equipo todavía no tiene miembros.</p>
        <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($miembros as $m): ?>
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm <?= $m['vigente'] ? '' : 'bg-gray-50 text-gray-500' ?>">
                        <div>
                            <a href="/voluntarios/<?= (int) $m['voluntario_id'] ?>" class="font-medium <?= $m['vigente'] ? 'text-primary-700' : 'text-gray-600' ?> hover:underline"><?= $this->e($m['nombre']) ?></a>
                            <span class="block text-xs text-gray-500">
                                <?= $this->e($m['rol_en_equipo'] ?: 'Miembro') ?> · <?= $m['vigente'] ? 'desde ' . $this->e(L::fechaCorta($m['desde'])) : 'salió el ' . $this->e(L::fechaCorta($m['hasta'])) ?>
                                <?= (string) $m['voluntario_estado'] === 'inactivo' ? ' · voluntario inactivo' : '' ?>
                            </span>
                        </div>
                        <?php if ($puedeGestionar && $m['vigente']): ?>
                            <form method="post" action="/equipos/<?= $id ?>/miembros/<?= (int) $m['miembro_id'] ?>/quitar" data-confirmar="<?= $this->e('¿Registrar la salida de esta persona del equipo? Queda en el historial.') ?>">
                                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                <button type="submit" class="text-sm font-medium text-red-600 hover:underline">Quitar</button>
                            </form>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>

        <?php if ($puedeGestionar): ?>
            <form method="post" action="/equipos/<?= $id ?>/miembros" class="grid gap-3 border-t border-gray-200 p-5 sm:grid-cols-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <div class="sm:col-span-3"><h3 class="text-sm font-semibold text-gray-900">Agregar un miembro</h3></div>
                <div class="sm:col-span-2">
                    <label for="voluntario_id" class="block text-xs text-gray-500">Voluntario</label>
                    <select id="voluntario_id" name="voluntario_id" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <option value="">Elige un voluntario</option>
                        <?php foreach ($candidatos as $o): ?>
                            <option value="<?= $this->e($o['valor']) ?>"><?= $this->e($o['texto']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="rol_en_equipo" class="block text-xs text-gray-500">Rol en el equipo</label>
                    <input type="text" id="rol_en_equipo" name="rol_en_equipo" maxlength="60" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm" placeholder="Brigadista, líder de zona...">
                </div>
                <div class="sm:col-span-3">
                    <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Agregar al equipo</button>
                </div>
            </form>
        <?php endif; ?>
    </section>

    <aside class="space-y-4">
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="text-sm font-semibold text-gray-900">Avance de sus territorios</h2>
            <?php if ($avance['por_territorio'] === []): ?>
                <p class="mt-2 text-sm text-gray-500">No tiene territorios asignados.</p>
            <?php else: ?>
                <ul class="mt-2 space-y-3 text-sm">
                    <?php foreach ($avance['por_territorio'] as $p): ?>
                        <li>
                            <?php if ($puedeVerTerritorios): ?>
                                <a href="/brigadas/territorios/<?= (int) $p['territorio_id'] ?>" class="font-medium text-primary-700 hover:underline"><?= $this->e($p['nombre']) ?></a>
                            <?php else: ?>
                                <span class="font-medium text-gray-900"><?= $this->e($p['nombre']) ?></span>
                            <?php endif; ?>
                            <span class="block text-xs text-gray-500"><?= $this->e($pct($p['cobertura_pct'])) ?> de cobertura · <?= (int) $p['visitas'] ?> visitas · <?= (int) $p['contactados'] ?> contactados</span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <?php if ($puedeGestionar): ?>
            <form method="post" action="/equipos/<?= $id ?>/estado"<?= $activo ? ' data-confirmar="' . $this->e('¿Dar de baja este equipo? No se borra: queda inactivo y se puede reactivar.') . '"' : '' ?>>
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <input type="hidden" name="estado" value="<?= $activo ? 'inactivo' : 'activo' ?>">
                <button type="submit" class="w-full rounded-lg border px-4 py-2 text-sm font-medium <?= $activo ? 'border-red-300 text-red-700 hover:bg-red-50' : 'border-green-300 text-green-700 hover:bg-green-50' ?>"><?= $activo ? 'Dar de baja' : 'Reactivar' ?></button>
            </form>
        <?php endif; ?>
    </aside>
</div>
<?php $this->endSection(); ?>
