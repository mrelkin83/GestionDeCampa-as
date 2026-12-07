<?php
/**
 * Un cargo: sus datos y sus candidatos (alta, edicion, activar/desactivar, borrar).
 *
 * @var App\Core\View $this
 * @var array<string, mixed>|null $eleccion
 * @var array<string, mixed> $cargo
 * @var list<array<string, mixed>> $candidatos
 * @var array<string, mixed>|null $editando candidato en edicion (?editar=ID)
 * @var list<string> $niveles
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$id = (int) $cargo['id'];
$destino = '/electoral/cargos/' . $id;
$etiquetasNivel = ['municipal' => 'Municipal', 'departamental' => 'Departamental', 'nacional' => 'Nacional'];
$formulario = static fn (string $nombre): bool => ($old['_form'] ?? '') === $nombre;
$oldCargo = $formulario('cargo-editar') ? $old : [];
$erroresCargo = $formulario('cargo-editar') ? $errores : [];
$nombreFormCandidato = $editando === null ? 'candidato-nuevo' : 'candidato-editar';
$oldCandidato = $formulario($nombreFormCandidato) ? $old : [];
$erroresCandidato = $formulario($nombreFormCandidato) ? $errores : [];
$volverEleccion = $eleccion === null ? '/electoral/elecciones' : '/electoral/elecciones/' . (int) $eleccion['id'];
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $cargo['nombre'],
    'descripcion' => ($eleccion === null ? '' : (string) $eleccion['nombre'] . ' - ') . 'Candidatos del cargo. El numero de tarjeton no se puede repetir.',
]) ?>

<p class="-mt-4 mb-4 text-sm"><a href="<?= $this->e($volverEleccion) ?>" class="text-primary-600 hover:text-primary-700">&larr; Volver a la eleccion</a></p>

<div class="space-y-6">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <span class="text-sm text-gray-500"><?= (int) $cargo['candidatos'] ?> candidatos &middot; <?= (int) $cargo['actas'] ?> actas</span>
            <?php if ((int) $cargo['actas'] === 0): ?>
                <form method="post" action="<?= $destino ?>/borrar" data-confirmar="Se borra el cargo con todos sus candidatos.">
                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                    <button type="submit" class="rounded-lg border border-red-300 px-3 py-2 text-sm text-red-700 hover:bg-red-50">Eliminar cargo</button>
                </form>
            <?php else: ?>
                <span class="text-xs text-gray-500">Tiene actas: no se puede eliminar.</span>
            <?php endif; ?>
        </div>

        <form method="post" action="<?= $destino ?>" class="mt-4 grid gap-4 border-t border-gray-100 pt-4 md:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="_form" value="cargo-editar">
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'valor' => $cargo['nombre'], 'ancho' => 'md:col-span-2',
                'old' => $oldCargo, 'errores' => $erroresCargo,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo', 'valor' => $cargo['tipo'],
                'old' => $oldCargo, 'errores' => $erroresCargo,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'nivel', 'etiqueta' => 'Circunscripcion', 'tipo' => 'select', 'valor' => $cargo['nivel'],
                'old' => $oldCargo, 'errores' => $erroresCargo,
                'opciones' => array_map(static fn (string $n): array => ['valor' => $n, 'texto' => $etiquetasNivel[$n] ?? $n], $niveles),
            ]) ?>
            <div class="md:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar cargo</button>
            </div>
        </form>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-medium text-gray-900">Candidatos</h2>

        <?php if ($candidatos === []): ?>
            <p class="mt-2 text-sm text-gray-500">Este cargo no tiene candidatos. Agregue el primero abajo o importe un archivo desde la pagina de la eleccion.</p>
        <?php else: ?>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                            <th class="py-2 pr-4">N.&ordm;</th>
                            <th class="px-3 py-2">Nombre</th>
                            <th class="px-3 py-2">Partido</th>
                            <th class="px-3 py-2">Estado</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($candidatos as $c): ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2 pr-4 font-medium text-gray-900"><?= $this->e($c['numero_tarjeton'] ?? '') ?></td>
                            <td class="px-3 py-2"><?= $this->e($c['nombre']) ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($c['partido_politico'] ?? '') ?></td>
                            <td class="px-3 py-2"><?= $this->include('components/badge', [
                                'texto' => $c['activo'] ? 'Activo' : 'Inactivo',
                                'variante' => $c['activo'] ? 'exito' : 'neutro',
                            ]) ?></td>
                            <td class="px-3 py-2">
                                <div class="flex justify-end gap-3">
                                    <a href="<?= $destino ?>?editar=<?= (int) $c['id'] ?>" class="text-primary-600 hover:text-primary-700">Editar</a>
                                    <form method="post" action="/electoral/candidatos/<?= (int) $c['id'] ?>/estado">
                                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                        <input type="hidden" name="activo" value="<?= $c['activo'] ? '0' : '1' ?>">
                                        <button type="submit" class="text-gray-600 hover:text-gray-900"><?= $c['activo'] ? 'Desactivar' : 'Activar' ?></button>
                                    </form>
                                    <?php if (!$c['tiene_votos']): ?>
                                        <form method="post" action="/electoral/candidatos/<?= (int) $c['id'] ?>/borrar" data-confirmar="Se elimina el candidato.">
                                            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                            <button type="submit" class="text-red-600 hover:text-red-700">Eliminar</button>
                                        </form>
                                    <?php else: ?>
                                        <span class="text-xs text-gray-400" title="Tiene votos registrados: solo se puede desactivar">Con votos</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= $editando === null ? $destino . '/candidatos' : '/electoral/candidatos/' . (int) $editando['id'] ?>"
              class="mt-5 grid gap-4 border-t border-gray-100 pt-5 md:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="_form" value="<?= $nombreFormCandidato ?>">
            <h3 class="text-sm font-semibold text-gray-900 md:col-span-4"><?= $editando === null ? 'Nuevo candidato' : 'Editar candidato' ?></h3>
            <?= $this->include('components/campo', [
                'nombre' => 'numero_tarjeton', 'etiqueta' => 'Numero en el tarjeton', 'requerido' => true, 'valor' => $editando['numero_tarjeton'] ?? '',
                'old' => $oldCandidato, 'errores' => $erroresCandidato,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'valor' => $editando['nombre'] ?? '', 'ancho' => 'md:col-span-2',
                'old' => $oldCandidato, 'errores' => $erroresCandidato,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'partido_politico', 'etiqueta' => 'Partido o movimiento', 'valor' => $editando['partido_politico'] ?? '',
                'old' => $oldCandidato, 'errores' => $erroresCandidato,
            ]) ?>
            <div class="flex items-center gap-3 md:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
                    <?= $editando === null ? 'Agregar candidato' : 'Guardar candidato' ?>
                </button>
                <?php if ($editando !== null): ?>
                    <a href="<?= $destino ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
                <?php endif; ?>
            </div>
            <p class="text-xs text-gray-500 md:col-span-4">El voto en blanco no se carga como candidato: se registra como total del acta. Una lista se carga como un candidato con el numero de la lista.</p>
        </form>
    </section>
</div>
<?php $this->endSection(); ?>
