<?php
/**
 * Ficha del votante con su historial de contactos.
 *
 * @var App\Core\View $this
 * @var App\Models\Votante $votante
 * @var list<App\Models\Contacto> $contactos
 */

$this->extend('layouts/app');
$this->section('content');

$municipio = $votante->municipio;
$departamento = $municipio?->departamento;
$puesto = $votante->puestoVotacion;

$datos = [
    'Documento' => $votante->getAttribute('tipo_documento') . ' ' . $votante->getAttribute('documento'),
    'Celular' => $votante->getAttribute('celular') ?: '—',
    'Telefono' => $votante->getAttribute('telefono') ?: '—',
    'Correo' => $votante->getAttribute('email') ?: '—',
    'Direccion' => $votante->getAttribute('direccion') ?: '—',
    'Barrio' => $votante->getAttribute('barrio') ?: '—',
    'Municipio' => $municipio?->getAttribute('nombre') ?: '—',
    'Departamento' => $departamento?->getAttribute('nombre') ?: '—',
    'Puesto de votacion' => $puesto?->getAttribute('nombre') ?: '—',
    'Comunicaciones (Ley 1581)' => (int) $votante->getAttribute('acepta_comunicaciones') === 1
        ? 'Autorizadas' . ($votante->getAttribute('consentimiento_medio') ? ' (' . $votante->getAttribute('consentimiento_medio') . ')' : '')
        : 'Sin autorizacion: no recibe mensajes'
            . ($votante->getAttribute('consentimiento_revocado_fecha') ? ' (revocada)' : ''),
    'Datos sensibles' => (int) $votante->getAttribute('consentimiento_sensibles') === 1 ? 'Autorizados' : 'Sin autorizacion',
];

// Movilizacion del dia D (solo para quien tiene permiso): participacion, nunca por quien voto.
if (!empty($participacion)) {
    $datos['Participacion (dia D)'] = $participacion['ya_voto']
        ? 'Ya voto' . ($participacion['fecha'] ? ' el ' . substr((string) $participacion['fecha'], 8, 2) . '/' . substr((string) $participacion['fecha'], 5, 2) . '/' . substr((string) $participacion['fecha'], 0, 4) . ' ' . substr((string) $participacion['fecha'], 11, 5) : '')
            . ($participacion['por'] !== '' ? ', marcado por ' . $participacion['por'] : '')
        : 'Aun no se ha marcado que haya votado';
    $datos['Necesita transporte'] = $participacion['necesita_transporte'] ? 'Si' : 'No';
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $votante->getAttribute('nombre_completo'),
    'descripcion' => 'Ficha del votante e historial de contactos.',
    'accionHref' => '/votantes/' . $votante->getKey() . '/editar',
    'accionTexto' => 'Editar',
]) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white lg:col-span-2">
        <header class="border-b border-gray-200 px-5 py-4">
            <h2 class="text-sm font-semibold text-gray-900">Datos</h2>
        </header>
        <dl class="grid gap-4 p-5 sm:grid-cols-2">
            <?php foreach ($datos as $etiqueta => $valorDato): ?>
                <div>
                    <dt class="text-xs uppercase tracking-wide text-gray-500"><?= $this->e($etiqueta) ?></dt>
                    <dd class="mt-0.5 text-sm text-gray-900"><?= $this->e($valorDato) ?></dd>
                </div>
            <?php endforeach; ?>
        </dl>
    </section>

    <aside class="space-y-4">
        <?= $this->include('components/stat', [
            'titulo' => 'Contactos registrados',
            'valor' => (string) $votante->getAttribute('numero_contactos'),
            'detalle' => $votante->getAttribute('ultimo_contacto') === null
                ? 'Sin contactos todavia'
                : 'Ultimo: ' . $votante->getAttribute('ultimo_contacto')->format('d/m/Y'),
            'icono' => 'mensaje',
        ]) ?>

        <?php if (!empty($voluntario)): ?>
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-2 text-sm font-semibold text-gray-900">Voluntariado</h2>
                <?php if ($voluntario['id'] !== null): ?>
                    <p class="text-sm text-gray-700">Esta persona ya es voluntaria.</p>
                    <a href="/voluntarios/<?= (int) $voluntario['id'] ?>" class="mt-2 inline-block text-sm font-medium text-primary-700 hover:underline">Ver su ficha de voluntario</a>
                <?php elseif ($voluntario['puede_crear']): ?>
                    <form method="post" action="/voluntarios/desde-votante/<?= (int) $votante->getKey() ?>">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <p class="mb-3 text-xs text-gray-500">Crea su ficha de voluntario con un clic. Hereda la autorización de datos que ya dio.</p>
                        <button type="submit" class="w-full rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">
                            <?= (int) $votante->getAttribute('es_lider') === 1 ? 'Crear ficha de voluntario desde este líder' : 'Crear ficha de voluntario' ?>
                        </button>
                    </form>
                <?php else: ?>
                    <p class="text-sm text-gray-500">Todavía no es voluntaria.</p>
                <?php endif; ?>
            </section>
        <?php endif; ?>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-3 text-sm font-semibold text-gray-900">Registrar contacto</h2>
            <form method="post" action="/votantes/<?= (int) $votante->getKey() ?>/contacto" class="space-y-3">
                <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

                <?= $this->include('components/campo', [
                    'nombre' => 'tipo', 'etiqueta' => 'Medio', 'tipo' => 'select', 'requerido' => true,
                    'old' => $old, 'errores' => $errores,
                    'opciones' => [
                        ['valor' => 'llamada', 'texto' => 'Llamada'],
                        ['valor' => 'whatsapp', 'texto' => 'WhatsApp'],
                        ['valor' => 'sms', 'texto' => 'SMS'],
                        ['valor' => 'email', 'texto' => 'Correo'],
                        ['valor' => 'visita', 'texto' => 'Visita'],
                        ['valor' => 'evento', 'texto' => 'Evento'],
                    ],
                ]) ?>

                <?= $this->include('components/campo', [
                    'nombre' => 'resultado', 'etiqueta' => 'Resultado', 'tipo' => 'select', 'requerido' => true,
                    'old' => $old, 'errores' => $errores,
                    'opciones' => [
                        ['valor' => 'exitoso', 'texto' => 'Exitoso'],
                        ['valor' => 'sin_respuesta', 'texto' => 'Sin respuesta'],
                        ['valor' => 'rechazado', 'texto' => 'Rechazado'],
                        ['valor' => 'pendiente', 'texto' => 'Pendiente'],
                    ],
                ]) ?>

                <?= $this->include('components/campo', [
                    'nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'filas' => 2,
                    'old' => $old, 'errores' => $errores,
                ]) ?>

                <button type="submit" class="w-full rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">
                    Registrar
                </button>
            </form>
        </section>
    </aside>
</div>

<section class="mt-6 rounded-lg border border-gray-200 bg-white">
    <header class="border-b border-gray-200 px-5 py-4">
        <h2 class="text-sm font-semibold text-gray-900">Historial de contactos</h2>
    </header>
    <?php if ($contactos === []): ?>
        <p class="px-5 py-8 text-center text-sm text-gray-500">Todavia no se ha registrado ningun contacto.</p>
    <?php else: ?>
        <ul class="divide-y divide-gray-100">
            <?php foreach ($contactos as $contacto): ?>
                <li class="px-5 py-3">
                    <div class="flex items-center justify-between gap-3">
                        <span class="text-sm font-medium text-gray-900">
                            <?= $this->e(ucfirst(str_replace('_', ' ', (string) $contacto->getAttribute('tipo')))) ?>
                        </span>
                        <span class="flex items-center gap-2">
                            <?= $this->include('components/badge', [
                                'texto' => ucfirst(str_replace('_', ' ', (string) $contacto->getAttribute('resultado'))),
                                'variante' => match ((string) $contacto->getAttribute('resultado')) {
                                    'exitoso' => 'exito',
                                    'rechazado' => 'error',
                                    'sin_respuesta' => 'aviso',
                                    default => 'neutro',
                                },
                            ]) ?>
                            <span class="text-xs text-gray-500">
                                <?= $this->e($contacto->getAttribute('created_at')?->format('d/m/Y H:i') ?? '') ?>
                            </span>
                        </span>
                    </div>
                    <?php if ($contacto->getAttribute('notas')): ?>
                        <p class="mt-1 text-sm text-gray-600"><?= $this->e($contacto->getAttribute('notas')) ?></p>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>
</section>
<?php $this->endSection(); ?>
