<?php
/**
 * Autenticidad del E-14: resumen por acta y lista filtrable (Fase G5).
 *
 * @var App\Core\View $this
 * @var array<string, int> $resumen
 * @var array{data: list<array<string, mixed>>, meta: array<string, int>} $resultado
 * @var string $filtro
 * @var array<string, string> $filtros
 * @var string $ruta
 */

$this->extend('layouts/app');
$this->section('content');

$cotejoTexto = [0 => ['Sin cotejo', 'neutro'], 1 => ['Sin oficial', 'neutro'], 2 => ['Coincide', 'exito'], 3 => ['Difiere', 'error']];
$estadoVariante = ['VALIDADA' => 'exito', 'OBSERVADA' => 'error', 'REPORTADA' => 'info', 'CARGADA' => 'neutro'];
$consulta = $filtro === '' ? [] : ['filtro' => $filtro];

$filas = [];

foreach ($resultado['data'] as $a) {
    $qr = (int) $a['qr_valido'] === 1
        ? $this->include('components/badge', ['texto' => 'QR válido', 'variante' => 'exito'])
        : ((int) $a['fotos_con_qr'] > 0
            ? $this->include('components/badge', ['texto' => 'QR no oficial', 'variante' => 'error'])
            : $this->include('components/badge', ['texto' => 'Sin QR', 'variante' => 'aviso']));
    [$cotejoEtiqueta, $cotejoVariante] = $cotejoTexto[(int) $a['cotejo']] ?? $cotejoTexto[0];

    $filas[] = [
        '#' . (int) $a['id'] . ' v' . (int) $a['version'],
        'Mesa ' . $a['mesa'] . ' · ' . $a['puesto'] . ' (' . $a['municipio'] . ')',
        (string) $a['cargo'],
        ['html' => $qr],
        ['html' => $this->include('components/badge', ['texto' => $cotejoEtiqueta, 'variante' => $cotejoVariante])],
        ['html' => (int) $a['alertas'] > 0
            ? $this->include('components/badge', ['texto' => (int) $a['alertas'] . ' pendiente(s)', 'variante' => 'error'])
            : '<span class="text-gray-400">&mdash;</span>'],
        ['html' => $this->include('components/badge', ['texto' => (string) $a['estado'], 'variante' => $estadoVariante[$a['estado']] ?? 'neutro'])],
        ['html' => '<a href="/dia-d/acta/' . (int) $a['id'] . '" class="text-primary-600 hover:text-primary-700">Revisar</a>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Autenticidad del E-14',
    'descripcion' => 'QR, foto reutilizada o editada, lugar de captura y cotejo con el E-14 publicado por la Registraduría. Cuenta actas, no fotos.',
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/dia-d" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">&larr; Tablero</a>
</div>

<div class="mb-4 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
    <?= $this->include('components/stat', ['titulo' => 'Actas analizadas', 'valor' => (string) $resumen['analizadas'], 'detalle' => $resumen['pendientes'] . ' con fotos por analizar']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Con QR válido', 'valor' => (string) $resumen['con_qr_valido']]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Sin QR legible', 'valor' => (string) $resumen['sin_qr'], 'detalle' => 'Puede ser una foto mala']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Duplicados o QR cambiado', 'valor' => (string) $resumen['duplicados']]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Cotejadas con la publicación', 'valor' => (string) $resumen['cotejadas_ok'], 'detalle' => $resumen['oficiales'] . ' E-14 oficiales importados (' . $resumen['oficiales_con_votos'] . ' con votos leídos)']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Difieren de la publicación', 'valor' => (string) $resumen['discrepancias'], 'detalle' => 'Insumo para reclamación']) ?>
</div>

<form method="get" action="<?= $this->e($ruta) ?>" class="mb-4 flex flex-wrap gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <select name="filtro" aria-label="Filtro" class="block rounded-lg border border-gray-300 px-3 py-2 text-sm">
        <?php foreach ($filtros as $clave => $etiqueta): ?>
            <option value="<?= $this->e($clave) ?>" <?= $filtro === $clave ? 'selected' : '' ?>><?= $this->e($etiqueta) ?></option>
        <?php endforeach; ?>
    </select>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin actas',
        'texto' => 'No hay actas analizadas que coincidan con el filtro.',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Acta'], ['titulo' => 'Mesa'], ['titulo' => 'Cargo'], ['titulo' => 'QR'], ['titulo' => 'Cotejo'],
            ['titulo' => 'Alertas'], ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => $ruta, 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
