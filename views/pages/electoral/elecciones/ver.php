<?php
/**
 * Una eleccion: datos, activacion, cargos e importacion masiva de candidatos.
 *
 * El JavaScript (assets/js/importar-candidatos.js) sube el archivo a
 * /electoral/elecciones/{id}/candidatos/importar con sesion y token CSRF.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $eleccion
 * @var list<array<string, mixed>> $cargos
 * @var list<string> $tipos
 * @var list<string> $niveles
 * @var int $maxMb
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$id = (int) $eleccion['id'];
$etiquetasTipo = ['territorial' => 'Territorial', 'legislativa' => 'Legislativa', 'presidencial' => 'Presidencial', 'consulta' => 'Consulta'];
$etiquetasNivel = ['municipal' => 'Municipal', 'departamental' => 'Departamental', 'nacional' => 'Nacional'];
$formulario = static fn (string $nombre): bool => ($old['_form'] ?? '') === $nombre;
$oldEdicion = $formulario('eleccion-editar') ? $old : [];
$erroresEdicion = $formulario('eleccion-editar') ? $errores : [];
$oldCargo = $formulario('cargo-nuevo') ? $old : [];
$erroresCargo = $formulario('cargo-nuevo') ? $errores : [];
$destino = '/electoral/elecciones/' . $id;
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $eleccion['nombre'],
    'descripcion' => 'Cargos y candidatos de la eleccion. Los numeros de tarjeton son unicos por cargo.',
]) ?>

<p class="-mt-4 mb-4 text-sm"><a href="/electoral/elecciones" class="text-primary-600 hover:text-primary-700">&larr; Todas las elecciones</a></p>

<div class="space-y-6">
    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <?= $this->include('components/badge', [
                    'texto' => $eleccion['activa'] ? 'Eleccion activa' : 'Inactiva',
                    'variante' => $eleccion['activa'] ? 'exito' : 'neutro',
                ]) ?>
                <span class="text-sm text-gray-500">
                    <?= (int) $eleccion['cargos'] ?> cargos &middot; <?= (int) $eleccion['candidatos'] ?> candidatos &middot; <?= (int) $eleccion['actas'] ?> actas
                </span>
            </div>
            <div class="flex flex-wrap items-center gap-3">
                <?php if ($eleccion['activa']): ?>
                    <form method="post" action="<?= $destino ?>/desactivar" data-confirmar="El preconteo y el tablero se quedaran sin eleccion activa.">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <button type="submit" class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">Desactivar</button>
                    </form>
                <?php else: ?>
                    <form method="post" action="<?= $destino ?>/activar" data-confirmar="Esta sera la unica eleccion activa: las demas se desactivan.">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <button type="submit" class="rounded-lg bg-green-600 px-3 py-2 text-sm font-medium text-white hover:bg-green-700">Marcar como activa</button>
                    </form>
                <?php endif; ?>
                <?php if ((int) $eleccion['actas'] === 0): ?>
                    <form method="post" action="<?= $destino ?>/borrar" data-confirmar="Se borra la eleccion con sus cargos y candidatos.">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <button type="submit" class="rounded-lg border border-red-300 px-3 py-2 text-sm text-red-700 hover:bg-red-50">Eliminar</button>
                    </form>
                <?php else: ?>
                    <span class="text-xs text-gray-500">Tiene actas: no se puede eliminar.</span>
                <?php endif; ?>
            </div>
        </div>

        <form method="post" action="<?= $destino ?>" class="mt-5 grid gap-4 border-t border-gray-100 pt-5 md:grid-cols-3">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="_form" value="eleccion-editar">
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'valor' => $eleccion['nombre'], 'ancho' => 'md:col-span-3',
                'old' => $oldEdicion, 'errores' => $erroresEdicion,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo', 'tipo' => 'select', 'valor' => $eleccion['tipo'],
                'old' => $oldEdicion, 'errores' => $erroresEdicion,
                'opciones' => array_map(static fn (string $t): array => ['valor' => $t, 'texto' => $etiquetasTipo[$t] ?? $t], $tipos),
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'fecha', 'etiqueta' => 'Fecha', 'tipo' => 'date', 'valor' => $eleccion['fecha'],
                'old' => $oldEdicion, 'errores' => $erroresEdicion,
            ]) ?>
            <div class="flex items-end">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar cambios</button>
            </div>
        </form>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-medium text-gray-900">Cargos</h2>

        <?php if ($cargos === []): ?>
            <p class="mt-2 text-sm text-gray-500">Esta eleccion no tiene cargos. Agregue el primero abajo.</p>
        <?php else: ?>
            <div class="mt-3 overflow-x-auto">
                <table class="min-w-full text-sm">
                    <thead>
                        <tr class="border-b border-gray-200 text-left text-xs uppercase text-gray-500">
                            <th class="py-2 pr-4">Cargo</th>
                            <th class="px-3 py-2">Tipo</th>
                            <th class="px-3 py-2">Nivel</th>
                            <th class="px-3 py-2 text-right">Candidatos</th>
                            <th class="px-3 py-2 text-right">Actas</th>
                            <th class="px-3 py-2"></th>
                        </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($cargos as $c): ?>
                        <tr class="border-b border-gray-100">
                            <td class="py-2 pr-4 font-medium text-gray-900"><?= $this->e($c['nombre']) ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($c['tipo']) ?></td>
                            <td class="px-3 py-2 text-gray-600"><?= $this->e($etiquetasNivel[$c['nivel']] ?? $c['nivel']) ?></td>
                            <td class="px-3 py-2 text-right"><?= (int) $c['candidatos'] ?></td>
                            <td class="px-3 py-2 text-right"><?= (int) $c['actas'] ?></td>
                            <td class="px-3 py-2 text-right">
                                <a href="/electoral/cargos/<?= (int) $c['id'] ?>" class="text-primary-600 hover:text-primary-700">Candidatos</a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>

        <form method="post" action="<?= $destino ?>/cargos" class="mt-5 grid gap-4 border-t border-gray-100 pt-5 md:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="_form" value="cargo-nuevo">
            <h3 class="text-sm font-semibold text-gray-900 md:col-span-4">Nuevo cargo</h3>
            <?= $this->include('components/campo', [
                'nombre' => 'nombre', 'etiqueta' => 'Nombre', 'requerido' => true, 'ancho' => 'md:col-span-2',
                'old' => $oldCargo, 'errores' => $erroresCargo,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo', 'etiqueta' => 'Tipo', 'requerido' => true,
                'ayuda' => 'En minusculas: alcaldia, concejo, gobernacion, asamblea...',
                'old' => $oldCargo, 'errores' => $erroresCargo,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'nivel', 'etiqueta' => 'Circunscripcion', 'tipo' => 'select', 'requerido' => true,
                'old' => $oldCargo, 'errores' => $erroresCargo,
                'opciones' => array_map(static fn (string $n): array => ['valor' => $n, 'texto' => $etiquetasNivel[$n] ?? $n], $niveles),
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'curules', 'etiqueta' => 'Curules (corporaciones)', 'tipo' => 'number',
                'ayuda' => 'De 1 a 200', 'old' => $oldCargo, 'errores' => $erroresCargo,
            ]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'tipo_eleccion', 'etiqueta' => 'Tipo de eleccion', 'tipo' => 'select', 'vacio' => 'Segun el tipo',
                'old' => $oldCargo, 'errores' => $erroresCargo,
                'opciones' => [['valor' => 'uninominal', 'texto' => 'Uninominal'], ['valor' => 'corporacion', 'texto' => 'Corporacion (listas y curules)']],
            ]) ?>
            <p class="text-xs text-gray-500 md:col-span-2">La JAL se configura con su comuna desde la pagina del cargo (tipo jal, con municipio).</p>
            <div class="md:col-span-4">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Agregar cargo</button>
            </div>
        </form>
    </section>

    <section data-importador-candidatos data-url="<?= $destino ?>/candidatos/importar" data-csrf="<?= $this->e($csrf) ?>"
             class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-lg font-medium text-gray-900">Importar candidatos</h2>
        <p class="mt-1 text-sm text-gray-500">
            CSV, XLSX o XLS de hasta <?= (int) $maxMb ?> MB con las columnas cargo, numero, nombre y partido (corporaciones con listas: ademas lista, nombre_lista, tipo_lista y orden).
            Los cargos deben existir. Primero se simula: no se escribe nada hasta importar de verdad. Importar dos veces el mismo archivo no duplica nada.
            <a href="/electoral/candidatos/plantilla" class="text-primary-600 hover:text-primary-700">Descargar la plantilla</a>
            o <a href="/electoral/candidatos/plantilla?listas=1" class="text-primary-600 hover:text-primary-700">la plantilla con listas</a>.
        </p>
        <p class="mt-1 text-xs text-gray-500">Sin columna de lista, una lista se carga como un candidato mas, con el numero de la lista como numero. El voto en blanco no es un candidato: se registra como total del acta.</p>

        <form data-formulario enctype="multipart/form-data" class="mt-4 flex flex-wrap items-end gap-3">
            <div class="grow">
                <label for="archivo-candidatos" class="block text-sm font-medium text-gray-700">Archivo</label>
                <input id="archivo-candidatos" name="archivo" type="file" accept=".csv,.xlsx,.xls" required
                       class="mt-1 block w-full rounded-lg border border-gray-300 bg-white text-sm text-gray-700 file:mr-4 file:border-0 file:bg-gray-100 file:px-4 file:py-2 file:text-sm file:font-medium">
            </div>
            <button type="button" data-modo="simulacion" class="rounded-lg border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">Simular</button>
            <button type="button" data-modo="real" class="rounded-lg bg-green-600 px-4 py-2 text-sm font-medium text-white hover:bg-green-700 disabled:opacity-50">Importar de verdad</button>
        </form>

        <div data-resultado class="mt-4 hidden">
            <p data-resumen class="rounded-lg border border-gray-200 bg-gray-50 px-4 py-3 text-sm text-gray-800"></p>
            <ul data-detalle class="mt-2 max-h-60 list-disc space-y-1 overflow-y-auto pl-6 text-xs text-red-700"></ul>
        </div>
        <p data-mensaje class="mt-3 hidden rounded-lg border border-red-200 bg-red-50 px-4 py-3 text-sm text-red-800"></p>
    </section>
</div>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/importar-candidatos.js') ?>" defer></script>
<?php $this->endSection(); ?>
