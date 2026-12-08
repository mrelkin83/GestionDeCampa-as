<?php
/**
 * Sala de situacion del Dia D: todas las corporaciones y cargos de la eleccion para un territorio, en una
 * pantalla completa de alto contraste para proyectar. Los datos llegan por sondeo (assets/js/sala.js).
 *
 * @var App\Core\View $this
 * @var array{id: int, nombre: string}|null $eleccion
 * @var string $ambito
 * @var int $ambitoId
 * @var array<string, int|null> $cadena ancestros del ambito
 */

$this->extend('layouts/sala');
$this->section('content');
?>
<main class="p-4 md:p-6" data-sala
      data-eleccion="<?= (int) ($eleccion['id'] ?? 0) ?>" data-ambito="<?= $this->e($ambito) ?>" data-ambito-id="<?= (int) $ambitoId ?>"
      data-intervalo="8">
    <header class="mb-4 flex flex-wrap items-center justify-between gap-4 border-b border-gray-700 pb-4">
        <div>
            <h1 class="text-3xl font-extrabold md:text-5xl">Sala de situaci&oacute;n</h1>
            <p class="mt-1 text-xl text-gray-300 md:text-2xl">
                <span><?= $this->e($eleccion['nombre'] ?? 'Sin elecci&oacute;n activa') ?></span>
                &middot; <span data-nombre class="font-semibold text-white"></span>
            </p>
            <p class="mt-1 text-lg font-semibold text-amber-300">Preconteo: resultado provisional, no oficial</p>
        </div>
        <div class="text-right">
            <p data-reloj class="text-4xl font-bold tabular-nums md:text-6xl" aria-label="Hora actual">--:--:--</p>
            <p data-ultima class="text-base text-gray-300" role="status">Cargando...</p>
        </div>
    </header>

    <div class="mb-4 flex flex-wrap items-end gap-3 text-sm" data-barra>
        <div class="grid flex-1 gap-3 md:grid-cols-5" data-territorio data-cadena="<?= $this->e((string) json_encode($cadena)) ?>">
            <?php foreach (['departamento' => 'Departamento', 'municipio' => 'Municipio', 'comuna' => 'Comuna', 'puesto' => 'Puesto', 'mesa' => 'Mesa'] as $nivel => $etiqueta): ?>
                <div data-nivel-caja="<?= $nivel ?>">
                    <label for="sala-<?= $nivel ?>" class="block text-xs font-medium text-gray-300"><?= $etiqueta ?></label>
                    <select id="sala-<?= $nivel ?>" data-nivel="<?= $nivel ?>"
                            class="mt-1 block w-full rounded-lg border border-gray-500 bg-gray-900 px-3 py-2 text-base text-white"></select>
                </div>
            <?php endforeach; ?>
        </div>
        <button type="button" data-rotar aria-pressed="false"
                class="rounded-lg border border-gray-500 px-4 py-2 text-base font-medium hover:bg-gray-800">Rotaci&oacute;n: apagada</button>
        <button type="button" data-pantalla-completa
                class="rounded-lg border border-gray-500 px-4 py-2 text-base font-medium hover:bg-gray-800">Pantalla completa</button>
        <a href="/dia-d" class="rounded-lg border border-gray-500 px-4 py-2 text-base font-medium hover:bg-gray-800">Volver al tablero</a>
    </div>

    <div class="grid gap-4 md:grid-cols-2 2xl:grid-cols-3" data-tarjetas aria-live="polite"></div>
</main>
<?php $this->endSection(); ?>

<?php $this->section('scripts'); ?>
<?php // Sin script en linea (CSP bloqueante): la configuracion viaja en data-* de [data-sala]. ?>
<script src="<?= asset('assets/js/tablero-vista.js') ?>" defer></script>
<script src="<?= asset('assets/js/tablero-territorio.js') ?>" defer></script>
<script src="<?= asset('assets/js/sala.js') ?>" defer></script>
<?php $this->endSection(); ?>
