<?php
/**
 * Formulario de conductor (alta y edicion).
 *
 * @var App\Core\View $this
 * @var App\Models\Conductor|null $registro
 * @var string $base
 * @var list<array{valor: string, texto: string}> $usuarios
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $registro !== null;
$accion = $editando ? $base . '/' . $registro->getKey() : $base;
$v = static fn (string $campo) => $registro?->getAttribute($campo) ?? '';
$fechaDe = static fn (string $campo): string => $registro === null || $registro->getAttribute($campo) === null ? '' : substr((string) $registro->getAttribute($campo), 0, 10);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar conductor' : 'Nuevo conductor',
    'descripcion' => 'El documento no se puede repetir dentro de la campana.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre completo', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre'), 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'documento', 'etiqueta' => 'Documento', 'old' => $old, 'errores' => $errores, 'valor' => $v('documento')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'telefono', 'etiqueta' => 'Telefono', 'old' => $old, 'errores' => $errores, 'valor' => $v('telefono')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'licencia_categoria', 'etiqueta' => 'Categoria de la licencia', 'old' => $old, 'errores' => $errores, 'valor' => $v('licencia_categoria'), 'ayuda' => 'Por ejemplo B1, C1, C2.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'licencia_vence', 'etiqueta' => 'La licencia vence', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $fechaDe('licencia_vence')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'user_id', 'etiqueta' => 'Usuario de la plataforma (opcional)', 'tipo' => 'select', 'vacio' => 'Sin usuario', 'opciones' => $usuarios, 'old' => $old, 'errores' => $errores, 'valor' => $v('user_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            <?= $editando ? 'Guardar cambios' : 'Crear conductor' ?>
        </button>
        <a href="<?= $this->e($base) ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
