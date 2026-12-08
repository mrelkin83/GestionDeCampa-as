<?php
/**
 * Formulario de guion de llamada.
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed>|null $registro
 * @var string $preguntasTexto
 * @var list<string> $campos
 */

$this->extend('layouts/app');
$this->section('content');
$editando = $registro !== null;
$accion = $editando ? '/callcenter/guiones/' . (int) $registro['id'] : '/callcenter/guiones';
$v = static fn (string $campo): mixed => $registro[$campo] ?? '';
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar guion' : 'Nuevo guion',
    'descripcion' => 'Campos disponibles: ' . implode(', ', array_map(static fn (string $c): string => '{' . $c . '}', $campos)) . '.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4">
            <?= $this->include('components/campo', ['nombre' => 'titulo', 'etiqueta' => 'Titulo', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('titulo')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'texto', 'etiqueta' => 'Texto del guion', 'tipo' => 'textarea', 'filas' => 8, 'old' => $old, 'errores' => $errores, 'valor' => $v('texto')]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'preguntas_texto', 'etiqueta' => 'Preguntas (una por linea)', 'tipo' => 'textarea', 'filas' => 6, 'old' => $old, 'errores' => $errores, 'valor' => $preguntasTexto,
                'ayuda' => 'Para respuestas cerradas escribe despues de dos puntos las opciones separadas por barra: Como califica la gestion? : Buena | Regular | Mala',
            ]) ?>
        </div>
    </section>
    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Crear guion' ?></button>
        <a href="/callcenter/guiones" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
