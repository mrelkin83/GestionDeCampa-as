<?php
/**
 * Ajustes de IA: proveedor, clave, modelo y lectura del E-14.
 *
 * Todo el contenido dinamico lo pinta assets/js/ajustes-ia.js con textContent;
 * aqui solo esta el esqueleto. La clave nunca llega a esta pagina: solo su mascara.
 *
 * @var App\Core\View $this
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$entrada = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500';
$boton = 'rounded-lg px-4 py-2 text-sm font-medium shadow-sm disabled:opacity-50';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Ajustes de IA',
    'descripcion' => 'Elija el proveedor de la API de IA que lee el acta E-14, guarde su clave (se cifra) y cargue los modelos disponibles. Lo que se guarda aqui tiene prioridad sobre el archivo .env.',
]) ?>

<div data-ajustes-ia data-url="/ajustes/ia/datos" data-csrf="<?= $this->e($csrf) ?>" class="space-y-6">

    <div data-mensaje class="hidden rounded-lg border px-4 py-3 text-sm" role="status"></div>

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">Proveedor</h2>

        <div class="mt-4 grid gap-4 md:grid-cols-3">
            <div class="md:col-span-2">
                <label for="proveedor" class="block text-sm font-medium text-gray-700">Proveedor</label>
                <select id="proveedor" data-proveedor class="<?= $entrada ?>"></select>
                <p data-activo-texto class="mt-1 text-sm text-gray-500"></p>
            </div>
            <div class="flex items-end">
                <button type="button" data-nuevo class="<?= $boton ?> border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Nuevo proveedor</button>
            </div>
        </div>

        <form data-form class="mt-6 grid gap-4 md:grid-cols-2" autocomplete="off">
            <div>
                <label for="nombre" class="block text-sm font-medium text-gray-700">Nombre</label>
                <input id="nombre" name="nombre" type="text" maxlength="100" required class="<?= $entrada ?>">
            </div>
            <div>
                <label for="formato" class="block text-sm font-medium text-gray-700">Formato de la API</label>
                <select id="formato" name="formato" class="<?= $entrada ?>">
                    <option value="anthropic">Anthropic (mensajes nativos)</option>
                    <option value="openai">OpenAI (compatible)</option>
                </select>
            </div>
            <div class="md:col-span-2">
                <label for="base_url" class="block text-sm font-medium text-gray-700">URL base</label>
                <input id="base_url" name="base_url" type="url" maxlength="255" required placeholder="https://api.anthropic.com" class="<?= $entrada ?>">
                <p class="mt-1 text-xs text-gray-500">Solo https. Con el formato Anthropic no debe terminar en /v1; con OpenAI si (por ejemplo https://api.oneprovider.dev/v1).</p>
            </div>
            <div class="md:col-span-2">
                <label for="api_key" class="block text-sm font-medium text-gray-700">Clave de API</label>
                <input id="api_key" name="api_key" type="password" maxlength="300" autocomplete="new-password" class="<?= $entrada ?>">
                <p class="mt-1 text-xs text-gray-500">Se guarda cifrada y no vuelve a mostrarse. Deje el campo vacio para conservar la actual.</p>
                <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="borrar_clave" class="rounded border-gray-300">
                    Borrar la clave guardada
                </label>
            </div>

            <div class="md:col-span-2">
                <label for="modelo" class="block text-sm font-medium text-gray-700">Modelo</label>
                <div class="flex flex-wrap gap-2">
                    <select id="modelo" name="modelo" data-modelo class="<?= $entrada ?> flex-1"></select>
                    <button type="button" data-cargar-modelos class="<?= $boton ?> mt-1 border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Cargar modelos</button>
                </div>
                <p data-modelos-estado class="mt-1 text-xs text-gray-500"></p>
            </div>

            <div>
                <label for="precio_entrada_millon" class="block text-sm font-medium text-gray-700">Precio de entrada (USD por millon de tokens)</label>
                <input id="precio_entrada_millon" name="precio_entrada_millon" type="number" min="0" step="0.0001" class="<?= $entrada ?>">
            </div>
            <div>
                <label for="precio_salida_millon" class="block text-sm font-medium text-gray-700">Precio de salida (USD por millon de tokens)</label>
                <input id="precio_salida_millon" name="precio_salida_millon" type="number" min="0" step="0.0001" class="<?= $entrada ?>">
            </div>

            <fieldset class="md:col-span-2">
                <legend class="text-sm font-medium text-gray-700">Capacidades del proveedor</legend>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-700">
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="soporta_fallback" class="rounded border-gray-300"> Respaldo del servidor (beta)</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="soporta_output_config" class="rounded border-gray-300"> Salida estructurada (output_config)</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="soporta_saldo" class="rounded border-gray-300"> Consulta de saldo</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="activo" class="rounded border-gray-300"> Proveedor habilitado</label>
                </div>
            </fieldset>

            <div class="flex flex-wrap gap-2 md:col-span-2">
                <button type="submit" data-guardar class="<?= $boton ?> bg-primary-600 text-white hover:bg-primary-700">Guardar proveedor</button>
                <button type="button" data-probar class="<?= $boton ?> border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Probar conexion</button>
                <button type="button" data-activar class="<?= $boton ?> border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Activar este proveedor</button>
            </div>
        </form>

        <p data-resultado class="mt-4 hidden rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700"></p>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">Lectura del E-14</h2>

        <form data-general class="mt-4 grid gap-4 md:grid-cols-2">
            <label class="inline-flex items-center gap-2 text-sm text-gray-700 md:col-span-2">
                <input type="checkbox" name="e14_habilitada" class="rounded border-gray-300">
                Lectura del E-14 con IA habilitada
            </label>
            <div>
                <label for="tope_diario_usd" class="block text-sm font-medium text-gray-700">Tope diario de gasto (USD, 0 = sin tope)</label>
                <input id="tope_diario_usd" name="tope_diario_usd" type="number" min="0" step="0.01" class="<?= $entrada ?>">
            </div>
            <p data-estado-e14 class="text-sm text-gray-600 md:col-span-2"></p>
            <div class="md:col-span-2">
                <button type="submit" class="<?= $boton ?> bg-primary-600 text-white hover:bg-primary-700">Guardar</button>
            </div>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/ajustes-ia.js') ?>" defer></script>
<?php $this->endSection(); ?>
