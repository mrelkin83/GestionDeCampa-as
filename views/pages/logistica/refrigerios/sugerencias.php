<?php
/**
 * Sugerencia de refrigerios por puesto: testigos asignados + conductores con ruta ese dia. Es editable al planear.
 * Parcial: se incluye dentro de la lista de refrigerios.
 *
 * @var App\Core\View $this
 * @var string $fecha
 * @var list<array{puesto_id: int, puesto: string, municipio: string|null, testigos: int, conductores: int, sugerida: int, planeado: int}> $sugerencias
 * @var bool $puedeGestionar
 * @var string $base
 */
?>
<section class="mb-4 rounded-lg border border-gray-200 bg-white">
    <header class="flex flex-wrap items-center justify-between gap-3 border-b border-gray-200 px-5 py-4">
        <div>
            <h2 class="text-sm font-semibold text-gray-900">Ayuda para planear: cuantos refrigerios por puesto</h2>
            <p class="text-xs text-gray-500">Sugerencia = testigos asignados al puesto + conductores con ruta ese dia hacia el puesto. Es solo una ayuda: al planear puedes cambiar la cantidad.</p>
        </div>
        <form method="get" action="<?= $this->e($base) ?>" class="flex items-end gap-2">
            <div>
                <label for="fecha_plan" class="block text-xs text-gray-500">Fecha a planear</label>
                <input type="date" id="fecha_plan" name="fecha_plan" value="<?= $this->e($fecha) ?>" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            </div>
            <button type="submit" class="rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Ver</button>
        </form>
    </header>
    <?php if ($sugerencias === []): ?>
        <p class="px-5 py-6 text-center text-sm text-gray-500">Para esta fecha no hay testigos asignados ni rutas hacia puestos. Asigna testigos o crea rutas y la sugerencia aparecera aqui.</p>
    <?php else: ?>
        <div class="overflow-x-auto">
            <table class="min-w-full divide-y divide-gray-200 text-sm">
                <thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500">
                    <tr>
                        <th class="px-5 py-2 text-left">Puesto</th>
                        <th class="px-5 py-2 text-right">Testigos</th>
                        <th class="px-5 py-2 text-right">Conductores</th>
                        <th class="px-5 py-2 text-right">Sugeridos</th>
                        <th class="px-5 py-2 text-right">Ya planeados</th>
                        <th class="px-5 py-2 text-left"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-gray-100">
                    <?php foreach ($sugerencias as $s): ?>
                        <?php
                        $faltan = max(0, $s['sugerida'] - $s['planeado']);
                        $enlace = $base . '/nuevo?' . http_build_query([
                            'fecha' => $fecha,
                            'puesto_votacion_id' => $s['puesto_id'],
                            'cantidad_planeada' => $faltan > 0 ? $faltan : $s['sugerida'],
                            'destinatarios' => 'otro',
                            'notas' => 'Equipo del puesto: ' . $s['testigos'] . ' testigos y ' . $s['conductores'] . ' conductores.',
                        ]);
                        ?>
                        <tr>
                            <td class="px-5 py-2"><span class="font-medium text-gray-900"><?= $this->e($s['puesto']) ?></span>
                                <?php if ($s['municipio'] !== null): ?><br><span class="text-xs text-gray-500"><?= $this->e($s['municipio']) ?></span><?php endif; ?></td>
                            <td class="px-5 py-2 text-right"><?= (int) $s['testigos'] ?></td>
                            <td class="px-5 py-2 text-right"><?= (int) $s['conductores'] ?></td>
                            <td class="px-5 py-2 text-right font-semibold"><?= (int) $s['sugerida'] ?></td>
                            <td class="px-5 py-2 text-right"><?= (int) $s['planeado'] ?></td>
                            <td class="px-5 py-2">
                                <?php if ($puedeGestionar && $faltan > 0): ?>
                                    <a href="<?= $this->e($enlace) ?>" class="text-sm font-medium text-primary-700 hover:underline">Planear <?= (int) $faltan ?></a>
                                <?php elseif ($s['sugerida'] > 0 && $faltan === 0): ?>
                                    <span class="text-xs text-green-700">Cubierto</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</section>
