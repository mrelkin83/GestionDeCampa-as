<?php
/**
 * Ficha de una reclamacion ante los jurados de votacion, para el abogado.
 *
 * La renderiza PdfService::desdeVista (dompdf: sin JavaScript ni recursos
 * externos, el estilo va en linea y las fotos como data URI).
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $r reclamacion con su historial
 * @var array<string, mixed> $mesa
 * @var array<string, mixed>|null $acta
 * @var list<array<string, mixed>> $fotos
 */

$respuestas = ['pendiente' => 'Pendiente', 'aceptada' => 'Aceptada', 'rechazada' => 'Rechazada', 'no_recibida' => 'No la recibieron'];
$estados = ['abierta' => 'Abierta', 'en_revision_juridica' => 'En revisión jurídica', 'escalada' => 'Escalada', 'cerrada' => 'Cerrada'];
?>
<style>
    @page { margin: 16mm 14mm; }
    body { font-family: "DejaVu Sans", sans-serif; color: #111827; font-size: 10px; }
    h1 { font-size: 16px; margin: 0 0 2px; }
    h2 { font-size: 11px; margin: 14px 0 4px; padding-bottom: 2px; border-bottom: 1px solid #9ca3af; text-transform: uppercase; color: #374151; }
    table { width: 100%; border-collapse: collapse; }
    td, th { padding: 3px 4px; vertical-align: top; text-align: left; }
    td.k { width: 120px; color: #6b7280; }
    table.datos td, table.datos th { border: 1px solid #d1d5db; }
    .texto { white-space: pre-wrap; }
    .foto { display: inline-block; width: 46%; margin: 0 2% 8px 0; vertical-align: top; }
    .foto img { width: 100%; border: 1px solid #9ca3af; }
    .pie { margin-top: 12px; font-size: 8px; color: #6b7280; }
</style>

<h1>Reclamación n.º <?= (int) $r['id'] ?> ante los jurados de votación</h1>
<div>Estado: <strong><?= $this->e($estados[$r['estado']] ?? $r['estado']) ?></strong>
    &middot; Respuesta del jurado: <strong><?= $this->e($respuestas[$r['respuesta_jurado']] ?? $r['respuesta_jurado']) ?></strong></div>

<h2>Mesa</h2>
<table>
    <tr><td class="k">Departamento / municipio</td><td><?= $this->e($mesa['departamento'] ?? '') ?> / <?= $this->e($mesa['municipio'] ?? '') ?></td></tr>
    <tr><td class="k">Puesto</td><td><?= $this->e($mesa['puesto'] ?? '') ?> (<?= $this->e($mesa['puesto_codigo'] ?? '') ?>) &middot; <?= $this->e($mesa['direccion'] ?? '') ?></td></tr>
    <tr><td class="k">Mesa</td><td><?= $this->e($mesa['numero'] ?? '') ?> &middot; <?= (int) ($mesa['votantes_habilitados'] ?? 0) ?> votantes habilitados</td></tr>
    <tr><td class="k">Cargo</td><td><?= $this->e($r['cargo'] ?? 'No indicado') ?></td></tr>
</table>

<h2>Reclamación</h2>
<table>
    <tr><td class="k">Causal</td><td><strong><?= $this->e($r['causal_etiqueta']) ?></strong></td></tr>
    <tr><td class="k">Presentada</td><td><?= $this->e($r['presentada_at']) ?> por <?= $this->e($r['presentada_por_nombre']) ?></td></tr>
    <tr><td class="k">Hechos</td><td class="texto"><?= $this->e($r['hechos']) ?></td></tr>
    <tr><td class="k">Petición</td><td class="texto"><?= $this->e($r['peticion'] ?? 'No indicada') ?></td></tr>
    <tr><td class="k">Detalle de la respuesta</td><td class="texto"><?= $this->e($r['detalle_respuesta'] ?? '—') ?></td></tr>
    <tr><td class="k">Recuento</td><td><?= $r['recuento_realizado'] === null ? 'Sin dato' : ($r['recuento_realizado'] ? 'Se realizó' : 'No se realizó') ?></td></tr>
    <tr><td class="k">Abogado</td><td><?= $this->e($r['abogado_nombre'] ?? 'Sin asignar') ?></td></tr>
    <tr><td class="k">Nota jurídica</td><td class="texto"><?= $this->e($r['nota_juridica'] ?? '—') ?></td></tr>
</table>

<?php if ($acta !== null): ?>
    <h2>Acta vinculada (preconteo reportado por el testigo, versión <?= (int) $acta['version'] ?>, <?= $this->e($acta['estado']) ?>)</h2>
    <table class="datos">
        <tr><th>Candidato</th><th>Partido</th><th style="text-align:right">Votos</th></tr>
        <?php foreach ($acta['votos'] as $v): ?>
            <tr><td><?= $this->e($v['nombre']) ?></td><td><?= $this->e($v['partido_politico'] ?? '') ?></td><td style="text-align:right"><?= (int) $v['votos'] ?></td></tr>
        <?php endforeach; ?>
        <tr><td colspan="2">Voto en blanco<?= empty($acta['blanco_reportado']) ? ' (no reportado)' : '' ?></td><td style="text-align:right"><?= (int) $acta['votos_blanco'] ?></td></tr>
        <tr><td colspan="2">Votos nulos</td><td style="text-align:right"><?= (int) $acta['votos_nulos'] ?></td></tr>
        <tr><td colspan="2">Votos no marcados</td><td style="text-align:right"><?= (int) $acta['votos_no_marcados'] ?></td></tr>
        <tr><td colspan="2"><strong>Total de sufragantes</strong></td><td style="text-align:right"><strong><?= (int) $acta['total_sufragantes'] ?></strong></td></tr>
    </table>
<?php endif; ?>

<?php if ($fotos !== []): ?>
    <h2>Fotos (<?= count($fotos) ?>)</h2>
    <?php foreach ($fotos as $f): ?>
        <div class="foto">
            <?php if ($f['data'] !== null): ?><img src="<?= $this->e($f['data']) ?>" alt="Foto <?= (int) $f['id'] ?>"><?php else: ?>Foto no disponible<?php endif; ?>
            <div style="font-size:7px;color:#6b7280">SHA-256 <?= $this->e(substr((string) $f['sha256'], 0, 24)) ?>…</div>
        </div>
    <?php endforeach; ?>
<?php endif; ?>

<h2>Historial</h2>
<table class="datos">
    <tr><th>Fecha</th><th>Acción</th><th>Usuario</th></tr>
    <?php foreach ($r['historial'] as $h): ?>
        <tr><td><?= $this->e($h['created_at']) ?></td><td><?= $this->e($h['accion']) ?></td><td><?= $this->e($h['usuario'] ?? '—') ?> <?= $h['rol'] ? '(' . $this->e($h['rol']) . ')' : '' ?></td></tr>
    <?php endforeach; ?>
</table>

<div class="pie">Ficha generada desde la plataforma el <?= $this->e(App\Core\Dates::nowString()) ?>. Reclamaciones según el Código Electoral (Decreto 2241 de 1986, arts. 122 y 192).</div>
