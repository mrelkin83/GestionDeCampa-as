<?php
/**
 * Reclamaciones ante los jurados de votación: bandeja de los abogados (Fase E).
 *
 * @var App\Core\View $this
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var array<string, string> $filtros
 * @var list<array{id: int, nombre: string}> $municipios
 * @var bool $puedeGestionar
 * @var string $ruta
 */

use App\Services\NovedadService;

$this->extend('layouts/app');
$this->section('content');

$estadoVariante = ['abierta' => 'error', 'en_revision_juridica' => 'aviso', 'escalada' => 'aviso', 'cerrada' => 'exito'];
$respuestaVariante = ['pendiente' => 'aviso', 'aceptada' => 'exito', 'rechazada' => 'error', 'no_recibida' => 'error'];
$nombre = static fn (string $e): string => ucfirst(str_replace('_', ' ', $e));
$consulta = array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== null);

$filas = [];

foreach ($resultado['data'] as $r) {
    $filas[] = [
        'Mesa ' . $r['mesa_numero'] . ' · ' . $r['puesto'] . ' (' . $r['municipio'] . ')',
        ['html' => $this->e((string) $r['causal_etiqueta']) . ($r['requiere_revision_foto'] ? ' ' . $this->include('components/badge', ['texto' => 'Foto a revisar', 'variante' => 'aviso']) : '')],
        ['html' => $this->include('components/badge', ['texto' => $nombre((string) $r['respuesta_jurado']), 'variante' => $respuestaVariante[$r['respuesta_jurado']] ?? 'neutro'])],
        ['html' => $this->include('components/badge', ['texto' => $nombre((string) $r['estado']), 'variante' => $estadoVariante[$r['estado']] ?? 'neutro'])],
        (string) ($r['abogado_nombre'] ?? 'Sin asignar'),
        (string) $r['presentada_at'],
        ['html' => '<a href="/dia-d/reclamaciones/' . (int) $r['id'] . '" class="text-primary-600 hover:text-primary-700">Abrir</a>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Reclamaciones ante jurados',
    'descripcion' => 'Reclamaciones que los testigos presentaron por escrito en la mesa (Decreto 2241 de 1986, arts. 122 y 192).',
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/dia-d" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">&larr; Tablero</a>
    <a href="/dia-d/reclamaciones/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Exportar a Excel</a>
</div>

<form method="get" action="/dia-d/reclamaciones" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-5">
    <select name="estado" aria-label="Estado" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo estado</option>
        <?php foreach (NovedadService::ESTADOS_RECLAMACION as $e): ?>
            <option value="<?= $this->e($e) ?>" <?= ($filtros['estado'] ?? '') === $e ? 'selected' : '' ?>><?= $this->e($nombre($e)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="respuesta_jurado" aria-label="Respuesta del jurado" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Toda respuesta</option>
        <?php foreach (NovedadService::RESPUESTAS as $e): ?>
            <option value="<?= $this->e($e) ?>" <?= ($filtros['respuesta_jurado'] ?? '') === $e ? 'selected' : '' ?>><?= $this->e($nombre($e)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="causal" aria-label="Causal" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Toda causal</option>
        <?php foreach (NovedadService::CAUSALES as $clave => [$etiqueta]): ?>
            <option value="<?= $this->e($clave) ?>" <?= ($filtros['causal'] ?? '') === $clave ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="municipio_id" aria-label="Municipio" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo municipio</option>
        <?php foreach ($municipios as $m): ?>
            <option value="<?= (int) $m['id'] ?>" <?= (int) ($filtros['municipio_id'] ?? 0) === $m['id'] ? 'selected' : '' ?>><?= $this->e($m['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <label class="flex items-center gap-2 text-sm text-gray-700">
        <input type="checkbox" name="foto_revisar" value="1" <?= ($filtros['foto_revisar'] ?? '') === '1' ? 'checked' : '' ?> class="rounded border-gray-300">
        Solo con foto a revisar
    </label>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin reclamaciones',
        'texto' => 'No hay reclamaciones que coincidan con el filtro.',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Mesa'], ['titulo' => 'Causal'], ['titulo' => 'Respuesta del jurado'], ['titulo' => 'Estado'],
            ['titulo' => 'Abogado'], ['titulo' => 'Presentada'], ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => $ruta, 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
