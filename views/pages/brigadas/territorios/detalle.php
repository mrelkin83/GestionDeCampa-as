<?php
/**
 * Ficha del territorio: datos, avance, ritmo de los ultimos 14 dias y ultimas visitas (sin datos de las personas visitadas).
 *
 * @var App\Core\View $this
 * @var App\Models\TerritorioBrigada $territorio
 * @var array<string, mixed>|null $avance
 * @var list<array{fecha: string, visitas: int}> $ritmo
 * @var list<array<string, mixed>> $ultimas
 * @var array<string, mixed>|null $equipo
 * @var array<string, mixed>|null $responsable
 * @var string|null $municipio
 * @var string|null $puesto
 * @var bool $puedeGestionar
 * @var bool $puedeVerEquipos
 * @var bool $puedeVerVoluntarios
 */

use App\Controllers\Web\BrigadasWebController as B;
use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$id = (int) $territorio->getKey();
$a = $avance ?? ['viviendas_estimadas' => 0, 'visitas' => 0, 'viviendas_visitadas' => 0, 'cobertura_pct' => null, 'contactados' => 0, 'ausentes' => 0, 'rechazos' => 0, 'fichas_nuevas' => 0, 'ritmo_por_dia' => 0];
$pct = $a['cobertura_pct'] === null ? '—' : number_format((float) $a['cobertura_pct'], 1, ',', '.') . ' %';
$maximo = max(1, ...array_map(static fn (array $d): int => (int) $d['visitas'], $ritmo));
$anchos = ['w-0', 'w-1/12', 'w-2/12', 'w-3/12', 'w-4/12', 'w-5/12', 'w-6/12', 'w-7/12', 'w-8/12', 'w-9/12', 'w-10/12', 'w-11/12', 'w-full'];
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => (string) $territorio->getAttribute('nombre'),
    'descripcion' => BrigadasSupport::ESTADOS_TERRITORIO[(string) $territorio->getAttribute('estado')] ?? '',
    'accionHref' => $puedeGestionar ? '/brigadas/territorios/' . $id . '/editar' : null,
    'accionTexto' => 'Editar',
])) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Cobertura', 'valor' => $pct, 'detalle' => number_format((int) $a['viviendas_visitadas'], 0, ',', '.') . ' de ' . number_format((int) $a['viviendas_estimadas'], 0, ',', '.') . ' viviendas']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Visitas', 'valor' => number_format((int) $a['visitas'], 0, ',', '.'), 'detalle' => number_format((float) $a['ritmo_por_dia'], 1, ',', '.') . ' por día con actividad']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Contactados', 'valor' => (string) $a['contactados'], 'detalle' => $a['ausentes'] . ' ausentes · ' . $a['rechazos'] . ' rechazos']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Fichas nuevas', 'valor' => (string) $a['fichas_nuevas'], 'detalle' => 'Con consentimiento de la persona']) ?>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
        <header class="border-b border-gray-200 px-5 py-4"><h2 class="text-sm font-semibold text-gray-900">Últimas visitas</h2></header>
        <?php if ($ultimas === []): ?>
            <p class="p-5 text-sm text-gray-500">Todavía no hay visitas en este territorio.</p>
        <?php else: ?>
            <ul class="divide-y divide-gray-100">
                <?php foreach ($ultimas as $u): ?>
                    <li class="flex flex-wrap items-center justify-between gap-2 px-5 py-3 text-sm">
                        <div>
                            <span class="font-medium text-gray-900"><?= $this->e($u['direccion']) ?></span>
                            <span class="block text-xs text-gray-500"><?= $this->e(B::fechaHora((string) $u['fecha_hora'])) ?> · <?= $this->e($u['registrada_por'] ?: 'sin nombre') ?><?= (int) $u['ficha_creada'] === 1 ? ' · ficha nueva' : '' ?></span>
                            <?php if (!empty($u['observaciones'])): ?><span class="block text-xs text-gray-600"><?= $this->e($u['observaciones']) ?></span><?php endif; ?>
                        </div>
                        <?= (string) $u['resultado'] === 'contactado' ? '<span class="rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800">Contactado</span>' : '<span class="rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">' . $this->e(BrigadasSupport::RESULTADOS[(string) $u['resultado']] ?? $u['resultado']) . '</span>' ?>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>

    <aside class="space-y-4">
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="text-sm font-semibold text-gray-900">Datos</h2>
            <dl class="mt-2 space-y-2 text-sm">
                <div><dt class="text-xs text-gray-500">Ubicación</dt><dd><?= $this->e(implode(' · ', array_filter([$municipio, $territorio->getAttribute('zona'), $territorio->getAttribute('barrio')])) ?: '—') ?></dd></div>
                <div><dt class="text-xs text-gray-500">Puesto de votación</dt><dd><?= $this->e($puesto ?? '—') ?></dd></div>
                <div><dt class="text-xs text-gray-500">Equipo</dt><dd><?= $equipo === null ? 'Sin equipo' : ($puedeVerEquipos ? '<a class="text-primary-700 hover:underline" href="/equipos/' . (int) $equipo['id'] . '">' . $this->e($equipo['nombre']) . '</a>' : $this->e($equipo['nombre'])) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Responsable</dt><dd><?= $responsable === null ? '—' : ($puedeVerVoluntarios ? '<a class="text-primary-700 hover:underline" href="/voluntarios/' . (int) $responsable['id'] . '">' . $this->e($responsable['nombre']) . '</a>' : $this->e($responsable['nombre'])) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Fechas</dt><dd><?= $this->e(B::fechaCorta($territorio->getAttribute('fecha_inicio') === null ? null : (string) $territorio->getAttribute('fecha_inicio'))) ?> → <?= $this->e(B::fechaCorta($territorio->getAttribute('fecha_fin') === null ? null : (string) $territorio->getAttribute('fecha_fin'))) ?></dd></div>
                <?php if ($territorio->getAttribute('notas')): ?><div><dt class="text-xs text-gray-500">Notas</dt><dd class="whitespace-pre-line"><?= $this->e($territorio->getAttribute('notas')) ?></dd></div><?php endif; ?>
            </dl>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="text-sm font-semibold text-gray-900">Ritmo (últimos 14 días)</h2>
            <ul class="mt-2 space-y-1 text-xs">
                <?php foreach ($ritmo as $d): ?>
                    <li class="flex items-center gap-2">
                        <span class="w-12 shrink-0 text-gray-500"><?= $this->e(substr($d['fecha'], 8, 2) . '/' . substr($d['fecha'], 5, 2)) ?></span>
                        <span class="h-2 flex-1 rounded-full bg-gray-100"><span class="block h-2 rounded-full bg-primary-600 <?= $anchos[(int) round($d['visitas'] / $maximo * 12)] ?>"></span></span>
                        <span class="w-8 shrink-0 text-right text-gray-700"><?= (int) $d['visitas'] ?></span>
                    </li>
                <?php endforeach; ?>
            </ul>
        </section>

        <?php if ($puedeGestionar): ?>
            <form method="post" action="/brigadas/territorios/<?= $id ?>/estado" class="rounded-lg border border-gray-200 bg-white p-5">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <label for="estado" class="block text-xs text-gray-500">Cambiar el estado</label>
                <select id="estado" name="estado" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <?php foreach (BrigadasSupport::ESTADOS_TERRITORIO as $k => $etiqueta): ?>
                        <option value="<?= $this->e($k) ?>" <?= (string) $territorio->getAttribute('estado') === $k ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
                    <?php endforeach; ?>
                </select>
                <button type="submit" class="mt-3 w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Guardar estado</button>
                <p class="mt-1 text-xs text-gray-500">Un territorio terminado no recibe más visitas hasta que lo reabras.</p>
            </form>
        <?php endif; ?>
    </aside>
</div>
<?php $this->endSection(); ?>
