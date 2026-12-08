<?php
/**
 * Anomalias detectadas por reglas deterministas (Fase K): resumen y lista filtrable.
 * Son indicios para revision humana, no pruebas.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $resumen
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var array<string, mixed> $filtros
 * @var array<string, string> $tipos
 * @var list<array{id: int, nombre: string}> $municipios
 * @var bool $puedeRevisar
 * @var string $ruta
 * @var string $csrf
 */

use App\Services\Anomalias\AnomaliasConsultaService;

$this->extend('layouts/app');
$this->section('content');

$severidadVariante = ['CRITICAL' => 'error', 'WARNING' => 'aviso', 'INFO' => 'info'];
$severidadTexto = ['CRITICAL' => 'Crítica', 'WARNING' => 'Advertencia', 'INFO' => 'Informativa'];
$estadoVariante = ['abierta' => 'error', 'revisada' => 'info', 'descartada' => 'neutro', 'confirmada' => 'aviso'];
$campo = 'mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm';
$nf = static fn (int $n): string => number_format($n, 0, ',', '.');
// Los filtros vacios se conservan: 'estado' vacio significa "todos" y no el predeterminado (abiertas).
$consulta = $filtros;
$volver = http_build_query($consulta + ['page' => $resultado['meta']['current_page']]);

$filas = [];

foreach ($resultado['data'] as $a) {
    $lugar = $a['mesa'] !== null ? 'Mesa ' . $a['mesa'] . ' · ' . $a['puesto'] : ($a['municipio'] ?? 'Municipio');
    $revision = '';

    if ($puedeRevisar) {
        $revision = '<details class="text-xs"><summary class="cursor-pointer text-primary-600 hover:text-primary-700">Revisar</summary>'
            . '<form method="post" action="/dia-d/anomalias/' . (int) $a['id'] . '" class="mt-2 w-56 space-y-2">'
            . '<input type="hidden" name="_token" value="' . $this->e($csrf) . '">'
            . '<input type="hidden" name="volver" value="' . $this->e($volver) . '">'
            . '<select name="estado" aria-label="Estado" class="' . $campo . '">';

        foreach (AnomaliasConsultaService::ESTADOS as $e) {
            $revision .= '<option value="' . $this->e($e) . '"' . ($a['estado'] === $e ? ' selected' : '') . '>' . $this->e(ucfirst($e)) . '</option>';
        }

        $revision .= '</select>'
            . '<textarea name="nota" rows="3" maxlength="2000" required minlength="10" class="' . $campo . '" placeholder="Nota obligatoria (mínimo 10 caracteres)">'
            . $this->e((string) ($a['nota_revision'] ?? '')) . '</textarea>'
            . '<button type="submit" class="w-full rounded-lg bg-primary-600 px-3 py-1.5 text-sm font-medium text-white hover:bg-primary-700">Guardar</button>'
            . '</form></details>';
    }

    $estado = $this->include('components/badge', ['texto' => ucfirst((string) $a['estado']), 'variante' => $estadoVariante[$a['estado']] ?? 'neutro']);

    if ($a['revisada_at'] !== null) {
        $estado .= '<span class="mt-1 block text-xs text-gray-500">' . $this->e(trim((string) $a['revisor']) . ' · ' . (string) $a['revisada_at']) . '</span>';

        if ((string) $a['nota_revision'] !== '') {
            $estado .= '<span class="block max-w-xs text-xs text-gray-600">' . $this->e((string) $a['nota_revision']) . '</span>';
        }
    }

    $filas[] = [
        ['html' => $this->include('components/badge', ['texto' => $severidadTexto[$a['severidad']] ?? (string) $a['severidad'], 'variante' => $severidadVariante[$a['severidad']] ?? 'neutro'])],
        ['html' => '<span class="font-medium text-gray-900">' . $this->e((string) $a['tipo_etiqueta']) . '</span>'
            . '<span class="block max-w-md text-xs text-gray-600">' . $this->e((string) $a['descripcion']) . '</span>'],
        $lugar . ($a['municipio'] !== null && $a['mesa'] !== null ? ' (' . $a['municipio'] . ')' : ''),
        (string) $a['cargo'],
        ['html' => $estado],
        ['html' => ($a['precount_record_id'] !== null && $a['mesa'] !== null
            ? '<a href="/dia-d/acta/' . (int) $a['precount_record_id'] . '" class="text-primary-600 hover:text-primary-700">Ver acta</a><br>'
            : '') . $revision],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Anomalías de resultados',
    'descripcion' => 'Reglas aritméticas y estadísticas sobre las actas, sin IA. Son indicios para revisión humana: no prueban fraude ni cambian el resultado del preconteo.',
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/dia-d" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">&larr; Tablero</a>
    <a href="/dia-d/conciliacion" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Conciliación de resultados</a>
    <a href="/dia-d/anomalias/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Exportar a Excel</a>
</div>

<div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Abiertas', 'valor' => $nf($resumen['abiertas']), 'detalle' => $nf($resumen['total']) . ' en total']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Críticas abiertas', 'valor' => $nf($resumen['criticas']), 'detalle' => 'También alertan en el acta']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Advertencias abiertas', 'valor' => $nf($resumen['warning'])]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Informativas abiertas', 'valor' => $nf($resumen['info']), 'detalle' => 'Último dígito: indicio débil']) ?>
</div>

<form method="get" action="<?= $this->e($ruta) ?>" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-5">
    <select name="tipo" aria-label="Tipo" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo tipo</option>
        <?php foreach ($tipos as $clave => $etiqueta): ?>
            <option value="<?= $this->e($clave) ?>" <?= $filtros['tipo'] === $clave ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="severidad" aria-label="Severidad" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Toda severidad</option>
        <?php foreach ($severidadTexto as $clave => $etiqueta): ?>
            <option value="<?= $this->e($clave) ?>" <?= $filtros['severidad'] === $clave ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="municipio_id" aria-label="Municipio" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo municipio</option>
        <?php foreach ($municipios as $m): ?>
            <option value="<?= (int) $m['id'] ?>" <?= (int) $filtros['municipio_id'] === $m['id'] ? 'selected' : '' ?>><?= $this->e($m['nombre']) ?></option>
        <?php endforeach; ?>
    </select>
    <select name="estado" aria-label="Estado" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <option value="">Todo estado</option>
        <?php foreach (AnomaliasConsultaService::ESTADOS as $e): ?>
            <option value="<?= $this->e($e) ?>" <?= $filtros['estado'] === $e ? 'selected' : '' ?>><?= $this->e(ucfirst($e)) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin anomalías',
        'texto' => 'No hay anomalías que coincidan con el filtro.',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Severidad'], ['titulo' => 'Anomalía'], ['titulo' => 'Lugar'], ['titulo' => 'Cargo'],
            ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => $ruta, 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
