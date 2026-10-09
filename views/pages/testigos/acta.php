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
            <p class="text-sm text-gray-500">Elige primero el cargo.</p>
        </div>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <h2 class="mb-3 text-sm font-semibold text-gray-900">Totales</h2>

        <label class="block text-sm font-medium text-gray-700" for="total_sufragantes">Total de sufragantes</label>
        <input id="total_sufragantes" name="total_sufragantes" type="number" min="0" inputmode="numeric" required
               class="mb-4 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <label class="block text-sm font-medium text-gray-700" for="votos_nulos">Votos nulos</label>
        <input id="votos_nulos" name="votos_nulos" type="number" min="0" value="0" inputmode="numeric" required
               class="mb-4 mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <label class="block text-sm font-medium text-gray-700" for="votos_no_marcados">Tarjetones no marcados</label>
        <input id="votos_no_marcados" name="votos_no_marcados" type="number" min="0" value="0" inputmode="numeric" required
               class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-3 text-base">

        <p class="mt-3 text-xs text-gray-500">
            La suma de votos, nulos y no marcados tiene que cuadrar con los
            sufragantes. Si no cuadra, el acta se acepta pero queda observada
            para que la revise un coordinador.
        </p>
    </div>

    <div class="rounded-xl border border-gray-200 bg-white p-4">
        <label class="block text-sm font-medium text-gray-700" for="imagen">Foto del acta</label>
        <input id="imagen" name="imagen" type="file" accept="image/*" capture="environment"
               class="mt-1 block w-full text-sm">
        <p class="mt-2 text-xs text-gray-500">
            Queda guardada con su huella digital, que es la prueba de que el
            archivo es el que reportaste.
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
