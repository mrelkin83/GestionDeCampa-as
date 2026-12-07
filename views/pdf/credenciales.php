<?php
/**
 * Credenciales de testigos electorales, una por pagina (A5 horizontal).
 *
 * La renderiza PdfService::desdeVista y el HTML pasa por dompdf, que no
 * ejecuta JavaScript ni descarga recursos externos: el estilo va en linea.
 *
 * @var App\Core\View $this
 * @var list<array<string, mixed>> $credenciales
 * @var string $campana
 */
?>
<style>
    @page { margin: 12mm; }
    body { font-family: "DejaVu Sans", sans-serif; color: #111827; }
    .tarjeta { border: 2px solid #1d4ed8; padding: 14px 18px; height: 118mm; }
    .tarjeta.salto { page-break-after: always; }
    .banda { background: #1d4ed8; color: #ffffff; padding: 8px 12px; margin: -14px -18px 14px; }
    .banda .campana { font-size: 15px; font-weight: bold; }
    .banda .titulo { font-size: 10px; letter-spacing: 2px; text-transform: uppercase; }
    .nombre { font-size: 22px; font-weight: bold; margin: 4px 0 2px; }
    .cedula { font-size: 14px; color: #374151; margin-bottom: 12px; }
    table { width: 100%; border-collapse: collapse; }
    td { padding: 4px 0; vertical-align: top; font-size: 12px; }
    td.etiqueta { width: 90px; color: #6b7280; text-transform: uppercase; font-size: 9px; padding-top: 6px; }
    .clave { margin-top: 10px; border: 1px dashed #6b7280; padding: 6px 10px; font-size: 12px; }
    .clave strong { font-size: 18px; letter-spacing: 3px; }
    .pie { margin-top: 10px; font-size: 8px; color: #6b7280; }
</style>

<?php $total = count($credenciales); ?>
<?php foreach ($credenciales as $i => $c): ?>
    <div class="tarjeta<?= $i < $total - 1 ? ' salto' : '' ?>">
        <div class="banda">
            <div class="titulo">Testigo electoral</div>
            <div class="campana"><?= $this->e($campana) ?></div>
        </div>

        <div class="nombre"><?= $this->e($c['nombre']) ?></div>
        <div class="cedula">C.C. <?= $this->e($c['cedula']) ?></div>

        <table>
            <tr>
                <td class="etiqueta">Puesto</td>
                <td><strong><?= $this->e($c['puesto'] ?? 'Sin puesto asignado') ?></strong>
                    <?php if (!empty($c['puesto_codigo'])): ?>(<?= $this->e($c['puesto_codigo']) ?>)<?php endif; ?></td>
            </tr>
            <?php if (!empty($c['direccion'])): ?>
                <tr>
                    <td class="etiqueta">Direccion</td>
                    <td><?= $this->e($c['direccion']) ?></td>
                </tr>
            <?php endif; ?>
            <?php if (!empty($c['municipio'])): ?>
                <tr>
                    <td class="etiqueta">Municipio</td>
                    <td><?= $this->e($c['municipio']) ?>, <?= $this->e($c['departamento']) ?></td>
                </tr>
            <?php endif; ?>
            <?php if (($c['mesa'] ?? '') !== ''): ?>
                <tr>
                    <td class="etiqueta">Mesa</td>
                    <td><strong><?= $this->e($c['mesa']) ?></strong>
                        <?php if (!empty($c['tipo'])): ?>(<?= $this->e($c['tipo']) ?>)<?php endif; ?></td>
                </tr>
            <?php endif; ?>
        </table>

        <?php if (!empty($c['clave'])): ?>
            <div class="clave">
                Acceso a la aplicacion: usuario <strong><?= $this->e($c['cedula']) ?></strong>
                &nbsp; codigo <strong><?= $this->e($c['clave']) ?></strong>
            </div>
        <?php endif; ?>

        <div class="pie">Documento de identificacion del testigo. Presentarlo junto con la cedula de ciudadania.</div>
    </div>
<?php endforeach; ?>
