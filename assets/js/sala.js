/**
 * Sala de situación (/dia-d/sala): una sola pantalla con todos los cargos del territorio elegido.
 *
 * Sondea GET /dia-d/sala/datos cada pocos segundos (una sola petición para todos los cargos: no abre un SSE por
 * cargo), pinta una tarjeta por cargo con TableroVista.tarjetaSalaHtml y muestra reloj y hora de la última
 * actualización. Modo rotación opcional: una tarjeta a la vez. Configuración en data-* (CSP bloqueante).
 */
(function () {
    'use strict';

    var raizSala = document.querySelector('[data-sala]');
    var Vista = window.TableroVista;

    if (!raizSala || !Vista) {
        return;
    }

    var estado = {
        eleccion: raizSala.getAttribute('data-eleccion'),
        ambito: raizSala.getAttribute('data-ambito'),
        ambitoId: raizSala.getAttribute('data-ambito-id')
    };
    var INTERVALO = Math.min(10000, Math.max(5000, (parseInt(raizSala.getAttribute('data-intervalo') || '8', 10) || 8) * 1000));
    var ROTACION = 12000;

    var tarjetas = raizSala.querySelector('[data-tarjetas]');
    var reloj = raizSala.querySelector('[data-reloj]');
    var ultima = raizSala.querySelector('[data-ultima]');
    var nombre = raizSala.querySelector('[data-nombre]');
    var botonRotar = raizSala.querySelector('[data-rotar]');
    var botonPantalla = raizSala.querySelector('[data-pantalla-completa]');
    var temporizador = null;
    var rotando = false;
    var indiceRotacion = 0;
    var temporizadorRotacion = null;
    var espera = INTERVALO;
    var generacion = 0;

    function hora(fecha) {
        return fecha.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    function actualizarReloj() {
        if (reloj) {
            reloj.textContent = hora(new Date());
        }
    }

    function aplicarRotacion() {
        var lista = tarjetas.querySelectorAll('[data-cargo-sala]');

        lista.forEach(function (t, i) {
            t.classList.toggle('hidden', rotando && i !== indiceRotacion % Math.max(1, lista.length));
        });
    }

    function pintar(datos) {
        var cargos = datos.cargos || [];

        if (nombre) {
            nombre.textContent = datos.scope_nombre || '';
        }

        var noAplican = (datos.no_aplican || []).length > 0
            ? '<p class="col-span-full text-base text-gray-400" data-no-aplican>No aplica en este territorio: ' + Vista.escapar(datos.no_aplican.join(', ')) + '.</p>'
            : '';

        tarjetas.innerHTML = cargos.length === 0
            ? '<p class="col-span-full py-16 text-center text-2xl text-gray-300">Ningún cargo de la elección aplica a este territorio todavía.</p>' + noAplican
            : cargos.map(function (t) {
                return Vista.tarjetaSalaHtml(t);
            }).join('') + noAplican;
        aplicarRotacion();

        if (ultima) {
            ultima.textContent = 'Actualizado ' + hora(new Date());
        }
    }

    function consultar(miGeneracion) {
        temporizador = null;

        fetch('/dia-d/sala/datos?eleccion=' + encodeURIComponent(estado.eleccion)
            + '&scope_type=' + encodeURIComponent(estado.ambito) + '&scope_id=' + encodeURIComponent(estado.ambitoId),
        { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
            .then(function (respuesta) {
                if (!respuesta.ok) {
                    throw new Error('HTTP ' + respuesta.status);
                }

                return respuesta.json();
            })
            .then(function (json) {
                if (miGeneracion !== generacion) {
                    return;
                }

                pintar(json.data || json);
                espera = INTERVALO;
                temporizador = setTimeout(function () {
                    consultar(miGeneracion);
                }, espera);
            })
            .catch(function () {
                if (miGeneracion !== generacion) {
                    return;
                }

                if (ultima) {
                    ultima.textContent = 'Sin conexión: reintentando...';
                }

                espera = Math.min(60000, espera * 2);
                temporizador = setTimeout(function () {
                    consultar(miGeneracion);
                }, espera);
            });
    }

    function reiniciar() {
        generacion += 1;

        if (temporizador !== null) {
            clearTimeout(temporizador);
        }

        espera = INTERVALO;
        consultar(generacion);
    }

    if (botonRotar) {
        botonRotar.addEventListener('click', function () {
            rotando = !rotando;
            botonRotar.setAttribute('aria-pressed', rotando ? 'true' : 'false');
            botonRotar.textContent = rotando ? 'Rotación: activa' : 'Rotación: apagada';

            if (temporizadorRotacion !== null) {
                clearInterval(temporizadorRotacion);
                temporizadorRotacion = null;
            }

            if (rotando) {
                temporizadorRotacion = setInterval(function () {
                    indiceRotacion += 1;
                    aplicarRotacion();
                }, ROTACION);
            }

            aplicarRotacion();
        });
    }

    if (botonPantalla) {
        botonPantalla.addEventListener('click', function () {
            if (document.fullscreenElement) {
                document.exitFullscreen();
            } else if (document.documentElement.requestFullscreen) {
                document.documentElement.requestFullscreen();
            }
        });
    }

    var territorio = raizSala.querySelector('[data-territorio]');

    if (territorio && window.TableroTerritorio) {
        var cadena = {};

        try {
            cadena = JSON.parse(territorio.getAttribute('data-cadena') || '{}') || {};
        } catch (error) {
            cadena = {};
        }

        window.TableroTerritorio.iniciar(territorio, {
            cargo: '',
            cadena: cadena,
            onCambio: function (elegido) {
                estado.ambito = elegido.ambito;
                estado.ambitoId = String(elegido.id);

                if (window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', '/dia-d/sala?eleccion=' + encodeURIComponent(estado.eleccion)
                        + '&scope_type=' + encodeURIComponent(estado.ambito) + '&scope_id=' + encodeURIComponent(estado.ambitoId));
                }

                reiniciar();
            }
        });
    }

    actualizarReloj();
    setInterval(actualizarReloj, 1000);
    reiniciar();
})();
