<?php
/**
 * Formulario de ruta de transporte (alta y edicion). Las paradas se agregan despues, en el detalle.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $rutaTransporte
 * @var list<array{valor: string, texto: string}> $vehiculos
 * @var list<array{valor: string, texto: string}> $conductores
 * @var list<array{valor: string, texto: string}> $puestos
 * @var list<array{valor: string, texto: string}> $coordinadores
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $rutaTransporte !== null;
$accion = $editando ? '/logistica/rutas/' . (int) $rutaTransporte['id'] : '/logistica/rutas';
$v = static fn (string $campo) => $rutaTransporte[$campo] ?? '';
$hora = static fn (string $campo): string => $rutaTransporte === null ? '' : substr((string) $rutaTransporte[$campo], 0, 5);
$fecha = $rutaTransporte === null ? '' : substr((string) $rutaTransporte['fecha'], 0, 10);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar ruta' : 'Nueva ruta',
    'descripcion' => 'El sistema no deja crear dos rutas del mismo vehiculo o del mismo conductor que se crucen en fecha y hora.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre de la ruta', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre'), 'ancho' => 'sm:col-span-2', 'ayuda' => 'Por ejemplo: Barrio Centro al Colegio Nacional.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'fecha', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $fecha]) ?>
            <?= $this->include('components/campo', ['nombre' => 'puesto_votacion_id', 'etiqueta' => 'Puesto de votacion (destino)', 'tipo' => 'select', 'requerido' => true, 'vacio' => 'Elige un puesto', 'opciones' => $puestos, 'old' => $old, 'errores' => $errores, 'valor' => $v('puesto_votacion_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'hora_inicio', 'etiqueta' => 'Hora de inicio', 'tipo' => 'time', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $hora('hora_inicio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'hora_fin', 'etiqueta' => 'Hora de fin', 'tipo' => 'time', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $hora('hora_fin')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'vehiculo_id', 'etiqueta' => 'Vehiculo', 'tipo' => 'select', 'requerido' => true, 'vacio' => 'Elige un vehiculo', 'opciones' => $vehiculos, 'old' => $old, 'errores' => $errores, 'valor' => $v('vehiculo_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'conductor_id', 'etiqueta' => 'Conductor', 'tipo' => 'select', 'requerido' => true, 'vacio' => 'Elige un conductor', 'opciones' => $conductores, 'old' => $old, 'errores' => $errores, 'valor' => $v('conductor_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'coordinador_user_id', 'etiqueta' => 'Coordinador de la ruta', 'tipo' => 'select', 'vacio' => 'Sin coordinador', 'opciones' => $coordinadores, 'old' => $old, 'errores' => $errores, 'valor' => $v('coordinador_user_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas'), 'ancho' => 'sm:col-span-2']) ?>
        </div>
    </section>

    <p class="rounded-lg border border-amber-200 bg-amber-50 px-4 py-3 text-xs text-amber-800">
        El transporte es un servicio para que las personas puedan ir a votar: no se condiciona a por quien piensen votar.
        Si se paga el vehiculo o el combustible, registra ese costo tambien como gasto de campana.
    </p>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            <?= $editando ? 'Guardar cambios' : 'Crear ruta' ?>
        </button>
        <a href="<?= $editando ? '/logistica/rutas/' . (int) $rutaTransporte['id'] : '/logistica/rutas' ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
