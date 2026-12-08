<?php
/**
 * Costos de logistica: combustible, reembolsos, alquiler de vehiculos y refrigerios, con costo por pasajero movido.
 *
 * @var App\Core\View $this
 * @var array{filtros: array<string, mixed>, totales: array<string, mixed>, grupos: list<array<string, mixed>>} $resumen
 * @var list<array{valor: string, texto: string}> $vehiculos
 * @var list<array{valor: string, texto: string}> $rutas
 * @var list<array{valor: string, texto: string}> $puestos
 * @var array<string, string> $agrupaciones
 */

use App\Services\Logistica\Formato;

$this->extend('layouts/app');
$this->section('content');

$f = $resumen['filtros'];
$t = $resumen['totales'];
$consulta = array_filter($f, static fn ($v) => $v !== '' && $v !== 0);
$select = function (string $nombre, string $etiqueta, array $opciones, int $actual) use ($f): void {
    ?>
    <div>
        <label for="f-<?= $this->e($nombre) ?>" class="block text-xs text-gray-500"><?= $this->e($etiqueta) ?></label>
        <select id="f-<?= $this->e($nombre) ?>" name="<?= $this->e($nombre) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="0">Todos</option>
            <?php foreach ($opciones as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (int) $o['valor'] === $actual ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
};
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Costos de logistica',
    'descripcion' => 'Cuanto cuesta mover y atender al equipo: combustible, reembolsos, alquiler de vehiculos y refrigerios. Todo en pesos colombianos.',
]) ?>

<form method="get" action="/logistica/costos" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
    <div>
        <label for="f-desde" class="block text-xs text-gray-500">Desde</label>
        <input type="date" id="f-desde" name="desde" value="<?= $this->e($f['desde']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="f-hasta" class="block text-xs text-gray-500">Hasta</label>
        <input type="date" id="f-hasta" name="hasta" value="<?= $this->e($f['hasta']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <?php $select('vehiculo_id', 'Vehiculo', $vehiculos, (int) $f['vehiculo_id']); ?>
    <?php $select('ruta_id', 'Ruta', $rutas, (int) $f['ruta_id']); ?>
    <?php $select('puesto_id', 'Puesto', $puestos, (int) $f['puesto_id']); ?>
    <div>
        <label for="f-agrupar" class="block text-xs text-gray-500">Agrupar por</label>
        <select id="f-agrupar" name="agrupar" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <?php foreach ($agrupaciones as $valor => $texto): ?>
                <option value="<?= $this->e($valor) ?>" <?= $f['agrupar'] === $valor ? 'selected' : '' ?>><?= $this->e($texto) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="flex items-end gap-2 sm:col-span-2">
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Ver costos</button>
        <a href="/logistica/costos/exportar.csv?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar (CSV)</a>
    </div>
</form>

<div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Costo total', 'valor' => Formato::dinero($t['total']), 'detalle' => 'Transporte ' . Formato::dinero($t['transporte']) . ' + refrigerios ' . Formato::dinero($t['refrigerios'])]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Pasajeros movidos', 'valor' => (string) (int) $t['pasajeros'], 'detalle' => 'Segun los viajes registrados']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Costo por pasajero', 'valor' => $t['costo_por_pasajero'] === null ? 'Sin viajes' : Formato::dinero($t['costo_por_pasajero']), 'detalle' => 'Transporte dividido entre pasajeros']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Ya esta en Gastos', 'valor' => Formato::dinero($t['en_gastos']), 'detalle' => Formato::dinero($t['pendiente_aprobacion']) . ' por aprobar']) ?>
</div>

<div class="mb-4 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Combustible', 'valor' => Formato::dinero($t['combustible'])]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Reembolsos', 'valor' => Formato::dinero($t['reembolsos'])]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Alquiler de vehiculos', 'valor' => Formato::dinero($t['alquiler']), 'detalle' => 'Costo del dia de vehiculos alquilados en ruta']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Refrigerios', 'valor' => Formato::dinero($t['refrigerios']), 'detalle' => 'Entregados al equipo']) ?>
</div>

<p class="mb-4 text-xs text-gray-500">
    No se cuentan los registros rechazados. El alquiler del dia sale del costo diario del vehiculo y se cuenta una vez por vehiculo y dia; si ya registraste su
    reembolso "alquiler por dia", no se suma dos veces. Combustible, reembolsos y refrigerios pasan a Gastos cuando se aprueban, y asi cuentan para el tope legal.
</p>

<?php if ($resumen['grupos'] === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Sin costos en este periodo', 'texto' => 'Cambia las fechas o los filtros, o registra combustible, reembolsos y refrigerios.']) ?>
<?php else: ?>
    <div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-5 py-3 text-left"><?= $this->e($agrupaciones[$f['agrupar']] ?? 'Grupo') ?></th>
                    <th class="px-5 py-3 text-right">Combustible</th>
                    <th class="px-5 py-3 text-right">Reembolsos</th>
                    <th class="px-5 py-3 text-right">Alquiler</th>
                    <th class="px-5 py-3 text-right">Refrigerios</th>
                    <th class="px-5 py-3 text-right">Total</th>
                    <th class="px-5 py-3 text-right">Pasajeros</th>
                    <th class="px-5 py-3 text-right">Por pasajero</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($resumen['grupos'] as $g): ?>
                    <tr>
                        <td class="px-5 py-3 font-medium text-gray-900"><?= $this->e($f['agrupar'] === 'fecha' ? Formato::fecha((string) $g['etiqueta']) : $g['etiqueta']) ?></td>
                        <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($g['combustible'])) ?></td>
                        <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($g['reembolsos'])) ?></td>
                        <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($g['alquiler'])) ?></td>
                        <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($g['refrigerios'])) ?></td>
                        <td class="px-5 py-3 text-right font-semibold"><?= $this->e(Formato::dinero($g['total'])) ?></td>
                        <td class="px-5 py-3 text-right"><?= (int) $g['pasajeros'] ?></td>
                        <td class="px-5 py-3 text-right"><?= $g['costo_por_pasajero'] === null ? '—' : $this->e(Formato::dinero($g['costo_por_pasajero'])) ?></td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
            <tfoot class="bg-gray-50 font-semibold">
                <tr>
                    <td class="px-5 py-3">Total</td>
                    <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($t['combustible'])) ?></td>
                    <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($t['reembolsos'])) ?></td>
                    <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($t['alquiler'])) ?></td>
                    <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($t['refrigerios'])) ?></td>
                    <td class="px-5 py-3 text-right"><?= $this->e(Formato::dinero($t['total'])) ?></td>
                    <td class="px-5 py-3 text-right"><?= (int) $t['pasajeros'] ?></td>
                    <td class="px-5 py-3 text-right"><?= $t['costo_por_pasajero'] === null ? '—' : $this->e(Formato::dinero($t['costo_por_pasajero'])) ?></td>
                </tr>
            </tfoot>
        </table>
    </div>
<?php endif; ?>
<?php $this->endSection(); ?>
