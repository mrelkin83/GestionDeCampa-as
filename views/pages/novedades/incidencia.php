<?php
/**
 * Detalle de una incidencia: datos, fotos, historial y formulario de gestión (Fase E).
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed> $i incidencia con evidencias e historial
 * @var bool $puedeGestionar
 * @var list<array{id: int, nombre: string}> $asignables
 */

use App\Services\NovedadService;

$this->extend('layouts/app');
$this->section('content');

$gravedadVariante = ['critica' => 'error', 'alta' => 'aviso', 'media' => 'info', 'baja' => 'neutro'];
$nombreEstado = static fn (string $e): string => ucfirst(str_replace('_', ' ', $e));
$campo = 'mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Incidencia #' . (int) $i['id'] . ': ' . $i['tipo_etiqueta'],
    'descripcion' => ($i['mesa_numero'] !== null ? 'Mesa ' . $i['mesa_numero'] . ' · ' : 'Puesto completo · ') . $i['puesto'] . ' · ' . $i['municipio'],
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3 text-sm text-gray-600">
    <a href="/dia-d/incidencias" class="text-primary-600 hover:underline">&larr; Volver a incidencias</a>
    <?= $this->include('components/badge', ['texto' => ucfirst((string) $i['gravedad']), 'variante' => $gravedadVariante[$i['gravedad']] ?? 'neutro']) ?>
    <?= $this->include('components/badge', ['texto' => $nombreEstado((string) $i['estado']), 'variante' => 'neutro']) ?>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="space-y-4 lg:col-span-2">
        <div class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="mb-2 text-sm font-semibold text-gray-900">Descripción</h2>
            <p class="whitespace-pre-line text-sm text-gray-700"><?= $this->e($i['descripcion']) ?></p>
            <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                <div><dt class="text-xs text-gray-500">Ocurrida</dt><dd><?= $this->e($i['ocurrida_at']) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Reportada por</dt><dd><?= $this->e($i['reportado_por_nombre']) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Asignada a</dt><dd><?= $this->e($i['asignada_a_nombre'] ?? 'Sin asignar') ?></dd></div>
                <?php if ($i['latitud'] !== null): ?>
                    <div><dt class="text-xs text-gray-500">Ubicación</dt>
                        <dd><a class="text-primary-600 hover:underline" target="_blank" rel="noopener"
                               href="https://www.google.com/maps?q=<?= $this->e((string) $i['latitud']) ?>,<?= $this->e((string) $i['longitud']) ?>">Ver en el mapa</a></dd></div>
                <?php endif; ?>
                <?php if ($i['nota_resolucion'] !== null): ?>
                    <div class="sm:col-span-2"><dt class="text-xs text-gray-500">Nota de atención</dt><dd class="whitespace-pre-line"><?= $this->e($i['nota_resolucion']) ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>

        <?php if ($i['evidencias'] !== []): ?>
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Fotos (<?= count($i['evidencias']) ?>) <?php if ($i['requiere_revision_foto']): ?><?= $this->include('components/badge', ['texto' => 'Foto a revisar', 'variante' => 'aviso']) ?><?php endif; ?></h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <?php foreach ($i['evidencias'] as $e): ?>
                        <div>
                            <a href="<?= $this->e($e['url']) ?>" target="_blank" rel="noopener">
                                <img src="<?= $this->e($e['url']) ?>" alt="Foto de la incidencia" loading="lazy" class="h-40 w-full rounded-lg border border-gray-200 object-cover">
                            </a>
                            <?= $this->include('components/calidad-evidencia', ['calidad' => $e['calidad']]) ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        <?php endif; ?>

        <div class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="mb-2 text-sm font-semibold text-gray-900">Historial</h2>
            <ul class="space-y-1 text-sm text-gray-700">
                <?php foreach ($i['historial'] as $h): ?>
                    <li><span class="text-xs text-gray-500"><?= $this->e($h['created_at']) ?></span>
                        <?= $this->e($h['accion']) ?> &middot; <?= $this->e($h['usuario'] ?? '—') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <?php if ($puedeGestionar): ?>
        <section class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="mb-3 text-sm font-semibold text-gray-900">Atender</h2>
            <form method="post" action="/dia-d/incidencias/<?= (int) $i['id'] ?>" class="space-y-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <div>
                    <label for="estado" class="block text-sm font-medium text-gray-700">Estado</label>
                    <select id="estado" name="estado" class="<?= $campo ?>">
                        <?php foreach (NovedadService::ESTADOS_INCIDENCIA as $e): ?>
                            <option value="<?= $this->e($e) ?>" <?= $i['estado'] === $e ? 'selected' : '' ?>><?= $this->e($nombreEstado($e)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="gravedad" class="block text-sm font-medium text-gray-700">Gravedad</label>
                    <select id="gravedad" name="gravedad" class="<?= $campo ?>">
                        <?php foreach (NovedadService::GRAVEDADES as $g): ?>
                            <option value="<?= $this->e($g) ?>" <?= $i['gravedad'] === $g ? 'selected' : '' ?>><?= $this->e(ucfirst($g)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="asignada_a" class="block text-sm font-medium text-gray-700">Asignar a</label>
                    <select id="asignada_a" name="asignada_a" class="<?= $campo ?>">
                        <option value="">Sin asignar</option>
                        <?php foreach ($asignables as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (int) ($i['asignada_a'] ?? 0) === $u['id'] ? 'selected' : '' ?>><?= $this->e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="nota" class="block text-sm font-medium text-gray-700">Nota</label>
                    <textarea id="nota" name="nota" rows="4" maxlength="2000" class="<?= $campo ?>"
                              placeholder="Obligatoria (mínimo 10 caracteres) al resolver o descartar"><?= $this->e($i['nota_resolucion'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar</button>
            </form>
        </section>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
