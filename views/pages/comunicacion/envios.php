<?php
/**
 * Envios masivos de comunicacion.
 *
 * @var App\Core\View $this
 * @var list<App\Models\CampanaComunicacion> $envios
 * @var list<array{valor: string, texto: string}> $plantillas
 * @var list<array{valor: string, texto: string}> $segmentos
 * @var bool $puedeDirigir
 */

$this->extend('layouts/app');
$this->section('content');

$variante = static fn (string $e): string => match ($e) {
    'completada' => 'exito',
    'fallida' => 'error',
    'enviando' => 'info',
    'cancelada' => 'neutro',
    default => 'aviso',
};

$filas = [];

foreach ($envios as $envio) {
    $id = (int) $envio->getKey();
    $estado = (string) $envio->getAttribute('estado');
    $acciones = '<div class="flex justify-end gap-3">';

    if ($puedeDirigir && in_array($estado, ['borrador', 'programada'], true)) {
        $acciones .= '<form method="post" action="/comunicacion/campanas/' . $id . '/enviar"'
            . ' data-confirmar="Se enviara a toda la audiencia. No se puede deshacer.">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<button type="submit" class="text-primary-600 hover:text-primary-700">Enviar</button></form>'
            . '<form method="post" action="/comunicacion/campanas/' . $id . '/cancelar">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<button type="submit" class="text-gray-600 hover:text-gray-900">Cancelar</button></form>';
    }

    $acciones .= '</div>';

    $filas[] = [
        (string) $envio->getAttribute('nombre'),
        strtoupper((string) $envio->getAttribute('canal')),
        (string) ($envio->segmento?->getAttribute('nombre') ?? 'Toda la campana'),
        $envio->getAttribute('total_enviados') . ' / ' . $envio->getAttribute('total_destinatarios'),
        $envio->getAttribute('tasa_entrega') . '%',
        ['html' => $this->include('components/badge', ['texto' => ucfirst($estado), 'variante' => $variante($estado)])],
        ['html' => $acciones],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Envios',
    'descripcion' => 'Al enviar, los mensajes se crean con su contenido personalizado y los entrega el proceso trabajador.',
]) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', [
                'titulo' => 'Sin envios',
                'texto' => 'Crea el primer envio con el formulario de al lado.',
            ]) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [
                    ['titulo' => 'Envio'], ['titulo' => 'Canal'], ['titulo' => 'Audiencia'],
                    ['titulo' => 'Enviados', 'clase' => 'text-center'],
                    ['titulo' => 'Entrega', 'clase' => 'text-center'],
                    ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right'],
                ],
                'filas' => $filas,
            ]) ?>
        <?php endif; ?>
    </div>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Nuevo envio</h2>
        <form method="post" action="/comunicacion/campanas" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'canal', 'etiqueta' => 'Canal', 'tipo' => 'select', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
                'opciones' => [
                    ['valor' => 'sms', 'texto' => 'SMS'],
                    ['valor' => 'email', 'texto' => 'Correo'],
                    ['valor' => 'whatsapp', 'texto' => 'WhatsApp'],
                ],
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'template_id', 'etiqueta' => 'Plantilla', 'tipo' => 'select',
                'vacio' => 'Sin plantilla', 'opciones' => $plantillas,
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'segmento_id', 'etiqueta' => 'Segmento', 'tipo' => 'select',
                'vacio' => 'Toda la campana', 'opciones' => $segmentos,
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'asunto_personalizado', 'etiqueta' => 'Asunto propio',
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'contenido_personalizado', 'etiqueta' => 'Contenido propio',
                'tipo' => 'textarea', 'filas' => 4,
                'ayuda' => 'Si lo dejas vacio se usa el de la plantilla',
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
                Crear borrador
            </button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
