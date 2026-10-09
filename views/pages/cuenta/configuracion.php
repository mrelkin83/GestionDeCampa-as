<?php
/**
 * Configuracion: datos de la campana activa y del entorno.
 *
 * Es informativa a proposito. Cambiar los datos de la campana es una
 * accion de direccion que se hace por la API de campanas, y los topes
 * legales los fija el CNE, no la aplicacion.
 *
 * @var App\Core\View $this
 * @var App\Models\Campana|null $campana
 * @var string $rol
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Configuracion',
    'descripcion' => 'Datos de la campana activa y de tu acceso.',
]) ?>

<?php if ($campana === null): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Sin campana', 'texto' => 'No tienes ninguna campana asignada.']) ?>
<?php else: ?>
    <div class="grid max-w-4xl gap-6 lg:grid-cols-2">
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Campana</h2>
            <dl class="space-y-3 text-sm">
                <?php foreach ([
                    'Nombre' => $campana->getAttribute('nombre'),
                    'Candidato' => $campana->getAttribute('candidato_nombre'),
                    'Partido' => $campana->getAttribute('partido_politico') ?: '—',
                    'Tipo de eleccion' => str_replace('_', ' ', (string) $campana->getAttribute('tipo_eleccion')),
                    'Fecha de eleccion' => $campana->getAttribute('fecha_eleccion')?->format('d/m/Y'),
                    'Estado' => ucfirst((string) $campana->getAttribute('estado')),
                    'Tope de gastos' => money($campana->getAttribute('tope_gastos')),
                ] as $etiqueta => $valor): ?>
                    <div class="flex justify-between gap-4">
                        <dt class="text-gray-500"><?= $this->e($etiqueta) ?></dt>
                        <dd class="text-right text-gray-900"><?= $this->e($valor) ?></dd>
                    </div>
                <?php endforeach; ?>
            </dl>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Tu acceso</h2>
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Rol</dt>
                    <dd class="text-gray-900"><?= $this->e(str_replace('_', ' ', $rol)) ?></dd>
                </div>
                <div class="flex justify-between gap-4">
                    <dt class="text-gray-500">Campanas asignadas</dt>
                    <dd class="text-gray-900"><?= count($campanas) ?></dd>
                </div>
            </dl>
            <p class="mt-4 text-xs text-gray-500">
                Los topes legales los fija el CNE y se registran en la campana; esta pantalla solo los muestra.
            </p>
        </section>
    </div>
<?php endif; ?>
<?php $this->endSection(); ?>
