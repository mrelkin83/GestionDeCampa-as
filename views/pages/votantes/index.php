<?php
/**
 * Listado de votantes con sus filtros.
 *
 * @var App\Core\View $this
 * @var array{data: list<App\Models\Votante>, meta: array<string, int>} $resultado
 * @var array<string, string> $filtros
 * @var list<string> $intenciones
 */

$this->extend('layouts/app');
$this->section('content');

$etiquetaIntencion = static fn (?string $v): string => match ($v) {
    'a_favor' => 'A favor',
    'en_contra' => 'En contra',
    'indeciso' => 'Indeciso',
    default => 'Sin definir',
};

$varianteIntencion = static fn (?string $v): string => match ($v) {
    'a_favor' => 'exito',
    'en_contra' => 'error',
    'indeciso' => 'aviso',
    default => 'neutro',
};

$filas = [];

foreach ($resultado['data'] as $votante) {
    $id = (int) $votante->getKey();
    $municipio = $votante->municipio;

    $filas[] = [
        ['html' => '<a href="/votantes/' . $id . '" class="font-medium text-gray-900 hover:text-primary-700">'
            . e($votante->getAttribute('nombre_completo')) . '</a>'
            . ((bool) $votante->getAttribute('es_lider')
                ? ' <span class="ml-1 rounded bg-primary-100 px-1.5 py-0.5 text-xs text-primary-700">lider</span>'
                : '')],
        (string) $votante->getAttribute('documento'),
        (string) ($votante->getAttribute('celular') ?? $votante->getAttribute('telefono') ?? '—'),
        $municipio === null ? '—' : (string) $municipio->getAttribute('nombre'),
        ['html' => $this->include('components/badge', [
            'texto' => $etiquetaIntencion($votante->getAttribute('intencion_voto')),
            'variante' => $varianteIntencion($votante->getAttribute('intencion_voto')),
        ])],
        (string) $votante->getAttribute('numero_contactos'),
        ['html' => '<a href="/votantes/' . $id . '/editar" class="text-primary-600 hover:text-primary-700">Editar</a>'],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Votantes',
    'descripcion' => 'Base de votantes de la campana activa.',
    'accionHref' => '/votantes/nuevo',
    'accionTexto' => 'Nuevo votante',
]) ?>

<form method="get" action="/votantes" class="mb-4 grid gap-3 rounded-lg border border-gray-200 bg-white p-4 sm:grid-cols-4">
    <div class="sm:col-span-2">
        <label for="search" class="sr-only">Buscar</label>
        <input type="search" id="search" name="search" value="<?= $this->e($filtros['search'] ?? '') ?>"
               placeholder="Documento, nombre o celular"
               class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <div>
        <label for="intencion_voto" class="sr-only">Intencion de voto</label>
        <select id="intencion_voto" name="intencion_voto" class="block w-full rounded-lg border border-gray-300 px-3 py-2 text-sm">
            <option value="">Toda intencion</option>
            <?php foreach (($intenciones ?? []) as $intencion): ?>
                <option value="<?= $this->e($intencion) ?>" <?= ($filtros['intencion_voto'] ?? '') === $intencion ? 'selected' : '' ?>>
                    <?= $this->e($etiquetaIntencion($intencion)) ?>
                </option>
            <?php endforeach; ?>
        </select>
    </div>
    <div class="flex items-center gap-3">
        <label class="flex items-center gap-2 text-sm text-gray-700">
            <input type="checkbox" name="es_lider" value="1" <?= ($filtros['es_lider'] ?? '') === '1' ? 'checked' : '' ?>
                   class="h-4 w-4 rounded border-gray-300 text-primary-600">
            Solo lideres
        </label>
        <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">
            Filtrar
        </button>
    </div>
</form>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin votantes',
        'texto' => 'No hay votantes que coincidan con el filtro. Registra el primero para empezar a construir la base.',
        'accionHref' => '/votantes/nuevo',
        'accionTexto' => 'Nuevo votante',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Nombre'],
            ['titulo' => 'Documento'],
            ['titulo' => 'Contacto'],
            ['titulo' => 'Municipio'],
            ['titulo' => 'Intencion'],
            ['titulo' => 'Contactos', 'clase' => 'text-center'],
            ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>

    <?= $this->include('components/paginador', [
        'meta' => $resultado['meta'],
        'ruta' => '/votantes',
        'query' => array_filter($filtros ?? []),
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
