<?php
/**
 * Formulario de equipo (alta y edicion).
 *
 * @var App\Core\View $this
 * @var App\Models\Equipo|null $equipo
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $voluntarios
 * @var list<array{valor: string, texto: string}> $usuarios
 * @var list<array{valor: string, texto: string}> $tipos
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $equipo !== null;
$accion = $editando ? '/equipos/' . $equipo->getKey() : '/equipos';
$v = static fn (string $campo) => $equipo?->getAttribute($campo) ?? '';
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar equipo' : 'Nuevo equipo',
    'descripcion' => 'El nombre no se puede repetir dentro de la campaña.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre del equipo', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'opciones' => $tipos, 'old' => $old, 'errores' => $errores, 'valor' => $editando ? $v('tipo') : 'puerta_a_puerta']) ?>
            <?= $this->include('components/campo', ['nombre' => 'coordinador_voluntario_id', 'etiqueta' => 'Coordinador (voluntario)', 'tipo' => 'select', 'vacio' => 'Sin coordinador', 'opciones' => $voluntarios, 'old' => $old, 'errores' => $errores, 'valor' => $v('coordinador_voluntario_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'coordinador_user_id', 'etiqueta' => 'Coordinador (usuario de la plataforma)', 'tipo' => 'select', 'vacio' => 'Sin usuario', 'opciones' => $usuarios, 'old' => $old, 'errores' => $errores, 'valor' => $v('coordinador_user_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'municipio_id', 'etiqueta' => 'Municipio de cobertura', 'tipo' => 'select', 'vacio' => 'Sin municipio', 'opciones' => $municipios, 'old' => $old, 'errores' => $errores, 'valor' => $v('municipio_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'zona', 'etiqueta' => 'Zona o comuna', 'old' => $old, 'errores' => $errores, 'valor' => $v('zona')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'barrio', 'etiqueta' => 'Barrio o vereda', 'old' => $old, 'errores' => $errores, 'valor' => $v('barrio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>
    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Crear equipo' ?></button>
        <a href="<?= $editando ? '/equipos/' . (int) $equipo->getKey() : '/equipos' ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
