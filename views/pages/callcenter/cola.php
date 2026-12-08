<?php
/**
 * Mi cola de llamadas: pantalla simple y rapida del operador. El sistema NO marca ni graba llamadas.
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed>|null $llamada
 * @var array{hechas: int, contactados: int, pendientes: int} $resumen
 * @var list<array{valor: string, texto: string}> $puntos
 * @var bool $puedeTransporte
 */

$this->extend('layouts/app');
$this->section('content');
$botones = [
    ['contesto', 'Contesto', 'bg-green-600 hover:bg-green-700'],
    ['no_contesto', 'No contesto', 'bg-gray-600 hover:bg-gray-700'],
    ['ocupado', 'Ocupado', 'bg-gray-600 hover:bg-gray-700'],
    ['buzon', 'Buzon de voz', 'bg-gray-600 hover:bg-gray-700'],
    ['numero_errado', 'Numero errado', 'bg-amber-600 hover:bg-amber-700'],
    ['volver_a_llamar', 'Volver a llamar', 'bg-blue-600 hover:bg-blue-700'],
    ['no_volver_a_llamar', 'No volver a llamar', 'bg-red-600 hover:bg-red-700'],
];
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Mi cola de llamadas',
    'descripcion' => 'Llama desde tu telefono y registra aqui el resultado. La plataforma no marca ni graba llamadas.',
]) ?>

<div class="mb-6 grid gap-4 sm:grid-cols-3">
    <?= $this->include('components/stat', ['titulo' => 'Llamadas hechas hoy', 'valor' => (string) $resumen['hechas']]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Contactados hoy', 'valor' => (string) $resumen['contactados']]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Llamada pendiente', 'valor' => $resumen['pendientes'] > 0 ? 'Si' : 'No']) ?>
</div>

<?php if ($llamada === null): ?>
    <section class="rounded-lg border border-gray-200 bg-white p-8 text-center">
        <p class="mb-6 text-sm text-gray-600">No tienes ninguna llamada asignada. Pide la siguiente cuando estes listo.</p>
        <form method="post" action="/callcenter/siguiente">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <button type="submit" class="rounded-xl bg-primary-600 px-10 py-5 text-xl font-semibold text-white hover:bg-primary-700">Siguiente llamada</button>
        </form>
    </section>
<?php else: ?>
    <?php $telefono = (string) ($llamada['telefono'] ?? ''); ?>
    <section class="mb-6 rounded-lg border border-gray-200 bg-white p-5">
        <p class="text-xs uppercase tracking-wide text-gray-500"><?= $this->e($llamada['campana_llamada']) ?></p>
        <h2 class="mt-1 text-2xl font-semibold text-gray-900"><?= $this->e($llamada['nombre_completo']) ?></h2>
        <dl class="mt-4 grid gap-3 text-sm sm:grid-cols-2">
            <div>
                <dt class="text-gray-500">Telefono</dt>
                <dd class="text-lg font-medium">
                    <a href="tel:<?= $this->e(preg_replace('/[^0-9+]/', '', $telefono)) ?>" class="text-primary-700 hover:underline"><?= $this->e($telefono) ?></a>
                </dd>
            </div>
            <div><dt class="text-gray-500">Barrio</dt><dd class="font-medium"><?= $this->e($llamada['barrio'] ?: 'Sin dato') ?></dd></div>
            <div><dt class="text-gray-500">Municipio</dt><dd class="font-medium"><?= $this->e($llamada['municipio'] ?: 'Sin dato') ?></dd></div>
            <div><dt class="text-gray-500">Puesto de votacion</dt><dd class="font-medium"><?= $this->e($llamada['puesto'] ?: 'Sin dato') ?></dd></div>
        </dl>
        <p class="mt-4 text-xs text-gray-500">Asignada a las <?= $this->e(substr((string) $llamada['asignada_at'], 11, 5)) ?>; vence a las <?= $this->e(substr((string) $llamada['asignacion_vence_at'], 11, 5)) ?>.</p>
    </section>

    <?php if ($llamada['guion_texto'] !== ''): ?>
        <section class="mb-6 rounded-lg border border-blue-200 bg-blue-50 p-5">
            <h3 class="mb-2 text-sm font-semibold text-blue-900">Guion: <?= $this->e($llamada['guion_titulo']) ?></h3>
            <p class="whitespace-pre-line text-base text-gray-900"><?= $this->e($llamada['guion_texto']) ?></p>
        </section>
    <?php endif; ?>

    <form method="post" action="/callcenter/llamadas/<?= (int) $llamada['id'] ?>/resultado" class="space-y-6" data-callcenter-form>
        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

        <?php if ($llamada['preguntas'] !== []): ?>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h3 class="mb-3 text-sm font-semibold text-gray-900">Respuestas (si contesto)</h3>
                <div class="space-y-4">
                    <?php foreach ($llamada['preguntas'] as $p): ?>
                        <div>
                            <label for="resp_<?= $this->e($p['clave']) ?>" class="block text-sm font-medium text-gray-700"><?= $this->e($p['texto']) ?></label>
                            <?php if ($p['opciones'] !== []): ?>
                                <select id="resp_<?= $this->e($p['clave']) ?>" name="respuestas[<?= $this->e($p['clave']) ?>]" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                    <option value="">Sin respuesta</option>
                                    <?php foreach ($p['opciones'] as $o): ?>
                                        <option value="<?= $this->e($o) ?>"><?= $this->e($o) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            <?php else: ?>
                                <input type="text" id="resp_<?= $this->e($p['clave']) ?>" name="respuestas[<?= $this->e($p['clave']) ?>]" maxlength="500" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endif; ?>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h3 class="mb-3 text-sm font-semibold text-gray-900">Datos que puedes actualizar (si contesto)</h3>
            <div class="grid gap-4 sm:grid-cols-2">
                <div>
                    <label for="puesto_confirmado" class="block text-sm font-medium text-gray-700">Confirma su puesto de votacion?</label>
                    <select id="puesto_confirmado" name="puesto_confirmado" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <option value="">Sin dato</option>
                        <option value="si">Si, lo confirma</option>
                        <option value="no">No, es otro</option>
                    </select>
                </div>
                <?php if ($puedeTransporte): ?>
                    <div>
                        <label for="necesita_transporte" class="block text-sm font-medium text-gray-700">Necesita transporte el dia D?</label>
                        <select id="necesita_transporte" name="necesita_transporte" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                            <option value="">Sin cambios (hoy: <?= (int) $llamada['necesita_transporte'] === 1 ? 'si' : 'no' ?>)</option>
                            <option value="1">Si necesita</option>
                            <option value="0">No necesita</option>
                        </select>
                    </div>
                    <?php if ($puntos !== []): ?>
                        <div>
                            <label for="punto_encuentro_id" class="block text-sm font-medium text-gray-700">Punto de encuentro</label>
                            <select id="punto_encuentro_id" name="punto_encuentro_id" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                                <option value="">Sin cambios</option>
                                <?php foreach ($puntos as $pt): ?>
                                    <option value="<?= $this->e($pt['valor']) ?>"><?= $this->e($pt['texto']) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>
                <?php endif; ?>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <div class="grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label for="observaciones" class="block text-sm font-medium text-gray-700">Observaciones</label>
                    <textarea id="observaciones" name="observaciones" rows="3" maxlength="2000" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
                </div>
                <div>
                    <label for="proxima_llamada_at" class="block text-sm font-medium text-gray-700">Volver a llamar el (opcional)</label>
                    <input type="datetime-local" id="proxima_llamada_at" name="proxima_llamada_at" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <p class="mt-1 text-xs text-gray-500">Solo se usa con "Volver a llamar". Sin fecha se programa mas tarde.</p>
                </div>
            </div>
        </section>

        <section>
            <h3 class="mb-3 text-sm font-semibold text-gray-900">Resultado de la llamada</h3>
            <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                <?php foreach ($botones as [$valor, $texto, $clases]): ?>
                    <button type="submit" name="resultado" value="<?= $this->e($valor) ?>"
                            <?= $valor === 'no_volver_a_llamar' ? 'data-confirmar-boton="La persona saldra de todas las colas de llamadas. Continuar?"' : '' ?>
                            class="rounded-xl px-4 py-5 text-lg font-semibold text-white <?= $this->e($clases) ?>"><?= $this->e($texto) ?></button>
                <?php endforeach; ?>
            </div>
        </section>
    </form>
<?php endif; ?>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/callcenter.js') ?>" defer></script>
<?php $this->endSection(); ?>
