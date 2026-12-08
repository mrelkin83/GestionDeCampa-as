/**
 * Marcador de votantes (/logistica/movilizacion/marcar), pensado para el celular (360 px): buscador por cedula o
 * nombre, filtros por puesto y lider, boton grande "Ya voto" con deshacer, casilla "Necesita transporte" y
 * punto de encuentro. Las acciones son OPTIMISTAS: la pantalla cambia al instante y, si el servidor falla,
 * se revierte y se avisa. Se registra participacion, nunca por quien voto.
 * La configuracion viaja en data-* (CSP bloqueante: nada en linea).
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-marcador]');
    var Vista = window.MovilizacionVista;

    if (!raiz || !Vista) {
        return;
    }

    var urlLista = raiz.getAttribute('data-lista-url');
    var base = raiz.getAttribute('data-base-url');
    var csrf = raiz.getAttribute('data-csrf');
    var puntos = [];

    try {
        puntos = JSON.parse(raiz.getAttribute('data-puntos') || '[]');
    } catch (e) {
        puntos = [];
    }

    var lista = raiz.querySelector('[data-lista]');
    var aviso = raiz.querySelector('[data-aviso]');
    var cuenta = raiz.querySelector('[data-cuenta]');
    var masBoton = raiz.querySelector('[data-mas]');
    var formulario = raiz.querySelector('[data-filtros]');
    var buscador = raiz.querySelector('[data-buscar]');
    var datos = {}; // id -> votante, para poder revertir una accion optimista
    var pagina = 1;
    var ultima = 1;
    var temporizador = null;
    var generacion = 0;

    function mostrarAviso(texto) {
        aviso.textContent = texto || '';
        aviso.classList.toggle('hidden', !texto);
    }

    function pintar(v) {
        var actual = lista.querySelector('[data-votante="' + v.id + '"]');
        var html = document.createElement('div');

        html.innerHTML = Vista.votanteHtml(v, puntos);

        if (actual) {
            actual.replaceWith(html.firstChild);
        }
    }

    function parametros(nuevaPagina) {
        var params = new URLSearchParams(new FormData(formulario));

        params.set('page', String(nuevaPagina));

        return params.toString();
    }

    function cargar(reiniciar) {
        var miGeneracion = ++generacion;

        if (reiniciar) {
            pagina = 1;
            lista.innerHTML = '';
            datos = {};
        } else {
            pagina += 1;
        }

        mostrarAviso('');

        fetch(urlLista + '?' + parametros(pagina), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }

                return r.json();
            })
            .then(function (json) {
                if (miGeneracion !== generacion) {
                    return;
                }

                (json.data || []).forEach(function (v) {
                    datos[v.id] = v;
                    lista.insertAdjacentHTML('beforeend', Vista.votanteHtml(v, puntos));
                });

                ultima = (json.meta && json.meta.last_page) || 1;
                cuenta.textContent = Vista.fmt(json.meta ? json.meta.total : 0) + ' personas';
                masBoton.classList.toggle('hidden', pagina >= ultima);

                if (!json.data || (json.data.length === 0 && pagina === 1)) {
                    lista.innerHTML = '<li class="rounded-lg border border-dashed border-gray-300 bg-white px-4 py-8 text-center text-sm text-gray-500">No se encontro a nadie con ese filtro.</li>';
                }
            })
            .catch(function () {
                if (miGeneracion === generacion) {
                    mostrarAviso('No se pudo cargar la lista. Revisa la conexion e intenta de nuevo.');
                }
            });
    }

    function enviar(ruta, cuerpo) {
        return fetch(base + '/' + ruta, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
            body: JSON.stringify(cuerpo)
        }).then(function (r) {
            return r.json().catch(function () {
                return {};
            }).then(function (json) {
                if (!r.ok || json.success === false) {
                    var mensaje = json.message || 'No se pudo guardar.';

                    if (json.errors) {
                        mensaje = Object.keys(json.errors).map(function (k) {
                            return json.errors[k].join(' ');
                        }).join(' ');
                    }

                    throw new Error(mensaje);
                }

                return json;
            });
        });
    }

    function cambiarVoto(id, voto) {
        var anterior = Object.assign({}, datos[id]);

        // Optimista: se pinta ya; si falla se revierte.
        datos[id].ya_voto = voto;
        datos[id].ya_voto_at = voto ? new Date().toISOString().replace('T', ' ').substring(0, 19) : null;
        pintar(datos[id]);
        mostrarAviso('');

        enviar('votantes/' + id + '/voto', { ya_voto: voto }).catch(function (error) {
            datos[id] = anterior;
            pintar(anterior);
            mostrarAviso('No se guardo la marca de ' + anterior.nombre + ': ' + error.message);
        });
    }

    function cambiarTransporte(id, necesita, punto) {
        var anterior = Object.assign({}, datos[id]);

        datos[id].necesita_transporte = necesita;
        datos[id].punto_encuentro_id = necesita ? punto : null;
        pintar(datos[id]);
        mostrarAviso('');

        enviar('votantes/' + id + '/transporte', { necesita_transporte: necesita, punto_encuentro_id: necesita && punto ? punto : null })
            .catch(function (error) {
                datos[id] = anterior;
                pintar(anterior);
                mostrarAviso('No se guardo el transporte de ' + anterior.nombre + ': ' + error.message);
            });
    }

    lista.addEventListener('click', function (evento) {
        var el = evento.target.closest('[data-accion]');

        if (!el) {
            return;
        }

        var id = el.getAttribute('data-id');
        var accion = el.getAttribute('data-accion');

        if (accion === 'votar') {
            cambiarVoto(id, true);
        } else if (accion === 'deshacer') {
            if (window.confirm('Quitar la marca de "ya voto" de ' + datos[id].nombre + '?')) {
                cambiarVoto(id, false);
            }
        }
    });

    lista.addEventListener('change', function (evento) {
        var el = evento.target.closest('[data-accion]');

        if (!el) {
            return;
        }

        var id = el.getAttribute('data-id');
        var accion = el.getAttribute('data-accion');

        if (accion === 'transporte') {
            cambiarTransporte(id, el.checked, datos[id].punto_encuentro_id);
        } else if (accion === 'punto') {
            cambiarTransporte(id, true, el.value ? parseInt(el.value, 10) : null);
        }
    });

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        cargar(true);
    });

    formulario.querySelectorAll('select').forEach(function (campo) {
        campo.addEventListener('change', function () {
            cargar(true);
        });
    });

    if (buscador) {
        buscador.addEventListener('input', function () {
            window.clearTimeout(temporizador);
            temporizador = window.setTimeout(function () {
                cargar(true);
            }, 350);
        });
    }

    masBoton.addEventListener('click', function () {
        cargar(false);
    });

    cargar(true);
})();
