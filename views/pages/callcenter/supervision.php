<?php
/**
 * Supervision del call center: avance por campana de llamadas y por operador.
 *
 * @var App\Core\View $this
 * @var list<array<string, mixed>> $porCampana
 * @var list<array<string, mixed>> $porOperador
 * @var list<array{valor: string, texto: string}> $opciones
 * @var int $filtroCampana
 * @var bool $puedeTelefono
 */

$this->extend('layouts/app');
$this->section('content');
$suf = $filtroCampana > 0 ? '&campana_llamada_id=' . $filtroCampana : '';
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Supervision del call center',
    'descripcion' => 'Avance de las llamadas. Los CSV no incluyen telefonos' . ($puedeTelefono ? ' salvo el detalle, porque tu rol puede exportar datos del CRM.' : '.'),
]) ?>

<form method="get" action="/callcenter/supervision" class="mb-4 flex flex-wrap items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="campana_llamada_id" class="block text-xs text-gray-500">Campana de llamadas (operadores)</label>
        <select id="campana_llamada_id" name="campana_llamada_id" data-autoenviar class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="0">Todas</option>
            <?php foreach ($opciones as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (string) $filtroCampana === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Aplicar</button>
    <a href="/callcenter/supervision/exportar?tipo=resumen<?= $this->e($suf) ?>" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">CSV resumen</a>
    <a href="/callcenter/supervision/exportar?tipo=detalle<?= $this->e($suf) ?>" class="rounded-lg border border-gray-300 px-4 py-2 text-sm text-gray-700 hover:bg-gray-50">CSV detalle</a>
</form>

<h2 class="mb-2 text-sm font-semibold text-gray-900">Por campana de llamadas</h2>
<?php if ($porCampana === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Sin campanas de llamadas', 'texto' => 'Crea una en Campanas de llamadas.']) ?>
<?php else: ?>
    <?php
    $filas = [];

    foreach ($porCampana as $c) {
        $filas[] = [
            ['html' => '<span class="font-medium text-gray-900">' . $this->e($c['nombre']) . '</span>'],
            (string) $c['estado'], (string) $c['asignadas'], (string) $c['hechas'], (string) $c['contactados'],
            number_format((float) $c['tasa_contacto'], 1, ',', '.') . ' %', (string) $c['bajas'], (string) $c['volver_a_llamar'], (string) $c['pendientes'],
        ];
    }
    $num = 'text-right';
    ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Campana'], ['titulo' => 'Estado'], ['titulo' => 'Asignadas', 'clase' => $num], ['titulo' => 'Hechas', 'clase' => $num], ['titulo' => 'Contactados', 'clase' => $num],
            ['titulo' => 'Tasa de contacto', 'clase' => $num], ['titulo' => 'Bajas', 'clase' => $num], ['titulo' => 'Volver a llamar', 'clase' => $num], ['titulo' => 'Pendientes', 'clase' => $num]],
        'filas' => $filas,
    ]) ?>
<?php endif; ?>

<h2 class="mb-2 mt-8 text-sm font-semibold text-gray-900">Por operador</h2>
<?php if ($porOperador === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Todavia no hay llamadas asignadas', 'texto' => 'Aparecera el avance de cada operador cuando pidan su primera llamada.']) ?>
<?php else: ?>
    <?php
    $filas = [];

    foreach ($porOperador as $o) {
        $filas[] = [
            ['html' => '<span class="font-medium text-gray-900">' . $this->e($o['operador']) . '</span>'],
            (string) $o['asignadas'], (string) $o['hechas'], (string) $o['contactados'],
            number_format((float) $o['tasa_contacto'], 1, ',', '.') . ' %', (string) $o['bajas'], (string) $o['volver_a_llamar'], (string) $o['abiertas'],
        ];
    }
    ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Operador'], ['titulo' => 'Asignadas', 'clase' => $num], ['titulo' => 'Hechas', 'clase' => $num], ['titulo' => 'Contactados', 'clase' => $num],
            ['titulo' => 'Tasa de contacto', 'clase' => $num], ['titulo' => 'Bajas', 'clase' => $num], ['titulo' => 'Volver a llamar', 'clase' => $num], ['titulo' => 'Abiertas ahora', 'clase' => $num]],
        'filas' => $filas,
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
