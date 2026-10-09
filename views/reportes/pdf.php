<?php
/**
 * Plantilla del reporte en PDF.
 *
 * La renderiza ReporteService y el HTML resultante pasa por dompdf, que
 * no ejecuta JavaScript ni descarga recursos externos: todo el estilo va
 * aqui en linea.
 *
 * @var App\Core\View $this
 * @var App\Models\Reporte $reporte
 * @var array<string, mixed> $datos
 */

$resumen = (array) ($datos['resumen'] ?? []);
$graficos = (array) ($datos['graficos'] ?? []);
$detalle = (array) ($datos['detalle'] ?? []);
$columnas = (array) ($datos['detalle_columnas'] ?? []);
$incluirGraficos = (bool) $reporte->getAttribute('incluir_graficos');
$incluirDetalle = (bool) $reporte->getAttribute('incluir_tablas_detalle');
?>
<style>
    body { font-family: "DejaVu Sans", sans-serif; font-size: 11px; color: #1f2937; }
    h1 { font-size: 18px; margin: 0 0 4px; }
    h2 { font-size: 13px; margin: 18px 0 6px; border-bottom: 1px solid #e5e7eb; padding-bottom: 3px; }
    .meta { color: #6b7280; font-size: 10px; margin-bottom: 14px; }
    table { width: 100%; border-collapse: collapse; margin-bottom: 10px; }
    th, td { border: 1px solid #e5e7eb; padding: 5px 7px; text-align: left; }
    th { background: #f3f4f6; font-weight: bold; }
    .barra { background: #e5e7eb; height: 8px; width: 100%; }
    .barra span { display: block; background: #2563eb; height: 8px; }
    .pie { margin-top: 20px; color: #9ca3af; font-size: 9px; text-align: center; }
</style>

<h1><?= $this->e($reporte->getAttribute('nombre')) ?></h1>

<div class="meta">
    <?php if ($reporte->getAttribute('descripcion')): ?>
        <?= $this->e($reporte->getAttribute('descripcion')) ?><br>
    <?php endif; ?>
    Tipo: <?= $this->e(ucfirst((string) $reporte->getAttribute('tipo'))) ?>
    &middot; Generado el <?= $this->e(App\Core\Dates::now()->format('d/m/Y H:i')) ?>
</div>

<h2>Resumen</h2>
<table>
    <tr><th>Indicador</th><th>Valor</th></tr>
    <?php foreach ($resumen as $indicador => $valor): ?>
        <tr>
            <td><?= $this->e($indicador) ?></td>
            <td><?= $this->e($valor) ?></td>
        </tr>
    <?php endforeach; ?>
</table>

<?php if ($incluirGraficos && $graficos !== []): ?>
    <?php foreach ($graficos as $titulo => $serie): ?>
        <?php
        $serie = (array) $serie;
        $maximo = $serie === [] ? 0 : max(array_map(static fn ($v): float => (float) $v, $serie));
        ?>
        <h2><?= $this->e($titulo) ?></h2>
        <?php if ($serie === []): ?>
            <p>Sin datos en el periodo.</p>
        <?php else: ?>
            <table>
                <?php foreach ($serie as $etiqueta => $valor): ?>
                    <tr>
                        <td style="width: 30%"><?= $this->e($etiqueta) ?></td>
                        <td style="width: 15%"><?= $this->e($valor) ?></td>
                        <td>
                            <?php
                            // Las barras se dibujan con un div: dompdf no
                            // ejecuta JavaScript, asi que no hay libreria
                            // de graficos posible.
                            $ancho = $maximo > 0 ? round((float) $valor / $maximo * 100) : 0;
                            ?>
                            <div class="barra"><span style="width: <?= $ancho ?>%"></span></div>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </table>
        <?php endif; ?>
    <?php endforeach; ?>
<?php endif; ?>

<?php if ($incluirDetalle && $detalle !== []): ?>
    <h2><?= $this->e($datos['detalle_titulo'] ?? 'Detalle') ?></h2>
    <table>
        <?php if ($columnas !== []): ?>
            <tr>
                <?php foreach ($columnas as $columna): ?>
                    <th><?= $this->e($columna) ?></th>
                <?php endforeach; ?>
            </tr>
        <?php endif; ?>
        <?php foreach ($detalle as $fila): ?>
            <tr>
                <?php foreach ((array) $fila as $celda): ?>
                    <td><?= $this->e($celda) ?></td>
                <?php endforeach; ?>
            </tr>
        <?php endforeach; ?>
    </table>
<?php endif; ?>

<div class="pie">Plataforma Electoral Colombia</div>
