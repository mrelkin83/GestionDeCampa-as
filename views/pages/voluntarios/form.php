<?php
/**
 * Formulario de voluntario (alta y edicion). La autorizacion del tratamiento de datos es obligatoria para crear.
 *
 * @var App\Core\View $this
 * @var App\Models\Voluntario|null $voluntario
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $usuarios
 * @var list<array{valor: string, texto: string}> $medios
 */

use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$editando = $voluntario !== null;
$accion = $editando ? '/voluntarios/' . $voluntario->getKey() : '/voluntarios';
$v = static fn (string $campo) => $voluntario?->getAttribute($campo) ?? '';
$marcadas = isset($old['habilidades']) ? (array) $old['habilidades'] : ($editando ? BrigadasSupport::habilidadesLista((string) $voluntario->getAttribute('habilidades')) : []);
?>
<?= $this->include('components/encabezado', [
    'titulo' => $editando ? 'Editar voluntario' : 'Nuevo voluntario',
    'descripcion' => 'El documento no se puede repetir dentro de la campaña. Pide solo los datos que necesites para coordinar el trabajo.',
]) ?>

<form method="post" action="<?= $this->e($accion) ?>" class="max-w-3xl space-y-6">
    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
    <?php if (!$editando && !empty($old['votante_id'])): ?><input type="hidden" name="votante_id" value="<?= (int) $old['votante_id'] ?>"><?php endif; ?>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <div class="grid gap-4 sm:grid-cols-2">
            <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre completo', 'requerido' => true, 'old' => $old, 'errores' => $errores, 'valor' => $v('nombre'), 'ancho' => 'sm:col-span-2']) ?>
            <?= $this->include('components/campo', ['nombre' => 'documento', 'etiqueta' => 'Documento', 'old' => $old, 'errores' => $errores, 'valor' => $v('documento')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'telefono', 'etiqueta' => 'Teléfono', 'old' => $old, 'errores' => $errores, 'valor' => $v('telefono')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'correo', 'etiqueta' => 'Correo', 'tipo' => 'email', 'old' => $old, 'errores' => $errores, 'valor' => $v('correo')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'barrio', 'etiqueta' => 'Barrio o vereda', 'old' => $old, 'errores' => $errores, 'valor' => $v('barrio')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'municipio_id', 'etiqueta' => 'Municipio', 'tipo' => 'select', 'vacio' => 'Sin municipio', 'opciones' => $municipios, 'old' => $old, 'errores' => $errores, 'valor' => $v('municipio_id')]) ?>
            <?= $this->include('components/campo', ['nombre' => 'user_id', 'etiqueta' => 'Usuario de la plataforma (opcional)', 'tipo' => 'select', 'vacio' => 'Sin usuario', 'opciones' => $usuarios, 'old' => $old, 'errores' => $errores, 'valor' => $v('user_id'), 'ayuda' => 'Para que un brigadista vea Mi brigada, su usuario debe estar enlazado a su ficha.']) ?>
            <?= $this->include('components/campo', ['nombre' => 'disponibilidad', 'etiqueta' => 'Disponibilidad', 'old' => $old, 'errores' => $errores, 'valor' => $v('disponibilidad'), 'ancho' => 'sm:col-span-2', 'ayuda' => 'Por ejemplo: fines de semana, tardes.']) ?>
        </div>

        <fieldset class="mt-4">
            <legend class="block text-sm font-medium text-gray-700">Habilidades</legend>
            <div class="mt-2 grid grid-cols-2 gap-2 sm:grid-cols-4">
                <?php foreach (BrigadasSupport::HABILIDADES as $clave => $etiqueta): ?>
                    <label class="flex items-center gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="habilidades[]" value="<?= $this->e($clave) ?>" <?= in_array($clave, $marcadas, true) ? 'checked' : '' ?>
                               class="h-4 w-4 rounded border-gray-300 text-primary-600">
                        <?= $this->e($etiqueta) ?>
                    </label>
                <?php endforeach; ?>
            </div>
        </fieldset>

        <div class="mt-4">
            <?= $this->include('components/campo', ['nombre' => 'notas', 'etiqueta' => 'Notas', 'tipo' => 'textarea', 'old' => $old, 'errores' => $errores, 'valor' => $v('notas')]) ?>
        </div>
    </section>

    <section class="rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="text-sm font-semibold text-gray-900">Autorización de datos (Ley 1581)</h2>
        <?php if ($editando): ?>
            <p class="mt-2 text-sm text-gray-700">
                Autorizó el <?= $this->e(substr((string) $voluntario->getAttribute('consentimiento_fecha'), 0, 10)) ?>
                por <?= $this->e(str_replace('_', ' ', (string) $voluntario->getAttribute('consentimiento_medio'))) ?>.
            </p>
        <?php else: ?>
            <p class="mt-1 text-xs text-gray-500">No se guarda a nadie sin su autorización. Registra cuándo y por qué medio la dio.</p>
            <div class="mt-3 grid gap-4 sm:grid-cols-2">
                <div class="sm:col-span-2">
                    <label class="flex items-start gap-2 text-sm text-gray-700">
                        <input type="checkbox" name="autoriza_datos" value="1" <?= isset($old['autoriza_datos']) ? 'checked' : '' ?> required
                               class="mt-0.5 h-4 w-4 rounded border-gray-300 text-primary-600">
                        <span>La persona autorizó el tratamiento de sus datos para coordinar su trabajo en la campaña. <span class="text-red-500">*</span></span>
                    </label>
                    <?php foreach (($errores['autoriza_datos'] ?? []) as $error): ?>
                        <p class="mt-1 text-xs text-red-600"><?= $this->e($error) ?></p>
                    <?php endforeach; ?>
                </div>
                <?= $this->include('components/campo', ['nombre' => 'consentimiento_medio', 'etiqueta' => 'Medio de la autorización', 'tipo' => 'select', 'requerido' => true, 'opciones' => $medios, 'old' => $old, 'errores' => $errores, 'valor' => 'verbal_registrado']) ?>
                <?= $this->include('components/campo', ['nombre' => 'consentimiento_fecha', 'etiqueta' => 'Fecha de la autorización', 'tipo' => 'date', 'old' => $old, 'errores' => $errores, 'valor' => '', 'ayuda' => 'Si la dejas vacía se usa hoy.']) ?>
            </div>
        <?php endif; ?>
    </section>

    <div class="flex items-center gap-3">
        <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-primary-700">
            <?= $editando ? 'Guardar cambios' : 'Crear voluntario' ?>
        </button>
        <a href="<?= $editando ? '/voluntarios/' . (int) $voluntario->getKey() : '/voluntarios' ?>" class="text-sm text-gray-600 hover:text-gray-900">Cancelar</a>
    </div>
</form>
<?php $this->endSection(); ?>
