<?php
/**
 * Alta y edicion de un usuario.
 *
 * @var App\Core\View $this
 * @var App\Models\User|null $objetivo
 * @var list<App\Models\Role> $rolesAsignables
 * @var list<App\Models\Campana> $campanasAsignables
 * @var list<int> $asignadas
 * @var bool $esYo
 * @var int|null $tokens
 */

$this->extend('layouts/app');
$this->section('content');

$nuevo = $objetivo === null;
$base = $nuevo ? '/ajustes/usuarios' : '/ajustes/usuarios/' . (int) $objetivo->getKey();
$valor = static fn (string $campo): mixed => $nuevo ? null : $objetivo->getAttribute($campo);
$marcadas = isset($old['campanas']) && is_array($old['campanas']) ? array_map('intval', $old['campanas']) : $asignadas;
$activo = $nuevo ? true : (bool) $objetivo->getAttribute('is_active');
?>
<?= $this->include('components/encabezado', [
    'titulo' => $nuevo ? 'Nuevo usuario' : 'Editar usuario',
    'descripcion' => $nuevo
        ? 'Se genera una contrasena temporal que veras una sola vez; la persona debera cambiarla al entrar.'
        : (string) $objetivo->getAttribute('email'),
]) ?>

<div class="grid gap-6 lg:grid-cols-3">
    <section class="rounded-lg border border-gray-200 bg-white p-5 lg:col-span-2">
        <form method="post" action="<?= $this->e($base) ?>" class="space-y-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <div class="grid gap-4 sm:grid-cols-2">
                <?= $this->include('components/campo', ['nombre' => 'first_name', 'etiqueta' => 'Nombre', 'requerido' => true, 'valor' => $valor('first_name'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'last_name', 'etiqueta' => 'Apellido', 'requerido' => true, 'valor' => $valor('last_name'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'email', 'etiqueta' => 'Correo', 'tipo' => 'email', 'requerido' => true, 'valor' => $valor('email'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'phone', 'etiqueta' => 'Telefono', 'valor' => $valor('phone'), 'old' => $old, 'errores' => $errores]) ?>
                <?= $this->include('components/campo', ['nombre' => 'document_type', 'etiqueta' => 'Tipo de documento', 'tipo' => 'select', 'requerido' => true, 'valor' => $valor('document_type') ?? 'CC', 'old' => $old, 'errores' => $errores, 'opciones' => [['valor' => 'CC', 'texto' => 'Cedula de ciudadania'], ['valor' => 'CE', 'texto' => 'Cedula de extranjeria'], ['valor' => 'TI', 'texto' => 'Tarjeta de identidad'], ['valor' => 'PAS', 'texto' => 'Pasaporte']]]) ?>
                <?= $this->include('components/campo', ['nombre' => 'document_number', 'etiqueta' => 'Numero de documento', 'requerido' => true, 'valor' => $valor('document_number'), 'old' => $old, 'errores' => $errores]) ?>
            </div>

            <?php if ($esYo): ?>
                <p class="rounded-lg bg-gray-50 px-3 py-2 text-xs text-gray-600">Tu propio rol y tus campanas no se cambian desde aqui: asi nadie puede darse mas permisos de los que tiene.</p>
            <?php else: ?>
                <?= $this->include('components/campo', [
                    'nombre' => 'role_id', 'etiqueta' => 'Rol', 'tipo' => 'select', 'requerido' => true,
                    'valor' => $valor('role_id'), 'old' => $old, 'errores' => $errores,
                    'ayuda' => 'Solo aparecen los roles cuyos permisos tu rol tambien tiene.',
                    'opciones' => array_map(static fn (App\Models\Role $r): array => ['valor' => (string) $r->getKey(), 'texto' => (string) $r->getAttribute('display_name')], $rolesAsignables),
                ]) ?>

                <fieldset>
                    <legend class="block text-sm font-medium text-gray-700">Campanas a las que tiene acceso <span class="text-red-500">*</span></legend>
                    <div class="mt-2 space-y-1">
                        <?php foreach ($campanasAsignables as $campanaOpcion): ?>
                            <label class="flex items-center gap-2 text-sm text-gray-700">
                                <input type="checkbox" name="campanas[]" value="<?= (int) $campanaOpcion->getKey() ?>"
                                       class="h-4 w-4 rounded border-gray-300 text-primary-600"
                                       <?= in_array((int) $campanaOpcion->getKey(), $marcadas, true) ? 'checked' : '' ?>>
                                <?= $this->e($campanaOpcion->getAttribute('nombre')) ?>
                            </label>
                        <?php endforeach; ?>
                    </div>
                    <p class="mt-1 text-xs text-gray-500">Un super administrador entra a todas las campanas y no necesita ninguna.</p>
                </fieldset>
            <?php endif; ?>

            <div class="flex gap-3 pt-2">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700"><?= $nuevo ? 'Crear usuario' : 'Guardar cambios' ?></button>
                <a href="/ajustes/usuarios" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">Cancelar</a>
            </div>
        </form>
    </section>

    <?php if (!$nuevo): ?>
        <aside class="space-y-4">
            <section class="rounded-lg border border-gray-200 bg-white p-5">
                <h2 class="mb-3 text-sm font-semibold text-gray-900">Acceso</h2>
                <p class="mb-3 text-sm text-gray-600">
                    Estado: <strong><?= $activo ? 'Activo' : 'Inactivo' ?></strong>
                    <?php if ((bool) $objetivo->getAttribute('debe_cambiar_password')): ?><br>Tiene una contrasena temporal pendiente de cambiar.<?php endif; ?>
                </p>

                <?php if (!$esYo): ?>
                    <form method="post" action="<?= $this->e($base) ?>/estado" class="mb-3"
                          <?= $activo ? 'data-confirmar="Se desactivara el usuario y se cerraran todas sus sesiones."' : '' ?>>
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <input type="hidden" name="accion" value="<?= $activo ? 'desactivar' : 'activar' ?>">
                        <button type="submit" class="w-full rounded-lg border px-3 py-2 text-sm font-medium <?= $activo ? 'border-red-300 text-red-700 hover:bg-red-50' : 'border-green-300 text-green-700 hover:bg-green-50' ?>">
                            <?= $activo ? 'Desactivar usuario' : 'Activar usuario' ?>
                        </button>
                    </form>

                    <form method="post" action="<?= $this->e($base) ?>/clave" class="mb-3"
                          data-confirmar="Se generara una contrasena temporal nueva, se cerraran sus sesiones y la actual dejara de servir.">
                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                        <button type="submit" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Restablecer contrasena</button>
                    </form>
                <?php endif; ?>

                <form method="post" action="<?= $this->e($base) ?>/sesiones"
                      data-confirmar="La persona tendra que volver a entrar en todos sus dispositivos.">
                    <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                    <button type="submit" class="w-full rounded-lg border border-gray-300 px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Cerrar sesiones activas</button>
                </form>
                <p class="mt-2 text-xs text-gray-500">
                    Cierra la sesion del navegador y revoca los tokens de la app
                    (<?= (int) ($tokens ?? 0) ?> vigentes). Las sesiones web no se pueden listar una por una.
                </p>
            </section>
        </aside>
    <?php endif; ?>
</div>
<?php $this->endSection(); ?>
