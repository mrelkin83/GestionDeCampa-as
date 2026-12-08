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

    var contenedor = document.querySelector('[data-resultados]');

    // La configuracion viaja en atributos data-* (la CSP no permite script en linea).
    var config = contenedor ? {
        cargo: contenedor.getAttribute('data-cargo'),
        ambito: contenedor.getAttribute('data-ambito'),
        ambitoId: contenedor.getAttribute('data-ambito-id')
    } : null;

    if (!config || !config.cargo || !config.ambitoId) {
        return;
    }
    var sello = document.querySelector('[data-actualizado]');
    var latido = document.querySelector('[data-latido]');

    if (!contenedor) {
        return;
    }

    var url = '/api/preconteo/stream?election_position_id=' + encodeURIComponent(config.cargo)
        + '&scope_type=' + encodeURIComponent(config.ambito)
        + '&scope_id=' + encodeURIComponent(config.ambitoId);

    var urlSondeo = '/api/preconteo/resultados?election_position_id=' + encodeURIComponent(config.cargo)
        + '&scope_type=' + encodeURIComponent(config.ambito)
        + '&scope_id=' + encodeURIComponent(config.ambitoId);

    // Espera (ms) entre intentos: crece al fallar (503/red) y vuelve al valor base al acertar.
    var ESPERA_BASE = 5000;
    var ESPERA_MAXIMA = 60000;
    var espera = ESPERA_BASE;
    var fuente = null;
    var temporizador = null;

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

    function recibir(datos) {
        pintar(datos);

        if (sello) {
            sello.textContent = 'Actualizado ' + new Date().toLocaleTimeString('es-CO');
        }
    }

    function estado(ok, texto) {
        if (latido) {
            latido.classList.toggle('bg-green-500', ok);
            latido.classList.toggle('bg-amber-500', !ok);
        }

        if (!ok && sello && texto) {
            sello.textContent = texto;
        }
    }

    // Sondeo: lo usa el tablero cuando el flujo en vivo no esta disponible
    // (503 por falta de cupo, navegador sin EventSource o corte repetido).
    // Respeta Retry-After y duplica la espera tras cada fallo, hasta 60 s.
    function sondear() {
        temporizador = null;

        fetch(urlSondeo, { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (respuesta) {
                if (!respuesta.ok) {
                    var retry = parseInt(respuesta.headers.get('Retry-After') || '0', 10);
                    var error = new Error('HTTP ' + respuesta.status);
                    error.retryMs = retry > 0 ? retry * 1000 : 0;
                    throw error;
                }

                return respuesta.json();
            })
            .then(function (cuerpo) {
                recibir(cuerpo.data || cuerpo);
                estado(true);
                espera = ESPERA_BASE;
                temporizador = setTimeout(sondear, espera);
            })
            .catch(function (error) {
                estado(false, 'Sin conexion, reintentando...');
                espera = Math.min(ESPERA_MAXIMA, Math.max(espera * 2, error.retryMs || 0));
                temporizador = setTimeout(sondear, espera);
            });
    }

    function pasarASondeo() {
        if (fuente) {
            fuente.close();
            fuente = null;
        }

        if (temporizador === null) {
            temporizador = setTimeout(sondear, 0);
        }
    }

    function abrirFlujo() {
        fuente = new EventSource(url);

        fuente.addEventListener('resultados', function (evento) {
            try {
                recibir(JSON.parse(evento.data));
                espera = ESPERA_BASE;
            } catch (error) {
                // Un evento ilegible no debe dejar la pagina a medias: se
                // ignora y se espera el siguiente.
            }
        });

        fuente.addEventListener('open', function () {
            estado(true);
        });

        fuente.addEventListener('error', function () {
            estado(false, 'Reconectando...');

            // Con CLOSED el navegador no reconecta (p. ej. un 503): se pasa a
            // sondeo con espera creciente en lugar de martillar al servidor.
            if (fuente && fuente.readyState === 2) {
                pasarASondeo();
            }
        });
    }

    if (typeof EventSource === 'undefined') {
        sondear();
    } else {
        abrirFlujo();
    }
})();
