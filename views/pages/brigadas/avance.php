<?php
/**
 * Tablero de avance de la puerta a puerta: por equipo, por territorio y ritmo por dia. Cifras agregadas.
 *
 * @var App\Core\View $this
 * @var array<string, mixed> $resumen
 * @var array<string, mixed> $filtros
 * @var list<array{valor: string, texto: string}> $equipos
 * @var list<array{valor: string, texto: string}> $municipios
 * @var list<array{valor: string, texto: string}> $estados
 */

use App\Services\Brigadas\BrigadasSupport;

$this->extend('layouts/app');
$this->section('content');

$t = $resumen['totales'];
$n = static fn (mixed $v): string => number_format((int) $v, 0, ',', '.');
$pct = static fn (mixed $v): string => $v === null ? '—' : number_format((float) $v, 1, ',', '.') . ' %';
$anchos = ['w-0', 'w-1/12', 'w-2/12', 'w-3/12', 'w-4/12', 'w-5/12', 'w-6/12', 'w-7/12', 'w-8/12', 'w-9/12', 'w-10/12', 'w-11/12', 'w-full'];
$ancho = static fn (mixed $p) => $anchos[max(0, min(12, (int) round((float) $p / 100 * 12)))];
$barra = static fn (mixed $p): string => '<div class="h-2 w-24 rounded-full bg-gray-200" role="img" aria-label="Cobertura ' . e($pct($p)) . '"><div class="h-2 rounded-full bg-primary-600 ' . $ancho($p ?? 0) . '"></div></div>';
$maxDia = max(1, ...array_map(static fn (array $d): int => (int) $d['visitas'], $resumen['ritmo_diario']));
$consulta = array_filter($filtros, static fn (mixed $v): bool => $v !== '' && $v !== 0);
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Avance de brigadas',
    'descripcion' => 'Puerta a puerta por territorio y por equipo. Son cifras agregadas: no muestran datos de las personas visitadas.',
]) ?>

<form method="get" action="/brigadas/avance" class="mb-6 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-2 lg:grid-cols-6">
    <div>
        <label for="equipo_id" class="block text-xs text-gray-500">Equipo</label>
        <select id="equipo_id" name="equipo_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($equipos as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (string) $filtros['equipo_id'] === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="municipio_id" class="block text-xs text-gray-500">Municipio</label>
        <select id="municipio_id" name="municipio_id" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($municipios as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= (string) $filtros['municipio_id'] === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="estado" class="block text-xs text-gray-500">Estado del territorio</label>
        <select id="estado" name="estado" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Todos</option>
            <?php foreach ($estados as $o): ?>
                <option value="<?= $this->e($o['valor']) ?>" <?= $filtros['estado'] === $o['valor'] ? 'selected' : '' ?>><?= $this->e($o['texto']) ?></option>
            <?php endforeach; ?>
        </select>
    </div>
    <div>
        <label for="desde" class="block text-xs text-gray-500">Desde</label>
        <input type="date" id="desde" name="desde" value="<?= $this->e($filtros['desde']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="hasta" class="block text-xs text-gray-500">Hasta</label>
        <input type="date" id="hasta" name="hasta" value="<?= $this->e($filtros['hasta']) ?>" class="mt-1 w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div class="flex items-end gap-2">
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Filtrar</button>
        <a href="/brigadas/avance/exportar?<?= $this->e(http_build_query($consulta)) ?>" class="rounded-lg border border-gray-300 bg-white px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Descargar CSV</a>
    </div>
</form>

<div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
    <?= $this->include('components/stat', ['titulo' => 'Viviendas visitadas', 'valor' => $n($t['viviendas_visitadas']), 'detalle' => 'de ' . $n($t['viviendas_estimadas']) . ' estimadas · cobertura ' . $pct($t['cobertura_pct'])]) ?>
    <?= $this->include('components/stat', ['titulo' => 'Visitas', 'valor' => $n($t['visitas']), 'detalle' => $t['ritmo_por_dia'] . ' por día con actividad (' . $t['dias_con_visitas'] . ' días)']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Contactados', 'valor' => $n($t['contactados']), 'detalle' => $n($t['ausentes']) . ' ausentes · ' . $n($t['rechazos']) . ' rechazos · ' . $n($t['volver']) . ' por volver']) ?>
    <?= $this->include('components/stat', ['titulo' => 'Fichas nuevas', 'valor' => $n($t['fichas_nuevas']), 'detalle' => 'Con consentimiento de la persona']) ?>
</div>

<section class="mb-6">
    <h2 class="mb-2 text-sm font-semibold text-gray-900">Por equipo</h2>
    <?php if ($resumen['por_equipo'] === []): ?>
        <?= $this->include('components/vacio', ['titulo' => 'Sin territorios', 'texto' => 'Crea territorios y asígnalos a un equipo para ver el avance aquí.', 'accionHref' => '/brigadas/territorios/nuevo', 'accionTexto' => 'Nuevo territorio']) ?>
    <?php else: ?>
        <?php
        $filasEquipo = [];
        foreach ($resumen['por_equipo'] as $e) {
            $filasEquipo[] = [
                ['html' => (int) $e['equipo_id'] > 0 ? '<a href="/equipos/' . (int) $e['equipo_id'] . '" class="font-medium text-primary-700 hover:underline">' . e($e['equipo']) . '</a>' : '<span class="text-gray-500">Sin equipo</span>'],
                $n($e['territorios']), $n($e['viviendas_estimadas']), $n($e['viviendas_visitadas']),
                ['html' => '<div class="flex items-center gap-2">' . $barra($e['cobertura_pct']) . '<span class="text-xs text-gray-700">' . e($pct($e['cobertura_pct'])) . '</span></div>'],
                $n($e['visitas']), $n($e['contactados']), $n($e['ausentes']), $n($e['rechazos']), $n($e['fichas_nuevas']),
            ];
        }
        ?>
        <?= $this->include('components/tabla', [
            'columnas' => [['titulo' => 'Equipo'], ['titulo' => 'Territorios', 'clase' => 'text-right'], ['titulo' => 'Estimadas', 'clase' => 'text-right'], ['titulo' => 'Visitadas', 'clase' => 'text-right'], ['titulo' => 'Cobertura'], ['titulo' => 'Visitas', 'clase' => 'text-right'], ['titulo' => 'Contactados', 'clase' => 'text-right'], ['titulo' => 'Ausentes', 'clase' => 'text-right'], ['titulo' => 'Rechazos', 'clase' => 'text-right'], ['titulo' => 'Fichas nuevas', 'clase' => 'text-right']],
            'filas' => $filasEquipo,
        ]) ?>
    <?php endif; ?>
</section>

<section class="mb-6">
    <h2 class="mb-2 text-sm font-semibold text-gray-900">Por territorio</h2>
    <?php if ($resumen['por_territorio'] !== []): ?>
        <?php
        $filasT = [];
        foreach ($resumen['por_territorio'] as $p) {
            $filasT[] = [
                ['html' => '<a href="/brigadas/territorios/' . (int) $p['territorio_id'] . '" class="font-medium text-primary-700 hover:underline">' . e($p['nombre']) . '</a>'],
                (string) ($p['equipo'] ?? 'Sin equipo'),
                BrigadasSupport::ESTADOS_TERRITORIO[$p['estado']] ?? $p['estado'],
                $n($p['viviendas_estimadas']), $n($p['viviendas_visitadas']),
                ['html' => '<div class="flex items-center gap-2">' . $barra($p['cobertura_pct']) . '<span class="text-xs text-gray-700">' . e($pct($p['cobertura_pct'])) . '</span></div>'],
                $n($p['visitas']), $n($p['contactados']), $n($p['ausentes']), $n($p['rechazos']), $n($p['fichas_nuevas']),
                number_format((float) $p['ritmo_por_dia'], 1, ',', '.'),
            ];
        }
        ?>
        <?= $this->include('components/tabla', [
            'columnas' => [['titulo' => 'Territorio'], ['titulo' => 'Equipo'], ['titulo' => 'Estado'], ['titulo' => 'Estimadas', 'clase' => 'text-right'], ['titulo' => 'Visitadas', 'clase' => 'text-right'], ['titulo' => 'Cobertura'], ['titulo' => 'Visitas', 'clase' => 'text-right'], ['titulo' => 'Contactados', 'clase' => 'text-right'], ['titulo' => 'Ausentes', 'clase' => 'text-right'], ['titulo' => 'Rechazos', 'clase' => 'text-right'], ['titulo' => 'Fichas nuevas', 'clase' => 'text-right'], ['titulo' => 'Por día', 'clase' => 'text-right']],
            'filas' => $filasT,
        ]) ?>
    <?php endif; ?>
</section>

<section class="rounded-lg border border-gray-200 bg-white p-5">
    <h2 class="text-sm font-semibold text-gray-900">Ritmo por día</h2>
    <p class="mt-1 text-xs text-gray-500">Visitas registradas cada día (por defecto los últimos 14 días, o el periodo que elijas arriba).</p>
    <ul class="mt-3 space-y-1 text-xs">
        <?php foreach ($resumen['ritmo_diario'] as $d): ?>
            <li class="flex items-center gap-2">
                <span class="w-14 shrink-0 text-gray-500"><?= $this->e(substr($d['fecha'], 8, 2) . '/' . substr($d['fecha'], 5, 2)) ?></span>
                <span class="h-2 flex-1 rounded-full bg-gray-100"><span class="block h-2 rounded-full bg-primary-600 <?= $anchos[(int) round($d['visitas'] / $maxDia * 12)] ?>"></span></span>
                <span class="w-24 shrink-0 text-right text-gray-700"><?= (int) $d['visitas'] ?> visitas · <?= (int) $d['fichas_nuevas'] ?> fichas</span>
            </li>
        <?php endforeach; ?>
    </ul>
</section>
<?php $this->endSection(); ?>
