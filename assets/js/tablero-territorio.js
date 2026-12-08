/**
 * Selector de territorio en cascada del tablero del Día D y de la sala de situación:
 * Departamento > Municipio > Comuna > Puesto > Mesa, acotado al territorio del cargo (lo filtra el servidor
 * en GET /dia-d/territorio). Las funciones puras (urlOpciones, padreDe, ambitoSeleccionado) se prueban con
 * node:test; iniciar() es la única que toca el DOM.
 */
(function (raiz) {
    'use strict';

    var NIVELES = ['departamento', 'municipio', 'comuna', 'puesto', 'mesa'];
    var AMBITO = { departamento: 'DEPARTAMENTO', municipio: 'MUNICIPIO', comuna: 'COMUNA', puesto: 'PUESTO', mesa: 'MESA' };

    /** Padre de un nivel según lo ya elegido: {id, tipo} o null. El puesto cuelga de la comuna o, sin ella, del municipio. */
    function padreDe(nivel, valores) {
        var v = valores || {};

        switch (nivel) {
            case 'municipio':
                return v.departamento ? { id: v.departamento, tipo: 'departamento' } : null;
            case 'comuna':
                return v.municipio ? { id: v.municipio, tipo: 'municipio' } : null;
            case 'puesto':
                if (v.comuna) {
                    return { id: v.comuna, tipo: 'comuna' };
                }

                return v.municipio ? { id: v.municipio, tipo: 'municipio' } : null;
            case 'mesa':
                return v.puesto ? { id: v.puesto, tipo: 'puesto' } : null;
            default:
                return null;
        }
    }

    function urlOpciones(nivel, padre, cargo) {
        var url = '/dia-d/territorio?nivel=' + encodeURIComponent(nivel);

        if (padre) {
            url += '&padre=' + encodeURIComponent(padre.id) + '&padre_tipo=' + encodeURIComponent(padre.tipo);
        }

        if (cargo) {
            url += '&cargo=' + encodeURIComponent(cargo);
        }

        return url;
    }

    /** Ámbito del nivel más profundo con valor: {ambito, id} o null si no hay ninguno. */
    function ambitoSeleccionado(valores) {
        var v = valores || {};

        for (var i = NIVELES.length - 1; i >= 0; i -= 1) {
            if (v[NIVELES[i]]) {
                return { ambito: AMBITO[NIVELES[i]], id: Number(v[NIVELES[i]]) };
            }
        }

        return null;
    }

    /**
     * Conecta los selects [data-nivel] de `contenedor`.
     *
     * @param {Element} contenedor
     * @param {{cargo: string|number, cadena: Object, onCambio: function({ambito: string, id: number}): void}} opciones
     */
    function iniciar(contenedor, opciones) {
        var selects = {};
        var cajas = {};
        var valores = {};
        var cargo = opciones.cargo;

        NIVELES.forEach(function (nivel) {
            selects[nivel] = contenedor.querySelector('select[data-nivel="' + nivel + '"]');
            cajas[nivel] = contenedor.querySelector('[data-nivel-caja="' + nivel + '"]') || selects[nivel].parentNode;
        });

        function vaciar(nivel, deshabilitar) {
            var select = selects[nivel];

            while (select.firstChild) {
                select.removeChild(select.firstChild);
            }

            var primera = document.createElement('option');

            primera.value = '';
            primera.textContent = nivel === 'comuna' ? 'Todas' : 'Todos';
            select.appendChild(primera);
            select.disabled = deshabilitar;
            cajas[nivel].classList.remove('hidden');
        }

        function vaciarDesde(indice) {
            for (var i = indice; i < NIVELES.length; i += 1) {
                valores[NIVELES[i]] = '';
                vaciar(NIVELES[i], true);
            }
        }

        /** Llena un nivel con las opciones de su padre. Devuelve una promesa del número de opciones. */
        function cargar(nivel, seleccion) {
            var padre = padreDe(nivel, valores);

            if (nivel !== 'departamento' && !padre) {
                vaciar(nivel, true);

                return Promise.resolve(0);
            }

            return fetch(urlOpciones(nivel, padre, cargo), { headers: { Accept: 'application/json' }, credentials: 'same-origin' })
                .then(function (respuesta) {
                    return respuesta.ok ? respuesta.json() : { data: [] };
                })
                .then(function (cuerpo) {
                    var filas = cuerpo.data || [];

                    vaciar(nivel, false);
                    filas.forEach(function (fila) {
                        var opcion = document.createElement('option');

                        opcion.value = String(fila.id);
                        opcion.textContent = fila.nombre;
                        selects[nivel].appendChild(opcion);
                    });

                    if (filas.length === 0 && nivel === 'comuna') {
                        // Municipio sin comunas: el puesto cuelga directamente del municipio.
                        cajas[nivel].classList.add('hidden');
                    }

                    if (seleccion) {
                        selects[nivel].value = String(seleccion);
                        valores[nivel] = selects[nivel].value;
                    }

                    return filas.length;
                })
                .catch(function () {
                    vaciar(nivel, true);

                    return 0;
                });
        }

        /** Carga el nivel siguiente si procede (el puesto espera a la comuna cuando el municipio las tiene). */
        function cargarSiguiente(indice, cadena) {
            if (indice >= NIVELES.length) {
                return Promise.resolve();
            }

            var nivel = NIVELES[indice];

            return cargar(nivel, cadena ? cadena[nivel] : null).then(function (n) {
                var elegido = valores[nivel];

                if (elegido) {
                    return cargarSiguiente(indice + 1, cadena);
                }

                // Sin elección en este nivel: la comuna es opcional (el puesto cuelga del municipio si no se elige).
                if (nivel === 'comuna') {
                    return cargarSiguiente(indice + 1, cadena);
                }

                vaciarDesde(indice + 1);

                return undefined;
            });
        }

        NIVELES.forEach(function (nivel, indice) {
            selects[nivel].addEventListener('change', function () {
                valores[nivel] = selects[nivel].value;
                vaciarDesde(indice + 1);

                var terminado = valores[nivel] || nivel === 'comuna' ? cargarSiguiente(indice + 1, null) : Promise.resolve();
                var elegido = ambitoSeleccionado(valores);

                if (elegido && typeof opciones.onCambio === 'function') {
                    opciones.onCambio(elegido);
                }

                return terminado;
            });
        });

        vaciarDesde(0);

        return cargarSiguiente(0, opciones.cadena || {});
    }

    var exportado = {
        NIVELES: NIVELES,
        padreDe: padreDe,
        urlOpciones: urlOpciones,
        ambitoSeleccionado: ambitoSeleccionado,
        iniciar: iniciar
    };

    raiz.TableroTerritorio = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
