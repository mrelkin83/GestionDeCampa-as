<?php
/**
 * Campanas de llamadas (callcenter.manage).
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var list<array<string, mixed>> $campanasLlamadas
 * @var string $estado
 */

$this->extend('layouts/app');
$this->section('content');
$etiquetas = ['borrador' => ['Borrador', 'neutro'], 'activa' => ['Activa', 'exito'], 'pausada' => ['Pausada', 'aviso'], 'finalizada' => ['Finalizada', 'info']];
$estilos = ['exito' => 'bg-green-100 text-green-800', 'aviso' => 'bg-amber-100 text-amber-800', 'info' => 'bg-blue-100 text-blue-800', 'neutro' => 'bg-gray-100 text-gray-700'];
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Campanas de llamadas',
    'descripcion' => 'A quien se llama, con que guion y entre que fechas. Solo se llama a quien autorizo el contacto y no pidio la baja telefonica.',
    'accionHref' => '/callcenter/campanas/nueva',
    'accionTexto' => 'Nueva campana de llamadas',
]) ?>

<form method="get" action="/callcenter/campanas" class="mb-4 flex items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado</label>
        <select id="estado" name="estado" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($etiquetas as $valor => [$texto]): ?>
                <option value="<?= $this->e($valor) ?>" <?= $estado === $valor ? 'selected' : '' ?>><?= $this->e($texto) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
</form>

<?php if ($campanasLlamadas === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Todavia no hay campanas de llamadas', 'texto' => 'Crea la primera, elige a quien llamar y activala.', 'accionHref' => '/callcenter/campanas/nueva', 'accionTexto' => 'Nueva campana de llamadas']) ?>
<?php else: ?>
    <?php
    $filas = [];

    foreach ($campanasLlamadas as $c) {
        [$texto, $variante] = $etiquetas[(string) $c['estado']] ?? [(string) $c['estado'], 'neutro'];
        $acciones = '<a class="text-primary-700 hover:underline" href="/callcenter/campanas/' . (int) $c['id'] . '/editar">Editar</a>';

        foreach (['activa' => 'Activar', 'pausada' => 'Pausar', 'finalizada' => 'Finalizar'] as $nuevo => $rotulo) {
            if ($nuevo !== (string) $c['estado']) {
                $acciones .= ' <form method="post" action="/callcenter/campanas/' . (int) $c['id'] . '/estado" class="inline">'
                    . '<input type="hidden" name="_token" value="' . $this->e($csrf) . '"><input type="hidden" name="estado" value="' . $nuevo . '">'
                    . '<button type="submit" class="ml-2 text-gray-600 hover:underline">' . $rotulo . '</button></form>';
            }
        }

        $audiencia = $c['segmento'] !== null ? 'Segmento: ' . $c['segmento'] : ($c['filtros'] !== [] ? 'Filtros del CRM' : 'Todos los contactables');
        $filas[] = [
            ['html' => '<span class="font-medium text-gray-900">' . $this->e($c['nombre']) . '</span>'],
            $audiencia,
            (string) ($c['guion'] ?? 'Sin guion'),
            trim(($c['fecha_inicio'] ?? '—') . ' a ' . ($c['fecha_fin'] ?? '—')),
            (string) $c['hechas'],
            ['html' => '<span class="inline-flex rounded-full px-2.5 py-0.5 text-xs font-medium ' . $estilos[$variante] . '">' . $this->e($texto) . '</span>'],
            ['html' => $acciones],
        ];
    }
    ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Nombre'], ['titulo' => 'A quien se llama'], ['titulo' => 'Guion'], ['titulo' => 'Fechas'], ['titulo' => 'Llamadas hechas'], ['titulo' => 'Estado'], ['titulo' => '']],
        'filas' => $filas,
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
