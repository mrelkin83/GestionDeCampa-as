<?php
/**
 * Formulario de campana de llamadas.
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed>|null $registro
 * @var list<array{valor: string, texto: string}> $segmentos
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $guiones
 */

$this->extend('layouts/app');
$this->section('content');
$editando = $registro !== null;
$accion = $editando ? '/callcenter/campanas/' . (int) $registro['id'] : '/callcenter/campanas';
$v = static fn (string $campo): mixed => $registro[$campo] ?? '';
$f = static fn (string $campo): mixed => $registro['filtros'][$campo] ?? '';
$intenciones = [['valor' => 'a_favor', 'texto' => 'A favor'], ['valor' => 'indeciso', 'texto' => 'Indeciso'], ['valor' => 'en_contra', 'texto' => 'En contra'], ['valor' => 'sin_definir', 'texto' => 'Sin definir']];
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar campana de llamadas' : 'Nueva campana de llamadas',
    'descripcion' => 'Sin segmento ni filtros se llama a todos los contactables de la campana. Siempre se exige consentimiento vigente y telefono.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre'), 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'objetivo', 'etiqueta' => 'Objetivo', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('objetivo'), 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'segmento_id', 'etiqueta' => 'Segmento', 'tipo' => 'select', 'vacio' => 'Sin segmento', 'opciones' => $segmentos, 'old' => $old, 'errores' => $errores, 'valor' => $v('segmento_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'guion_id', 'etiqueta' => 'Guion', 'tipo' => 'select', 'vacio' => 'Sin guion', 'opciones' => $guiones, 'old' => $old, 'errores' => $errores, 'valor' => $v('guion_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'municipio_id', 'etiqueta' => 'Filtro: municipio', 'tipo' => 'select', 'vacio' => 'Todos', 'opciones' => $municipios, 'old' => $old, 'errores' => $errores, 'valor' => $f('municipio_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'barrio', 'etiqueta' => 'Filtro: barrio', 'old' => $old, 'errores' => $errores, 'valor' => $f('barrio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'intencion_voto', 'etiqueta' => 'Filtro: intencion de voto', 'tipo' => 'select', 'vacio' => 'Todas', 'opciones' => $intenciones, 'old' => $old, 'errores' => $errores, 'valor' => $f('intencion_voto')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'max_intentos', 'etiqueta' => 'Intentos maximos por persona', 'tipo' => 'number', 'old' => $old, 'errores' => $errores, 'valor' => $v('max_intentos'), 'ayuda' => 'Vacio = el valor por defecto de la instalacion.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_inicio', 'etiqueta' => 'Desde', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $v('fecha_inicio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha_fin', 'etiqueta' => 'Hasta', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => $v('fecha_fin')]) ?>
        </div>
    </section>
    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Crear campana de llamadas' ?></button>
        <a href="/callcenter/campanas" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
