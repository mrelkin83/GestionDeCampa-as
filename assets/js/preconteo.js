/**
 * Resultados del preconteo en vivo.
 *
 * Escucha el flujo de eventos del servidor (SSE) y redibuja la lista de
 * candidatos cuando llega un cambio. El servidor solo emite cuando los
 * numeros cambian de verdad, asi que cada evento recibido implica
 * repintar; la reconexion la gestiona el propio navegador.
 */
(function () {
    'use strict';

    var config = window.preconteoVivo;

    if (!config || !config.cargo || !config.ambitoId || typeof EventSource === 'undefined') {
        return;
    }

    var contenedor = document.querySelector('[data-resultados]');
    var sello = document.querySelector('[data-actualizado]');
    var latido = document.querySelector('[data-latido]');

    if (!contenedor) {
        return;
    }

    var url = '/api/preconteo/stream?election_position_id=' + encodeURIComponent(config.cargo)
        + '&scope_type=' + encodeURIComponent(config.ambito)
        + '&scope_id=' + encodeURIComponent(config.ambitoId);

    var fuente = new EventSource(url);

    function escapar(texto) {
        var nodo = document.createElement('span');
        nodo.textContent = texto === null || texto === undefined ? '' : String(texto);

        return nodo.innerHTML;
    }

    function pintar(datos) {
        if (!datos.resultados || datos.resultados.length === 0) {
            contenedor.innerHTML = '<p class="py-6 text-center text-sm text-gray-500">'
                + 'Todavia no hay actas validadas en este ambito.</p>';

            return;
        }

        contenedor.innerHTML = datos.resultados.map(function (fila) {
            var ancho = Number(fila.porcentaje) || 0;

            return '<div class="' + (fila.es_ganador ? 'rounded-lg border-2 border-primary-500 p-3' : 'p-3') + '">'
                + '<div class="mb-1 flex items-baseline justify-between gap-3"><div>'
                + '<span class="text-sm font-medium text-gray-900">' + escapar(fila.candidate_nombre) + '</span>'
                + (fila.es_ganador
                    ? ' <span class="ml-1 rounded-full bg-blue-100 px-2 py-0.5 text-xs text-blue-800">Lidera</span>'
                    : '')
                + (fila.partido_politico
                    ? '<span class="block text-xs text-gray-500">' + escapar(fila.partido_politico) + '</span>'
                    : '')
                + '</div><span class="whitespace-nowrap text-sm text-gray-700">'
                + escapar(Number(fila.votos).toLocaleString('es-CO'))
                + ' <span class="text-gray-400">(' + escapar(fila.porcentaje) + '%)</span>'
                + '</span></div>'
                + '<div class="h-2.5 w-full rounded-full bg-gray-100">'
                + '<div class="h-2.5 rounded-full ' + (fila.es_ganador ? 'bg-primary-600' : 'bg-primary-300') + '"'
                + ' style="width: ' + ancho + '%"></div></div></div>';
        }).join('');
    }

    fuente.addEventListener('resultados', function (evento) {
        try {
            var datos = JSON.parse(evento.data);
            pintar(datos);

            if (sello) {
                sello.textContent = 'Actualizado ' + new Date().toLocaleTimeString('es-CO');
            }
        } catch (error) {
            // Un evento ilegible no debe dejar la pagina a medias: se
            // ignora y se espera el siguiente.
        }
    });

    fuente.addEventListener('error', function () {
        if (latido) {
            latido.classList.remove('bg-green-500');
            latido.classList.add('bg-amber-500');
        }

        if (sello) {
            sello.textContent = 'Reconectando...';
        }
    });

    fuente.addEventListener('open', function () {
        if (latido) {
            latido.classList.remove('bg-amber-500');
            latido.classList.add('bg-green-500');
        }
    });
})();
