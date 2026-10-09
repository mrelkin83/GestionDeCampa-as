<?php
/**
 * Plantillas de comunicacion.
 *
 * @var App\Core\View $this
 * @var list<App\Models\ComunicacionTemplate> $plantillas
 */

$this->extend('layouts/app');
$this->section('content');

$filas = [];

foreach ($plantillas as $plantilla) {
    $id = (int) $plantilla->getKey();

    $filas[] = [
        (string) $plantilla->getAttribute('nombre'),
        strtoupper((string) $plantilla->getAttribute('canal')),
        (string) ($plantilla->getAttribute('asunto') ?: '—'),
        (string) $plantilla->getAttribute('veces_usado'),
        ['html' => $this->include('components/badge', [
            'texto' => (bool) $plantilla->getAttribute('activo') ? 'Activa' : 'Inactiva',
            'variante' => (bool) $plantilla->getAttribute('activo') ? 'exito' : 'neutro',
        ])],
        ['html' => '<form method="post" action="/comunicacion/templates/' . $id . '/borrar" data-confirmar="Se eliminara la plantilla. Los envios ya hechos la conservan.">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<button type="submit" class="text-red-600 hover:text-red-700">Eliminar</button></form>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Plantillas',
    'descripcion' => 'El contenido admite variables: {{nombre}}, {{nombre_completo}}, {{documento}}, {{municipio}}, {{departamento}}.',
]) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', ['titulo' => 'Sin plantillas', 'texto' => 'Crea la primera con el formulario de al lado.']) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [['titulo' => 'Nombre'], ['titulo' => 'Canal'], ['titulo' => 'Asunto'], ['titulo' => 'Usos', 'clase' => 'text-center'], ['titulo' => 'Estado'], ['titulo' => '', 'clase' => 'text-right']],
                'filas' => $filas,
            ]) ?>
        <?php endif; ?>
    </div>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Nueva plantilla</h2>
        <form method="post" action="/comunicacion/templates" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'canal', 'etiqueta' => 'Canal', 'tipo' => 'select', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'sms', 'texto' => 'SMS'], ['valor' => 'email', 'texto' => 'Correo'], ['valor' => 'whatsapp', 'texto' => 'WhatsApp']]]) ?>
            <?= $this->include('components/campo', ['nombre' => 'asunto', 'etiqueta' => 'Asunto', 'ayuda' => 'Obligatorio si el canal es correo', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'contenido', 'etiqueta' => 'Contenido', 'tipo' => 'textarea', 'filas' => 5, 'requerido' => true, 'old' => $old, 'errores' => $errores]) ?>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Crear plantilla</button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
