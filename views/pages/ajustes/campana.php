<?php
/**
 * Datos de la campana activa.
 *
 * @var App\Core\View $this
 * @var App\Models\Campana|null $editable
 * @var array<string, string> $contacto
 * @var list<App\Models\CargoElectoral> $cargos
 * @var list<App\Models\Departamento> $departamentos
 * @var list<array<string, mixed>> $municipios
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Campana',
    'descripcion' => 'Datos generales de la campana activa. Los topes de gasto y donacion se definen en Finanzas > Topes.',
]) ?>

<?php if ($editable === null): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Sin campana', 'texto' => 'No tienes una campana activa para editar.']) ?>
<?php else: ?>
    <?php
    $v = static fn (string $campo): mixed => $editable->getAttribute($campo);
    $f = static function (string $campo) use ($editable): string {
        $valor = $editable->getAttribute($campo);

        return $valor instanceof DateTimeInterface ? $valor->format('Y-m-d') : (string) ($valor ?? '');
    };
    $entrada = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500';
    $actualMpio = (string) ($old['municipio_id'] ?? $v('municipio_id') ?? '');
    $actualDepto = (string) ($old['departamento_id'] ?? $v('departamento_id') ?? '');
    $porDepto = [];

    foreach ($municipios as $m) {
        $porDepto[(int) $m['departamento_id']][] = $m;
    }
    ?>
    <form method="post" action="/ajustes/campana" class="max-w-4xl space-y-6">
        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Identidad</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= $this->include('components/campo', ['nombre' => 'nombre', 'etiqueta' => 'Nombre de la campana', 'requerido' => true, 'valor' => $v('nombre'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'candidato_nombre', 'etiqueta' => 'Candidato o candidata', 'requerido' => true, 'valor' => $v('candidato_nombre'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'candidato_documento', 'etiqueta' => 'Documento del candidato', 'valor' => $v('candidato_documento'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'partido_politico', 'etiqueta' => 'Partido o movimiento', 'valor' => $v('partido_politico'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'coalicion', 'etiqueta' => 'Coalicion', 'valor' => $v('coalicion'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'slogan', 'etiqueta' => 'Lema', 'valor' => $v('slogan'), 'old' => $old, 'errores' => $errores]) ?>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Eleccion</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= $this->include('components/campo', [
                    'nombre' => 'cargo_electoral_id', 'etiqueta' => 'Cargo al que aspira', 'tipo' => 'select', 'requerido' => true,
                    'valor' => $v('cargo_electoral_id'), 'old' => $old, 'errores' => $errores,
                    'opciones' => array_map(static fn ($c): array => ['valor' => (string) $c->getKey(), 'texto' => (string) $c->getAttribute('nombre')], $cargos),
                ]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'tipo_eleccion', 'etiqueta' => 'Tipo de elección', 'ayuda' => 'La segunda vuelta solo aplica a la Alcaldía Mayor de Bogotá.', 'tipo' => 'select', 'requerido' => true, 'valor' => $v('tipo_eleccion'), 'old' => $old, 'errores' => $errores,
                    'opciones' => [['valor' => 'primera_vuelta', 'texto' => 'Primera vuelta'], ['valor' => 'segunda_vuelta', 'texto' => 'Segunda vuelta'], ['valor' => 'consulta', 'texto' => 'Consulta']],
                ]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'departamento_id', 'etiqueta' => 'Departamento', 'tipo' => 'select', 'vacio' => 'Sin departamento', 'valor' => $v('departamento_id'), 'old' => $old, 'errores' => $errores,
                    'opciones' => array_map(static fn ($d): array => ['valor' => (string) $d->getKey(), 'texto' => (string) $d->getAttribute('nombre')], $departamentos),
                ]) ?>
                <div>
                    <label for="municipio_id" class="block text-sm font-medium text-gray-700">Municipio</label>
                    <select id="municipio_id" name="municipio_id" class="<?= $entrada ?>">
                        <option value="">Sin municipio</option>
                        <?php foreach ($departamentos as $d): ?>
                            <?php if (!isset($porDepto[(int) $d->getKey()])): continue; endif; ?>
                            <optgroup label="<?= $this->e($d->getAttribute('nombre')) ?>">
                                <?php foreach ($porDepto[(int) $d->getKey()] as $m): ?>
                                    <option value="<?= (int) $m['id'] ?>" <?= $actualMpio === (string) $m['id'] ? 'selected' : '' ?>><?= $this->e($m['nombre']) ?></option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endforeach; ?>
                    </select>
                    <?php foreach (($errores['municipio_id'] ?? []) as $error): ?><p class="mt-1 text-xs text-red-600"><?= $this->e($error) ?></p><?php endforeach; ?>
                    <p class="mt-1 text-xs text-gray-500">Debe pertenecer al departamento elegido.</p>
                </div>
                <?= $this->include('components/campo', ['nombre' => 'fecha_eleccion', 'etiqueta' => 'Fecha de la eleccion', 'tipo' => 'date', 'requerido' => true, 'valor' => $f('fecha_eleccion'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'estado', 'etiqueta' => 'Estado de la campana', 'tipo' => 'select', 'requerido' => true, 'valor' => $v('estado'), 'old' => $old, 'errores' => $errores,
                    'opciones' => [['valor' => 'planificacion', 'texto' => 'En planificacion'], ['valor' => 'activa', 'texto' => 'Activa'], ['valor' => 'finalizada', 'texto' => 'Finalizada'], ['valor' => 'suspendida', 'texto' => 'Suspendida']],
                ]) ?>
                <?= $this->include('components/campo', ['nombre' => 'fecha_inicio', 'etiqueta' => 'Inicio de la campana', 'tipo' => 'date', 'valor' => $f('fecha_inicio'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'fecha_fin', 'etiqueta' => 'Fin de la campana', 'tipo' => 'date', 'valor' => $f('fecha_fin'), 'old' => $old, 'errores' => $errores]) ?>
            </div>
        </section>

        <section class="rounded-lg border border-gray-200 bg-white p-5">
            <h2 class="mb-4 text-sm font-semibold text-gray-900">Contacto</h2>
            <div class="grid gap-4 sm:grid-cols-2">
                <?= $this->include('components/campo', ['nombre' => 'contacto_email', 'etiqueta' => 'Correo de contacto', 'tipo' => 'email', 'valor' => $contacto['email'] ?? '', 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'contacto_telefono', 'etiqueta' => 'Telefono', 'valor' => $contacto['telefono'] ?? '', 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'contacto_direccion', 'etiqueta' => 'Direccion de la sede', 'valor' => $contacto['direccion'] ?? '', 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'contacto_web', 'etiqueta' => 'Sitio web', 'valor' => $contacto['web'] ?? '', 'old' => $old, 'errores' => $errores, 'ayuda' => 'Con https://']) ?>
            </div>
            <p class="mt-4 text-xs text-gray-500">El logo no se sube desde aqui: la plataforma todavia no tiene un servicio de subida seguro para imagenes de marca.</p>
        </section>

        <div>
            <button type="submit" class="rounded-lg bg-primary-600 px-5 py-2 text-sm font-medium text-white hover:bg-primary-700">Guardar cambios</button>
        </div>
    </form>
<?php endif; ?>
<?php $this->endSection(); ?>
