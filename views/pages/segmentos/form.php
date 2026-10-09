<?php
/**
 * Formulario de segmento.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Nuevo segmento',
    'descripcion' => 'Un segmento dinamico se recalcula con sus criterios; uno estatico se llena a mano.',
]) ?>

<form method="post" action="/segmentos" class="max-w-2xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4">
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'descripcion', 'etiqueta' => 'Descripcion', 'tipo' => 'textarea', 'filas' => 2,
                'old' => $old, 'errores' => $errores,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true,
                'old' => $old, 'errores' => $errores,
                'opciones' => [
                    ['valor' => 'dinamico', 'texto' => 'Dinamico (se recalcula con criterios)'],
                    ['valor' => 'estatico', 'texto' => 'Estatico (lista fija)'],
                ],
            ]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-1 text-sm font-semibold text-gray-900">Criterios</h2>
        <p class="mb-4 text-xs text-gray-500">Obligatorios si el segmento es dinamico.</p>
        <div class="grid gap-4">
            <?= $this->include('components/campo', [
                'nombre' => 'intencion_voto', 'etiqueta' => 'Intencion de voto', 'tipo' => 'select',
                'vacio' => 'Cualquiera', 'old' => $old, 'errores' => $errores,
                'opciones' => [
                    ['valor' => 'a_favor', 'texto' => 'A favor'],
                    ['valor' => 'en_contra', 'texto' => 'En contra'],
                    ['valor' => 'indeciso', 'texto' => 'Indeciso'],
                    ['valor' => 'sin_definir', 'texto' => 'Sin definir'],
                ],
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'es_lider', 'etiqueta' => 'Solo lideres', 'tipo' => 'checkbox',
                'ayuda' => 'Incluir unicamente a los votantes marcados como lideres',
                'old' => $old, 'errores' => $errores,
            ]) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            Crear segmento
        </button>
        <a href="/segmentos" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
