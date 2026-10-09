/**
 * Trabajador de servicio de la PWA de testigos.
 *
 * Dos estrategias, una por tipo de recurso:
 *
 *  - El armazon de la aplicacion (paginas, CSS, JS) se guarda al instalar
 *    y se sirve desde el cache. Un testigo en un puesto de votacion sin
 *    cobertura tiene que poder abrir la aplicacion.
 *  - Las peticiones a la API nunca se cachean: un resultado viejo del
 *    preconteo es peor que ninguno. Si fallan, el cliente guarda el acta
 *    en su cola local y la reintenta.
 *
 * __VERSION__ la sustituye el servidor por la fecha de este archivo, de
 * modo que un despliegue nuevo invalida el cache anterior.
 */
var VERSION = 'testigos-__VERSION__';

var ARMAZON = [
    '/testigos/',
    '/testigos/acta',
    '/testigos/pendientes',
    '/testigos/perfil',
    '/assets/css/app.css',
    '/assets/js/testigos.js'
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

self.addEventListener('fetch', function (evento) {
    var peticion = evento.request;

    if (peticion.method !== 'GET') {
        return;
    }

    var url = new URL(peticion.url);

    if (url.origin !== self.location.origin) {
        return;
    }

    /* La API siempre va a la red. */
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
                return cacheada;
            });

            return cacheada || red;
        })
    );
});

/*
 * Aviso de sincronizacion: cuando el navegador recupera la red, se pide a
 * las pestanas abiertas que vacien su cola de actas pendientes.
 */
self.addEventListener('sync', function (evento) {
    if (evento.tag !== 'enviar-actas') {
        return;
    }

    evento.waitUntil(
        self.clients.matchAll({ includeUncontrolled: true }).then(function (clientes) {
            clientes.forEach(function (cliente) {
                cliente.postMessage({ tipo: 'sincronizar' });
            });
        })
    );
});
