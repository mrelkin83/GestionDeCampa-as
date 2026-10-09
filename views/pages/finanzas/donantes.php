<?php
/**
 * Donantes de la campana, con el formulario de registro al lado.
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\Donante>, meta: array<string, int>} $resultado
 */

$this->extend('layouts/app');
$this->section('content');

$filas = [];

foreach ($resultado['data'] as $donante) {
    $valido = (bool) $donante->getAttribute('es_valido');

    $filas[] = [
        (string) $donante->getAttribute('nombre_completo'),
        (string) ($donante->getAttribute('documento') ?: $donante->getAttribute('nit') ?: '—'),
        ucfirst(str_replace('_', ' ', (string) $donante->getAttribute('tipo'))),
        money($donante->getAttribute('total_donado')),
        (string) $donante->getAttribute('numero_donaciones'),
        ['html' => $this->include('components/badge', [
            'texto' => $valido ? 'Valido' : 'Invalido',
            'variante' => $valido ? 'exito' : 'error',
        ])],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Donantes',
    'descripcion' => 'El CNE exige poder identificar a cada aportante.',
]) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <div class="lg:col-span-2">
        <?php if ($filas === []): ?>
            <?= $this->include('components/vacio', [
                'titulo' => 'Sin donantes',
                'texto' => 'Registra el primer donante con el formulario de al lado.',
            ]) ?>
        <?php else: ?>
            <?= $this->include('components/tabla', [
                'columnas' => [
                    ['titulo' => 'Donante'], ['titulo' => 'Documento / NIT'], ['titulo' => 'Tipo'],
                    ['titulo' => 'Total donado', 'clase' => 'text-right'],
                    ['titulo' => 'Donaciones', 'clase' => 'text-center'], ['titulo' => 'Estado'],
                ],
                'filas' => $filas,
            ]) ?>
            <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => '/donantes', 'query' => []]) ?>
        <?php endif; ?>
    </div>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Nuevo donante</h2>
        <form method="post" action="/donantes" class="space-y-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'persona_natural', 'texto' => 'Persona natural'], ['valor' => 'persona_juridica', 'texto' => 'Persona juridica']]]) ?>
            <p class="text-xs text-gray-500">Para persona natural: documento, tipo, nombres y apellidos. Para juridica: NIT y razon social.</p>
            <?= $this->include('components/campo', ['nombre' => 'tipo_documento', 'etiqueta' => 'Tipo de documento', 'tipo' => 'select', 'vacio' => 'Sin especificar', 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'CC', 'texto' => 'CC'], ['valor' => 'CE', 'texto' => 'CE'], ['valor' => 'PA', 'texto' => 'PA'], ['valor' => 'TI', 'texto' => 'TI']]]) ?>
            <?= $this->include('components/campo', ['nombre' => 'documento', 'etiqueta' => 'Documento', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'nombres', 'etiqueta' => 'Nombres', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'apellidos', 'etiqueta' => 'Apellidos', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'nit', 'etiqueta' => 'NIT', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'razon_social', 'etiqueta' => 'Razon social', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'email', 'etiqueta' => 'Correo', 'tipo' => 'email', 'old' => $old, 'errores' => $errores]) ?>
            <?= $this->include('components/campo', ['nombre' => 'telefono', 'etiqueta' => 'Telefono', 'old' => $old, 'errores' => $errores]) ?>
            <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Registrar donante</button>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
