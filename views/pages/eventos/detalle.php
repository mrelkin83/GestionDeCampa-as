<?php
/**
 * Detalle del evento: datos, asistencia y token de check-in.
 *
 * @var App\Core\View $this
 * @var App\Models\Evento $evento
 * @var list<App\Models\EventoAsistencia> $asistencias
 * @var list<array{valor: string, texto: string}> $votantes
 */

$this->extend('layouts/app');
$this->section('content');

$id = (int) $evento->getKey();
$meta = (int) $evento->getAttribute('meta_asistentes');

$estados = ['planificado', 'confirmado', 'en_curso', 'finalizado', 'cancelado', 'pospuesto'];

$filas = [];

foreach ($asistencias as $asistencia) {
    $votante = $asistencia->votante;

    $filas[] = [
        $votante === null ? '—' : (string) $votante->getAttribute('nombre_completo'),
        $votante === null ? '—' : (string) $votante->getAttribute('documento'),
        ucfirst((string) ($asistencia->getAttribute('medio_confirmacion') ?? '—')),
        ['html' => $this->include('components/badge', [
            'texto' => (bool) $asistencia->getAttribute('asistio') ? 'Asistio' : 'Confirmado',
            'variante' => (bool) $asistencia->getAttribute('asistio') ? 'exito' : 'info',
        ])],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $evento->getAttribute('nombre'),
    'descripcion' => ucfirst(str_replace('_', ' ', (string) $evento->getAttribute('tipo')))
        . ' - ' . ($evento->getAttribute('fecha_inicio')?->format('d/m/Y H:i') ?? ''),
]) ?>

<div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-4">
    <?= $this->include('components/stat', [
        'titulo' => 'Confirmados',
        'valor' => (string) (int) $evento->getAttribute('total_confirmados'),
        'icono' => 'check',
    ]) ?>
    <?= $this->include('components/stat', [
        'titulo' => 'Asistentes',
        'valor' => (string) (int) $evento->getAttribute('total_asistentes'),
        'detalle' => 'Tasa: ' . $evento->tasaAsistencia() . '%',
        'icono' => 'usuarios',
    ]) ?>
    <?= $this->include('components/stat', [
        'titulo' => 'Meta',
        'valor' => $meta > 0 ? (string) $meta : '—',
        'detalle' => 'Alcanzado: ' . $evento->porcentajeMeta() . '%',
        'icono' => 'grafico',
    ]) ?>
    <?= $this->include('components/stat', [
        'titulo' => 'Presupuesto',
        'valor' => money($evento->getAttribute('presupuesto_estimado')),
        'detalle' => 'Real: ' . money($evento->getAttribute('costo_real')),
        'icono' => 'billetera',
    ]) ?>
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white p-5 lg:col-span-2">
        <h2 class="mb-3 text-sm font-semibold text-gray-900">Confirmar asistencia</h2>
        <form method="post" action="/eventos/<?= $id ?>/confirmar" class="grid gap-3 sm:grid-cols-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', [
                'nombre' => 'votante_id', 'etiqueta' => 'Votante', 'tipo' => 'select',
                'vacio' => 'Elige un votante', 'opciones' => $votantes,
                'old' => $old, 'errores' => $errores, 'ancho' => 'sm:col-span-2',
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'medio_confirmacion', 'etiqueta' => 'Medio', 'tipo' => 'select',
                'opciones' => [
                    ['valor' => 'presencial', 'texto' => 'Presencial'],
                    ['valor' => 'llamada', 'texto' => 'Llamada'],
                    ['valor' => 'sms', 'texto' => 'SMS'],
                    ['valor' => 'app', 'texto' => 'App'],
                ],
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <div class="sm:col-span-3">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
                    Confirmar
                </button>
            </div>
        </form>
    </section>

    <section class="space-y-4">
        <div class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-2 text-sm font-semibold text-gray-900">Estado</h2>
            <form method="post" action="/eventos/<?= $id ?>/estado" class="space-y-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <?= $this->include('components/campo', [
                    'nombre' => 'estado', 'etiqueta' => 'Cambiar a', 'tipo' => 'select',
                    'valor' => $evento->getAttribute('estado'),
                    'opciones' => array_map(
                        static fn (string $e): array => ['valor' => $e, 'texto' => ucfirst(str_replace('_', ' ', $e))],
                        $estados
                    ),
                    'old' => $old, 'errores' => $errores,
                ]) ?>
                <button type="submit" class="w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">
                    Guardar
                </button>
            </form>
        </div>

        <div class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-2 text-sm font-semibold text-gray-900">Check-in por QR</h2>
            <p class="text-xs text-gray-500">Token del evento. La PWA de testigos lo usa para registrar la entrada.</p>
            <code class="mt-2 block break-all rounded bg-gray-50 px-3 py-2 text-xs text-gray-700">
                <?= $this->e($evento->getAttribute('qr_code_token')) ?>
            </code>
        </div>
    </section>
</div>

<section class="mt-6">
    <h2 class="mb-3 text-sm font-semibold text-gray-900">Asistentes</h2>
    <?php if ($filas === []): ?>
        <?= $this->include('components/vacio', [
            'titulo' => 'Nadie confirmado',
            'texto' => 'Confirma asistentes desde el panel de arriba.',
        ]) ?>
    <?php else: ?>
        <?= $this->include('components/tabla', [
            'columnas' => [
                ['titulo' => 'Votante'], ['titulo' => 'Documento'],
                ['titulo' => 'Medio'], ['titulo' => 'Estado'],
            ],
            'filas' => $filas,
        ]) ?>
    <?php endif; ?>
</section>
<?php $this->endSection(); ?>
