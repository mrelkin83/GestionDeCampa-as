<?php
/**
 * Formulario de punto de encuentro (alta y edicion).
 *
 * @var App\Core\View $this
 * @var App\Models\PuntoEncuentro|null $registro
 * @var string $base
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $puestos
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $registro !== null;
$accion = $editando ? $base . '/' . $registro->getKey() : $base;
$v = static fn (string $campo) => $registro?->getAttribute($campo) ?? '';
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar punto de encuentro' : 'Nuevo punto de encuentro',
    'descripcion' => 'Un sitio conocido por todos (parque, esquina, tienda) donde se recoge a quienes necesitan transporte.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre del punto', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre'), 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'direccion', 'etiqueta' => 'Direccion o referencia', 'old' => $old, 'errores' => $errores, 'valor' => $v('direccion')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'barrio_vereda', 'etiqueta' => 'Barrio o vereda', 'old' => $old, 'errores' => $errores, 'valor' => $v('barrio_vereda')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'municipio_id', 'etiqueta' => 'Municipio', 'tipo' => 'select', 'vacio' => 'Sin especificar', 'opciones' => $municipios, 'old' => $old, 'errores' => $errores, 'valor' => $v('municipio_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'puesto_votacion_id', 'etiqueta' => 'Puesto de votacion al que sirve', 'tipo' => 'select', 'vacio' => 'Sin especificar', 'opciones' => $puestos, 'old' => $old, 'errores' => $errores, 'valor' => $v('puesto_votacion_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'latitud', 'etiqueta' => 'Latitud', 'tipo' => 'number', 'paso' => 'any', 'old' => $old, 'errores' => $errores, 'valor' => $v('latitud')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'longitud', 'etiqueta' => 'Longitud', 'tipo' => 'number', 'paso' => 'any', 'old' => $old, 'errores' => $errores, 'valor' => $v('longitud')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'responsable_nombre', 'etiqueta' => 'Responsable en el punto', 'old' => $old, 'errores' => $errores, 'valor' => $v('responsable_nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'responsable_telefono', 'etiqueta' => 'Telefono del responsable', 'old' => $old, 'errores' => $errores, 'valor' => $v('responsable_telefono')]) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            <?= $editando ? 'Guardar cambios' : 'Crear punto de encuentro' ?>
        </button>
        <a href="<?= $this->e($base) ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
