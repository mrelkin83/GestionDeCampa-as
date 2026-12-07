<?php
/**
 * Elecciones: listado y alta. Desde aqui se entra a los cargos de cada una.
 *
 * @var App\Core\View $this
 * @var list<array<string, mixed>> $elecciones
 * @var list<string> $tipos
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$etiquetasTipo = ['territorial' => 'Territorial', 'legislativa' => 'Legislativa', 'presidencial' => 'Presidencial', 'consulta' => 'Consulta'];
$oldForm = ($old['_form'] ?? '') === 'eleccion-nueva' ? $old : [];
$erroresForm = ($old['_form'] ?? '') === 'eleccion-nueva' ? $errores : [];
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Elecciones',
    'descripcion' => 'Configure la eleccion, sus cargos y sus candidatos. Solo una eleccion puede estar activa: es la que usan el preconteo y el tablero del Dia D.',
]) ?>

<div class="space-y-6">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-medium text-gray-900">Elecciones registradas</h2>

        <?php if ($elecciones === []): ?>
            <p class="mt-2 text-sm text-gray-500">Todavia no hay elecciones. Cree la primera con el formulario de abajo.</p>
        <?php else: ?>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                            <th class="py-2 pr-4">Nombre</th>
                            <th class="px-3 py-2">Tipo</th>
                            <th class="px-3 py-2">Fecha</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2 text-right">Cargos</th>
                            <th class="px-3 py-2 text-right">Candidatos</th>
                            <th class="px-3 py-2 text-right">Actas</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($elecciones as $e): ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2 pr-4 font-medium text-gray-900"><?= $this->e($e['nombre']) ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($etiquetasTipo[$e['tipo']] ?? $e['tipo']) ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($e['fecha']) ?></td>
                            <td class="px-3 py-2"><?= $this->include('components/badge', [
                                'texto' => $e['activa'] ? 'Activa' : 'Inactiva',
                                'variante' => $e['activa'] ? 'exito' : 'neutro',
                            ]) ?></td>
                            <td class="px-3 py-2 text-right"><?= (int) $e['cargos'] ?></td>
                            <td class="px-3 py-2 text-right"><?= (int) $e['candidatos'] ?></td>
                            <td class="px-3 py-2 text-right"><?= (int) $e['actas'] ?></td>
                            <td class="px-3 py-2 text-right">
                                <a href="/electoral/elecciones/<?= (int) $e['id'] ?>" class="text-primary-600 hover:text-primary-700">Abrir</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </section>

    <form method="post" action="/electoral/elecciones" class="max-w-2xl rounded-lg border border-gray-200 bg-white p-5">
        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
        <input type="hidden" name="_form" value="eleccion-nueva">
        <h2 class="mb-4 text-lg font-medium text-gray-900">Nueva eleccion</h2>
        <div class="grid gap-4 md:grid-cols-2">
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'ancho' => 'md:col-span-2',
                'old' => $oldForm, 'errores' => $erroresForm,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'requerido' => true,
                'old' => $oldForm, 'errores' => $erroresForm,
                'opciones' => array_map(static fn (string $t): array => ['valor' => $t, 'texto' => $etiquetasTipo[$t] ?? $t], $tipos),
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'fecha', 'etiqueta' => 'Fecha de la jornada', 'tipo' => 'date', 'requerido' => true,
                'old' => $oldForm, 'errores' => $erroresForm,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'activa', 'etiqueta' => 'Activa', 'tipo' => 'checkbox', 'ancho' => 'md:col-span-2',
                'ayuda' => 'Dejarla como la eleccion activa (desactiva la que lo este hoy)',
                'old' => $oldForm, 'errores' => $erroresForm,
            ]) ?>
        </div>
        <div class="mt-5">
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">Crear eleccion</button>
        </div>
    </form>
</div>
<?php $this->endSection(); ?>
