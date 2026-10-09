<?php
/**
 * Historial de mensajes, de los envios masivos y de los individuales.
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\Mensaje>, meta: array<string, int>} $resultado
 * @var array<string, string> $filtros
 */

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $e): string => match ($e) {
    'entregado' => 'exito',
    'fallido', 'rebotado' => 'error',
    'enviado' => 'info',
    default => 'aviso',
};

$filas = [];

foreach ($resultado['data'] as $mensaje) {
    $id = (int) $mensaje->getKey();
    $estado = (string) $mensaje->getAttribute('estado');
    $accion = '—';

    if (in_array($estado, ['fallido', 'rebotado'], true)) {
        $accion = '<form method="post" action="/comunicacion/mensajes/' . $id . '/reenviar">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<button type="submit" class="text-primary-600 hover:text-primary-700">Reenviar</button></form>';
    }

    $filas[] = [
        (string) ($mensaje->votante?->getAttribute('nombre_completo') ?? '—'),
        (string) $mensaje->getAttribute('destinatario'),
        strtoupper((string) $mensaje->getAttribute('canal')),
        (string) ($mensaje->getAttribute('fecha_envio')?->format('d/m/Y H:i') ?? '—'),
        ['html' => $this->include('components/badge', ['texto' => ucfirst($estado), 'variante' => $variante($estado)])
            . ($mensaje->getAttribute('fecha_apertura') !== null
                ? ' <span class="ml-1 text-xs text-gray-500">abierto</span>'
                : '')],
        ['html' => $accion],
    ];
}

$canales = ['sms' => 'SMS', 'email' => 'Correo', 'whatsapp' => 'WhatsApp'];
$estados = ['pendiente', 'enviado', 'entregado', 'fallido', 'rebotado'];
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Mensajes',
    'descripcion' => 'Incluye los de los envios masivos y los individuales.',
]) ?>

<form method="get" action="/comunicacion/mensajes"
      class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="canal" class="block text-xs text-gray-500">Canal</label>
        <select id="canal" name="canal" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($canales as $valor => $texto): ?>
                <option value="<?= $this->e($valor) ?>" <?= ($filtros['canal'] ?? '') === $valor ? 'selected' : '' ?>>
                    <?= $this->e($texto) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($estados as $valor): ?>
                <option value="<?= $this->e($valor) ?>" <?= ($filtros['estado'] ?? '') === $valor ? 'selected' : '' ?>>
                    <?= $this->e(ucfirst($valor)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">
        Filtrar
    </button>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin mensajes',
        'texto' => 'Cuando salga un envio, aqui aparecera cada mensaje con su estado.',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Votante'], ['titulo' => 'Destinatario'], ['titulo' => 'Canal'],
            ['titulo' => 'Enviado'], ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', [
        'meta' => $resultado['meta'],
        'ruta' => '/comunicacion/mensajes',
        'query' => array_filter($filtros),
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
