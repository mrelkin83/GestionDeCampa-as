<?php
/**
 * Novedades del testigo: reportar una incidencia o registrar una reclamación
 * ante los jurados de votación (Decreto 2241 de 1986, arts. 122 y 192).
 *
 * Un solo formulario con dos modos (los botones de arriba) para compartir la
 * captura de fotos. Todo se guarda primero en el teléfono y sale por la misma
 * cola que las actas, así que funciona sin conexión.
 *
 * @var App\Core\View $this
 */

use App\Services\NovedadService;

$this->extend('layouts/testigos');
$this->section('content');

$campo = 'mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base';
?>
<div class="mb-3 grid grid-cols-2 gap-2" role="tablist" aria-label="Tipo de novedad">
    <button type="button" role="tab" data-modo-boton="incidencia"
            class="rounded-lg border border-primary-600 bg-primary-600 px-3 py-3 text-sm font-semibold text-white">
        Reportar incidencia
    </button>
    <button type="button" role="tab" data-modo-boton="reclamacion"
            class="rounded-lg border border-gray-300 bg-white px-3 py-3 text-sm font-semibold text-gray-700">
        Registrar reclamación
    </button>
</div>

<form data-form-novedad data-modo="incidencia" class="space-y-4" novalidate>
    <div data-solo-reclamacion class="hidden rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900">
        <p class="font-semibold">Cómo se presenta una reclamación</p>
        <p class="mt-1">
            La reclamación se presenta <strong>por escrito a los jurados de votación, antes de firmar el acta</strong>.
            Pide que te reciban el escrito y <strong>fotografía tu copia recibida o firmada</strong>: esa foto es la
            prueba que usarán los abogados. Aquí solo la registras para que se le haga seguimiento.
        </p>
    </div>

    <div data-reclamar-prefill class="hidden rounded-lg bg-blue-50 px-3 py-2 text-sm text-blue-900"></div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <label class="block text-sm font-medium text-gray-700" for="ubicacion">
            <span data-etiqueta-ubicacion>Mesa o puesto</span>
        </label>
        <select id="ubicacion" name="ubicacion" class="<?= $campo ?>">
            <option value="">Cargando tus mesas...</option>
        </select>

        <div data-solo-incidencia>
            <label class="mt-4 block text-sm font-medium text-gray-700" for="tipo">¿Qué pasó?</label>
            <select id="tipo" name="tipo" class="<?= $campo ?>">
                <option value="">Elige el tipo de incidencia</option>
                <?php foreach (NovedadService::TIPOS as $clave => [$etiqueta]): ?>
                    <option value="<?= $this->e($clave) ?>"><?= $this->e($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
        </div>

        <div data-solo-reclamacion class="hidden">
            <label class="mt-4 block text-sm font-medium text-gray-700" for="cargo">Cargo (opcional)</label>
            <select id="cargo" name="cargo" class="<?= $campo ?>">
                <option value="">No indicar</option>
            </select>

            <label class="mt-4 block text-sm font-medium text-gray-700" for="causal">Motivo de la reclamación</label>
            <select id="causal" name="causal" class="<?= $campo ?>">
                <option value="">Elige la causal</option>
                <?php foreach (NovedadService::CAUSALES as $clave => [$etiqueta, $explicacion]): ?>
                    <option value="<?= $this->e($clave) ?>" data-explicacion="<?= $this->e($explicacion) ?>"><?= $this->e($etiqueta) ?></option>
                <?php endforeach; ?>
            </select>
            <p data-causal-explicacion class="mt-2 hidden rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-700"></p>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <label class="block text-sm font-medium text-gray-700" for="texto">
            <span data-etiqueta-texto>Describe lo que pasó (mínimo 10 caracteres)</span>
        </label>
        <textarea id="texto" name="texto" rows="5" maxlength="2000" class="<?= $campo ?>"></textarea>
        <p data-texto-contador class="mt-1 text-right text-xs text-gray-500">0 caracteres</p>

        <div data-solo-reclamacion class="hidden">
            <label class="mt-3 block text-sm font-medium text-gray-700" for="peticion">Qué pediste a los jurados (opcional)</label>
            <input id="peticion" name="peticion" type="text" maxlength="1000" placeholder="Por ejemplo: recuento de votos"
                   class="<?= $campo ?>">

            <label class="mt-4 block text-sm font-medium text-gray-700" for="respuesta_jurado">¿Qué respondieron los jurados?</label>
            <select id="respuesta_jurado" name="respuesta_jurado" class="<?= $campo ?>">
                <option value="pendiente">Todavía no responden</option>
                <option value="aceptada">Aceptaron la reclamación</option>
                <option value="rechazada">La rechazaron</option>
                <option value="no_recibida">No quisieron recibirla</option>
            </select>

            <label class="mt-4 block text-sm font-medium text-gray-700" for="detalle_respuesta">Detalle de la respuesta (opcional)</label>
            <input id="detalle_respuesta" name="detalle_respuesta" type="text" maxlength="1000" class="<?= $campo ?>">

            <label class="mt-4 block text-sm font-medium text-gray-700" for="recuento_realizado">¿Recontaron los votos?</label>
            <select id="recuento_realizado" name="recuento_realizado" class="<?= $campo ?>">
                <option value="">Sin dato</option>
                <option value="1">Sí</option>
                <option value="0">No</option>
            </select>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <p class="block text-sm font-medium text-gray-700">
            <span data-etiqueta-fotos>Fotos de lo ocurrido</span> (hasta <span data-fotos-maximo>5</span>)
        </p>

        <div class="mt-2 grid grid-cols-2 gap-2">
            <label class="flex cursor-pointer items-center justify-center rounded-lg border border-primary-600 px-3 py-3 text-center text-sm font-medium text-primary-700">
                Tomar foto
                <input type="file" accept="image/*" capture="environment" data-foto-entrada class="hidden">
            </label>
            <label class="flex cursor-pointer items-center justify-center rounded-lg border border-gray-300 px-3 py-3 text-center text-sm font-medium text-gray-700">
                Elegir de la galería
                <input type="file" accept="image/*" multiple data-foto-entrada class="hidden">
            </label>
        </div>

        <div data-calidad-panel role="alert" class="mt-2 hidden"></div>
        <p data-fotos-mensaje class="mt-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
        <ul data-fotos-miniaturas class="mt-3 grid grid-cols-3 gap-2"></ul>
        <p class="mt-2 text-xs text-gray-500">
            La app reduce cada foto antes de guardarla y queda con su huella digital.
            <span data-fotos-contador>0 de 5 fotos.</span>
        </p>
        <p data-solo-incidencia class="mt-2 text-xs text-gray-500">
            Si el teléfono lo permite, se guarda también tu ubicación para ubicar la incidencia.
        </p>
    </div>

    <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-4 text-base font-semibold text-white disabled:opacity-60">
        <span data-etiqueta-enviar>Guardar y enviar incidencia</span>
    </button>

    <p class="pb-2 text-center text-xs text-gray-500">
        Se guarda en el teléfono antes de salir: no se pierde aunque falle la red.
    </p>
</form>

<section class="mt-6" aria-label="Mis novedades">
    <h2 class="mb-2 text-sm font-semibold text-gray-900">Mis novedades</h2>
    <p data-novedades-estado class="mb-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
    <ul data-novedades-lista class="overflow-hidden rounded-xl border border-gray-200 bg-white">
        <li class="px-4 py-6 text-center text-sm text-gray-500">Cargando...</li>
    </ul>
    <input type="file" accept="image/*" capture="environment" data-adjuntar-entrada class="hidden">
</section>
<?php $this->endSection(); ?>
