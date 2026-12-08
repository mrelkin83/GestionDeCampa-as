<?php
/**
 * Ficha del voluntario: datos, equipos, enlace a su ficha de votante y a su registro de conductor.
 *
 * @var App\Core\View $this
 * @var App\Models\Voluntario $voluntario
 * @var list<array<string, mixed>> $equipos
 * @var App\Models\Conductor|null $conductor
 * @var int|null $votanteId
 * @var string|null $municipio
 * @var bool $puedeGestionar
 * @var bool $puedeLogistica
 */

use App\Controllers\Web\LogisticaWebController as L;
use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$id = (int) $voluntario->getKey();
$activo = (string) $voluntario->getAttribute('estado') === 'activo';
$habilidades = BrigadasSupport::habilidadesLista((string) $voluntario->getAttribute('habilidades'));

$datos = [
    'Documento' => $voluntario->getAttribute('documento') ?: '—',
    'Teléfono' => $voluntario->getAttribute('telefono') ?: '—',
    'Correo' => $voluntario->getAttribute('correo') ?: '—',
    'Barrio o vereda' => $voluntario->getAttribute('barrio') ?: '—',
    'Municipio' => $municipio ?: '—',
    'Habilidades' => BrigadasSupport::etiquetaHabilidades((string) $voluntario->getAttribute('habilidades')),
    'Disponibilidad' => $voluntario->getAttribute('disponibilidad') ?: '—',
    'Autorización de datos' => L::fechaCorta((string) $voluntario->getAttribute('consentimiento_fecha')) . ' por ' . str_replace('_', ' ', (string) $voluntario->getAttribute('consentimiento_medio')),
];
?>
<?= $this->include('components/encabezado', array_filter([
    'titulo' => (string) $voluntario->getAttribute('nombre'),
    'descripcion' => $activo ? 'Voluntario activo.' : 'Voluntario inactivo: no aparece en los selectores.',
    'accionHref' => $puedeGestionar ? '/voluntarios/' . $id . '/editar' : null,
    'accionTexto' => 'Editar',
])) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
        <header class="border-b border-gray-200 px-5 py-4"><h2 class="text-sm font-semibold text-gray-900">Datos</h2></header>
        <dl class="grid gap-4 p-5 sm:grid-cols-2">
            <?php foreach ($datos as $etiqueta => $valor): ?>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-gray-500"><?= $this->e($etiqueta) ?></dt>
                    <dd class="mt-0.5 text-sm text-gray-900"><?= $this->e($valor) ?></dd>
                </div>
            <?php endforeach; ?>
            <?php if ($voluntario->getAttribute('notas')): ?>
                <div class="sm:col-span-2">
                    <dt class="text-xs uppercase tracking-wide text-gray-500">Notas</dt>
                    <dd class="mt-0.5 whitespace-pre-line text-sm text-gray-900"><?= $this->e($voluntario->getAttribute('notas')) ?></dd>
                </div>
            <?php endif; ?>
        </dl>
    </section>

    <aside class="space-y-4">
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="text-sm font-semibold text-gray-900">Equipos</h2>
            <?php if ($equipos === []): ?>
                <p class="mt-2 text-sm text-gray-500">Todavía no está en ningún equipo.</p>
            <?php else: ?>
                <ul class="mt-2 space-y-2 text-sm">
                    <?php foreach ($equipos as $e): ?>
                        <li>
                            <a href="/equipos/<?= (int) $e['id'] ?>" class="font-medium text-primary-700 hover:underline"><?= $this->e($e['nombre']) ?></a>
                            <span class="block text-xs text-gray-500">
                                <?= $this->e($e['rol_en_equipo'] ?: BrigadasSupport::TIPOS_EQUIPO[$e['tipo']] ?? '') ?>
                                <?= $e['hasta'] !== null && (string) $e['hasta'] <= \App\Core\Dates::today() ? ' · salió el ' . $this->e(L::fechaCorta((string) $e['hasta'])) : '' ?>
                            </span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            <?php endif; ?>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="text-sm font-semibold text-gray-900">Enlaces</h2>
            <ul class="mt-2 space-y-2 text-sm">
                <li>
                    <?php if ($votanteId !== null): ?>
                        <a href="/votantes/<?= (int) $votanteId ?>" class="text-primary-700 hover:underline">Ver su ficha de votante</a>
                    <?php elseif ($voluntario->getAttribute('votante_id') !== null): ?>
                        <span class="text-gray-500">Tiene ficha de votante (necesitas permiso del CRM para verla).</span>
                    <?php else: ?>
                        <span class="text-gray-500">Sin ficha de votante enlazada.</span>
                    <?php endif; ?>
                </li>
                <li>
                    <?php if ($conductor !== null): ?>
                        <?= $puedeLogistica
                            ? '<a href="/logistica/conductores/' . (int) $conductor->getKey() . '/editar" class="text-primary-700 hover:underline">Conductor en Logística</a>'
                            : '<span class="text-gray-700">Registrado como conductor en Logística.</span>' ?>
                    <?php else: ?>
                        <span class="text-gray-500">No está como conductor en Logística.</span>
                    <?php endif; ?>
                </li>
            </ul>
            <?php if ($puedeGestionar && $puedeLogistica && $conductor === null): ?>
                <form method="post" action="/voluntarios/<?= $id ?>/conductor" class="mt-3">
                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                    <button type="submit" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Vincular como conductor</button>
                    <p class="mt-1 text-xs text-gray-500">Crea el conductor en Logística con su documento (si ya existe, lo enlaza sin duplicar).</p>
                </form>
            <?php endif; ?>
        </section>

        <?php if ($puedeGestionar): ?>
            <form method="post" action="/voluntarios/<?= $id ?>/estado"<?= $activo ? ' data-confirmar="' . $this->e('¿Dar de baja a este voluntario? No se borra: queda inactivo y se puede reactivar.') . '"' : '' ?>>
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                <input type="hidden" name="estado" value="<?= $activo ? 'inactivo' : 'activo' ?>">
                <button type="submit" class="w-full rounded-lg border px-4 py-2 text-sm font-medium <?= $activo ? 'border-red-300 text-red-700 hover:bg-red-50' : 'border-green-300 text-green-700 hover:bg-green-50' ?>">
                    <?= $activo ? 'Dar de baja' : 'Reactivar' ?>
                </button>
            </form>
        <?php endif; ?>
    </aside>
</div>
<?php $this->endSection(); ?>
