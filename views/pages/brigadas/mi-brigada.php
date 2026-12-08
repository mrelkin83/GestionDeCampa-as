<?php
/**
 * "Mi brigada": pantalla para el celular (360 px) de quien sale a la calle. La logica vive en assets/js/mi-brigada.js y
 * assets/js/brigada-vista.js; aqui solo hay marcado y datos en atributos data-* (CSP bloqueante: nada en linea).
 * Sin modo offline: si no hay senal, la pantalla avisa y conserva lo escrito para reintentar.
 *
 * @var App\Core\View $this
 * @var list<array<string, mixed>> $territorios
 * @var array<string, mixed> $contador
 * @var list<array<string, mixed>> $recientes
 * @var array<string, string> $resultados
 * @var list<string> $documentos
 */

$this->extend('layouts/app');
$this->section('content');

$unico = count($territorios) === 1;
?>
<div data-brigada
     data-base-url="/brigadas/mi-brigada"
     data-csrf="<?= $this->e($csrf) ?>"
     data-resultados="<?= $this->e((string) json_encode($resultados, JSON_UNESCAPED_UNICODE)) ?>"
     class="mx-auto max-w-xl">

    <header class="mb-4">
        <h1 class="text-2xl font-semibold text-gray-900">Mi brigada</h1>
        <p class="mt-1 text-sm text-gray-500">Registra cada casa que visitas. Solo ves los territorios de tus equipos.</p>
        <p class="mt-1 text-xs text-gray-500">Necesita conexión a internet: sin señal no se guarda la visita, pero lo que escribiste se conserva para reintentar.</p>
    </header>

    <section class="mb-4 rounded-lg border border-gray-200 bg-white p-4" aria-live="polite">
        <p class="text-xs uppercase tracking-wide text-gray-500">Hoy llevas</p>
        <p class="text-4xl font-bold text-gray-900"><span data-contador-total><?= (int) $contador['total'] ?></span> <span class="text-base font-medium text-gray-500">visitas</span></p>
        <p class="mt-1 text-xs text-gray-500">
            <span data-contador-contactado><?= (int) $contador['contactado'] ?></span> contactados ·
            <span data-contador-ausente><?= (int) $contador['ausente'] ?></span> ausentes ·
            <span data-contador-rechazo><?= (int) $contador['rechazo'] ?></span> rechazos ·
            <span data-contador-volver><?= (int) $contador['volver'] ?></span> por volver
        </p>
    </section>

    <p data-aviso class="mb-3 hidden rounded-lg border px-4 py-3 text-sm" role="alert"></p>

    <?php if ($territorios === []): ?>
        <?= $this->include('components/vacio', [
            'titulo' => 'No tienes territorios asignados',
            'texto' => 'Pídele a la coordinación que te agregue a un equipo con territorios. Tu usuario debe estar enlazado a tu ficha de voluntario.',
        ]) ?>
    <?php else: ?>
        <ul class="mb-4 space-y-3" data-territorios>
            <?php foreach ($territorios as $t): ?>
                <li class="rounded-lg border border-gray-200 bg-white p-4">
                    <p class="text-base font-semibold text-gray-900"><?= $this->e($t['nombre']) ?></p>
                    <p class="text-xs text-gray-500">
                        <?= $this->e(implode(' · ', array_filter([$t['municipio'], $t['zona'], $t['barrio'], $t['equipo']])) ?: 'Sin ubicación') ?>
                        · <?= number_format((int) $t['viviendas_estimadas'], 0, ',', '.') ?> viviendas
                    </p>
                    <button type="button" data-abrir="<?= (int) $t['id'] ?>" data-nombre="<?= $this->e($t['nombre']) ?>"
                            class="mt-3 w-full rounded-lg bg-primary-600 px-4 py-4 text-lg font-semibold text-white hover:bg-primary-700">
                        Registrar visita
                    </button>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form data-formulario class="<?= $unico ? '' : 'hidden ' ?>mb-6 space-y-4 rounded-lg border-2 border-primary-300 bg-white p-4" novalidate>
        <input type="hidden" name="territorio_id" value="<?= $unico ? (int) $territorios[0]['id'] : '' ?>" data-territorio>
        <h2 class="text-base font-semibold text-gray-900">Nueva visita <span class="text-sm font-normal text-gray-500" data-territorio-nombre><?= $unico ? '· ' . $this->e($territorios[0]['nombre']) : '' ?></span></h2>

        <div>
            <label for="b-direccion" class="block text-sm font-medium text-gray-700">Dirección de la casa</label>
            <input type="text" id="b-direccion" name="direccion" maxlength="255" autocomplete="off" required
                   class="mt-1 w-full rounded-lg border border-gray-300 px-4 py-3 text-base" placeholder="Ej.: Calle 5 # 3-21">
        </div>

        <fieldset>
            <legend class="block text-sm font-medium text-gray-700">¿Qué pasó?</legend>
            <div class="mt-2 grid grid-cols-2 gap-2">
                <?php foreach ($resultados as $clave => $etiqueta): ?>
                    <label class="flex cursor-pointer items-center gap-2 rounded-lg border border-gray-300 px-3 py-3 text-sm font-medium text-gray-800">
                        <input type="radio" name="resultado" value="<?= $this->e($clave) ?>" class="h-5 w-5 text-primary-600">
                        <?= $this->e($etiqueta) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div>
            <label for="b-observaciones" class="block text-sm font-medium text-gray-700">Observación (opcional)</label>
            <textarea id="b-observaciones" name="observaciones" rows="2" maxlength="1000" class="mt-1 w-full rounded-lg border border-gray-300 px-4 py-3 text-base"></textarea>
            <p class="mt-1 text-xs text-amber-700">No escribas nombres, cédulas ni teléfonos aquí.</p>
        </div>

        <div class="hidden space-y-3 rounded-lg border border-gray-200 bg-gray-50 p-3" data-persona>
            <label class="flex items-start gap-2 text-sm font-medium text-gray-800">
                <input type="checkbox" name="autoriza_datos" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-primary-600" data-autoriza>
                <span>La persona me autoriza a guardar sus datos (Ley 1581)</span>
            </label>
            <p class="text-xs text-gray-500">Si no marca esta casilla, solo se cuenta la visita: no se guarda ningún dato personal.</p>
            <div class="hidden space-y-3" data-datos-persona>
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label for="b-tipo" class="block text-xs text-gray-500">Tipo</label>
                        <select id="b-tipo" name="tipo_documento" class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-3 text-base">
                            <?php foreach ($documentos as $d): ?><option value="<?= $this->e($d) ?>"><?= $this->e($d) ?></option><?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-span-2">
                        <label for="b-documento" class="block text-xs text-gray-500">Documento</label>
                        <input type="text" id="b-documento" name="documento" inputmode="numeric" maxlength="20" autocomplete="off" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-2">
                    <div>
                        <label for="b-nombre" class="block text-xs text-gray-500">Primer nombre</label>
                        <input type="text" id="b-nombre" name="primer_nombre" maxlength="50" autocomplete="off" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base">
                    </div>
                    <div>
                        <label for="b-apellido" class="block text-xs text-gray-500">Primer apellido</label>
                        <input type="text" id="b-apellido" name="primer_apellido" maxlength="50" autocomplete="off" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base">
                    </div>
                </div>
                <div>
                    <label for="b-celular" class="block text-xs text-gray-500">Celular (opcional)</label>
                    <input type="tel" id="b-celular" name="celular" inputmode="tel" maxlength="20" autocomplete="off" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-3 text-base">
                </div>
                <label class="flex items-start gap-2 text-sm text-gray-800">
                    <input type="checkbox" name="autoriza_comunicaciones" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-primary-600">
                    <span>También autoriza que la campaña le escriba o llame</span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-800">
                    <input type="checkbox" name="autoriza_sensibles" value="1" class="mt-0.5 h-5 w-5 rounded border-gray-300 text-primary-600" data-sensibles>
                    <span>Autoriza registrar su opinión política (dato sensible)</span>
                </label>
                <div class="hidden" data-intencion>
                    <label for="b-intencion" class="block text-xs text-gray-500">Intención de voto</label>
                    <select id="b-intencion" name="intencion_voto" class="mt-1 w-full rounded-lg border border-gray-300 px-2 py-3 text-base">
                        <option value="sin_definir">Sin definir</option>
                        <option value="a_favor">A favor</option>
                        <option value="indeciso">Indeciso</option>
                        <option value="en_contra">En contra</option>
                    </select>
                </div>
            </div>
        </div>

        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" data-ubicacion class="h-5 w-5 rounded border-gray-300 text-primary-600">
            Incluir mi ubicación (opcional; el teléfono te la pedirá)
        </label>

        <div class="flex gap-3">
            <button type="submit" data-enviar class="flex-1 rounded-lg bg-primary-600 px-4 py-4 text-lg font-semibold text-white hover:bg-primary-700 disabled:opacity-60">Guardar visita</button>
            <button type="button" data-cancelar class="rounded-lg border border-gray-300 px-4 py-4 text-sm font-medium text-gray-700 hover:bg-gray-50">Cerrar</button>
        </div>
    </form>

    <section class="rounded-lg border border-gray-200 bg-white p-4">
        <h2 class="text-sm font-semibold text-gray-900">Lo que registraste hoy</h2>
        <ul class="mt-2 divide-y divide-gray-100 text-sm" data-recientes>
            <?php foreach ($recientes as $r): ?>
                <li class="flex items-center justify-between gap-2 py-2">
                    <span class="min-w-0 truncate text-gray-900"><?= $this->e($r['direccion']) ?></span>
                    <span class="shrink-0 text-xs text-gray-500"><?= $this->e(\App\Services\Brigadas\BrigadasSupport::RESULTADOS[(string) $r['resultado']] ?? $r['resultado']) ?> · <?= $this->e(substr((string) $r['fecha_hora'], 11, 5)) ?></span>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="mt-2 text-xs text-gray-500 <?= $recientes === [] ? '' : 'hidden' ?>" data-sin-recientes>Todavía no has registrado visitas hoy.</p>
    </section>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<?php // Sin script en linea (CSP bloqueante): la configuracion viaja en data-* de [data-brigada]. ?>
<script src="<?= asset('assets/js/brigada-vista.js') ?>" defer></script>
<script src="<?= asset('assets/js/mi-brigada.js') ?>" defer></script>
<?php $this->endSection(); ?>
