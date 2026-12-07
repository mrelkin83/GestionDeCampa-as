<?php
/**
 * Vista del puesto de votacion: sus mesas, quien las cubre y el formulario
 * para asignar un testigo (por su cedula) al puesto completo o a una mesa.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $puesto
 * @var list<array<string, mixed>> $mesas
 * @var array<int, list<array<string, mixed>>> $porMesa
 * @var list<array<string, mixed>> $delPuesto
 * @var list<string> $tipos
 * @var bool $puedeGestionar
 * @var string $csrf
 */

$this->extend('layouts/app');
$this->section('content');

$id = (int) $puesto['id'];
$nombreDe = static fn (array $a): string => trim($a['first_name'] . ' ' . $a['last_name']);
?>
<?= $this->include('components/encabezado', [
    'titulo' => (string) $puesto['nombre'],
    'descripcion' => $puesto['codigo'] . ' - ' . $puesto['direccion'] . ' - ' . $puesto['municipio'] . ', ' . $puesto['departamento'],
]) ?>

<div class="mb-4 flex flex-wrap gap-2 text-sm">
    <a href="/gestion/testigos/cobertura?municipio_id=<?= (int) $puesto['municipio_id'] ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Cobertura del municipio</a>
    <a href="/gestion/testigos/credenciales/pdf?puesto=<?= $this->e($puesto['codigo']) ?>" class="rounded-lg border border-gray-300 bg-white px-3 py-1.5 text-gray-700 hover:bg-gray-50">Credenciales del puesto (PDF)</a>
</div>

<?php if ($delPuesto !== []): ?>
    <section class="mb-6 rounded-lg border border-blue-200 bg-blue-50 p-4 text-sm text-blue-900">
        <h2 class="mb-2 font-semibold">Testigos de todo el puesto</h2>
        <ul class="space-y-1">
            <?php foreach ($delPuesto as $a): ?>
                <li>
                    <a href="/gestion/testigos/<?= (int) $a['testigo_id'] ?>" class="font-medium underline"><?= $this->e($nombreDe($a)) ?></a>
                    (<?= $this->e($a['cedula']) ?>) - <?= $this->e($a['tipo']) ?>
                    <?php if ($puedeGestionar): ?>
                        <form method="post" action="/gestion/testigos/<?= (int) $a['testigo_id'] ?>/asignaciones/<?= (int) $a['id'] ?>/quitar" class="inline">
                            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                            <input type="hidden" name="volver_a" value="/gestion/puestos/<?= $id ?>">
                            <button type="submit" class="ml-2 text-red-600 hover:text-red-700">Quitar</button>
                        </form>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ul>
    </section>
<?php endif; ?>

<section class="rounded-lg border border-gray-200 bg-white p-5">
    <h2 class="mb-4 text-sm font-semibold text-gray-900">Mesas (<?= count($mesas) ?>)</h2>
    <div class="overflow-x-auto">
        <table class="min-w-full divide-y divide-gray-200 text-sm">
            <thead class="text-left text-xs uppercase text-gray-500">
                <tr><th class="py-2 pr-4">Mesa</th><th class="px-3 py-2">Testigos asignados</th></tr>
            </thead>
            <tbody class="divide-y divide-gray-100">
            <?php foreach ($mesas as $m): ?>
                <tr>
                    <td class="py-2 pr-4 font-medium"><?= $this->e($m['numero']) ?></td>
                    <td class="px-3 py-2">
                        <?php $asignados = $porMesa[(int) $m['id']] ?? []; ?>
                        <?php if ($asignados === [] && $delPuesto === []): ?>
                            <span class="text-amber-700">Sin cobertura</span>
                        <?php elseif ($asignados === []): ?>
                            <span class="text-gray-500">Cubierta por el puesto completo</span>
                        <?php endif; ?>
                        <?php foreach ($asignados as $a): ?>
                            <span class="mr-3">
                                <a href="/gestion/testigos/<?= (int) $a['testigo_id'] ?>" class="hover:text-primary-700"><?= $this->e($nombreDe($a)) ?></a>
                                <span class="text-xs text-gray-500">(<?= $this->e($a['tipo']) ?>)</span>
                                <?php if ($puedeGestionar): ?>
                                    <form method="post" action="/gestion/testigos/<?= (int) $a['testigo_id'] ?>/asignaciones/<?= (int) $a['id'] ?>/quitar" class="inline">
                                        <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
                                        <input type="hidden" name="volver_a" value="/gestion/puestos/<?= $id ?>">
                                        <button type="submit" class="text-xs text-red-600 hover:text-red-700">quitar</button>
                                    </form>
                                <?php endif; ?>
                            </span>
                        <?php endforeach; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
            </tbody>
        </table>
    </div>
</section>

<?php if ($puedeGestionar): ?>
    <section class="mt-6 rounded-lg border border-gray-200 bg-white p-5">
        <h2 class="mb-4 text-sm font-semibold text-gray-900">Asignar un testigo</h2>
        <form method="post" action="/gestion/puestos/<?= $id ?>/asignaciones" class="grid gap-4 sm:grid-cols-4">
            <input type="hidden" name="_token" value="<?= $this->e($csrf) ?>">
            <div>
                <label for="cedula" class="block text-sm font-medium text-gray-700">Cedula del testigo</label>
                <input id="cedula" name="cedula" required class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            </div>
            <div>
                <label for="mesa_id" class="block text-sm font-medium text-gray-700">Mesa</label>
                <select id="mesa_id" name="mesa_id" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <option value="">Todo el puesto</option>
                    <?php foreach ($mesas as $m): ?>
                        <option value="<?= (int) $m['id'] ?>"><?= $this->e($m['numero']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="tipo" class="block text-sm font-medium text-gray-700">Tipo</label>
                <select id="tipo" name="tipo" class="mt-1 block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
                    <?php foreach ($tipos as $tipo): ?>
                        <option value="<?= $this->e($tipo) ?>"><?= $this->e(ucfirst($tipo)) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="flex items-end">
                <button type="submit" class="rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white hover:bg-primary-700">Asignar</button>
            </div>
        </form>
    </section>
<?php endif; ?>
<?php $this->endSection(); ?>
