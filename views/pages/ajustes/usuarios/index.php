<?php
/**
 * Usuarios de la plataforma (permiso usuarios.manage).
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\User>, meta: array<string, int>} $resultado
 * @var array<int, list<string>> $campanasPorUsuario
 * @var list<App\Models\Role> $roles
 * @var array<string, mixed> $filtros
 * @var int $yo
 */

$this->extend('layouts/app');
$this->section('content');

$entrada = 'mt-1 block w-full rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm shadow-sm focus:border-primary-500 focus:ring-primary-500';
$filas = [];

foreach ($resultado['data'] as $u) {
    $id = (int) $u->getKey();
    $activo = (bool) $u->getAttribute('is_active');
    $campanas = $campanasPorUsuario[$id] ?? [];
    $nombre = trim((string) $u->getAttribute('first_name') . ' ' . (string) $u->getAttribute('last_name'));
    $marca = $id === $yo ? ' <span class="text-xs text-gray-400">(tu)</span>' : '';
    $temporal = (bool) $u->getAttribute('debe_cambiar_password')
        ? ' ' . $this->include('components/badge', ['texto' => 'Clave temporal', 'variante' => 'aviso'])
        : '';

    $filas[] = [
        ['html' => '<span class="font-medium text-gray-900">' . e($nombre) . '</span>' . $marca . '<br><span class="text-xs text-gray-500">' . e($u->getAttribute('email')) . '</span>'],
        (string) ($u->role?->getAttribute('display_name') ?? '—'),
        $campanas === [] ? '—' : implode(', ', $campanas),
        ['html' => $this->include('components/badge', ['texto' => $activo ? 'Activo' : 'Inactivo', 'variante' => $activo ? 'exito' : 'neutro']) . $temporal],
        $u->getAttribute('last_login_at') ? (string) $u->getAttribute('last_login_at')->format('d/m/Y H:i') : 'Nunca',
        ['html' => '<a href="/ajustes/usuarios/' . $id . '/editar" class="text-primary-600 hover:text-primary-700">Editar</a>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Usuarios',
    'descripcion' => 'Personas con acceso a la plataforma. Solo ves a quienes pertenecen a tus campanas; nadie se borra, solo se desactiva.',
    'accionHref' => '/ajustes/usuarios/nuevo',
    'accionTexto' => 'Nuevo usuario',
]) ?>

<form method="get" action="/ajustes/usuarios" class="mb-5 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-4">
    <div>
        <label for="q" class="block text-xs font-medium text-gray-700">Buscar</label>
        <input type="search" id="q" name="q" value="<?= $this->e($filtros['q']) ?>" placeholder="Nombre, correo o documento" class="<?= $entrada ?>">
    </div>
    <div>
        <label for="rol_id" class="block text-xs font-medium text-gray-700">Rol</label>
        <select id="rol_id" name="rol_id" class="<?= $entrada ?>">
            <option value="">Todos</option>
            <?php foreach ($roles as $rol): ?>
                <option value="<?= (int) $rol->getKey() ?>" <?= (string) $filtros['rol_id'] === (string) $rol->getKey() ? 'selected' : '' ?>><?= $this->e($rol->getAttribute('display_name')) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="estado" class="block text-xs font-medium text-gray-700">Estado</label>
        <select id="estado" name="estado" class="<?= $entrada ?>">
            <option value="">Todos</option>
            <option value="activo" <?= $filtros['estado'] === 'activo' ? 'selected' : '' ?>>Activos</option>
            <option value="inactivo" <?= $filtros['estado'] === 'inactivo' ? 'selected' : '' ?>>Inactivos</option>
        </select>
    </div>
    <div class="flex items-end">
        <button type="submit" class="w-full rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
    </div>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Sin usuarios', 'texto' => 'No hay usuarios con esos filtros.']) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Usuario'], ['titulo' => 'Rol'], ['titulo' => 'Campanas'], ['titulo' => 'Estado'], ['titulo' => 'Ultimo ingreso'], ['titulo' => '', 'clase' => 'text-right']],
        'filas' => $filas,
    ]) ?>
    <?= $this->include('components/paginador', ['meta' => $resultado['meta'], 'ruta' => '/ajustes/usuarios', 'query' => array_filter($filtros, static fn ($v): bool => $v !== '' && $v !== null)]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
