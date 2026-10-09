<?php
/**
 * Listado de segmentos.
 *
 * @var App\Core\View $this
 * @var list<App\Models\Segmento> $segmentos
 */

$this->extend('layouts/app');
$this->section('content');

$filas = [];

foreach ($segmentos as $segmento) {
    $id = (int) $segmento->getKey();
    $dinamico = (bool) $segmento->getAttribute('es_dinamico');

    $acciones = '<div class="flex justify-end gap-3">';

    if ($dinamico) {
        $acciones .= '<form method="post" action="/segmentos/' . $id . '/recalcular">'
            . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
            . '<button type="submit" class="text-primary-600 hover:text-primary-700">Recalcular</button></form>';
    }

    $acciones .= '<form method="post" action="/segmentos/' . $id . '/borrar" data-confirmar="Se eliminara el segmento. La base de votantes no se toca.">'
        . '<input type="hidden" name="_token" value="' . e($csrf) . '">'
        . '<button type="submit" class="text-red-600 hover:text-red-700">Eliminar</button></form></div>';

    $filas[] = [
        (string) $segmento->getAttribute('nombre'),
        ['html' => $this->include('components/badge', [
            'texto' => $dinamico ? 'Dinamico' : 'Estatico',
            'variante' => $dinamico ? 'info' : 'neutro',
        ])],
        number_format((int) $segmento->getAttribute('total_votantes'), 0, ',', '.'),
        (string) ($segmento->getAttribute('descripcion') ?: '—'),
        ['html' => $acciones],
    ];
}
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Segmentos',
    'descripcion' => 'Grupos de votantes para dirigir los envios y las visitas.',
    'accionHref' => '/segmentos/nuevo',
    'accionTexto' => 'Nuevo segmento',
]) ?>

<?php if ($filas === []): ?>
    <?= $this->include('components/vacio', [
        'titulo' => 'Sin segmentos',
        'texto' => 'Un segmento agrupa votantes por criterios -intencion de voto, lideres- y sirve para dirigir los envios.',
        'accionHref' => '/segmentos/nuevo',
        'accionTexto' => 'Nuevo segmento',
    ]) ?>
<?php else: ?>
    <?= $this->include('components/tabla', [
        'columnas' => [
            ['titulo' => 'Nombre'],
            ['titulo' => 'Tipo'],
            ['titulo' => 'Votantes', 'clase' => 'text-center'],
            ['titulo' => 'Descripcion'],
            ['titulo' => '', 'clase' => 'text-right'],
        ],
        'filas' => $filas,
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
