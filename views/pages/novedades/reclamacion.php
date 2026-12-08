<?php
/**
 * Detalle de una reclamación: hechos, fotos, historial y gestión jurídica (Fase E).
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed> $r reclamación con evidencias e historial
 * @var bool $puedeGestionar
 * @var list<array{id: int, nombre: string}> $abogados
 */

use App\Services\NovedadService;

$this->extend('layouts/app');
$this->section('content');

$nombre = static fn (string $e): string => ucfirst(str_replace('_', ' ', $e));
$campo = 'mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Reclamación #' . (int) $r['id'] . ': ' . $r['causal_etiqueta'],
    'descripcion' => 'Mesa ' . $r['mesa_numero'] . ' · ' . $r['puesto'] . ' · ' . $r['municipio'] . ($r['cargo'] !== null ? ' · ' . $r['cargo'] : ''),
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3 text-sm text-gray-600">
    <a href="/dia-d/reclamaciones" class="text-primary-600 hover:underline">&larr; Volver a reclamaciones</a>
    <?= $this->include('components/badge', ['texto' => $nombre((string) $r['estado']), 'variante' => 'neutro']) ?>
    <?= $this->include('components/badge', ['texto' => 'Jurado: ' . $nombre((string) $r['respuesta_jurado']), 'variante' => $r['respuesta_jurado'] === 'pendiente' ? 'aviso' : 'info']) ?>
    <a href="/dia-d/reclamaciones/<?= (int) $r['id'] ?>/pdf" class="rounded-lg border border-gray-300 bg-white px-3 py-1 text-gray-700 hover:bg-gray-50">Ficha en PDF</a>
    <?php if ($r['precount_record_id'] !== null): ?>
        <a href="/dia-d/acta/<?= (int) $r['precount_record_id'] ?>" class="text-primary-600 hover:underline">Ver el acta vinculada</a>
    <?php endif; ?>
</div>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="space-y-4 lg:col-span-2">
        <div class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="mb-2 text-sm font-semibold text-gray-900">Hechos</h2>
            <p class="whitespace-pre-line text-sm text-gray-700"><?= $this->e($r['hechos']) ?></p>
            <dl class="mt-4 grid gap-2 text-sm sm:grid-cols-2">
                <div class="sm:col-span-2"><dt class="text-xs text-gray-500">Petición</dt><dd class="whitespace-pre-line"><?= $this->e($r['peticion'] ?? 'No indicada') ?></dd></div>
                <div><dt class="text-xs text-gray-500">Presentada</dt><dd><?= $this->e($r['presentada_at']) ?> por <?= $this->e($r['presentada_por_nombre']) ?></dd></div>
                <div><dt class="text-xs text-gray-500">Recuento</dt><dd><?= $r['recuento_realizado'] === null ? 'Sin dato' : ($r['recuento_realizado'] ? 'Se realizó' : 'No se realizó') ?></dd></div>
                <?php if ($r['detalle_respuesta'] !== null): ?>
                    <div class="sm:col-span-2"><dt class="text-xs text-gray-500">Detalle de la respuesta del jurado</dt><dd class="whitespace-pre-line"><?= $this->e($r['detalle_respuesta']) ?></dd></div>
                <?php endif; ?>
                <div><dt class="text-xs text-gray-500">Abogado</dt><dd><?= $this->e($r['abogado_nombre'] ?? 'Sin asignar') ?></dd></div>
                <?php if ($r['nota_juridica'] !== null): ?>
                    <div class="sm:col-span-2"><dt class="text-xs text-gray-500">Nota jurídica</dt><dd class="whitespace-pre-line"><?= $this->e($r['nota_juridica']) ?></dd></div>
                <?php endif; ?>
            </dl>
        </div>

        <?php if ($r['evidencias'] !== []): ?>
            <div class="rounded-lg border border-gray-200 bg-white p-4">
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Fotos (<?= count($r['evidencias']) ?>) <?php if ($r['requiere_revision_foto']): ?><?= $this->include('components/badge', ['texto' => 'Foto a revisar', 'variante' => 'aviso']) ?><?php endif; ?></h2>
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    <?php foreach ($r['evidencias'] as $e): ?>
                        <div>
                            <a href="<?= $this->e($e['url']) ?>" target="_blank" rel="noopener">
                                <img src="<?= $this->e($e['url']) ?>" alt="Foto de la reclamación" loading="lazy" class="h-40 w-full rounded-lg border border-gray-200 object-cover">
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
                <?php foreach ($r['historial'] as $h): ?>
                    <li><span class="text-xs text-gray-500"><?= $this->e($h['created_at']) ?></span>
                        <?= $this->e($h['accion']) ?> &middot; <?= $this->e($h['usuario'] ?? '—') ?></li>
                <?php endforeach; ?>
            </ul>
        </div>
    </section>

    <?php if ($puedeGestionar): ?>
        <section class="rounded-lg border border-gray-200 bg-white p-4">
            <h2 class="mb-3 text-sm font-semibold text-gray-900">Gestión jurídica</h2>
            <form method="post" action="/dia-d/reclamaciones/<?= (int) $r['id'] ?>" class="space-y-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <div>
                    <label for="estado" class="block text-sm font-medium text-gray-700">Estado</label>
                    <select id="estado" name="estado" class="<?= $campo ?>">
                        <?php foreach (NovedadService::ESTADOS_RECLAMACION as $e): ?>
                            <option value="<?= $this->e($e) ?>" <?= $r['estado'] === $e ? 'selected' : '' ?>><?= $this->e($nombre($e)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="abogado_id" class="block text-sm font-medium text-gray-700">Abogado</label>
                    <select id="abogado_id" name="abogado_id" class="<?= $campo ?>">
                        <option value="">Sin asignar</option>
                        <?php foreach ($abogados as $u): ?>
                            <option value="<?= (int) $u['id'] ?>" <?= (int) ($r['abogado_id'] ?? 0) === $u['id'] ? 'selected' : '' ?>><?= $this->e($u['nombre']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="respuesta_jurado" class="block text-sm font-medium text-gray-700">Respuesta del jurado</label>
                    <select id="respuesta_jurado" name="respuesta_jurado" class="<?= $campo ?>">
                        <?php foreach (NovedadService::RESPUESTAS as $e): ?>
                            <option value="<?= $this->e($e) ?>" <?= $r['respuesta_jurado'] === $e ? 'selected' : '' ?>><?= $this->e($nombre($e)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div>
                    <label for="detalle_respuesta" class="block text-sm font-medium text-gray-700">Detalle de la respuesta</label>
                    <textarea id="detalle_respuesta" name="detalle_respuesta" rows="2" maxlength="1000" class="<?= $campo ?>"><?= $this->e($r['detalle_respuesta'] ?? '') ?></textarea>
                </div>
                <div>
                    <label for="recuento_realizado" class="block text-sm font-medium text-gray-700">¿Se recontaron los votos?</label>
                    <select id="recuento_realizado" name="recuento_realizado" class="<?= $campo ?>">
                        <option value="" <?= $r['recuento_realizado'] === null ? 'selected' : '' ?>>Sin dato</option>
                        <option value="1" <?= $r['recuento_realizado'] === true ? 'selected' : '' ?>>Sí</option>
                        <option value="0" <?= $r['recuento_realizado'] === false ? 'selected' : '' ?>>No</option>
                    </select>
                </div>
                <div>
                    <label for="nota_juridica" class="block text-sm font-medium text-gray-700">Nota jurídica</label>
                    <textarea id="nota_juridica" name="nota_juridica" rows="4" maxlength="4000" class="<?= $campo ?>"
                              placeholder="Obligatoria (mínimo 10 caracteres) para cerrar"><?= $this->e($r['nota_juridica'] ?? '') ?></textarea>
                </div>
                <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar</button>
            </form>
        </section>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
