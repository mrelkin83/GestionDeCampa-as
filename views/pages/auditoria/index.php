<?php
/**
 * Auditoria de acciones sensibles (solo lectura).
 *
 * La tabla y el detalle los pinta assets/js/auditoria.js con textContent; aqui
 * solo estan el esqueleto y las listas de los filtros (escapadas con e()).
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var list<string> $acciones
 * @var list<string> $entidades
 * @var list<array{id: int|string, nombre: string}> $usuarios
 */

$this->extend('layouts/app');
$this->section('content');

$entrada = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Auditoria',
    'descripcion' => 'Registro de acciones sensibles. Es de solo lectura: lo que se escribe aqui no se puede modificar ni borrar.',
]) ?>

<div data-auditoria data-url="/auditoria/datos" class="space-y-4">
    <form data-filtros class="grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <div>
            <label for="f-desde" class="block text-xs font-medium text-gray-700">Desde</label>
            <input type="date" id="f-desde" name="desde" class="<?= $entrada ?>">
        </div>
        <div>
            <label for="f-hasta" class="block text-xs font-medium text-gray-700">Hasta</label>
            <input type="date" id="f-hasta" name="hasta" class="<?= $entrada ?>">
        </div>
        <div>
            <label for="f-usuario" class="block text-xs font-medium text-gray-700">Usuario</label>
            <select id="f-usuario" name="user_id" class="<?= $entrada ?>">
                <option value="">Todos</option>
                <?php foreach ($usuarios as $u): ?>
                    <option value="<?= (int) $u['id'] ?>"><?= $this->e($u['nombre']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="f-accion" class="block text-xs font-medium text-gray-700">Accion</label>
            <select id="f-accion" name="accion" class="<?= $entrada ?>">
                <option value="">Todas</option>
                <?php foreach ($acciones as $a): ?>
                    <option value="<?= $this->e($a) ?>"><?= $this->e($a) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div>
            <label for="f-entidad" class="block text-xs font-medium text-gray-700">Entidad</label>
            <select id="f-entidad" name="entidad" class="<?= $entrada ?>">
                <option value="">Todas</option>
                <?php foreach ($entidades as $en): ?>
                    <option value="<?= $this->e($en) ?>"><?= $this->e($en) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="flex items-end gap-2">
            <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Filtrar</button>
            <button type="reset" data-limpiar class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Limpiar</button>
        </div>
    </form>

    <div data-mensaje class="hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="status"></div>

    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-left text-xs font-semibold uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-3 py-2">Fecha</th>
                    <th class="px-3 py-2">Usuario</th>
                    <th class="px-3 py-2">Accion</th>
                    <th class="px-3 py-2">Entidad</th>
                    <th class="px-3 py-2">Id</th>
                    <th class="px-3 py-2">Detalle</th>
                </tr>
            </thead>
            <tbody data-filas class="divide-y divide-gray-100"></tbody>
        </table>
        <p data-vacio class="hidden px-4 py-8 text-center text-sm text-gray-500">No hay registros con esos filtros.</p>
    </div>

    <nav class="flex items-center justify-between" aria-label="Paginacion">
        <p data-resumen class="text-sm text-gray-500"></p>
        <div class="flex gap-2">
            <button type="button" data-anterior class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50">Anterior</button>
            <button type="button" data-siguiente class="rounded-lg border border-gray-300 px-3 py-1.5 text-sm text-gray-700 hover:bg-gray-50 disabled:opacity-50">Siguiente</button>
        </div>
    </nav>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/auditoria.js') ?>" defer></script>
<?php $this->endSection(); ?>
