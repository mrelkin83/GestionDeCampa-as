/**
 * Trabajador de servicio de la PWA de testigos.
 *
 * Tres estrategias, una por tipo de recurso:
 *
 *  - El armazon de la aplicacion (paginas, CSS, JS) se guarda al instalar
 *    y se sirve desde el cache, refrescandolo en segundo plano. Un testigo
 *    en un puesto de votacion sin cobertura tiene que poder abrir la
 *    aplicacion.
 *  - Los datos de consulta (mis mesas y el catalogo de cargos y
 *    candidatos) van primero a la red: una asignacion nueva debe verse al
 *    recargar con senal. El cache solo es respaldo sin conexion y la
 *    respuesta de respaldo lleva las marcas X-Desde-Cache y
 *    X-Cacheado-En para que la pagina avise "datos sin conexion".
 *  - El resto de la API nunca se cachea: un resultado viejo del
 *    preconteo es peor que ninguno.
 *
 * Ademas vacia la cola de actas con la aplicacion cerrada (Background
 * Sync), usando el mismo modulo que la pagina.
 *
 * __VERSION__ la sustituye el servidor por la fecha de los archivos de la
 * PWA, de modo que un despliegue nuevo invalida el cache anterior.
 */
importScripts('/assets/js/testigos-cola.js?v=__VERSION__');

var VERSION = 'testigos-v3-__VERSION__';

/** Si la red tarda mas que esto y hay copia guardada, se responde con la copia. */
var ESPERA_RED_MS = 8000;

var ARMAZON = [
    '/testigos/',
    '/testigos/acta',
    '/testigos/novedades',
    '/testigos/pendientes',
    '/testigos/perfil',
    '/assets/css/app.css',
    '/assets/js/testigos.js',
    '/assets/js/testigos-cola.js',
    '/assets/js/testigos-calidad-foto.js',
    '/assets/img/guia-encuadre.svg',
    '/assets/js/testigos-cargos.js',
    '/assets/js/testigos-listas.js'
];

/** Consultas que van red primero con cache de respaldo. */
var RUTAS_DATOS = [
    /^\/testigos\/mis-mesas$/,
    /^\/api\/preconteo\/elecciones$/,
    /^\/api\/preconteo\/elecciones\/\d+\/cargos$/,
    /^\/api\/preconteo\/candidatos$/
];

self.addEventListener('install', function (evento) {
    evento.waitUntil(
        caches.open(VERSION).then(function (cache) {
            return cache.addAll(ARMAZON);
        }).then(function () {
            // Entra en servicio sin esperar a que se cierren las pestanas
            // abiertas: en el dia D no hay tiempo para eso.
            return self.skipWaiting();
        })
    );
});

self.addEventListener('activate', function (evento) {
    evento.waitUntil(
        caches.keys().then(function (claves) {
            return Promise.all(claves.map(function (clave) {
                return clave === VERSION ? null : caches.delete(clave);
            }));
        }).then(function () {
            return self.clients.claim();
        })
    );
});

function esRutaDeDatos(ruta) {
    return RUTAS_DATOS.some(function (patron) {
        return patron.test(ruta);
    });
}

/** Copia la respuesta al cache anotando cuando se guardo. */
function guardarDato(peticion, respuesta) {
    return respuesta.blob().then(function (cuerpo) {
        var cabeceras = new Headers(respuesta.headers);
        cabeceras.set('X-Cacheado-En', new Date().toISOString());

        return caches.open(VERSION).then(function (cache) {
            return cache.put(peticion, new Response(cuerpo, {
                status: respuesta.status,
                statusText: respuesta.statusText,
                headers: cabeceras
            }));
        });
    });
}

/** La copia guardada, marcada como "venida del cache". */
function copiaDelCache(peticion) {
    return caches.match(peticion).then(function (cacheada) {
        if (!cacheada) {
            return null;
        }

        return cacheada.blob().then(function (cuerpo) {
            var cabeceras = new Headers(cacheada.headers);
            cabeceras.set('X-Desde-Cache', '1');

            return new Response(cuerpo, {
                status: cacheada.status,
                statusText: cacheada.statusText,
                headers: cabeceras
            });
        });
    });
}

/**
 * Red primero. Responde con la copia solo si no hay red, si el servidor
 * falla (5xx) o si tarda demasiado. Un 401/403/422 llega tal cual a la
 * pagina: una sesion vencida no debe mostrar datos viejos como si nada.
 */
function redPrimero(peticion) {
    return new Promise(function (resolver) {
        var resuelto = false;

        function responder(respuesta) {
            if (!resuelto) {
                resuelto = true;
                resolver(respuesta);
            }
        }

        var temporizador = setTimeout(function () {
            copiaDelCache(peticion).then(function (copia) {
                if (copia) {
                    responder(copia);
                }
            });
        }, ESPERA_RED_MS);

        fetch(peticion).then(function (respuesta) {
            clearTimeout(temporizador);

            if (respuesta && respuesta.status === 200) {
                guardarDato(peticion, respuesta.clone());
                responder(respuesta);

                return;
            }

            if (respuesta && respuesta.status < 500) {
                responder(respuesta);

                return;
            }

            return copiaDelCache(peticion).then(function (copia) {
                responder(copia || respuesta);
            });
        }).catch(function () {
            clearTimeout(temporizador);

            return copiaDelCache(peticion).then(function (copia) {
                responder(copia || Response.error());
            });
        });
    });
}

self.addEventListener('fetch', function (evento) {
    var peticion = evento.request;

    if (peticion.method !== 'GET') {
        return;
    }

    var url = new URL(peticion.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    /* Consultas de datos: red primero, cache solo como respaldo. */
    if (esRutaDeDatos(url.pathname)) {
        evento.respondWith(redPrimero(peticion));

        return;
    }

    /* El resto de la API siempre va a la red. */
    if (url.pathname.indexOf('/api/') === 0) {
        return;
    }

    /*
     * El resto: primero el cache y, en paralelo, se refresca para la
     * proxima vez. Asi la aplicacion abre al instante y no se queda
     * anclada a una version vieja mientras haya red.
     */
    evento.respondWith(
        caches.match(peticion).then(function (cacheada) {
            var red = fetch(peticion).then(function (respuesta) {
                if (respuesta && respuesta.status === 200) {
                    var copia = respuesta.clone();
                    caches.open(VERSION).then(function (cache) {
                        cache.put(peticion, copia);
                    });
                }

                return respuesta;
            }).catch(function () {
                // Sin red y sin copia exacta (otra cadena de consulta, p. ej.
                // /testigos/acta?mesa=3): se sirve la misma ruta sin ella.
                return cacheada || caches.match(peticion, { ignoreSearch: true });
            });

            return cacheada || red;
        })
    );
});

/** Avisa a las pestanas abiertas para que repinten los pendientes. */
function avisarAPaginas(resultado) {
    return self.clients.matchAll({ includeUncontrolled: true, type: 'window' }).then(function (clientes) {
        clientes.forEach(function (cliente) {
            cliente.postMessage({ tipo: 'cola-actualizada', resultado: resultado });
        });
    });
}

/*
 * Background Sync: el navegador lo dispara cuando vuelve la red, incluso
 * con la aplicacion cerrada. Se envia la cola de verdad desde aqui. Si
 * quedan actas por fallo pasajero se rechaza la promesa, y el navegador
 * reprograma el evento con su propio retardo.
 */
self.addEventListener('sync', function (evento) {
    if (evento.tag !== 'enviar-actas') {
        return;
    }

    evento.waitUntil(
        self.TestigosCola.enviarCola().then(function (resultado) {
            return avisarAPaginas(resultado).then(function () {
                if (resultado.reintentables > 0 && !resultado.sinSesion && !resultado.sesionVencida) {
                    throw new Error('Quedan actas por enviar');
                }
            });
        })
    );
});
