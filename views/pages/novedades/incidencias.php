<?php
/**
 * Incidencias reportadas por los testigos: tabla filtrable (Fase E).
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

$gravedadVariante = ['critica' => 'error', 'alta' => 'aviso', 'media' => 'info', 'baja' => 'neutro'];
$estadoVariante = ['abierta' => 'error', 'en_revision' => 'aviso', 'escalada' => 'aviso', 'resuelta' => 'exito', 'descartada' => 'neutro'];
$nombreEstado = static fn (string $e): string => ucfirst(str_replace('_', ' ', $e));
$consulta = array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== null);

$filas = [];

foreach ($resultado['data'] as $i) {
    $filas[] = [
        ['html' => $this->include('components/badge', ['texto' => ucfirst((string) $i['gravedad']), 'variante' => $gravedadVariante[$i['gravedad']] ?? 'neutro'])],
        ['html' => $this->e((string) $i['tipo_etiqueta']) . ($i['requiere_revision_foto'] ? ' ' . $this->include('components/badge', ['texto' => 'Foto a revisar', 'variante' => 'aviso']) : '')],
        ($i['mesa_numero'] !== null ? 'Mesa ' . $i['mesa_numero'] . ' · ' : 'Puesto · ') . $i['puesto'] . ' (' . $i['municipio'] . ')',
        ['html' => $this->include('components/badge', ['texto' => $nombreEstado((string) $i['estado']), 'variante' => $estadoVariante[$i['estado']] ?? 'neutro'])],
        (string) $i['ocurrida_at'],
        (string) $i['reportado_por_nombre'],
        ['html' => '<a href="/dia-d/incidencias/' . (int) $i['id'] . '" class="text-primary-600 hover:text-primary-700">Abrir</a>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Incidencias del día D',
    'descripcion' => 'Novedades reportadas por los testigos desde la mesa. Las críticas se muestran primero.',
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/dia-d" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">&larr; Tablero</a>
    <a href="/dia-d/incidencias/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Exportar a Excel</a>
</div>

<form method="get" action="/dia-d/incidencias" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-5">
    <select name="estado" aria-label="Estado" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo estado</option>
        <?php foreach (NovedadService::ESTADOS_INCIDENCIA as $e): ?>
            <option value="<?= $this->e($e) ?>" <?= ($filtros['estado'] ?? '') === $e ? 'selected' : '' ?>><?= $this->e($nombreEstado($e)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="gravedad" aria-label="Gravedad" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Toda gravedad</option>
        <?php foreach (NovedadService::GRAVEDADES as $g): ?>
            <option value="<?= $this->e($g) ?>" <?= ($filtros['gravedad'] ?? '') === $g ? 'selected' : '' ?>><?= $this->e(ucfirst($g)) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="tipo" aria-label="Tipo" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo tipo</option>
        <?php foreach (NovedadService::TIPOS as $clave => [$etiqueta]): ?>
            <option value="<?= $this->e($clave) ?>" <?= ($filtros['tipo'] ?? '') === $clave ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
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
        'titulo' => 'Sin incidencias',
        'texto' => 'No hay incidencias que coincidan con el filtro.',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Gravedad'], ['titulo' => 'Tipo'], ['titulo' => 'Lugar'], ['titulo' => 'Estado'],
            ['titulo' => 'Ocurrida'], ['titulo' => 'Reportada por'], ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => $ruta, 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
