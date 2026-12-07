<?php
/**
 * Importar DIVIPOL: subir el archivo, simular, confirmar y seguir el progreso.
 *
 * El JavaScript (assets/js/importar-divipol.js) habla con las rutas web
 * /electoral/importar*, que usan la sesion; no llama a /api.
 *
 * @var App\Core\View $this
 * @var array<string, array{etiqueta: string, descripcion: string, sistema: string, exterior: bool}> $perfiles
 * @var list<App\Models\DivipolImportacion> $recientes
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$estados = [
    'pendiente' => ['Pendiente', 'neutro'],
    'procesando' => ['Procesando', 'info'],
    'completada' => ['Completada', 'exito'],
    'fallida' => ['Fallida', 'error'],
];
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Importar DIVIPOL',
    'descripcion' => 'Carga los puestos de votacion y sus mesas desde el archivo de la Registraduria u otra fuente. Primero se simula: no se escribe nada hasta confirmar.',
]) ?>

<div data-importador
     data-url="/electoral/importar"
     data-csrf="<?= $this->e($csrf) ?>"
     class="space-y-6">

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">1. Subir el archivo</h2>
        <p class="mt-1 text-sm text-gray-500">CSV, XLSX o XLS, hasta 50 MB. El separador y la codificacion del CSV se detectan solos.</p>

        <form data-formulario enctype="multipart/form-data" class="mt-4 grid gap-4 md:grid-cols-3">
            <div class="md:col-span-3">
                <label for="archivo" class="block text-sm font-medium text-gray-700">Archivo <span class="text-red-500">*</span></label>
                <input id="archivo" name="archivo" type="file" accept=".csv,.xlsx,.xls" required
                       class="mt-1 block w-full rounded-lg border border-gray-300 bg-white text-sm text-gray-700 file:mr-4 file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium">
            </div>

            <div class="md:col-span-2">
                <label for="perfil" class="block text-sm font-medium text-gray-700">Perfil del archivo</label>
                <select id="perfil" name="perfil" class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    <option value="">Automatico (detectar por los encabezados)</option>
                    <?php foreach ($perfiles as $id => $perfil): ?>
                        <option value="<?= $this->e($id) ?>"><?= $this->e($perfil['etiqueta']) ?> (codigos <?= $this->e($perfil['sistema']) ?>)</option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div>
                <label for="modo" class="block text-sm font-medium text-gray-700">Modo</label>
                <select id="modo" name="modo" class="mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500">
                    <option value="simulacion" selected>Simulacion (no escribe nada)</option>
                    <option value="real">Importacion real</option>
                </select>
            </div>

            <div class="md:col-span-3 flex items-center gap-3">
                <button type="submit" data-enviar
                        class="inline-flex items-center gap-2 rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50">
                    <?= $this->include('components/icono', ['nombre' => 'subir', 'clase' => 'h-4 w-4']) ?>
                    Subir y procesar
                </button>
                <span data-mensaje class="text-sm text-gray-500"></span>
            </div>
        </form>

        <details class="mt-4 text-sm text-gray-600">
            <summary class="cursor-pointer font-medium text-gray-700">Perfiles disponibles</summary>
            <ul class="mt-2 space-y-1 pl-4">
                <?php foreach ($perfiles as $perfil): ?>
                    <li><span class="font-medium"><?= $this->e($perfil['etiqueta']) ?>:</span> <?= $this->e($perfil['descripcion']) ?></li>
                <?php endforeach; ?>
            </ul>
        </details>
    </section>

    <section data-resultado class="hidden rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <div class="flex flex-wrap items-start justify-between gap-4">
            <div>
                <h2 class="text-lg font-medium text-gray-900" data-titulo>Resultado</h2>
                <p class="mt-1 text-sm text-gray-500" data-subtitulo></p>
            </div>
            <span data-estado class="rounded-full bg-gray-100 px-3 py-1 text-xs font-medium text-gray-700"></span>
        </div>

        <div class="mt-4 h-2 w-full overflow-hidden rounded-full bg-gray-100">
            <div data-barra class="h-2 w-0 rounded-full bg-primary-600 transition-all"></div>
        </div>
        <p class="mt-1 text-xs text-gray-500" data-progreso></p>

        <p data-aviso class="mt-4 hidden rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800"></p>

        <div class="mt-4 overflow-x-auto">
            <table class="min-w-full text-sm" data-tabla>
                <thead>
                    <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                        <th class="py-2 pr-4">Entidad</th>
                        <th class="px-3 py-2 text-right">Creados</th>
                        <th class="px-3 py-2 text-right">Actualizados</th>
                        <th class="px-3 py-2 text-right">Sin cambio</th>
                        <th class="px-3 py-2 text-right">Errores</th>
                        <th class="px-3 py-2 text-right">Advertencias</th>
                    </tr>
                </thead>
                <tbody data-filas></tbody>
            </table>
        </div>

        <div data-advertencias class="mt-4 hidden">
            <h3 class="text-sm font-medium text-gray-700">Advertencias por tipo</h3>
            <ul class="mt-1 list-disc space-y-1 pl-5 text-sm text-gray-600" data-lista-advertencias></ul>
        </div>

        <div data-detalle class="mt-4 hidden">
            <h3 class="text-sm font-medium text-gray-700">Filas con error o advertencia <span class="font-normal text-gray-500" data-detalle-nota></span></h3>
            <ul class="mt-1 max-h-72 space-y-1 overflow-y-auto rounded-lg border border-gray-200 bg-gray-50 p-3 text-xs text-gray-700" data-lista-detalle></ul>
        </div>

        <div data-confirmar class="mt-6 hidden items-center gap-3 border-t border-gray-100 pt-4">
            <button type="button" data-boton-confirmar
                    class="inline-flex items-center gap-2 rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50">
                <?= $this->include('components/icono', ['nombre' => 'check', 'clase' => 'h-4 w-4']) ?>
                Confirmar e importar de verdad
            </button>
            <span class="text-sm text-gray-500">Usa el mismo archivo y el mismo perfil de esta simulacion.</span>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-6 shadow-sm">
        <h2 class="text-lg font-medium text-gray-900">Importaciones recientes</h2>

        <?php if ($recientes === []): ?>
            <p class="mt-2 text-sm text-gray-500">Todavia no hay importaciones.</p>
        <?php else: ?>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                            <th class="py-2 pr-4">#</th>
                            <th class="px-3 py-2">Archivo</th>
                            <th class="px-3 py-2">Perfil</th>
                            <th class="px-3 py-2">Modo</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2 text-right">Filas</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recientes as $importacion): ?>
                        <?php [$etiqueta, $variante] = $estados[$importacion->getAttribute('estado')] ?? ['?', 'neutro']; ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2 pr-4 text-gray-500"><?= (int) $importacion->getKey() ?></td>
                            <td class="px-3 py-2"><?= $this->e($importacion->getAttribute('archivo_original')) ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($importacion->getAttribute('perfil') ?? '-') ?></td>
                            <td class="px-3 py-2"><?= $importacion->getAttribute('modo') === 'real' ? 'Real' : 'Simulacion' ?></td>
                            <td class="px-3 py-2"><?= $this->include('components/badge', ['texto' => $etiqueta, 'variante' => $variante]) ?></td>
                            <td class="px-3 py-2 text-right"><?= number_format((int) $importacion->getAttribute('total_filas'), 0, ',', '.') ?></td>
                            <td class="px-3 py-2 text-right">
                                <button type="button" data-ver="<?= (int) $importacion->getKey() ?>" class="text-primary-600 hover:text-primary-700">Ver</button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/importar-divipol.js') ?>" defer></script>
<?php $this->endSection(); ?>
