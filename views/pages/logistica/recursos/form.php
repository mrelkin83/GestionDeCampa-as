<?php
/**
 * Formulario de recurso (alta y edicion). El estado y las existencias solo cambian con movimientos.
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $registro
 * @var list<string> $tipos
 */

use App\Services\Logistica\Formato;

$this->extend('layouts/app');
$this->section('content');

$editando = $registro !== null;
$accion = $editando ? '/logistica/recursos/' . (int) $registro['id'] : '/logistica/recursos';
$v = static fn (string $campo): mixed => $registro[$campo] ?? '';
$opciones = array_map(static fn (string $t): array => ['valor' => $t, 'texto' => Formato::legible($t)], $tipos);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar recurso' : 'Nuevo recurso',
    'descripcion' => 'El codigo interno es unico dentro de la campana. El estado y las existencias solo cambian registrando movimientos (prestar, devolver, entregar).',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Recurso</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true, 'opciones' => $opciones, 'old' => $old, 'errores' => $errores, 'valor' => $v('tipo')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'codigo_interno', 'etiqueta' => 'Codigo interno', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('codigo_interno'), 'ayuda' => 'Por ejemplo CEL-001. No se puede repetir.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'serial', 'etiqueta' => 'Serial o IMEI', 'old' => $old, 'errores' => $errores, 'valor' => $v('serial')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'valor_estimado', 'etiqueta' => 'Valor estimado por unidad (COP)', 'tipo' => 'number', 'paso' => '1', 'old' => $old, 'errores' => $errores, 'valor' => $v('valor_estimado')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'ubicacion', 'etiqueta' => 'Donde se guarda', 'old' => $old, 'errores' => $errores, 'valor' => $v('ubicacion')]) ?>
        </div>
    </section>

    <?php if (!$editando): ?>
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Como se controla</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= $this->include('components/campo', ['nombre' => 'es_consumible', 'etiqueta' => 'Modo', 'tipo' => 'checkbox', 'old' => $old, 'errores' => $errores, 'valor' => '', 'ayuda' => 'Es un consumible o lote (volantes, camisetas, gorras): se controla por existencias y se entrega, no se presta.']) ?>
                <?= $this->include('components/campo', ['nombre' => 'cantidad_total', 'etiqueta' => 'Cantidad inicial (solo consumibles y lotes)', 'tipo' => 'number', 'paso' => '1', 'old' => $old, 'errores' => $errores, 'valor' => '', 'ayuda' => 'Un equipo (celular, radio, carpa) es una unidad unica: registra una ficha por equipo.']) ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas')]) ?>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700"><?= $editando ? 'Guardar cambios' : 'Registrar recurso' ?></button>
        <a href="<?= $this->e($editando ? '/logistica/recursos/' . (int) $registro['id'] : '/logistica/recursos') ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
