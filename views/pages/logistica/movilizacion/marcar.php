<?php
/**
 * Marcador de votantes del dia D, pensado para el celular (360 px). La lista y las acciones las maneja
 * assets/js/movilizacion-marcar.js; aqui van los filtros, el aviso de errores y la importacion de cedulas.
 *
 * @var App\Core\View $this
 * @var array{municipios: list<array<string, mixed>>, zonas: list<array<string, mixed>>, puestos: list<array<string, mixed>>, lideres: list<array<string, mixed>>} $catalogo
 * @var list<array{id: int, nombre: string}> $puntos
 * @var array{municipio_id: int, zona_id: int, puesto_id: int, lider_id: int, fecha: string} $filtros
 */

$this->extend('layouts/app');
$this->section('content');

$selector = function (string $nombre, string $etiqueta, array $filas, int $actual): string {
    $html = '<div><label for="m-' . $nombre . '" class="block text-xs text-gray-500">' . e($etiqueta) . '</label>'
        . '<select id="m-' . $nombre . '" name="' . $nombre . '" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">'
        . '<option value="0">Todos</option>';

    foreach ($filas as $fila) {
        $html .= '<option value="' . (int) $fila['id'] . '"' . ((int) $fila['id'] === $actual ? ' selected' : '') . '>' . e($fila['nombre']) . '</option>';
    }

    return $html . '</select></div>';
};
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Marcar votantes',
    'descripcion' => 'Busca por cedula o nombre y toca "Ya voto" cuando la persona haya votado. Solo se marca la participacion, nunca por quien voto.',
]) ?>

<div data-marcador
     data-lista-url="/logistica/movilizacion/lista"
     data-base-url="/logistica/movilizacion"
     data-csrf="<?= $this->e($csrf) ?>"
     data-puntos="<?= $this->e((string) json_encode($puntos, JSON_UNESCAPED_UNICODE)) ?>">

    <form method="get" action="/logistica/movilizacion/marcar" data-filtros class="mb-4 space-y-3 rounded-lg border border-gray-200 bg-white p-4">
        <div>
            <label for="m-q" class="block text-sm font-medium text-gray-700">Cedula o nombre</label>
            <input type="search" id="m-q" name="q" data-buscar autocomplete="off" inputmode="search"
                   class="mt-1 w-full rounded-lg border border-gray-300 px-4 py-3 text-base" placeholder="Escribe para buscar">
        </div>
        <div class="grid gap-3 sm:grid-cols-3">
            <?= $selector('puesto_id', 'Puesto de votacion', $catalogo['puestos'], $filtros['puesto_id']) ?>
            <?= $selector('lider_id', 'Lider', $catalogo['lideres'], $filtros['lider_id']) ?>
            <div>
                <label for="m-estado" class="block text-xs text-gray-500">Mostrar</label>
                <select id="m-estado" name="estado" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option value="pendientes">Los que faltan por votar</option>
                    <option value="votaron">Los que ya votaron</option>
                    <option value="todos">Todos</option>
                </select>
            </div>
        </div>
    </form>

    <div class="mb-2 flex items-center justify-between">
        <p class="text-sm text-gray-600" data-cuenta aria-live="polite"></p>
    </div>
    <p data-aviso class="mb-3 hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800" role="alert"></p>

    <ul class="space-y-3" data-lista aria-live="polite"></ul>

    <button type="button" data-mas class="mt-4 hidden w-full rounded-lg border border-gray-300 bg-white px-4 py-3 text-sm font-medium text-gray-700 hover:bg-gray-50">Ver mas personas</button>
</div>

<section class="mt-8 rounded-lg border border-gray-200 bg-white p-5">
    <h2 class="text-sm font-semibold text-gray-900">Marcar varias cedulas a la vez (archivo CSV)</h2>
    <p class="mt-1 text-xs text-gray-500">
        Sube un archivo con una cedula por linea (puede tener un encabezado "documento"). Solo marca como "ya voto": nunca desmarca.
        Primero haz una simulacion para ver cuantas se marcarian.
    </p>
    <form method="post" action="/logistica/movilizacion/importar" enctype="multipart/form-data" class="mt-3 grid gap-3 sm:grid-cols-3">
        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
        <div class="sm:col-span-2">
            <label for="archivo" class="block text-xs text-gray-500">Archivo CSV</label>
            <input type="file" id="archivo" name="archivo" accept=".csv,.txt,text/csv,text/plain" required class="mt-1 block w-full text-sm">
        </div>
        <div>
            <label for="modo" class="block text-xs text-gray-500">Que hacer</label>
            <select id="modo" name="modo" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                <option value="simulacion">Solo simular (no guarda)</option>
                <option value="aplicar">Aplicar y marcar</option>
            </select>
        </div>
        <div class="sm:col-span-3">
            <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Procesar archivo</button>
        </div>
    </form>
</section>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<?php // Sin script en linea (CSP bloqueante): la configuracion viaja en data-* de [data-marcador]. ?>
<script src="<?= asset('assets/js/movilizacion-vista.js') ?>" defer></script>
<script src="<?= asset('assets/js/movilizacion-marcar.js') ?>" defer></script>
<?php $this->endSection(); ?>
