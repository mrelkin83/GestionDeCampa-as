<?php
/**
 * Guia de encuadre de la foto del acta (Fase F1): se muestra antes de tomar la foto y se
 * puede ocultar para siempre (assets/js/testigos.js la gestiona con localStorage).
 *
 * @var App\Core\View $this
 */
?>
<div data-guia-encuadre class="mt-2 rounded-lg border border-blue-200 bg-blue-50 p-3">
    <div class="flex items-start gap-3">
        <img src="/assets/img/guia-encuadre.svg" alt="" width="120" height="80" class="h-20 w-32 shrink-0 rounded-md">
        <div class="text-xs text-blue-900">
            <p class="text-sm font-semibold">Para que la foto sirva</p>
            <ul class="mt-1 list-disc space-y-0.5 pl-4">
                <li>El acta completa, con las 4 esquinas a la vista.</li>
                <li>De frente, sin inclinar el celular.</li>
                <li>Buena luz, sin tu sombra sobre la hoja.</li>
                <li>Sin flash si hay reflejo.</li>
            </ul>
        </div>
    </div>
    <div class="mt-2 flex justify-end gap-2">
        <button type="button" data-guia-ocultar class="rounded-lg px-2 py-1 text-xs text-blue-800 underline">Ocultar</button>
        <button type="button" data-guia-no-mostrar class="rounded-lg bg-blue-600 px-3 py-1 text-xs font-medium text-white">Entendido, no volver a mostrar</button>
    </div>
</div>
<button type="button" data-guia-ver class="mt-2 hidden text-xs text-blue-700 underline">Ver consejos para la foto</button>
