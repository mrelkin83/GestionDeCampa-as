<?php
/**
 * Captura de acta.
 *
 * Los campos van grandes y con teclado numerico: se llena de pie, con una
 * mano y a veces con poca luz. El acta se guarda en el dispositivo al
 * enviar el formulario y de ahi sale a la API.
 *
 * @var App\Core\View $this
 */

$this->extend('layouts/testigos');
$this->section('content');
?>
<div data-reclamar-avisos class="mb-4 hidden space-y-2" role="status"></div>

<form data-form-acta class="space-y-4">
    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <p class="text-xs uppercase tracking-wide text-gray-500">Mesa</p>
        <p data-mesa-numero class="text-lg font-semibold text-gray-900">—</p>

        <label class="mt-4 block text-sm font-medium text-gray-700" for="election_position_id">Cargo</label>
        <select id="election_position_id" name="election_position_id" required
                class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">
            <option value="">Elige el cargo</option>
        </select>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <h2 class="mb-3 text-sm font-semibold text-gray-900">Votos por candidato</h2>
        <div data-candidatos>
            <p class="text-sm text-gray-500">Elige el cargo para ver los candidatos.</p>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <h2 class="mb-3 text-sm font-semibold text-gray-900">Totales</h2>

        <label class="block text-sm font-medium text-gray-700" for="total_sufragantes">Total de sufragantes</label>
        <input id="total_sufragantes" name="total_sufragantes" type="number" min="0" inputmode="numeric" required
               class="mb-4 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <label class="block text-sm font-medium text-gray-700" for="votos_blanco">Votos en blanco</label>
        <input id="votos_blanco" name="votos_blanco" type="number" min="0" value="0" inputmode="numeric" required
               class="mb-4 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <label class="block text-sm font-medium text-gray-700" for="votos_nulos">Votos nulos</label>
        <input id="votos_nulos" name="votos_nulos" type="number" min="0" value="0" inputmode="numeric" required
               class="mb-4 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <label class="block text-sm font-medium text-gray-700" for="votos_no_marcados">Tarjetones no marcados</label>
        <input id="votos_no_marcados" name="votos_no_marcados" type="number" min="0" value="0" inputmode="numeric" required
               class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <p data-aviso-suma class="mt-3 hidden rounded-lg bg-amber-50 px-3 py-2 text-sm text-amber-800"></p>

        <p class="mt-3 text-xs text-gray-500">
            La suma de votos de candidatos, blanco, nulos y no marcados tiene
            que cuadrar con los sufragantes. Si no cuadra, la app te avisa y
            puedes enviar el acta de todos modos: queda observada para que la
            revise un coordinador.
        </p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <p class="block text-sm font-medium text-gray-700">
            Fotos del acta (hasta <span data-fotos-maximo>5</span>)
        </p>

        <?= $this->include('pages/testigos/guia-encuadre') ?>

        <div class="mt-2 grid grid-cols-2 gap-2">
            <label class="flex cursor-pointer items-center justify-center rounded-lg border border-primary-600 px-3 py-3 text-center text-sm font-medium text-primary-700">
                Tomar foto
                <input type="file" accept="image/*" capture="environment" data-foto-entrada class="hidden">
            </label>
            <label class="flex cursor-pointer items-center justify-center rounded-lg border border-gray-300 px-3 py-3 text-center text-sm font-medium text-gray-700">
                Elegir de la galeria
                <input type="file" accept="image/*" multiple data-foto-entrada class="hidden">
            </label>
        </div>

        <div data-calidad-panel role="alert" class="mt-2 hidden"></div>
        <p data-fotos-mensaje class="mt-2 hidden rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800"></p>
        <ul data-fotos-miniaturas class="mt-3 grid grid-cols-3 gap-2"></ul>
        <p class="mt-2 text-xs text-gray-500">
            La app reduce cada foto antes de guardarla. Queda con su huella
            digital, que es la prueba de que el archivo es el que reportaste.
            <span data-fotos-contador>0 de 5 fotos.</span>
        </p>

        <label class="mt-4 block text-sm font-medium text-gray-700" for="observaciones">Observaciones</label>
        <textarea id="observaciones" name="observaciones" rows="3"
                  class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-base"></textarea>
    </div>

    <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-4 text-base font-semibold text-white">
        Guardar y enviar
    </button>

    <p class="pb-2 text-center text-xs text-gray-500">
        Se guarda en el telefono antes de salir: no se pierde aunque falle la red.
    </p>
</form>
<?php $this->endSection(); ?>
