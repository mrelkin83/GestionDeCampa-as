<?php
/**
 * Guiones de llamada (callcenter.manage).
 *
 * @var App\Core\View $this
 * @var string $csrf
 * @var list<array<string, mixed>> $guiones
 * @var string $q
 */

$this->extend('layouts/app');
$this->section('content');
?>
<?= $this->include('components/encabezado', [
    'titulo' => 'Guiones de llamada',
    'descripcion' => 'El texto que lee el operador, con campos simples como {nombre} y {barrio}, y sus preguntas.',
    'accionHref' => '/callcenter/guiones/nuevo',
    'accionTexto' => 'Nuevo guion',
]) ?>

<form method="get" action="/callcenter/guiones" class="mb-4 flex items-end gap-3 rounded-lg border border-gray-200 bg-white p-4">
    <div>
        <label for="q" class="block text-xs text-gray-500">Buscar</label>
        <input type="search" id="q" name="q" value="<?= $this->e($q) ?>" class="mt-1 rounded-lg border border-gray-300 px-3 py-2 text-sm">
    </div>
    <button type="submit" class="rounded-lg bg-gray-900 px-4 py-2 text-sm font-medium text-white hover:bg-gray-800">Buscar</button>
</form>

<?php if ($guiones === []): ?>
    <?= $this->include('components/vacio', ['titulo' => 'Todavia no hay guiones', 'texto' => 'Crea el primero para usarlo en una campana de llamadas.', 'accionHref' => '/callcenter/guiones/nuevo', 'accionTexto' => 'Nuevo guion']) ?>
<?php else: ?>
    <?php
    $filas = [];

    foreach ($guiones as $g) {
        $activo = (int) $g['activo'] === 1;
        $preguntas = json_decode((string) ($g['preguntas'] ?? '[]'), true);
        $filas[] = [
            ['html' => '<span class="font-medium text-gray-900">' . $this->e($g['titulo']) . '</span>'],
            (string) (is_array($preguntas) ? count($preguntas) : 0),
            (string) $g['campanas'],
            ['html' => $activo
                ? '<span class="inline-flex rounded-full bg-green-100 px-2.5 py-0.5 text-xs font-medium text-green-800">Activo</span>'
                : '<span class="inline-flex rounded-full bg-gray-100 px-2.5 py-0.5 text-xs font-medium text-gray-700">Inactivo</span>'],
            ['html' => '<a class="text-primary-700 hover:underline" href="/callcenter/guiones/' . (int) $g['id'] . '/editar">Editar</a>'
                . ' <form method="post" action="/callcenter/guiones/' . (int) $g['id'] . '/activo" class="inline">'
                . '<input type="hidden" name="_token" value="' . $this->e($csrf) . '"><input type="hidden" name="activo" value="' . ($activo ? '0' : '1') . '">'
                . '<button type="submit" class="ml-2 text-gray-600 hover:underline">' . ($activo ? 'Desactivar' : 'Activar') . '</button></form>'],
        ];
    }
    ?>
    <?= $this->include('components/tabla', [
        'columnas' => [['titulo' => 'Titulo'], ['titulo' => 'Preguntas'], ['titulo' => 'Campanas'], ['titulo' => 'Estado'], ['titulo' => '']],
        'filas' => $filas,
    ]) ?>
<?php endif; ?>
<?php $this->endSection(); ?>
