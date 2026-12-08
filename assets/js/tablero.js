/**
 * Tablero del Día D en vivo.
 *
 * Abre el flujo de eventos del servidor (SSE) con los resultados del cargo y el ámbito elegidos y repinta con
 * TableroVista (assets/js/tablero-vista.js). Si el flujo no está disponible (503 por falta de cupo, navegador
 * sin EventSource, corte repetido) cae a sondeo con espera creciente. La configuración viaja en atributos
 * data-* (la CSP no permite script en línea). El selector de territorio y los controles (simular el curul del
 * segundo, traza del cálculo) cambian los parámetros sin recargar la página.
 */
(function () {
    'use strict';

    var contenedor = document.querySelector('[data-resultados]');
    var Vista = window.TableroVista;

    if (!contenedor || !Vista) {
        return;
    }

    var estado = {
        cargo: contenedor.getAttribute('data-cargo'),
        ambito: contenedor.getAttribute('data-ambito'),
        ambitoId: contenedor.getAttribute('data-ambito-id'),
        segundo: false
    };

    if (!estado.cargo || !estado.ambitoId) {
        return;
    }

    var cuerpo = contenedor.querySelector('[data-cuerpo]');
    var panelTraza = contenedor.querySelector('[data-traza]');
    var sello = document.querySelector('[data-actualizado]');
    var latido = document.querySelector('[data-latido]');
    var nombreAmbito = document.querySelector('[data-nombre-ambito]');
    var controlSegundo = document.querySelector('[data-control-segundo]');
    var casillaSegundo = document.querySelector('[data-segundo]');
    var botonTraza = document.querySelector('[data-ver-traza]');

    // Espera (ms) entre intentos: crece al fallar y vuelve al valor base al acertar.
    var ESPERA_BASE = 5000;
    var ESPERA_MAXIMA = 60000;
    var espera = ESPERA_BASE;
    var fuente = null;
    var temporizador = null;
    var trazaVisible = false;
    var generacion = 0;

    function parametros(extra) {
        return 'election_position_id=' + encodeURIComponent(estado.cargo)
            + '&scope_type=' + encodeURIComponent(estado.ambito)
            + '&scope_id=' + encodeURIComponent(estado.ambitoId)
            + (estado.segundo ? '&segundo_acepta=1' : '') + (extra || '');
    }

    function indicador(ok, texto) {
        if (latido) {
            latido.classList.toggle('bg-green-500', ok);
            latido.classList.toggle('bg-amber-500', !ok);
        }

        if (!ok && sello && texto) {
            sello.textContent = texto;
        }
    }

    function abiertas() {
        var ids = {};

        cuerpo.querySelectorAll('details[open][data-lista]').forEach(function (d) {
            ids[d.getAttribute('data-lista')] = true;
        });

        return ids;
    }

    function pintar(snap) {
        var antes = abiertas();

        cuerpo.innerHTML = Vista.tableroHtml(snap);
        cuerpo.querySelectorAll('details[data-lista]').forEach(function (d) {
            if (antes[d.getAttribute('data-lista')]) {
                d.open = true;
            }
        });

        if (nombreAmbito && snap.scope_nombre) {
            nombreAmbito.textContent = '· ' + snap.scope_nombre;
        }

        if (controlSegundo) {
            controlSegundo.classList.toggle('hidden', !snap.segundo_permitido);
            controlSegundo.classList.toggle('flex', !!snap.segundo_permitido);
        }

        if (botonTraza) {
            botonTraza.classList.toggle('hidden', !(snap.reparto || snap.resultado));
        }
    }

    function recibir(snap) {
        pintar(snap);

        if (sello) {
            sello.textContent = 'Actualizado ' + new Date().toLocaleTimeString('es-CO');
        }

        if (trazaVisible) {
            cargarTraza();
        }
    }

    function cargarTraza() {
        fetch('/api/preconteo/resultados?' + parametros('&detalle=1'), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                return r.ok ? r.json() : null;
            })
            .then(function (cuerpoJson) {
                if (cuerpoJson && panelTraza) {
                    panelTraza.innerHTML = '<h3 class="mb-2 text-sm font-semibold text-gray-900">Traza del cálculo y auditoría</h3>'
                        + Vista.trazaHtml(cuerpoJson.data || cuerpoJson);
                }
            })
            .catch(function () {
                if (panelTraza) {
                    panelTraza.textContent = 'No se pudo cargar la traza.';
                }
            });
    }

    // ---- Sondeo (respaldo del flujo) ----

    function sondear(miGeneracion) {
        temporizador = null;

        fetch('/api/preconteo/resultados?' + parametros(), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (respuesta) {
                if (!respuesta.ok) {
                    var error = new Error('HTTP ' + respuesta.status);

                    error.retryMs = (parseInt(respuesta.headers.get('Retry-After') || '0', 10) || 0) * 1000;
                    throw error;
                }

                return respuesta.json();
            })
            .then(function (json) {
                if (miGeneracion !== generacion) {
                    return;
                }

                recibir(json.data || json);
                indicador(true);
                espera = ESPERA_BASE;
                temporizador = setTimeout(function () {
                    sondear(miGeneracion);
                }, espera);
            })
            .catch(function (error) {
                if (miGeneracion !== generacion) {
                    return;
                }

                indicador(false, 'Sin conexión, reintentando...');
                espera = Math.min(ESPERA_MAXIMA, Math.max(espera * 2, error.retryMs || 0));
                temporizador = setTimeout(function () {
                    sondear(miGeneracion);
                }, espera);
            });
    }

    function pasarASondeo(miGeneracion) {
        if (fuente) {
            fuente.close();
            fuente = null;
        }

        if (temporizador === null) {
            temporizador = setTimeout(function () {
                sondear(miGeneracion);
            }, 0);
        }
    }

    // ---- Flujo en vivo (SSE) ----

    function abrirFlujo(miGeneracion) {
        fuente = new EventSource('/api/preconteo/stream?' + parametros());

        fuente.addEventListener('resultados', function (evento) {
            try {
                recibir(JSON.parse(evento.data));
                espera = ESPERA_BASE;
            } catch (error) {
                // Un evento ilegible no deja la página a medias: se ignora y se espera el siguiente.
            }
        });

        fuente.addEventListener('open', function () {
            indicador(true);
        });

        fuente.addEventListener('error', function () {
            indicador(false, 'Reconectando...');

            // Con CLOSED el navegador no reconecta (p. ej. un 503): se pasa a sondeo con espera creciente.
            if (fuente && fuente.readyState === 2) {
                pasarASondeo(miGeneracion);
            }
        });
    }

    function conectar() {
        generacion += 1;

        if (fuente) {
            fuente.close();
            fuente = null;
        }

        if (temporizador !== null) {
            clearTimeout(temporizador);
            temporizador = null;
        }

        espera = ESPERA_BASE;

        if (typeof EventSource === 'undefined') {
            sondear(generacion);
        } else {
            abrirFlujo(generacion);
        }
    }

    // ---- Controles ----

    if (casillaSegundo) {
        casillaSegundo.addEventListener('change', function () {
            estado.segundo = casillaSegundo.checked;
            conectar();
        });
    }

    if (botonTraza && panelTraza) {
        botonTraza.addEventListener('click', function () {
            trazaVisible = !trazaVisible;
            panelTraza.classList.toggle('hidden', !trazaVisible);
            botonTraza.textContent = trazaVisible ? 'Ocultar la traza' : 'Ver traza del cálculo';

            if (trazaVisible) {
                cargarTraza();
            }
        });
    }

    var territorio = document.querySelector('[data-territorio]');

    if (territorio && window.TableroTerritorio) {
        var cadena = {};

        try {
            cadena = JSON.parse(territorio.getAttribute('data-cadena') || '{}') || {};
        } catch (error) {
            cadena = {};
        }

        window.TableroTerritorio.iniciar(territorio, {
            cargo: estado.cargo,
            cadena: cadena,
            onCambio: function (elegido) {
                if (elegido.ambito === estado.ambito && String(elegido.id) === String(estado.ambitoId)) {
                    return;
                }

                estado.ambito = elegido.ambito;
                estado.ambitoId = String(elegido.id);
                contenedor.setAttribute('data-ambito', estado.ambito);
                contenedor.setAttribute('data-ambito-id', estado.ambitoId);

                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', '/dia-d?election_position_id=' + encodeURIComponent(estado.cargo)
                        + '&scope_type=' + encodeURIComponent(estado.ambito) + '&scope_id=' + encodeURIComponent(estado.ambitoId));
                }

                conectar();
            }
        });
    }

    /** Cierra el flujo y los temporizadores: al salir de la página no debe quedar un EventSource abierto. */
    function desconectar() {
        generacion += 1;

        if (fuente) {
            fuente.close();
            fuente = null;
        }

        if (temporizador !== null) {
            clearTimeout(temporizador);
            temporizador = null;
        }
    }

    window.addEventListener('pagehide', desconectar);
    window.addEventListener('beforeunload', desconectar);
    // Al volver desde la caché de páginas (atrás/adelante) el flujo estaba cerrado: se reabre.
    window.addEventListener('pageshow', function (evento) {
        if (evento.persisted) {
            conectar();
        }
    });

    conectar();
})();
