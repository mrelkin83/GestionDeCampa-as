<?php
/**
 * Ficha de un recurso: datos, quien lo tiene, acciones (prestar, devolver, entregar, danos, perdidas...) e historial.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $recurso
 * @var list<array{valor: string, texto: string}> $usuarios
 * @var list<array{valor: string, texto: string}> $puestos
 * @var list<array{valor: string, texto: string}> $eventos
 * @var list<array{valor: string, texto: string}> $rutas
 * @var bool $puedeGestionar
 * @var string $hoy
 */

use App\Services\Logistica\Formato;
use App\Services\Logistica\RecursoService;

$this->extend('layouts/app');
$this->section('content');

$id = (int) $recurso['id'];
$consumible = (int) $recurso['es_consumible'] === 1;
$estado = (string) $recurso['estado'];
$accionUrl = '/logistica/recursos/' . $id . '/movimientos';

$select = function (string $nombre, string $etiqueta, array $opciones, string $vacio) use ($id): void {
    ?>
    <div>
        <label for="<?= $this->e($nombre . '-' . $id) ?>" class="block text-xs text-gray-500"><?= $this->e($etiqueta) ?></label>
        <select id="<?= $this->e($nombre . '-' . $id) ?>" name="<?= $this->e($nombre) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value=""><?= $this->e($vacio) ?></option>
            <?php foreach ($opciones as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>"><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <?php
};

/**
 * Formulario de un movimiento, dentro de un desplegable. $partes: cantidad, responsable, compromiso, relacionados, obs, obs_obligatoria.
 */
$formulario = function (string $tipo, string $titulo, string $boton, string $clase, array $partes, string $ayuda = '') use ($accionUrl, $csrf, $select, $usuarios, $puestos, $eventos, $rutas, $hoy, $id): void {
    ?>
    <details class="rounded-lg border border-gray-200 bg-white">
        <summary class="cursor-pointer px-4 py-3 text-sm font-semibold text-gray-900"><?= $this->e($titulo) ?></summary>
        <form method="post" action="<?= $this->e($accionUrl) ?>" class="space-y-3 border-t border-gray-100 px-4 py-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <input type="hidden" name="tipo" value="<?= $this->e($tipo) ?>">
            <?php if ($ayuda !== ''): ?><p class="text-xs text-gray-500"><?= $this->e($ayuda) ?></p><?php endif; ?>
            <div class="grid gap-3 sm:grid-cols-2">
                <?php if (in_array('cantidad', $partes, true)): ?>
                    <div>
                        <label for="cantidad-<?= $this->e($tipo . '-' . $id) ?>" class="block text-xs text-gray-500"><?= in_array('conteo', $partes, true) ? 'Existencias contadas' : 'Cantidad' ?></label>
                        <input type="number" id="cantidad-<?= $this->e($tipo . '-' . $id) ?>" name="cantidad" min="<?= in_array('conteo', $partes, true) ? '0' : '1' ?>" value="1" required class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>
                <?php endif; ?>
                <?php if (in_array('responsable', $partes, true)): ?>
                    <?php $select('responsable_user_id', 'Quien recibe (usuario de la campana)', $usuarios, 'Otra persona (escribe los datos)'); ?>
                    <div>
                        <label class="block text-xs text-gray-500">Nombre de quien recibe</label>
                        <input type="text" name="responsable_nombre" maxlength="150" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500">Documento</label>
                        <input type="text" name="responsable_documento" maxlength="20" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>
                    <div>
                        <label class="block text-xs text-gray-500">Telefono</label>
                        <input type="text" name="responsable_telefono" maxlength="20" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    </div>
                <?php endif; ?>
                <?php if (in_array('compromiso', $partes, true)): ?>
                    <div>
                        <label class="block text-xs text-gray-500">Compromiso de devolucion</label>
                        <input type="date" name="fecha_compromiso_devolucion" min="<?= $this->e($hoy) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                        <p class="mt-1 text-xs text-gray-500">Sin fecha queda como asignado para toda la jornada.</p>
                    </div>
                <?php endif; ?>
                <?php if (in_array('relacionados', $partes, true)): ?>
                    <?php $select('puesto_votacion_id', 'Puesto (opcional)', $puestos, 'Ninguno'); ?>
                    <?php $select('testigo_user_id', 'Testigo (opcional)', $usuarios, 'Ninguno'); ?>
                    <?php $select('evento_id', 'Evento (opcional)', $eventos, 'Ninguno'); ?>
                    <?php $select('ruta_id', 'Ruta (opcional)', $rutas, 'Ninguna'); ?>
                <?php endif; ?>
            </div>
            <div>
                <label class="block text-xs text-gray-500">Observaciones<?= in_array('obs_obligatoria', $partes, true) ? ' (obligatorio)' : '' ?></label>
                <textarea name="observaciones" rows="2" maxlength="1000" <?= in_array('obs_obligatoria', $partes, true) ? 'required' : '' ?> class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm"></textarea>
            </div>
            <button type="submit" class="rounded-lg px-4 py-2 text-sm font-medium text-white <?= $this->e($clase) ?>"><?= $this->e($boton) ?></button>
        </form>
    </details>
    <?php
};

$verde = 'bg-primary-600 hover:bg-primary-700';
$rojo = 'bg-red-600 hover:bg-red-700';
$gris = 'bg-gray-700 hover:bg-gray-800';
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $recurso['nombre'],
    'descripcion' => Formato::legible((string) $recurso['tipo']) . ' · codigo ' . (string) $recurso['codigo_interno'] . ($recurso['serial'] !== null ? ' · serial ' . $recurso['serial'] : ''),
]) ?>

<div class="mb-4 flex flex-wrap items-center gap-3">
    <?php if ($consumible): ?>
        <?= $this->include('components/badge', ['texto' => 'Consumible o lote', 'variante' => 'neutro']) ?>
    <?php else: ?>
        <?= $this->include('components/badge', ['texto' => Formato::etiquetaRecurso($estado), 'variante' => Formato::varianteRecurso($estado)]) ?>
    <?php endif; ?>
    <?php if ($recurso['vencido']): ?>
        <?= $this->include('components/badge', ['texto' => $recurso['dias_vencido'] > 0 ? 'Vencido hace ' . $recurso['dias_vencido'] . ' dias' : 'Sin devolver', 'variante' => 'error']) ?>
    <?php endif; ?>
    <?php if ($puedeGestionar): ?>
        <a href="/logistica/recursos/<?= $id ?>/editar" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-sm font-medium text-gray-700 hover:bg-gray-50">Editar datos</a>
    <?php endif; ?>
    <a href="/logistica/recursos" class="text-sm text-gray-600 hover:text-gray-900">Volver al inventario</a>
</div>

<div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
    <?php if ($consumible): ?>
        <?= $this->include('components/stat', ['titulo' => 'En bodega', 'valor' => (string) (int) $recurso['existencias'], 'detalle' => 'de ' . (int) $recurso['cantidad_total'] . ' registrados']) ?>
    <?php else: ?>
        <?= $this->include('components/stat', ['titulo' => 'Estado', 'valor' => Formato::etiquetaRecurso($estado), 'detalle' => $recurso['fuera'] ? 'Fuera de bodega' : 'Ubicacion: ' . ($recurso['ubicacion'] ?? 'sin dato')]) ?>
    <?php endif; ?>
    <?= $this->include('components/stat', ['titulo' => 'Valor estimado', 'valor' => $recurso['valor_estimado'] === null ? '—' : Formato::dinero($recurso['valor_estimado']), 'detalle' => 'Por unidad']) ?>
    <?php if ($recurso['fuera']): ?>
        <?= $this->include('components/stat', ['titulo' => 'Lo tiene', 'valor' => (string) ($recurso['ultimo_responsable'] ?? '—'), 'detalle' => $recurso['fecha_compromiso'] === null ? 'Sin fecha de devolucion' : 'Devuelve el ' . Formato::fecha((string) $recurso['fecha_compromiso'])]) ?>
    <?php endif; ?>
</div>

<?php if (!empty($recurso['notas'])): ?>
    <p class="mb-6 rounded-lg border border-gray-200 bg-white px-4 py-3 text-sm text-gray-700"><?= $this->e($recurso['notas']) ?></p>
<?php endif; ?>

<?php if ($puedeGestionar && $estado !== 'baja'): ?>
    <section class="mb-6">
        <h2 class="mb-3 text-sm font-semibold text-gray-900">Que quieres hacer</h2>
        <div class="grid gap-3 lg:grid-cols-2">
            <?php if ($consumible): ?>
                <?php $formulario('entrega_consumible', 'Entregar', 'Registrar entrega', $verde, ['cantidad', 'responsable', 'relacionados', 'obs'], 'No se puede entregar mas de lo que hay en bodega.'); ?>
                <?php $formulario('entrada', 'Registrar entrada (llegaron mas)', 'Registrar entrada', $verde, ['cantidad', 'obs']); ?>
                <?php $formulario('devolucion', 'Devolver sobrantes a bodega', 'Registrar devolucion', $gris, ['cantidad', 'obs']); ?>
                <?php $formulario('ajuste', 'Ajustar por conteo fisico', 'Aplicar ajuste', $gris, ['cantidad', 'conteo', 'obs', 'obs_obligatoria'], 'Escribe cuantas unidades hay realmente en bodega y por que cambia.'); ?>
                <?php $formulario('dano', 'Reportar dano', 'Reportar dano', $rojo, ['cantidad', 'obs', 'obs_obligatoria']); ?>
                <?php $formulario('perdida', 'Reportar perdida', 'Reportar perdida', $rojo, ['cantidad', 'obs', 'obs_obligatoria']); ?>
                <?php $formulario('baja', 'Dar de baja', 'Dar de baja', $rojo, ['cantidad', 'obs']); ?>
            <?php else: ?>
                <?php if (in_array($estado, ['disponible', 'devuelto'], true)): ?>
                    <?php $formulario('prestamo', 'Prestar o asignar', 'Registrar prestamo', $verde, ['responsable', 'compromiso', 'relacionados', 'obs'], 'Con fecha de compromiso es un prestamo; sin fecha, una asignacion para la jornada. Despues puedes imprimir el acta.'); ?>
                <?php endif; ?>
                <?php if (in_array($estado, ['prestado', 'asignado', 'no_devuelto'], true)): ?>
                    <?php $formulario('devolucion', 'Registrar devolucion', 'Registrar devolucion', $verde, ['obs']); ?>
                <?php endif; ?>
                <?php if (in_array($estado, ['prestado', 'asignado'], true)): ?>
                    <?php $formulario('no_devuelto', 'Marcar como no devuelto', 'Marcar no devuelto', $gris, ['obs']); ?>
                <?php endif; ?>
                <?php if (in_array($estado, ['danado', 'perdido', 'no_devuelto'], true)): ?>
                    <?php $formulario('entrada', 'Reingresar (reparado o encontrado)', 'Volver al inventario', $verde, ['obs']); ?>
                <?php endif; ?>
                <?php if (in_array($estado, ['disponible', 'devuelto', 'prestado', 'asignado'], true)): ?>
                    <?php $formulario('dano', 'Reportar dano', 'Reportar dano', $rojo, ['obs', 'obs_obligatoria']); ?>
                <?php endif; ?>
                <?php if (in_array($estado, ['disponible', 'devuelto', 'prestado', 'asignado', 'no_devuelto'], true)): ?>
                    <?php $formulario('perdida', 'Reportar perdida', 'Reportar perdida', $rojo, ['obs', 'obs_obligatoria']); ?>
                <?php endif; ?>
                <?php if (in_array($estado, ['disponible', 'devuelto', 'danado', 'perdido', 'no_devuelto'], true)): ?>
                    <?php $formulario('baja', 'Dar de baja', 'Dar de baja', $rojo, ['obs']); ?>
                <?php endif; ?>
            <?php endif; ?>
        </div>
    </section>
<?php endif; ?>

<section class="rounded-lg border border-gray-200 bg-white">
    <header class="border-b border-gray-200 px-5 py-4">
        <h2 class="text-sm font-semibold text-gray-900">Historial</h2>
    </header>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                <tr>
                    <th class="px-4 py-2 text-left">Fecha</th>
                    <th class="px-4 py-2 text-left">Movimiento</th>
                    <th class="px-4 py-2 text-right">Cant.</th>
                    <th class="px-4 py-2 text-left">Responsable</th>
                    <th class="px-4 py-2 text-left">Relacionado</th>
                    <th class="px-4 py-2 text-left">Detalle</th>
                    <th class="px-4 py-2 text-left">Acta</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
                <?php foreach ($recurso['movimientos'] as $m): ?>
                    <?php
                    $rel = array_filter([
                        $m['puesto_nombre'] !== null ? 'Puesto: ' . $m['puesto_nombre'] : null,
                        $m['testigo_nombre'] !== null && trim((string) $m['testigo_nombre']) !== '' ? 'Testigo: ' . $m['testigo_nombre'] : null,
                        $m['ruta_nombre'] !== null ? 'Ruta: ' . $m['ruta_nombre'] : null,
                        $m['evento_titulo'] !== null ? 'Evento: ' . $m['evento_titulo'] : null,
                    ]);
                    ?>
                    <tr>
                        <td class="whitespace-nowrap px-4 py-2"><?= $this->e(Formato::fecha((string) $m['created_at'])) ?> <span class="text-xs text-gray-500"><?= $this->e(substr((string) $m['created_at'], 11, 5)) ?></span></td>
                        <td class="px-4 py-2 font-medium text-gray-900"><?= $this->e(RecursoService::ETIQUETAS_MOVIMIENTO[(string) $m['tipo']] ?? $m['tipo']) ?></td>
                        <td class="px-4 py-2 text-right"><?= (int) $m['cantidad'] ?></td>
                        <td class="px-4 py-2"><?= $this->e($m['responsable_nombre'] ?? '—') ?><?= $m['responsable_telefono'] !== null ? '<br><span class="text-xs text-gray-500">' . $this->e($m['responsable_telefono']) . '</span>' : '' ?></td>
                        <td class="px-4 py-2 text-xs text-gray-600"><?= $rel === [] ? '—' : $this->e(implode(' · ', $rel)) ?></td>
                        <td class="px-4 py-2 text-xs text-gray-600">
                            <?php if ($m['fecha_compromiso_devolucion'] !== null): ?>Devolver el <?= $this->e(Formato::fecha((string) $m['fecha_compromiso_devolucion'])) ?>. <?php endif; ?>
                            <?= $this->e($m['observaciones'] ?? '') ?>
                            <span class="block text-gray-400">Registro: <?= $this->e(trim((string) $m['registrado_por_nombre']) ?: '—') ?></span>
                        </td>
                        <td class="px-4 py-2">
                            <?php if (in_array((string) $m['tipo'], ['prestamo', 'entrega_consumible', 'devolucion'], true)): ?>
                                <a href="/logistica/recursos/movimientos/<?= (int) $m['id'] ?>/acta" target="_blank" rel="noopener" class="text-sm font-medium text-primary-700 hover:underline">Acta</a>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>
<?php $this->endSection(); ?>
