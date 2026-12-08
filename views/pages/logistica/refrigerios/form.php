<?php
/**
 * Formulario de entrega de refrigerios para el EQUIPO de la campana (nunca votantes).
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $registro
 * @var array<string, mixed> $prefill
 * @var string $base
 * @var list<array{valor: string, texto: string}> $destinos
 * @var list<array{valor: string, texto: string}> $puestos
 * @var list<array{valor: string, texto: string}> $puntos
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $registro !== null;
$accion = $editando ? $base . '/' . (int) $registro['id'] : $base;
$v = static fn (string $campo, mixed $porDefecto = ''): mixed => $registro[$campo] ?? $prefill[$campo] ?? $porDefecto;
$fecha = substr((string) $v('fecha', \App\Core\Dates::today()), 0, 10);
$hora = $registro === null || $registro['hora_entrega'] === null ? '' : substr((string) $registro['hora_entrega'], 0, 5);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar entrega de refrigerios' : 'Planear entrega de refrigerios',
    'descripcion' => 'Alimentacion para el equipo de la campana el dia D. La cantidad entregada y la hora se registran al marcarla como entregada.',
]) ?>

<div class="mb-4 max-w-3xl rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-sm text-amber-900" role="note">
    Los refrigerios son solo para el EQUIPO de la campana (testigos, conductores, coordinadores y voluntarios), nunca para votantes.
    Es un criterio de prudencia, pendiente de revision juridica.
</div>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Para quien y donde</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'fecha', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $fecha]) ?>
            <?= $this->include('components/campo', ['nombre' => 'destinatarios', 'etiqueta' => 'Para', 'tipo' => 'select', 'requerido' => true, 'opciones' => $destinos, 'old' => $old, 'errores' => $errores, 'valor' => $v('destinatarios', 'testigos')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'puesto_votacion_id', 'etiqueta' => 'Puesto de votacion', 'tipo' => 'select', 'vacio' => 'Sin puesto', 'opciones' => $puestos, 'old' => $old, 'errores' => $errores, 'valor' => $v('puesto_votacion_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'punto_encuentro_id', 'etiqueta' => 'Punto de encuentro', 'tipo' => 'select', 'vacio' => 'Ninguno', 'opciones' => $puntos, 'old' => $old, 'errores' => $errores, 'valor' => $v('punto_encuentro_id')]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Cantidad y costo</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'cantidad_planeada', 'etiqueta' => 'Cantidad planeada', 'tipo' => 'number', 'paso' => '1', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('cantidad_planeada'), 'ayuda' => 'Puedes partir de la sugerencia por puesto en la lista y ajustarla.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'valor_unitario', 'etiqueta' => 'Valor por refrigerio (COP)', 'tipo' => 'number', 'paso' => '1', 'old' => $old, 'errores' => $errores, 'valor' => $v('valor_unitario'), 'ayuda' => 'Necesario para aprobar el costo.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'proveedor', 'etiqueta' => 'Proveedor', 'old' => $old, 'errores' => $errores, 'valor' => $v('proveedor')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'hora_entrega', 'etiqueta' => 'Hora prevista', 'tipo' => 'time', 'old' => $old, 'errores' => $errores, 'valor' => $hora]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Quien entrega</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'responsable_nombre', 'etiqueta' => 'Responsable', 'old' => $old, 'errores' => $errores, 'valor' => $v('responsable_nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'responsable_telefono', 'etiqueta' => 'Telefono del responsable', 'old' => $old, 'errores' => $errores, 'valor' => $v('responsable_telefono')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Planear entrega' ?></button>
        <a href="<?= $this->e($base) ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
