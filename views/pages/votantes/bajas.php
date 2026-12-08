<?php
/**
 * Bajas de comunicacion: quien se dio de baja, por que canal, por que medio y cuando. Sin telefonos ni correos.
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var list<array<string, mixed>> $filas
 * @var array<string, int> $meta
 * @var array{canal: string, desde: string, hasta: string, q: string, vigentes: bool} $filtros
 * @var bool $puedeExportar
 * @var bool $puedeLevantar
 */

$this->extend('layouts/app');
$this->section('content');

$canales = ['' => 'Todos', 'todos' => 'Baja general', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Correo', 'llamada' => 'Llamada'];
$nombreCanal = static fn (string $c): string => ['todos' => 'Baja general', 'sms' => 'SMS', 'whatsapp' => 'WhatsApp', 'email' => 'Correo', 'llamada' => 'Llamada'][$c] ?? $c;
$nombreMedio = static fn (string $m): string => [
    'sms' => 'Mensaje de texto', 'whatsapp' => 'WhatsApp', 'enlace_correo' => 'Enlace del correo', 'queja_correo' => 'Queja de correo no deseado',
    'llamada' => 'Llamada', 'manual' => 'Manual',
][$m] ?? $m;
$consulta = array_filter(['canal' => $filtros['canal'], 'desde' => $filtros['desde'], 'hasta' => $filtros['hasta'], 'q' => $filtros['q'], 'vigentes' => $filtros['vigentes'] ? '1' : '']);
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Bajas de comunicacion',
    'descripcion' => 'Personas que pidieron no recibir mas mensajes o llamadas. No se les escribe ni se les llama por el canal de la baja.',
]) ?>

<form method="get" action="/votantes/bajas" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="canal" class="block text-xs text-gray-500">Canal</label>
        <select id="canal" name="canal" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <?php foreach ($canales as $valor => $texto): ?>
                <option value="<?= $this->e($valor) ?>" <?= $filtros['canal'] === (string) $valor ? 'selected' : '' ?>><?= $this->e($texto) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="desde" class="block text-xs text-gray-500">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= $this->e($filtros['desde']) ?>" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="hasta" class="block text-xs text-gray-500">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= $this->e($filtros['hasta']) ?>" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div class="min-w-0 flex-1 sm:flex-none">
        <label for="q" class="block text-xs text-gray-500">Documento o nombre</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm sm:w-56">
    </div>
    <label class="flex items-center gap-2 pb-2 text-sm text-gray-700">
        <input type="checkbox" name="vigentes" value="1" <?= $filtros['vigentes'] ? 'checked' : '' ?> class="h-4 w-4 rounded border-gray-300 text-primary-600">
        Solo vigentes
    </label>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
    <?php if ($puedeExportar): ?>
        <a href="/votantes/bajas/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Exportar CSV</a>
    <?php endif; ?>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'No hay bajas con esos filtros', 'texto' => 'Cuando alguien responda STOP o BAJA, use el enlace de un correo o pida no ser llamado, aparecera aqui.']) ?>
<?php else: ?>
    <?php
    $columnas = [['titulo' => 'Documento'], ['titulo' => 'Nombre'], ['titulo' => 'Canal'], ['titulo' => 'Medio'], ['titulo' => 'Fecha'], ['titulo' => 'Estado']];
    if ($puedeLevantar) {
        $columnas[] = ['titulo' => ''];
    }
    $tabla = [];

    foreach ($filas as $f) {
        $levantada = $f['levantada_at'] !== null;
        $estado = $levantada
            ? '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">Levantada</span>'
            : '<span class="inline-flex rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800">Vigente</span>';
        $fila = [
            (string) $f['documento'],
            ['html' => '<a class="text-primary-700 hover:underline" href="/votantes/' . (int) $f['votante_id'] . '">' . $this->e($f['nombre']) . '</a>'],
            $nombreCanal((string) $f['canal']),
            $nombreMedio((string) $f['medio']) . ($f['palabra'] !== null && $f['palabra'] !== '' ? ' (' . $f['palabra'] . ')' : ''),
            substr((string) $f['fecha'], 0, 16),
            ['html' => $estado],
        ];

        if ($puedeLevantar) {
            $fila[] = ['html' => (int) $f['id'] > 0 && !$levantada
                ? '<form method="post" action="/votantes/bajas/' . (int) $f['id'] . '/levantar" data-confirmar="Dejar sin efecto esta baja de canal?">'
                    . '<input type="hidden" name="_token" value="' . $this->e($csrf) . '">'
                    . '<button type="submit" class="text-sm text-primary-700 hover:underline">Levantar</button></form>'
                : ''];
        }

        $tabla[] = $fila;
    }
    ?>
    <?= $this->include('components/tabla', ['columnas' => $columnas, 'filas' => $tabla]) ?>
    <?= $this->include('components/paginador', ['meta' => $meta, 'ruta' => '/votantes/bajas', 'query' => $consulta]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
