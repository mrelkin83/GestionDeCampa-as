<?php
/**
 * Formulario de votante. Sirve para crear y para editar: al editar, los
 * campos de identidad quedan en solo lectura, porque ese cambio no pasa
 * por este formulario.
 *
 * @var App\Core\View $this
 * @var App\Models\Votante|null $votante
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<string> $intenciones
 * @var array<string, mixed> $old
 * @var array<string, list<string>> $errores
 */

$this->extend('layouts/app');
$this->section('content');

$editando = $votante !== null;
$accion = $editando ? '/votantes/' . $votante->getKey() : '/votantes';

/** Valor actual del campo: lo recordado, lo guardado, o vacio. */
$valor = static fn (string $campo) => $votante?->getAttribute($campo) ?? '';

$opcionesIntencion = array_map(static fn (string $v): array => [
    'valor' => $v,
    'texto' => match ($v) {
        'a_favor' => 'A favor',
        'en_contra' => 'En contra',
        'indeciso' => 'Indeciso',
        default => 'Sin definir',
    },
], $intenciones);

$sensiblesOk = $votante !== null && (int) $votante->getAttribute('consentimiento_sensibles') === 1;
$aceptaOk = $votante !== null && (int) $votante->getAttribute('acepta_comunicaciones') === 1;
$marcaAcepta = isset($old['acepta_comunicaciones']) || (!$old && $aceptaOk);
$marcaSensibles = isset($old['consentimiento_sensibles']) || (!$old && $sensiblesOk);
$opcionesMedio = array_map(static fn (string $m): array => [
    'valor' => $m,
    'texto' => ucfirst(str_replace('_', ' ', $m)),
], App\Services\ConsentimientoService::MEDIOS);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar votante' : 'Nuevo votante',
    'descripcion' => $editando
        ? 'Los datos de identidad y la verificacion no se cambian desde aqui.'
        : 'El documento es unico dentro de la campana.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

    <?php if (!$editando): ?>
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Identidad</h2>
            <div class="grid gap-4 sm:grid-cols-3">
                <?= $this->include('components/campo', [
                    'nombre' => 'tipo_documento', 'etiqueta' => 'Tipo', 'tipo' => 'select',
                    'requerido' => true, 'old' => $old, 'errores' => $errores,
                    'opciones' => [
                        ['valor' => 'CC', 'texto' => 'Cedula de ciudadania'],
                        ['valor' => 'CE', 'texto' => 'Cedula de extranjeria'],
                        ['valor' => 'TI', 'texto' => 'Tarjeta de identidad'],
                        ['valor' => 'PA', 'texto' => 'Pasaporte'],
                    ],
                ]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'documento', 'etiqueta' => 'Numero de documento',
                    'requerido' => true, 'old' => $old, 'errores' => $errores, 'ancho' => 'sm:col-span-2',
                ]) ?>
            </div>
        </section>
    <?php endif; ?>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Nombre</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'primer_nombre', 'etiqueta' => 'Primer nombre', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $valor('primer_nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'segundo_nombre', 'etiqueta' => 'Segundo nombre', 'old' => $old, 'errores' => $errores, 'valor' => $valor('segundo_nombre')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'primer_apellido', 'etiqueta' => 'Primer apellido', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $valor('primer_apellido')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'segundo_apellido', 'etiqueta' => 'Segundo apellido', 'old' => $old, 'errores' => $errores, 'valor' => $valor('segundo_apellido')]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Contacto y ubicacion</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'celular', 'etiqueta' => 'Celular', 'old' => $old, 'errores' => $errores, 'valor' => $valor('celular')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'telefono', 'etiqueta' => 'Telefono fijo', 'old' => $old, 'errores' => $errores, 'valor' => $valor('telefono')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'email', 'etiqueta' => 'Correo', 'tipo' => 'email', 'old' => $old, 'errores' => $errores, 'valor' => $valor('email')]) ?>
            <?= $this->include('components/campo', [
                'nombre' => 'municipio_id', 'etiqueta' => 'Municipio', 'tipo' => 'select',
                'vacio' => 'Sin especificar', 'opciones' => $municipios,
                'old' => $old, 'errores' => $errores, 'valor' => $valor('municipio_id'),
            ]) ?>
            <?= $this->include('components/campo', ['nombre' => 'direccion', 'etiqueta' => 'Direccion', 'old' => $old, 'errores' => $errores, 'valor' => $valor('direccion')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'barrio', 'etiqueta' => 'Barrio', 'old' => $old, 'errores' => $errores, 'valor' => $valor('barrio')]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-1 text-sm font-semibold text-gray-900">Autorizacion del titular (Ley 1581 de 2012)</h2>
        <p class="mb-4 text-xs text-gray-500">
            Sin autorizacion previa no se le envian mensajes. La intencion de voto es un dato sensible:
            solo se guarda si el titular lo autoriza de forma explicita.
        </p>
        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="acepta_comunicaciones" value="1"
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600" <?= $marcaAcepta ? 'checked' : '' ?>>
                    El titular autorizo recibir comunicaciones (SMS, WhatsApp, correo)
                </label>
                <?php foreach (($errores['acepta_comunicaciones'] ?? []) as $error): ?>
                    <p class="mt-1 text-xs text-red-600"><?= $this->e($error) ?></p>
                <?php endforeach; ?>
            </div>
            <?= $this->include('components/campo', [
                'nombre' => 'consentimiento_medio', 'etiqueta' => 'Medio de la autorizacion', 'tipo' => 'select',
                'vacio' => 'Seleccione', 'opciones' => $opcionesMedio,
                'old' => $old, 'errores' => $errores, 'valor' => $votante?->getAttribute('consentimiento_medio') ?? '',
                'ayuda' => 'Obligatorio al autorizar por primera vez.',
            ]) ?>
            <div class="sm:col-span-2">
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="consentimiento_sensibles" value="1"
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600" <?= $marcaSensibles ? 'checked' : '' ?>>
                    El titular autorizo de forma explicita el tratamiento de datos sensibles (opinion politica)
                </label>
            </div>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Perfil politico</h2>
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', [
                'nombre' => 'intencion_voto', 'etiqueta' => 'Intencion de voto', 'tipo' => 'select',
                'vacio' => 'Sin definir', 'opciones' => $opcionesIntencion,
                'old' => $old, 'errores' => $errores, 'valor' => $valor('intencion_voto'),
                'deshabilitado' => !$sensiblesOk,
                'ayuda' => $sensiblesOk ? null : 'Deshabilitado: el titular aun no autoriza datos sensibles. Marque la autorizacion de arriba, guarde, y despues podra registrar la intencion de voto.',
            ]) ?>
            <?php if (!$editando): ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'genero', 'etiqueta' => 'Genero', 'tipo' => 'select', 'vacio' => 'Sin especificar',
                    'opciones' => [
                        ['valor' => 'F', 'texto' => 'Femenino'],
                        ['valor' => 'M', 'texto' => 'Masculino'],
                        ['valor' => 'O', 'texto' => 'Otro'],
                    ],
                    'old' => $old, 'errores' => $errores,
                ]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'fecha_nacimiento', 'etiqueta' => 'Fecha de nacimiento', 'tipo' => 'date',
                    'old' => $old, 'errores' => $errores,
                ]) ?>
            <?php endif; ?>
            <?= $this->include('components/campo', [
                'nombre' => 'observaciones', 'etiqueta' => 'Observaciones', 'tipo' => 'textarea',
                'old' => $old, 'errores' => $errores, 'valor' => $valor('observaciones'), 'ancho' => 'sm:col-span-2',
            ]) ?>
        </div>
    </section>

    <?php if ($editando && isset($transporte)): ?>
        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-1 text-sm font-semibold text-gray-900">Transporte el dia de las elecciones</h2>
            <p class="mb-4 text-xs text-gray-500">
                Es un servicio logistico: no depende de por quien piense votar la persona. Solo se registra si necesita que la lleven.
            </p>
            <input type="hidden" name="_transporte_form" value="1">
            <?php $necesita = isset($old['_transporte_form']) ? isset($old['necesita_transporte']) : (int) $votante->getAttribute('necesita_transporte') === 1; ?>
            <div class="grid gap-4 sm:grid-cols-2">
                <label class="flex items-start gap-2 text-sm text-gray-700">
                    <input type="checkbox" name="necesita_transporte" value="1" <?= $necesita ? 'checked' : '' ?>
                           <?= $transporte['puedeEditar'] ? '' : 'disabled' ?>
                           class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600">
                    Necesita transporte para ir a votar
                </label>
                <?= $this->include('components/campo', [
                    'nombre' => 'punto_encuentro_id', 'etiqueta' => 'Punto de encuentro', 'tipo' => 'select',
                    'vacio' => 'Sin definir', 'opciones' => $transporte['puntos'],
                    'old' => $old, 'errores' => $errores, 'valor' => $votante->getAttribute('punto_encuentro_id') ?? '',
                    'deshabilitado' => !$transporte['puedeEditar'],
                    'ayuda' => $transporte['puedeEditar'] ? null : 'Tu rol no puede modificar el transporte.',
                ]) ?>
            </div>
        </section>
    <?php endif; ?>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            <?= $editando ? 'Guardar cambios' : 'Registrar votante' ?>
        </button>
        <a href="<?= $editando ? '/votantes/' . $votante->getKey() : '/votantes' ?>"
           class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
