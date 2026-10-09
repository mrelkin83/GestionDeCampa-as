<?php
/**
 * Listado de eventos.
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\Evento>, meta: array<string, int>} $resultado
 * @var list<string> $tipos
 * @var array<string, string> $filtros
 */

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $estado): string => match ($estado) {
    'finalizado' => 'exito',
    'cancelado' => 'error',
    'en_curso' => 'info',
    'pospuesto' => 'aviso',
    default => 'neutro',
};

$filas = [];

foreach ($resultado['data'] as $evento) {
    $id = (int) $evento->getKey();
    $fecha = $evento->getAttribute('fecha_inicio');

    $filas[] = [
        ['html' => '<a href="/eventos/' . $id . '" class="font-medium text-gray-900 hover:text-primary-700">'
            . e($evento->getAttribute('nombre')) . '</a>'],
        ucfirst(str_replace('_', ' ', (string) $evento->getAttribute('tipo'))),
        $fecha === null ? '—' : $fecha->format('d/m/Y H:i'),
        (string) ($evento->municipio?->getAttribute('nombre') ?? '—'),
        $evento->getAttribute('total_confirmados') . ' / ' . ($evento->getAttribute('meta_asistentes') ?: '—'),
        ['html' => $this->include('components/badge', [
            'texto' => ucfirst(str_replace('_', ' ', (string) $evento->getAttribute('estado'))),
            'variante' => $variante((string) $evento->getAttribute('estado')),
        ])],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Eventos',
    'descripcion' => 'Mitines, reuniones y jornadas de puerta a puerta.',
    'accionHref' => '/eventos/nuevo',
    'accionTexto' => 'Nuevo evento',
]) ?>

<form method="get" action="/eventos" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="tipo" class="block text-xs text-gray-500">Tipo</label>
        <select id="tipo" name="tipo" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($tipos as $tipo): ?>
                <option value="<?= $this->e($tipo) ?>" <?= ($filtros['tipo'] ?? '') === $tipo ? 'selected' : '' ?>>
                    <?= $this->e(ucfirst(str_replace('_', ' ', $tipo))) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <label class="flex items-center gap-2 pb-2 text-sm text-gray-700">
        <input type="checkbox" name="proximos" value="1" <?= ($filtros['proximos'] ?? '') === '1' ? 'checked' : '' ?>
               class="h-4 w-4 rounded border-gray-300 text-primary-600">
        Solo proximos
    </label>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin eventos',
        'texto' => 'Crea el primer evento para empezar a convocar y a medir la asistencia.',
        'accionHref' => '/eventos/nuevo',
        'accionTexto' => 'Nuevo evento',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Evento'], ['titulo' => 'Tipo'], ['titulo' => 'Fecha'],
            ['titulo' => 'Municipio'], ['titulo' => 'Asistencia', 'clase' => 'text-center'], ['titulo' => 'Estado'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', [
        'meta' => $resultado['meta'], 'ruta' => '/eventos', 'query' => array_filter($filtros),
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
