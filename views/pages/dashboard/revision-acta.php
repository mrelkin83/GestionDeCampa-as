<?php
/**
 * Revision de un acta: foto con zoom | lo digitado por el testigo | lectura
 * de la IA con las diferencias resaltadas. Desde aqui coordinacion valida u
 * observa el acta con la foto a la vista.
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var array<string, mixed> $datos salida de RevisionActaService::datos()
 */

$acta = $datos['record'];
$ia = $datos['lectura_ia'];
$comparacion = $datos['comparacion'];
$evidencias = $datos['evidencias'];

$estadoVariante = ['VALIDADA' => 'exito', 'OBSERVADA' => 'error', 'REPORTADA' => 'info', 'CARGADA' => 'neutro'];

$valor = static fn (mixed $v): string => $v === null ? '—' : number_format((int) $v, 0, ',', '.');

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Revision del acta #' . (int) $acta['id'],
    'descripcion' => 'Mesa ' . ($acta['mesa'] ?? '?') . ' · ' . ($acta['puesto'] ?? '') . ' · ' . ($acta['municipio'] ?? '')
        . ' · ' . ($acta['cargo'] ?? ''),
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3 text-sm text-gray-600">
    <a href="/dia-d" class="text-primary-600 hover:underline">&larr; Volver al tablero</a>
    <?= $this->include('components/badge', [
        'texto' => (string) $acta['estado'],
        'variante' => $estadoVariante[$acta['estado']] ?? 'neutro',
    ]) ?>
    <span>Version <?= (int) $acta['version'] ?></span>
    <?php if (!empty($acta['reportado_por'])): ?>
        <span>Reportada por <?= $this->e($acta['reportado_por']) ?></span>
    <?php endif; ?>
</div>

<?php $aut = $datos['autenticidad'] ?? ['fotos' => [], 'oficial' => null]; ?>
<?php if ($aut['fotos'] !== [] || $aut['oficial'] !== null): ?>
    <section class="mb-4 rounded-lg border border-gray-200 bg-white p-4" data-autenticidad>
        <h2 class="mb-2 text-sm font-semibold text-gray-900">Autenticidad</h2>
        <ul class="space-y-1 text-sm text-gray-700">
            <?php foreach ($aut['fotos'] as $i => $f): ?>
                <li>
                    <span class="font-medium">Foto <?= (int) $i + 1 ?>:</span>
                    <?php if ($f['estado'] === 'fallida'): ?>
                        no se pudo analizar<?= !empty($f['error']) ? ' (' . $this->e($f['error']) . ')' : '' ?>.
                    <?php elseif ($f['estado'] === 'pendiente'): ?>
                        análisis pendiente.
                    <?php else: ?>
                        QR <?= $f['qr_valido'] ? 'válido, formulario ' . $this->e((string) $f['huella_formulario']) . '…' : ($f['qr_texto'] !== null ? 'NO oficial' : 'no detectado') ?>
                        · EXIF <?= $f['exif_fecha'] !== null || $f['exif_modelo'] !== null || $f['exif_software'] !== null
                            ? $this->e(trim(($f['exif_fecha'] ?? '') . ' ' . ($f['exif_modelo'] ?? '') . ' ' . ($f['exif_software'] !== null ? '(' . $f['exif_software'] . ')' : '')))
                            : 'no disponible' ?>
                        · Distancia al puesto <?= $f['distancia_puesto_m'] !== null ? number_format((int) $f['distancia_puesto_m'], 0, ',', '.') . ' m' : 'sin dato' ?>
                        · Cotejo <?= $this->e(['coincide' => 'coincide con la publicación', 'difiere' => 'DIFIERE de la publicación', 'sin_oficial' => 'sin dato oficial comparable'][(string) $f['cotejo_estado']] ?? 'sin E-14 oficial importado') ?>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <?php if ($aut['oficial'] !== null): ?>
            <p class="mt-2 text-xs text-gray-500">
                E-14 oficial importado (<?= $this->e($aut['oficial']['corporacion']) ?>, <?= $this->e($aut['oficial']['archivo']) ?>)
                <?= $aut['oficial']['huella_formulario'] !== null ? '· formulario ' . $this->e((string) $aut['oficial']['huella_formulario']) . '…' : '' ?>
                · votos <?= $aut['oficial']['votos_leidos'] ? 'leídos con IA' : 'sin leer' ?>.
            </p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if ($datos['alertas'] !== []): ?>
    <section class="mb-4 rounded-lg border border-gray-200 bg-white p-4" data-alertas data-csrf="<?= $this->e($csrf) ?>">
        <h2 class="mb-2 text-sm font-semibold text-gray-900">Alertas del acta</h2>
        <div data-alertas-mensaje class="mb-2 hidden rounded-lg border px-3 py-2 text-sm" role="status"></div>
        <ul class="space-y-3">
            <?php foreach ($datos['alertas'] as $alerta): ?>
                <li class="text-sm text-gray-700" data-alerta data-url="/dia-d/alertas/<?= (int) $alerta['id'] ?>/resolver/datos">
                    <div class="flex items-start gap-2">
                        <?= $this->include('components/badge', [
                            'texto' => (string) $alerta['severidad'],
                            'variante' => $alerta['severidad'] === 'CRITICAL' ? 'error' : 'aviso',
                        ]) ?>
                        <span class="flex-1"><span class="font-medium"><?= $this->e($alerta['tipo']) ?></span>: <?= $this->e($alerta['mensaje']) ?></span>
                        <?php if (!$alerta['resuelta']): ?>
                            <button type="button" data-resolver
                                    class="rounded border border-gray-300 px-2 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50">Resolver</button>
                        <?php endif; ?>
                    </div>
                    <?php if ($alerta['resuelta']): ?>
                        <p class="ml-1 mt-1 rounded bg-green-50 px-2 py-1 text-xs text-green-800" data-resolucion>
                            Resuelta<?= !empty($alerta['resuelta_por']) ? ' por ' . $this->e($alerta['resuelta_por']) : '' ?><?= !empty($alerta['resuelta_at']) ? ' el ' . $this->e($alerta['resuelta_at']) : '' ?>.
                            <?php if (!empty($alerta['nota_resolucion'])): ?>Nota: <?= $this->e($alerta['nota_resolucion']) ?><?php endif; ?>
                        </p>
                    <?php else: ?>
                        <form data-form-resolver class="mt-2 hidden gap-2 sm:flex sm:items-start">
                            <div class="flex-1">
                                <label class="sr-only" for="nota-<?= (int) $alerta['id'] ?>">Nota de resolucion</label>
                                <textarea id="nota-<?= (int) $alerta['id'] ?>" name="nota" rows="2" minlength="10" maxlength="1000" required
                                          placeholder="Nota obligatoria (minimo 10 caracteres)"
                                          class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
                                <p data-error class="mt-1 hidden text-xs text-red-700"></p>
                            </div>
                            <button type="submit" class="rounded-lg bg-primary-600 px-3 py-2 text-sm font-medium text-white hover:bg-primary-700 disabled:opacity-50">Guardar</button>
                            <button type="button" data-cancelar class="rounded-lg border border-gray-300 px-3 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<div class="grid gap-6 lg:grid-cols-3" data-revision>
    <!-- Foto con zoom -->
    <section class="rounded-lg border border-gray-200 bg-white">
        <header class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-900">Foto del acta</h2>
            <div class="flex items-center gap-1" data-zoom-controles>
                <button type="button" data-zoom="menos" class="rounded border border-gray-300 px-2 py-1 text-sm hover:bg-gray-50" aria-label="Alejar">&minus;</button>
                <span data-zoom-valor class="w-12 text-center text-xs text-gray-500">100%</span>
                <button type="button" data-zoom="mas" class="rounded border border-gray-300 px-2 py-1 text-sm hover:bg-gray-50" aria-label="Acercar">+</button>
                <button type="button" data-zoom="reset" class="rounded border border-gray-300 px-2 py-1 text-xs hover:bg-gray-50">Ajustar</button>
            </div>
        </header>
        <?php if ($evidencias === []): ?>
            <p class="px-4 py-10 text-center text-sm text-gray-500">Esta acta no trae fotos.</p>
        <?php else: ?>
            <?php if (count($evidencias) > 1): ?>
                <div class="flex flex-wrap gap-2 border-b border-gray-100 px-4 py-2">
                    <?php foreach ($evidencias as $i => $evidencia): ?>
                        <button type="button" data-foto="<?= $this->e($evidencia['url']) ?>"
                                class="rounded border border-gray-300 px-2 py-1 text-xs hover:bg-gray-50">
                            Foto <?= $i + 1 ?>
                        </button>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
            <div class="max-h-[70vh] overflow-auto bg-gray-100" data-visor>
                <img src="<?= $this->e($evidencias[0]['url']) ?>" alt="Foto del acta" data-imagen
                     class="block max-w-none" style="width: 100%">
            </div>
            <p class="px-4 py-2 text-xs text-gray-500">Rueda del raton con Ctrl para acercar; arrastra para moverte.</p>
        <?php endif; ?>
    </section>

    <!-- Digitado -->
    <section class="rounded-lg border border-gray-200 bg-white">
        <header class="border-b border-gray-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-900">Digitado por el testigo</h2>
        </header>
        <div class="p-4">
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($comparacion['totales'] as $fila): ?>
                        <?php if ($fila['digitado'] === null) { continue; } ?>
                        <tr>
                            <td class="py-1.5 text-gray-600"><?= $this->e($fila['etiqueta']) ?></td>
                            <td class="py-1.5 text-right font-medium"><?= $valor($fila['digitado']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <h3 class="mb-1 mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500">Votos por candidato</h3>
            <table class="w-full text-sm">
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($comparacion['candidatos'] as $fila): ?>
                        <tr class="<?= $fila['difiere'] ? 'bg-red-50' : '' ?>">
                            <td class="py-1.5 pr-2">
                                <span class="text-gray-900"><?= $this->e($fila['nombre']) ?></span>
                                <span class="block text-xs text-gray-500">
                                    <?= $this->e($fila['numero_tarjeton'] ?? '') ?> <?= $this->e($fila['partido'] ?? '') ?>
                                </span>
                            </td>
                            <td class="py-1.5 text-right font-medium"><?= $valor($fila['digitado']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php if (!empty($acta['observaciones'])): ?>
                <p class="mt-4 rounded bg-gray-50 p-2 text-xs text-gray-600">Observaciones: <?= $this->e($acta['observaciones']) ?></p>
            <?php endif; ?>
        </div>
    </section>

    <!-- Lectura de la IA -->
    <section class="rounded-lg border border-gray-200 bg-white">
        <header class="flex items-center justify-between border-b border-gray-200 px-4 py-3">
            <h2 class="text-sm font-semibold text-gray-900">Lectura de la IA</h2>
            <?php if ($ia !== null): ?>
                <?= $this->include('components/badge', [
                    'texto' => $ia['coincide'] ? 'Coincide' : 'No coincide',
                    'variante' => $ia['coincide'] ? 'exito' : 'error',
                ]) ?>
            <?php endif; ?>
        </header>
        <div class="p-4">
            <?php if ($ia === null): ?>
                <?php
                $estados = array_column($datos['lecturas'], 'estado');
                $omitidas = array_values(array_filter($datos['lecturas'], static fn (array $l): bool => $l['estado'] === 'omitida_politica'));
                ?>
                <p class="py-6 text-center text-sm text-gray-500">
                    <?php if (in_array('rechazada', $estados, true)): ?>
                        La IA rechazo leer esta foto. Decide con la foto a la vista.
                    <?php elseif (in_array('fallida', $estados, true)): ?>
                        La lectura automatica fallo. Decide con la foto a la vista.
                    <?php elseif ($omitidas !== []): ?>
                        No leida por IA (politica: <?= $this->e((string) ($omitidas[0]['politica'] ?? 'desconocida')) ?>).
                        <?php if (!empty($omitidas[0]['razon_omision'])): ?>
                            <span class="mt-1 block text-xs text-gray-400"><?= $this->e((string) $omitidas[0]['razon_omision']) ?></span>
                        <?php endif; ?>
                        Decide con la foto a la vista o pide la lectura.
                    <?php elseif ($evidencias === []): ?>
                        No hay foto que leer.
                    <?php else: ?>
                        Todavia no hay lectura de la IA para esta acta.
                    <?php endif; ?>
                </p>
                <?php if ($omitidas !== [] || in_array('fallida', $estados, true)): ?>
                    <form method="post" action="/dia-d/acta/<?= (int) $acta['id'] ?>/leer-ia" class="text-center">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <button type="submit" class="rounded-md border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Leer con IA ahora</button>
                    </form>
                <?php endif; ?>
            <?php else: ?>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($comparacion['totales'] as $fila): ?>
                            <tr class="<?= $fila['difiere'] ? 'bg-red-50' : '' ?>">
                                <td class="py-1.5 text-gray-600"><?= $this->e($fila['etiqueta']) ?></td>
                                <td class="py-1.5 text-right font-medium <?= $fila['difiere'] ? 'text-red-700' : '' ?>"><?= $valor($fila['ia']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <h3 class="mb-1 mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500">Votos por candidato</h3>
                <table class="w-full text-sm">
                    <tbody class="divide-y divide-gray-100">
                        <?php foreach ($comparacion['candidatos'] as $fila): ?>
                            <tr class="<?= $fila['difiere'] ? 'bg-red-50' : '' ?>">
                                <td class="py-1.5 pr-2 text-gray-900"><?= $this->e($fila['nombre']) ?></td>
                                <td class="py-1.5 text-right font-medium <?= $fila['difiere'] ? 'text-red-700' : '' ?>">
                                    <?= $fila['ia'] === null ? '<span class="text-gray-400" title="No se leyo con certeza">sin leer</span>' : $valor($fila['ia']) ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <dl class="mt-4 space-y-1 text-xs text-gray-600">
                    <div>Legibilidad: <span class="font-medium"><?= $this->e($ia['legibilidad'] ?? '—') ?></span></div>
                    <?php if (!empty($ia['encabezado']['mesa'])): ?>
                        <div>Mesa leida en la foto: <span class="font-medium"><?= $this->e($ia['encabezado']['mesa']) ?></span></div>
                    <?php endif; ?>
                    <?php if (!empty($ia['enmendaduras']['presentes'])): ?>
                        <div class="text-amber-700">Enmendaduras: <?= $this->e($ia['enmendaduras']['detalle'] ?? 'si') ?></div>
                    <?php endif; ?>
                    <?php if (!empty($ia['observaciones'])): ?>
                        <div>Nota de la IA: <?= $this->e($ia['observaciones']) ?></div>
                    <?php endif; ?>
                    <div class="text-gray-400">Modelo: <?= $this->e($ia['modelo']) ?></div>
                </dl>
            <?php endif; ?>
            <?php if (count($datos['lecturas_ia']) > 1): ?>
                <h3 class="mb-1 mt-4 text-xs font-semibold uppercase tracking-wide text-gray-500">Ultima lectura de cada foto</h3>
                <ul class="space-y-1 text-xs text-gray-600">
                    <?php foreach ($datos['lecturas_ia'] as $i => $lecturaFoto): ?>
                        <li>
                            Foto <?= $i + 1 ?>: <?= $this->e($lecturaFoto['estado']) ?>
                            <?php if ($lecturaFoto['coincide'] !== null): ?>
                                · <?= $lecturaFoto['coincide'] ? 'coincide' : 'no coincide (' . count($lecturaFoto['diferencias']) . ' diferencias)' ?>
                            <?php endif; ?>
                            <?php if (!empty($lecturaFoto['legibilidad'])): ?>· legibilidad <?= $this->e($lecturaFoto['legibilidad']) ?><?php endif; ?>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </div>
    </section>
</div>

<!-- Decision de coordinacion -->
<section class="mt-6 rounded-lg border border-gray-200 bg-white p-4">
    <form method="post" action="/dia-d/acta/<?= (int) $acta['id'] ?>/validar" class="grid gap-3 sm:grid-cols-[1fr_auto_auto] sm:items-end">
        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
        <div>
            <label for="comentario" class="block text-sm font-medium text-gray-700">Comentario (opcional)</label>
            <input type="text" id="comentario" name="comentario" maxlength="1000"
                   class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
        </div>
        <button type="submit" name="accion" value="OBSERVAR"
                class="rounded-lg border border-red-300 px-4 py-2 text-sm font-medium text-red-700 hover:bg-red-50">
            Marcar como observada
        </button>
        <button type="submit" name="accion" value="VALIDAR"
                class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
            Validar acta
        </button>
    </form>
</section>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<script src="<?= asset('assets/js/revision-acta.js') ?>" defer></script>
<script src="<?= asset('assets/js/revision-alertas.js') ?>" defer></script>
<?php $this->endSection(); ?>
