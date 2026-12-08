<?php
/**
 * Tablero de movilizacion del dia D. La pantalla se pinta con assets/js/movilizacion-*.js a partir de la
 * instantanea inicial (data-inicial) y se refresca sola por fetch a un endpoint JSON (sin SSE).
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $resumen
 * @var array{municipios: list<array<string, mixed>>, zonas: list<array<string, mixed>>, puestos: list<array<string, mixed>>, lideres: list<array<string, mixed>>} $catalogo
 * @var array{municipio_id: int, zona_id: int, puesto_id: int, lider_id: int, fecha: string} $filtros
 * @var int $refresco
 * @var bool $puedeMarcar
 */

$this->extend('layouts/app');
$this->section('content');

$selector = function (string $nombre, string $etiqueta, array $filas, int $actual, string $campoNombre = 'nombre'): string {
    $html = '<div><label for="f-' . $nombre . '" class="block text-xs text-gray-500">' . e($etiqueta) . '</label>'
        . '<select id="f-' . $nombre . '" name="' . $nombre . '" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">'
        . '<option value="0">Todos</option>';

    foreach ($filas as $fila) {
        $html .= '<option value="' . (int) $fila['id'] . '"' . ((int) $fila['id'] === $actual ? ' selected' : '') . '>' . e($fila[$campoNombre]) . '</option>';
    }

    return $html . '</select></div>';
};

$csv = '/logistica/movilizacion/pendientes.csv?' . http_build_query(array_filter($filtros, static fn ($v) => $v !== 0 && $v !== ''));
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Movilizacion del dia D',
    'descripcion' => 'Quienes ya votaron, quienes faltan y cuanto transporte hace falta. Solo se registra si la persona voto, nunca por quien.',
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
    <?php if ($puedeMarcar): ?>
        <a href="/logistica/movilizacion/marcar" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Marcar votantes</a>
    <?php endif; ?>
    <a href="<?= $this->e($csv) ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar pendientes (CSV)</a>
    <a href="/logistica/rutas?fecha=<?= $this->e($filtros['fecha']) ?>" class="text-sm text-gray-600 hover:text-gray-900">Ver las rutas del dia</a>
    <?php if (!empty($puedeCostos)): ?>
        <?php $diaCostos = $filtros['fecha'] !== '' ? $filtros['fecha'] : \App\Core\Dates::today(); ?>
        <a href="/logistica/costos?desde=<?= $this->e($diaCostos) ?>&amp;hasta=<?= $this->e($diaCostos) ?>" class="text-sm text-gray-600 hover:text-gray-900">Costo de logistica del dia</a>
    <?php endif; ?>
</div>

<div data-movilizacion
     data-datos-url="/logistica/movilizacion/datos"
     data-intervalo="<?= (int) $refresco ?>"
     data-inicial="<?= $this->e((string) json_encode($resumen, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR)) ?>">

    <form method="get" action="/logistica/movilizacion" data-filtros
          class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
        <div>
            <label for="f-fecha" class="block text-xs text-gray-500">Fecha de las rutas</label>
            <input type="date" id="f-fecha" name="fecha" value="<?= $this->e($filtros['fecha']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </div>
        <?= $selector('municipio_id', 'Municipio', $catalogo['municipios'], $filtros['municipio_id']) ?>
        <?= $selector('zona_id', 'Zona', $catalogo['zonas'], $filtros['zona_id']) ?>
        <?= $selector('puesto_id', 'Puesto de votacion', $catalogo['puestos'], $filtros['puesto_id']) ?>
        <?= $selector('lider_id', 'Lider', $catalogo['lideres'], $filtros['lider_id']) ?>
        <div class="flex items-end gap-2">
            <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Aplicar</button>
            <button type="button" data-actualizar-ahora class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Actualizar</button>
        </div>
    </form>

    <p class="mb-1 text-xs text-gray-500"><?= $this->e($resumen['universo_descripcion']) ?></p>
    <p class="mb-4 text-xs text-gray-500" data-actualizado aria-live="polite"></p>

    <div data-panel aria-live="polite">
        <noscript><p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-800">Este tablero necesita JavaScript para mostrarse.</p></noscript>
    </div>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<?php // Sin script en linea (CSP bloqueante): la configuracion viaja en data-* de [data-movilizacion]. ?>
<script src="<?= asset('assets/js/movilizacion-vista.js') ?>" defer></script>
<script src="<?= asset('assets/js/movilizacion-tablero.js') ?>" defer></script>
<?php $this->endSection(); ?>
