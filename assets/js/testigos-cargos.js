/**
 * Cargos por mesa disponibles sin conexion (PWA de testigos).
 *
 * El catalogo de cargos de una eleccion se filtra por el territorio de la mesa
 * (?mesa_id=). Para que la primera apertura de una mesa sin red tambien muestre
 * solo los cargos que le aplican, al cargar "mis mesas" con red se piden los
 * cargos filtrados de CADA mesa asignada: el trabajador de servicio guarda cada
 * respuesta por su URL exacta (testigos-sw.js, rutas de datos) y sin red la
 * devuelve marcada como copia.
 *
 * Aqui no hay DOM ni acceso directo a la red: todo recibe una funcion
 * `pedir(metodo, ruta)` que devuelve una promesa de {ok, datos, desdeCache},
 * la misma de la pagina (api.pedir). Asi se prueba con node:test.
 */
(function (raiz) {
    'use strict';

    /** Cuantas mesas se precargan a la vez: poco, para no competir con el resto de la pantalla. */
    var CONCURRENCIA = 3;

    function urlCargos(eleccionId) {
        return '/api/preconteo/elecciones/' + encodeURIComponent(eleccionId) + '/cargos';
    }

    /** URL de los cargos de una eleccion filtrados por la mesa. */
    function urlCargosDeMesa(eleccionId, mesaId) {
        return urlCargos(eleccionId) + '?mesa_id=' + encodeURIComponent(mesaId);
    }

    /** Identificadores de mesa unicos y validos, en el orden recibido. */
    function idsDeMesas(mesas) {
        var vistos = {};
        var ids = [];

        (mesas || []).forEach(function (mesa) {
            var id = mesa && mesa.id;

            if ((id === 0 || id) && !vistos[id]) {
                vistos[id] = true;
                ids.push(id);
            }
        });

        return ids;
    }

    /**
     * Precarga (y deja en el cache del trabajador de servicio) los cargos
     * filtrados de cada mesa. Un fallo en una mesa no detiene las demas.
     *
     * @returns {Promise<{precargadas: number, fallidas: number}>}
     */
    function precargarCargos(pedir, eleccionId, mesas) {
        var ids = idsDeMesas(mesas);
        var resultado = { precargadas: 0, fallidas: 0 };
        var siguiente = 0;

        function trabajador() {
            if (siguiente >= ids.length) {
                return Promise.resolve();
            }

            var mesaId = ids[siguiente];
            siguiente += 1;

            return pedir('GET', urlCargosDeMesa(eleccionId, mesaId)).then(function (respuesta) {
                if (respuesta && respuesta.ok) {
                    resultado.precargadas += 1;
                } else {
                    resultado.fallidas += 1;
                }
            }, function () {
                resultado.fallidas += 1;
            }).then(trabajador);
        }

        var hilos = [];

        for (var i = 0; i < Math.min(CONCURRENCIA, ids.length); i += 1) {
            hilos.push(trabajador());
        }

        return Promise.all(hilos).then(function () {
            return resultado;
        });
    }

    /**
     * Cargos para abrir una mesa: los filtrados de esa mesa (de la red o de la
     * copia precargada) y, solo si no hay ni una cosa ni la otra, el catalogo
     * completo. Sin mesa se pide el catalogo completo.
     *
     * @returns {Promise<{respuesta: object, filtrado: boolean}>}
     */
    function cargosParaMesa(pedir, eleccionId, mesaId) {
        var completo = function () {
            return pedir('GET', urlCargos(eleccionId)).then(function (respuesta) {
                return { respuesta: respuesta, filtrado: false };
            });
        };

        if (!mesaId) {
            return completo();
        }

        return pedir('GET', urlCargosDeMesa(eleccionId, mesaId)).then(function (respuesta) {
            if (respuesta && respuesta.ok) {
                return { respuesta: respuesta, filtrado: true };
            }

            return completo();
        }, completo);
    }

    var exportado = {
        urlCargosDeMesa: urlCargosDeMesa,
        idsDeMesas: idsDeMesas,
        precargarCargos: precargarCargos,
        cargosParaMesa: cargosParaMesa
    };

    raiz.TestigosCargos = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
