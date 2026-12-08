<?php
/**
 * Formulario de territorio de puerta a puerta.
 *
 * @var App\Core\View $this
 * @var App\Models\TerritorioBrigada|null $territorio
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $puestos
 * @var list<array{valor: string, texto: string}> $equipos
 * @var list<array{valor: string, texto: string}> $voluntarios
 * @var list<array{valor: string, texto: string}> $estados
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $territorio !== null;
$accion = $editando ? '/brigadas/territorios/' . $territorio->getKey() : '/brigadas/territorios';
$v = static fn (string $campo) => $territorio?->getAttribute($campo) ?? '';
$fecha = static fn (string $campo): string => $territorio === null || $territorio->getAttribute($campo) === null ? '' : substr((string) $territorio->getAttribute($campo), 0, 10);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar territorio' : 'Nuevo territorio',
    'descripcion' => 'Un barrio, vereda o zona que un equipo recorre casa por casa.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre del territorio', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre'), 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'municipio_id', 'etiqueta' => 'Municipio', 'tipo' => 'select', 'vacio' => 'Sin municipio', 'opciones' => $municipios, 'old' => $old, 'errores' => $errores, 'valor' => $v('municipio_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'puesto_votacion_id', 'etiqueta' => 'Puesto de votación (opcional)', 'tipo' => 'select', 'vacio' => 'Sin puesto', 'opciones' => $puestos, 'old' => $old, 'errores' => $errores, 'valor' => $v('puesto_votacion_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'zona', 'etiqueta' => 'Zona o comuna', 'old' => $old, 'errores' => $errores, 'valor' => $v('zona')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'barrio', 'etiqueta' => 'Barrio o vereda', 'old' => $old, 'errores' => $errores, 'valor' => $v('barrio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'viviendas_estimadas', 'etiqueta' => 'Viviendas estimadas', 'tipo' => 'number', 'old' => $old, 'errores' => $errores, 'valor' => $v('viviendas_estimadas'), 'ayuda' => 'Sirve para calcular la cobertura.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'estado', 'etiqueta' => 'Estado', 'tipo' => 'select', 'opciones' => $estados, 'old' => $old, 'errores' => $errores, 'valor' => $editando ? $v('estado') : 'pendiente']) ?>
            <?= $this->include('components/campo', ['nombre' => 'equipo_id', 'etiqueta' => 'Equipo asignado', 'tipo' => 'select', 'vacio' => 'Sin equipo', 'opciones' => $equipos, 'old' => $old, 'errores' => $errores, 'valor' => $v('equipo_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'responsable_voluntario_id', 'etiqueta' => 'Responsable', 'tipo' => 'select', 'vacio' => 'Sin responsable', 'opciones' => $voluntarios, 'old' => $old, 'errores' => $errores, 'valor' => $v('responsable_voluntario_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_inicio', 'etiqueta' => 'Fecha de inicio', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $fecha('fecha_inicio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_fin', 'etiqueta' => 'Fecha final', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $fecha('fecha_fin')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>
    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Crear territorio' ?></button>
        <a href="<?= $editando ? '/brigadas/territorios/' . (int) $territorio->getKey() : '/brigadas/territorios' ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
