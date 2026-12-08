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
                    <option value="bedrock">Claude en Amazon Bedrock (respaldo)</option>
                    <option value="vertex">Claude en Google Vertex AI (respaldo)</option>
                </select>
            </div>
            <div class="md:col-span-2" data-solo="anthropic openai">
                <label for="base_url" class="block text-sm font-medium text-gray-700">URL base</label>
                <input id="base_url" name="base_url" type="url" maxlength="255" required placeholder="https://api.anthropic.com" class="<?= $entrada ?>">
                <p class="mt-1 text-xs text-gray-500">Solo https. Con el formato Anthropic no debe terminar en /v1; con OpenAI si (por ejemplo https://api.oneprovider.dev/v1).</p>
            </div>
            <div class="md:col-span-2" data-solo="anthropic openai">
                <label for="api_key" class="block text-sm font-medium text-gray-700">Clave de API</label>
                <input id="api_key" name="api_key" type="password" maxlength="300" autocomplete="new-password" class="<?= $entrada ?>">
                <p class="mt-1 text-xs text-gray-500">Se guarda cifrada y no vuelve a mostrarse. Deje el campo vacio para conservar la actual.</p>
                <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="borrar_clave" class="rounded border-gray-300">
                    Borrar la clave guardada
                </label>
            </div>

            <!-- Claude en Amazon Bedrock: sin URL base (el host sale de la region); credenciales de un usuario IAM. -->
            <div data-solo="bedrock">
                <label for="region_bedrock" class="block text-sm font-medium text-gray-700">Region de AWS</label>
                <input id="region_bedrock" name="region_bedrock" type="text" maxlength="40" placeholder="us-east-1" class="<?= $entrada ?>">
            </div>
            <div data-solo="bedrock">
                <label for="variante" class="block text-sm font-medium text-gray-700">Endpoint de Bedrock</label>
                <select id="variante" name="variante" class="<?= $entrada ?>">
                    <option value="mantle">Mantle (Messages API nativa)</option>
                    <option value="runtime">Runtime (InvokeModel)</option>
                </select>
            </div>
            <div data-solo="bedrock">
                <label for="aws_access_key_id" class="block text-sm font-medium text-gray-700">Access Key ID</label>
                <input id="aws_access_key_id" name="aws_access_key_id" type="password" maxlength="128" autocomplete="new-password" class="<?= $entrada ?>">
            </div>
            <div data-solo="bedrock">
                <label for="aws_secret_access_key" class="block text-sm font-medium text-gray-700">Secret Access Key</label>
                <input id="aws_secret_access_key" name="aws_secret_access_key" type="password" maxlength="128" autocomplete="new-password" class="<?= $entrada ?>">
            </div>
            <div class="md:col-span-2" data-solo="bedrock">
                <label for="aws_session_token" class="block text-sm font-medium text-gray-700">Session Token (solo si las credenciales son temporales)</label>
                <input id="aws_session_token" name="aws_session_token" type="password" maxlength="4096" autocomplete="new-password" class="<?= $entrada ?>">
            </div>

            <!-- Claude en Google Vertex AI: cuenta de servicio (JSON), proyecto y region. -->
            <div data-solo="vertex">
                <label for="proyecto" class="block text-sm font-medium text-gray-700">Id del proyecto de Google Cloud</label>
                <input id="proyecto" name="proyecto" type="text" maxlength="120" placeholder="mi-proyecto" class="<?= $entrada ?>">
            </div>
            <div data-solo="vertex">
                <label for="region_vertex" class="block text-sm font-medium text-gray-700">Region de Google Cloud</label>
                <input id="region_vertex" name="region_vertex" type="text" maxlength="40" placeholder="global" class="<?= $entrada ?>">
            </div>
            <div class="md:col-span-2" data-solo="vertex">
                <label for="cuenta_servicio_json" class="block text-sm font-medium text-gray-700">JSON de la cuenta de servicio</label>
                <textarea id="cuenta_servicio_json" name="cuenta_servicio_json" rows="4" maxlength="20000" autocomplete="off" spellcheck="false" class="<?= $entrada ?> font-mono"></textarea>
            </div>
            <div class="md:col-span-2" data-solo="bedrock vertex">
                <p class="text-xs text-gray-500">
                    Las credenciales se guardan cifradas y no vuelven a mostrarse: se deja el campo vacio para conservar las actuales.
                    Bedrock y Vertex no tienen URL base, consulta de saldo ni respaldo del servidor; la lista de modelos es fija.
                    Guia paso a paso: docs/PROVEEDORES-IA-DIA-D.md.
                </p>
                <label class="mt-2 inline-flex items-center gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="borrar_clave_nube" class="rounded border-gray-300">
                    Borrar las credenciales guardadas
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
                <label for="precio_entrada_millon" class="block text-sm font-medium text-gray-700">Precio de entrada del proveedor (obsoleto: el costo usa Precios por modelo)</label>
                <input id="precio_entrada_millon" name="precio_entrada_millon" type="number" min="0" step="0.0001" class="<?= $entrada ?>">
            </div>
            <div>
                <label for="precio_salida_millon" class="block text-sm font-medium text-gray-700">Precio de salida del proveedor (obsoleto: el costo usa Precios por modelo)</label>
                <input id="precio_salida_millon" name="precio_salida_millon" type="number" min="0" step="0.0001" class="<?= $entrada ?>">
            </div>

            <fieldset class="md:col-span-2">
                <legend class="text-sm font-medium text-gray-700">Capacidades del proveedor</legend>
                <div class="mt-2 flex flex-wrap gap-x-6 gap-y-2 text-sm text-gray-700">
                    <label class="inline-flex items-center gap-2" data-solo="anthropic openai"><input type="checkbox" name="soporta_fallback" class="rounded border-gray-300"> Respaldo del servidor (beta)</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="soporta_output_config" class="rounded border-gray-300"> Salida estructurada (output_config)</label>
                    <label class="inline-flex items-center gap-2" data-solo="anthropic openai"><input type="checkbox" name="soporta_saldo" class="rounded border-gray-300"> Consulta de saldo</label>
                    <label class="inline-flex items-center gap-2"><input type="checkbox" name="activo" class="rounded border-gray-300"> Proveedor habilitado</label>
                </div>
            </fieldset>

            <div class="flex flex-wrap gap-2 md:col-span-2">
                <button type="submit" data-guardar class="<?= $boton ?> bg-primary-600 text-white hover:bg-primary-700">Guardar proveedor</button>
                <button type="button" data-probar class="<?= $boton ?> border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Probar conexion</button>
                <p data-probar-nota class="hidden self-center text-xs text-gray-500">En Bedrock y Vertex la prueba envia un mensaje de unos pocos tokens a la nube (una fraccion de centavo).</p>
                <button type="button" data-activar class="<?= $boton ?> border border-gray-300 bg-white text-gray-700 hover:bg-gray-50">Activar este proveedor</button>
            </div>
        </form>

        <p data-resultado class="mt-4 hidden rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-700"></p>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">Continuidad: cadena de respaldo y cortacircuitos</h2>
        <p class="mt-1 text-sm text-gray-500">
            Si el proveedor activo falla (red, tiempo de espera, 429, 5xx) se reintenta una vez y la lectura pasa al siguiente
            de esta lista. Si falla la clave (401/403) tambien se pasa al respaldo y queda una alerta en la auditoria.
            Tras varios fallos seguidos el proveedor se "abre" unos minutos y se salta directo al respaldo.
        </p>
        <p data-salud class="mt-3 text-sm text-gray-600"></p>
        <div data-respaldo class="mt-4"></div>
        <h3 class="mt-6 text-sm font-medium text-gray-900">Estado del cortacircuitos por proveedor</h3>
        <div data-circuitos class="mt-2 space-y-2"></div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">Precios por modelo</h2>
        <p data-aviso-precios class="mt-1 text-sm text-gray-500"></p>
        <form data-form-precio class="mt-4 grid gap-4 md:grid-cols-4" autocomplete="off">
            <div>
                <label for="precio_proveedor" class="block text-sm font-medium text-gray-700">Proveedor</label>
                <select id="precio_proveedor" name="proveedor_id" class="<?= $entrada ?>"></select>
            </div>
            <div>
                <label for="precio_modelo" class="block text-sm font-medium text-gray-700">Modelo</label>
                <input id="precio_modelo" name="modelo" type="text" maxlength="150" required list="modelos-conocidos" class="<?= $entrada ?>">
                <datalist id="modelos-conocidos" data-modelos-conocidos></datalist>
            </div>
            <div>
                <label for="precio_p_entrada" class="block text-sm font-medium text-gray-700">Entrada (USD por millon)</label>
                <input id="precio_p_entrada" name="precio_entrada_millon" type="number" min="0" step="0.0001" class="<?= $entrada ?>">
            </div>
            <div>
                <label for="precio_p_salida" class="block text-sm font-medium text-gray-700">Salida (USD por millon)</label>
                <input id="precio_p_salida" name="precio_salida_millon" type="number" min="0" step="0.0001" class="<?= $entrada ?>">
            </div>
            <div class="md:col-span-4">
                <button type="submit" class="<?= $boton ?> bg-primary-600 text-white hover:bg-primary-700">Guardar precio</button>
                <span class="ml-2 text-xs text-gray-500">Con los dos precios vacios se borra la sobrescritura.</span>
            </div>
        </form>
        <div data-lista-precios class="mt-4 space-y-2"></div>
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

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">Politica de lectura</h2>
        <p class="mt-1 text-sm text-gray-600">
            La IA cuesta por acta. Elija cuales se leen: la lectura del testigo no cambia en ningun caso,
            y un supervisor siempre puede pedir la lectura de un acta desde su pantalla de revision.
        </p>

        <form data-politica class="mt-4 grid gap-4 md:grid-cols-2">
            <fieldset class="space-y-2 md:col-span-2">
                <legend class="sr-only">Politica de lectura</legend>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="radio" name="politica_lectura" value="todas" class="mt-1 border-gray-300">
                    <span><strong>Todas las actas.</strong> Se lee cada foto con IA (mayor costo, maxima cobertura).</span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="radio" name="politica_lectura" value="alertas" class="mt-1 border-gray-300">
                    <span><strong>Solo con alertas.</strong> Se lee si el acta no cuadra, sus versiones difieren, tiene alerta de autenticidad o anomalia, o fue reclamada. Las demas quedan &quot;No leidas por IA&quot;.</span>
                </label>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="radio" name="politica_lectura" value="muestra" class="mt-1 border-gray-300">
                    <span><strong>Alertas y una muestra.</strong> Como la anterior, mas un porcentaje fijo de las actas limpias elegido de forma estable (la misma mesa siempre cae igual) y no predecible desde fuera.</span>
                </label>
            </fieldset>
            <div>
                <label for="muestra_porcentaje" class="block text-sm font-medium text-gray-700">Porcentaje de la muestra (1 a 100)</label>
                <input id="muestra_porcentaje" name="muestra_porcentaje" type="number" min="1" max="100" step="1" class="<?= $entrada ?>">
            </div>
            <p data-estimacion-politica class="text-sm text-gray-600 md:col-span-2"></p>
            <div class="md:col-span-2">
                <button type="submit" class="<?= $boton ?> bg-primary-600 text-white hover:bg-primary-700">Guardar politica</button>
            </div>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/ajustes-ia.js') ?>" defer></script>
<?php $this->endSection(); ?>
