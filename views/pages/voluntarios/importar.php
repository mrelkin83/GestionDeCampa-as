<?php
/**
 * Importacion de voluntarios desde un CSV: primero una simulacion (no guarda nada) y luego aplicar.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $resultado
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Importar voluntarios',
    'descripcion' => 'Sube un CSV con una persona por fila. Solo se importan las filas con consentimiento = sí. Primero haz una simulación para ver qué pasaría.',
]) ?>

<?php if ($resultado !== null): ?>
    <section class="mb-6 rounded-lg border <?= $resultado['modo'] === 'aplicado' ? 'border-green-300 bg-green-50' : 'border-amber-300 bg-amber-50' ?> p-5">
        <h2 class="text-sm font-semibold text-gray-900">
            <?= $resultado['modo'] === 'aplicado' ? 'Importación aplicada' : 'SIMULACIÓN: no se guardó nada' ?>
        </h2>
        <dl class="mt-3 grid grid-cols-2 gap-3 text-sm sm:grid-cols-4">
            <div><dt class="text-xs text-gray-500">Filas leídas</dt><dd class="font-semibold"><?= (int) $resultado['leidas'] ?></dd></div>
            <div><dt class="text-xs text-gray-500"><?= $resultado['modo'] === 'aplicado' ? 'Creadas' : 'Se crearían' ?></dt><dd class="font-semibold"><?= (int) ($resultado['modo'] === 'aplicado' ? $resultado['creadas'] : $resultado['nuevas']) ?></dd></div>
            <div><dt class="text-xs text-gray-500">Ya existían (no se tocan)</dt><dd class="font-semibold"><?= (int) $resultado['existentes'] ?></dd></div>
            <div><dt class="text-xs text-gray-500">Repetidas en el archivo</dt><dd class="font-semibold"><?= (int) $resultado['repetidas'] ?></dd></div>
            <div><dt class="text-xs text-gray-500">Con errores</dt><dd class="font-semibold"><?= (int) $resultado['invalidas'] ?></dd></div>
            <div><dt class="text-xs text-gray-500">Sin consentimiento</dt><dd class="font-semibold"><?= (int) $resultado['sin_consentimiento'] ?></dd></div>
        </dl>
        <?php if ($resultado['errores'] !== []): ?>
            <ul class="mt-3 list-disc space-y-1 pl-5 text-xs text-red-700">
                <?php foreach ($resultado['errores'] as $err): ?>
                    <li>Línea <?= (int) $err['linea'] ?>: <?= $this->e($err['mensaje']) ?></li>
                <?php endforeach; ?>
            </ul>
            <?php if ((int) $resultado['invalidas'] > count($resultado['errores'])): ?>
                <p class="mt-1 text-xs text-gray-500">Se muestran los primeros <?= count($resultado['errores']) ?> errores.</p>
            <?php endif; ?>
        <?php endif; ?>
    </section>
<?php endif; ?>

<section class="rounded-lg border border-gray-200 bg-white p-5">
    <p class="text-xs text-gray-500">
        Columnas: nombre*, consentimiento* (si/no), documento, telefono, correo, barrio, municipio (nombre o código DANE), habilidades (separadas por |),
        disponibilidad, consentimiento_fecha (AAAA-MM-DD) y consentimiento_medio (por defecto "importacion").
        Máximo 5.000 filas y 2 MB. Quien ya existe por documento no se modifica.
        <a href="/voluntarios/plantilla" class="text-primary-700 hover:underline">Descargar plantilla</a>.
    </p>
    <form method="post" action="/voluntarios/importar" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-3">
        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
        <div class="sm:col-span-2">
            <label for="archivo" class="block text-xs text-gray-500">Archivo CSV</label>
            <input type="file" id="archivo" name="archivo" accept=".csv,.txt,text/csv,text/plain" required class="mt-1 block w-full text-sm">
        </div>
        <div>
            <label for="modo" class="block text-xs text-gray-500">Qué hacer</label>
            <select id="modo" name="modo" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                <option value="simulacion">Solo simular (no guarda)</option>
                <option value="aplicar">Aplicar (guarda)</option>
            </select>
        </div>
        <div class="sm:col-span-3">
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">Procesar archivo</button>
            <a href="/voluntarios" class="ml-3 text-sm text-gray-600 hover:text-gray-900">Volver al listado</a>
        </div>
    </form>
</section>
<?php $this->endSection(); ?>
