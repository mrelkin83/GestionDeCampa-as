<?php
/**
 * Libro de ingresos y gastos de campana (PDF, horizontal).
 *
 * NO es el formato oficial de Cuentas Claras del CNE. Todo el estilo va en linea: dompdf no carga recursos externos.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $datos
 * @var bool $incluirCodigo
 * @var string $generadoPor
 * @var string $generadoEn
 */

$ingresos = (array) $datos['ingresos'];
$gastos = (array) $datos['gastos'];
$totales = (array) $datos['totales'];
$pendientes = (array) $datos['pendientes_de_completar'];
$excluidos = (array) $datos['excluidos'];
$fecha = static fn (string $f): string => $f === '' ? '' : (string) date('d/m/Y', (int) strtotime($f));
$etiqueta = static fn (string $t): string => ucfirst(str_replace('_', ' ', $t));
?>
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 9px; color: #1f2937; }
    h1 { font-size: 16px; margin: 0 0 3px; }
    h2 { font-size: 11px; margin: 14px 0 5px; border-bottom: 1px solid #d1d5db; padding-bottom: 2px; }
    .meta { color: #6b7280; font-size: 8px; margin-bottom: 8px; }
    .aviso { border: 1px solid #f59e0b; background: #fffbeb; color: #92400e; padding: 5px 7px; margin-bottom: 8px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 6px; }
    th, td { border: 1px solid #e5e7eb; padding: 3px 5px; text-align: left; vertical-align: top; }
    th { background: #f3f4f6; font-weight: bold; }
    .num { text-align: right; white-space: nowrap; }
    .total td { font-weight: bold; background: #f9fafb; }
    .pie { margin-top: 12px; color: #9ca3af; font-size: 8px; text-align: center; }
</style>

<h1>Libro de ingresos y gastos de campana</h1>
<div class="meta">
    <?= $this->e($datos['campana']['nombre']) ?> &middot; Candidato: <?= $this->e($datos['campana']['candidato']) ?><br>
    Periodo: <?= $this->e($fecha($datos['periodo']['desde'])) ?> a <?= $this->e($fecha($datos['periodo']['hasta'])) ?>
    &middot; Generado el <?= $this->e($generadoEn) ?> por <?= $this->e($generadoPor) ?>
</div>

<div class="aviso">
    Este libro NO es el formato oficial del aplicativo Cuentas Claras del CNE ni es compatible con el. Es un respaldo de
    lo registrado en la plataforma para que el contador o gerente de campana lo revise y lo transcriba al formulario
    oficial vigente. Las cifras no han sido revisadas contable ni juridicamente.
</div>

<h2>Resumen</h2>
<table>
    <tr><th>Total ingresos (<?= (int) $totales['cantidad_ingresos'] ?> donaciones confirmadas)</th><td class="num"><?= $this->e(money($totales['ingresos'])) ?></td></tr>
    <tr><th>Total gastos (<?= (int) $totales['cantidad_gastos'] ?> gastos aprobados o pagados)</th><td class="num"><?= $this->e(money($totales['gastos'])) ?></td></tr>
    <tr><th>Saldo (ingresos - gastos)</th><td class="num"><?= $this->e(money($totales['saldo'])) ?></td></tr>
</table>
<p>
    No incluidos en este libro: <?= (int) $excluidos['gastos_pendientes'] ?> gastos pendientes, <?= (int) $excluidos['gastos_rechazados'] ?> rechazados,
    <?= (int) $excluidos['donaciones_pendientes'] ?> donaciones pendientes, <?= (int) $excluidos['donaciones_rechazadas'] ?> rechazadas
    <?php if ((int) $excluidos['otras_monedas'] > 0): ?>
        y <?= (int) $excluidos['otras_monedas'] ?> registros en otra moneda (solo se incluye COP).
    <?php endif; ?>
</p>

<h2>Comparacion con el tope de gastos</h2>
<table>
    <?php foreach ((new App\Services\Finanzas\LibroIngresosGastosService())->filasTope($datos) as [$clave, $valor]): ?>
        <tr><th><?= $this->e($clave) ?></th><td class="num"><?= $this->e(is_numeric($valor) ? money($valor) : $valor) ?></td></tr>
    <?php endforeach; ?>
</table>

<h2>Ingresos por donante</h2>
<table>
    <tr>
        <th>Identificacion</th><th>Nombre</th><th>Tipo</th><th>Fecha</th><th class="num">Valor</th><th>Forma de pago</th><th>Soporte</th>
        <?php if ($incluirCodigo): ?><th>Codigo/concepto CNE</th><?php endif; ?>
    </tr>
    <?php foreach ($ingresos as $i): ?>
        <tr>
            <td><?= $this->e($i['identificacion']) ?></td><td><?= $this->e($i['nombre']) ?></td><td><?= $this->e($i['tipo_donante']) ?></td>
            <td><?= $this->e($fecha($i['fecha'])) ?></td><td class="num"><?= $this->e(money($i['valor'])) ?></td>
            <td><?= $this->e($etiqueta($i['forma_pago'])) ?></td><td><?= $this->e($i['soporte']) ?></td>
            <?php if ($incluirCodigo): ?><td><?= $this->e($i['codigo_cne']) ?></td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    <?php if ($ingresos === []): ?><tr><td colspan="<?= $incluirCodigo ? 8 : 7 ?>">Sin ingresos en el periodo.</td></tr><?php endif; ?>
    <tr class="total"><td colspan="4">Total ingresos</td><td class="num"><?= $this->e(money($totales['ingresos'])) ?></td><td colspan="<?= $incluirCodigo ? 3 : 2 ?>"></td></tr>
</table>

<h2>Gastos por categoria</h2>
<table>
    <tr>
        <th>Categoria</th><th>Fecha</th><th>Proveedor</th><th>NIT</th><th>Factura</th><th>Concepto</th><th class="num">Valor</th><th>Forma de pago</th><th>Estado</th>
        <?php if ($incluirCodigo): ?><th>Codigo/concepto CNE</th><?php endif; ?>
    </tr>
    <?php foreach ($gastos as $g): ?>
        <tr>
            <td><?= $this->e($etiqueta($g['categoria'])) ?></td><td><?= $this->e($fecha($g['fecha'])) ?></td><td><?= $this->e($g['proveedor']) ?></td>
            <td><?= $this->e($g['nit']) ?></td><td><?= $this->e($g['factura']) ?></td><td><?= $this->e($g['concepto']) ?></td>
            <td class="num"><?= $this->e(money($g['valor'])) ?></td><td><?= $this->e($etiqueta($g['forma_pago'])) ?></td><td><?= $this->e($etiqueta($g['estado'])) ?></td>
            <?php if ($incluirCodigo): ?><td><?= $this->e($g['codigo_cne']) ?></td><?php endif; ?>
        </tr>
    <?php endforeach; ?>
    <?php if ($gastos === []): ?><tr><td colspan="<?= $incluirCodigo ? 10 : 9 ?>">Sin gastos en el periodo.</td></tr><?php endif; ?>
    <tr class="total"><td colspan="6">Total gastos</td><td class="num"><?= $this->e(money($totales['gastos'])) ?></td><td colspan="<?= $incluirCodigo ? 3 : 2 ?>"></td></tr>
</table>

<h2>Subtotales de gastos por categoria</h2>
<table>
    <tr><th>Categoria</th><th class="num">Registros</th><th class="num">Total</th></tr>
    <?php foreach ((array) $datos['subtotales_gastos'] as $categoria => $s): ?>
        <tr><td><?= $this->e($etiqueta((string) $categoria)) ?></td><td class="num"><?= (int) $s['cantidad'] ?></td><td class="num"><?= $this->e(money($s['total'])) ?></td></tr>
    <?php endforeach; ?>
</table>

<h2>Subtotales de ingresos por forma de pago</h2>
<table>
    <tr><th>Forma de pago</th><th class="num">Registros</th><th class="num">Total</th></tr>
    <?php foreach ((array) $datos['subtotales_ingresos'] as $forma => $s): ?>
        <tr><td><?= $this->e($etiqueta((string) $forma)) ?></td><td class="num"><?= (int) $s['cantidad'] ?></td><td class="num"><?= $this->e(money($s['total'])) ?></td></tr>
    <?php endforeach; ?>
</table>

<h2>Pendientes de completar antes de reportar</h2>
<?php if ($pendientes === []): ?>
    <p>Todos los registros del periodo tienen sus datos completos.</p>
<?php else: ?>
    <table>
        <tr><th>Tipo</th><th>Id</th><th>Fecha</th><th>Registro</th><th>Falta</th></tr>
        <?php foreach ($pendientes as $p): ?>
            <tr>
                <td><?= $this->e($etiqueta($p['tipo'])) ?></td><td><?= (int) $p['id'] ?></td><td><?= $this->e($fecha($p['fecha'])) ?></td>
                <td><?= $this->e($p['descripcion']) ?></td><td><?= $this->e(implode('; ', $p['faltantes'])) ?></td>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<?php if ($incluirCodigo && $datos['correspondencia_vacia']): ?>
    <div class="aviso">La tabla de correspondencia con los codigos del formulario oficial (config/reporte_cne.php) esta vacia: la columna "Codigo/concepto CNE" sale en blanco hasta que el contador la diligencie con el formulario vigente.</div>
<?php endif; ?>

<div class="pie">Libro generado por la plataforma. No es el formato oficial de Cuentas Claras.</div>
