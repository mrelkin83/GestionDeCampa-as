<?php
/**
 * Credenciales en PDF (una por pagina) y listado en Excel para la Registraduria.
 *
 * @var App\Core\View $this
 * @var bool $puedeGestionar
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Credenciales y listado para la Registraduria',
    'descripcion' => 'Genere las credenciales de los testigos de un puesto, un municipio o un departamento. La de un testigo suelto se baja desde su ficha.',
]) ?>

<section class="mb-6 rounded-lg border border-gray-200 bg-white p-5">
    <h2 class="mb-1 text-sm font-semibold text-gray-900">Credenciales masivas (PDF)</h2>
    <p class="mb-4 text-sm text-gray-500">Llene un solo campo. Cada credencial lleva nombre, cedula, campana, puesto, direccion y mesa.</p>

    <form method="get" action="/gestion/testigos/credenciales/pdf" class="grid gap-4 sm:grid-cols-3">
        <div>
            <label for="puesto" class="block text-sm font-medium text-gray-700">Codigo del puesto (9 caracteres)</label>
            <input id="puesto" name="puesto" maxlength="15" placeholder="050010101"
                   class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label for="municipio" class="block text-sm font-medium text-gray-700">Codigo del municipio (5 digitos DANE)</label>
            <input id="municipio" name="municipio" maxlength="5" placeholder="05001"
                   class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </div>
        <div>
            <label for="departamento" class="block text-sm font-medium text-gray-700">Codigo del departamento (2 digitos)</label>
            <input id="departamento" name="departamento" maxlength="2" placeholder="05"
                   class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </div>

        <?php if ($puedeGestionar): ?>
            <label class="flex items-start gap-2 text-sm text-gray-700 sm:col-span-3">
                <input type="checkbox" name="con_codigo" value="1" class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600">
                <span>Incluir un codigo de acceso nuevo en cada credencial. Atencion: cambia la clave de cada testigo y cierra sus sesiones; el codigo anterior deja de servir.</span>
            </label>
        <?php endif; ?>

        <div class="sm:col-span-3">
            <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Generar PDF</button>
        </div>
    </form>
</section>

<section class="rounded-lg border border-gray-200 bg-white p-5">
    <h2 class="mb-1 text-sm font-semibold text-gray-900">Listado para la postulacion ante la Registraduria (Excel)</h2>
    <p class="mb-4 text-sm text-gray-500">
        Una fila por asignacion activa. Todavia no hay plantilla oficial: las columnas estan en
        <span class="font-mono">config/testigos.php</span> (<span class="font-mono">registraduria_columnas</span>) y se ajustan alli.
    </p>
    <form method="get" action="/gestion/testigos/exportar/registraduria" class="flex flex-wrap items-end gap-4">
        <div>
            <label for="estado" class="block text-sm font-medium text-gray-700">Solo testigos en estado</label>
            <select id="estado" name="estado" class="mt-1 block rounded-lg border border-gray-300 px-3 py-2 text-sm">
                <option value="">Todos</option>
                <option value="acreditado">Acreditado</option>
                <option value="activo">Activo</option>
                <option value="capacitado">Capacitado</option>
                <option value="reclutado">Reclutado</option>
            </select>
        </div>
        <button type="submit" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar Excel</button>
    </form>
</section>
<?php $this->endSection(); ?>
