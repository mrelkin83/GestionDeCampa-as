<?php
/**
 * Matriz rol x permiso (solo lectura).
 *
 * @var App\Core\View $this
 * @var list<App\Models\Role> $roles
 * @var array<int, list<string>> $porRol
 * @var list<string> $permisos
 */

use App\Models\Role;

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Roles y permisos',
    'descripcion' => 'Asi estan configurados hoy. Es de solo lectura: un permiso con comodin (por ejemplo logistica.*) concede todos los de su modulo, y * concede todo.',
]) ?>

<div class="overflow-x-auto rounded-lg border border-gray-200 bg-white">
    <table class="min-w-full divide-y divide-gray-200 text-xs">
        <thead class="bg-gray-50 text-gray-600">
            <tr>
                <th scope="col" class="sticky left-0 bg-gray-50 px-3 py-2 text-left">Permiso</th>
                <?php foreach ($roles as $rol): ?>
                    <th scope="col" class="px-3 py-2 text-center"><?= $this->e($rol->getAttribute('display_name')) ?><br><span class="font-normal text-gray-400"><?= $this->e($rol->getAttribute('name')) ?></span></th>
                <?php endforeach; ?>
            </tr>
        </thead>
        <tbody class="divide-y divide-gray-100">
            <?php foreach ($permisos as $permiso): ?>
                <tr class="hover:bg-gray-50">
                    <th scope="row" class="sticky left-0 bg-white px-3 py-1.5 text-left font-mono font-normal text-gray-800"><?= $this->e($permiso) ?></th>
                    <?php foreach ($roles as $rol): ?>
                        <?php
                        $lista = $porRol[(int) $rol->getKey()] ?? [];
                        $directo = in_array($permiso, $lista, true);
                        $concede = Role::concede($lista, $permiso);
                        ?>
                        <td class="px-3 py-1.5 text-center <?= $directo ? 'text-green-700' : ($concede ? 'text-primary-600' : 'text-gray-300') ?>">
                            <?= $directo ? '&#10003;' : ($concede ? '&#9675;' : '&middot;') ?>
                        </td>
                    <?php endforeach; ?>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
</div>

<p class="mt-3 text-xs text-gray-500">
    <span class="text-green-700">&#10003;</span> asignado directamente &middot;
    <span class="text-primary-600">&#9675;</span> concedido por un comodin (<code>*</code> o <code>modulo.*</code>) &middot;
    <span class="text-gray-400">&middot;</span> sin el permiso. Un patron con comodin al inicio (<code>*.view</code>) no concede nada.
</p>

<h2 class="mb-2 mt-6 text-sm font-semibold text-gray-900">Permisos tal como estan guardados en cada rol</h2>
<div class="grid gap-3 md:grid-cols-2">
    <?php foreach ($roles as $rol): ?>
        <section class="rounded-lg border border-gray-200 bg-white p-4">
            <h3 class="text-sm font-medium text-gray-900"><?= $this->e($rol->getAttribute('display_name')) ?></h3>
            <p class="mt-1 break-words font-mono text-xs text-gray-600"><?= $this->e(implode(', ', $porRol[(int) $rol->getKey()] ?? [])) ?: '&mdash;' ?></p>
        </section>
    <?php endforeach; ?>
</div>
<?php $this->endSection(); ?>
