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
 * @var list<array<string, mixed>> $listas listas del cargo (corporaciones)
 * @var list<array{valor: string, texto: string}> $zonas comunas y corregimientos del municipio del cargo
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
$listaPorId = [];

foreach ($listas as $l) {
    $listaPorId[(int) $l['id']] = $l['numero'] . ' · ' . $l['nombre'];
}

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
            <?= $this->include('components/campo', [
                'nombre' => 'curules', 'etiqueta' => 'Curules', 'tipo' => 'number', 'valor' => $cargo['curules'] ?? '',
                'ayuda' => 'De 1 a 200. Solo corporaciones (concejo, asamblea, JAL).',
                'old' => $oldCargo, 'errores' => $erroresCargo,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo_eleccion', 'etiqueta' => 'Tipo de eleccion', 'tipo' => 'select', 'valor' => $cargo['tipo_eleccion'] ?? '',
                'vacio' => 'Segun el tipo (' . $cargo['tipo_eleccion_efectivo'] . ')',
                'old' => $oldCargo, 'errores' => $erroresCargo,
                'opciones' => [['valor' => 'uninominal', 'texto' => 'Uninominal (gana el mas votado)'], ['valor' => 'corporacion', 'texto' => 'Corporacion (listas y curules)']],
            ]) ?>
            <?php if ($zonas !== [] || !empty($cargo['zona_electoral_id'])): ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'zona_electoral_id', 'etiqueta' => 'Comuna o corregimiento (JAL)', 'tipo' => 'select',
                    'valor' => $cargo['zona_electoral_id'] ?? '', 'vacio' => 'Todo el municipio', 'ancho' => 'md:col-span-2',
                    'old' => $oldCargo, 'errores' => $erroresCargo, 'opciones' => $zonas,
                ]) ?>
            <?php endif; ?>
            <div class="md:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar cargo</button>
            </div>
        </form>
    </section>

    <?php if ($cargo['tipo_eleccion_efectivo'] === 'corporacion'): ?>
    <?php
    $oldLista = $formulario('lista-nueva') ? $old : [];
    $erroresLista = $formulario('lista-nueva') ? $errores : [];
    ?>
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-medium text-gray-900">Listas</h2>
        <p class="mt-1 text-sm text-gray-500">
            Cada lista tiene su fila &laquo;Votos solo por la agrupacion (logo)&raquo; y sus candidatos. Los numeros de candidato se repiten entre listas.
            Tambien se pueden cargar por importacion (<a href="/electoral/candidatos/plantilla?listas=1" class="text-primary-600 hover:text-primary-700">plantilla con listas</a>).
        </p>
        <?php if ($listas !== []): ?>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                            <th class="py-2 pr-4">N.&ordm;</th><th class="px-3 py-2">Nombre</th><th class="px-3 py-2">Tipo</th><th class="px-3 py-2">Candidatos</th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($listas as $l): ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2 pr-4 font-medium text-gray-900"><?= $this->e($l['numero']) ?></td>
                            <td class="px-3 py-2"><?= $this->e($l['nombre']) ?><?= $l['es_coalicion'] ? ' (coalicion)' : '' ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $l['tipo'] === 'cerrada' ? 'Lista cerrada' : 'Voto preferente' ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= (int) $l['candidatos'] ?></td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
        <form method="post" action="<?= $destino ?>/listas" class="mt-5 grid gap-4 border-t border-gray-100 pt-5 md:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="_form" value="lista-nueva">
            <h3 class="text-sm font-semibold text-gray-900 md:col-span-4">Nueva lista</h3>
            <?= $this->include('components/campo', ['nombre' => 'numero', 'etiqueta' => 'Numero de la lista', 'requerido' => true, 'old' => $oldLista, 'errores' => $erroresLista]) ?>
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Partido, movimiento o coalicion', 'requerido' => true, 'ancho' => 'md:col-span-2', 'old' => $oldLista, 'errores' => $erroresLista]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo de lista', 'tipo' => 'select', 'valor' => 'preferente', 'old' => $oldLista, 'errores' => $erroresLista,
                'opciones' => [['valor' => 'preferente', 'texto' => 'Voto preferente'], ['valor' => 'cerrada', 'texto' => 'Lista cerrada']],
            ]) ?>
            <div class="md:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Agregar lista</button>
            </div>
        </form>
    </section>
    <?php endif; ?>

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
                            <th class="px-3 py-2">Lista</th>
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
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($listaPorId[(int) ($c['lista_id'] ?? 0)] ?? '') ?></td>
                            <td class="px-3 py-2"><?= $this->include('components/badge', [
                                'texto' => $c['activo'] ? 'Activo' : 'Inactivo',
                                'variante' => $c['activo'] ? 'exito' : 'neutro',
                            ]) ?></td>
                            <td class="px-3 py-2">
                                <?php if (($c['tipo'] ?? 'candidato') === 'agrupacion'): ?>
                                    <span class="text-xs text-gray-400">Agrupacion de la lista</span>
                                <?php else: ?>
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
                                <?php endif; ?>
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
            <?php if ($listas !== []): ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'lista_id', 'etiqueta' => 'Lista', 'tipo' => 'select', 'valor' => $editando['lista_id'] ?? '',
                    'vacio' => 'Sin lista', 'old' => $oldCandidato, 'errores' => $erroresCandidato,
                    'opciones' => array_map(static fn (array $l): array => ['valor' => (string) $l['id'], 'texto' => $l['numero'] . ' · ' . $l['nombre']], $listas),
                ]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'orden_inscripcion', 'etiqueta' => 'Orden en la lista', 'tipo' => 'number', 'valor' => $editando['orden_inscripcion'] ?? '',
                    'old' => $oldCandidato, 'errores' => $erroresCandidato,
                ]) ?>
            <?php endif; ?>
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
