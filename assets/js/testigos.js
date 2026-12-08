/**
 * PWA de testigos: sesion, captura de actas y pantallas.
 *
 * Lo esencial del dia D es que un acta no se pierda. Por eso todo lo que
 * el testigo escribe se guarda primero en IndexedDB y solo despues se
 * intenta enviar: si no hay cobertura, el acta espera en la cola y se
 * manda en cuanto vuelva la red.
 *
 * La cola, el envio y las funciones puras (uuid, suma, backoff) viven en
 * testigos-cola.js, que comparten esta pagina y el trabajador de
 * servicio: asi el envio con la aplicacion cerrada (Background Sync) usa
 * exactamente la misma logica.
 *
 * El token de la API vive en localStorage porque la aplicacion debe poder
 * arrancar sin red, y se copia a IndexedDB porque el trabajador de
 * servicio no puede leer localStorage.
 */
(function () {
    'use strict';

    var Cola = window.TestigosCola;

    if (!Cola) {
        // Sin el modulo compartido no hay cola: se avisa en vez de fallar callado.
        document.addEventListener('DOMContentLoaded', function () {
            var nodo = document.querySelector('[data-aviso]');

            if (nodo) {
                nodo.textContent = 'No se pudo cargar la aplicacion. Recarga la pagina.';
                nodo.className = 'mt-3 rounded-lg bg-red-50 px-3 py-2 text-sm text-red-800';
            }
        });

        return;
    }

    var cola = Cola.cola;
    var CLAVE_TOKEN = 'testigos.token';
    var CLAVE_USUARIO = 'testigos.usuario';

    var escapar = Cola.escapar;
    var Cargos = window.TestigosCargos;
    var Listas = window.TestigosListas;

    /** Borra del cache del trabajador de servicio los datos propios del usuario (sus mesas). */
    function limpiarCacheDatos() {
        if (!window.caches) {
            return Promise.resolve();
        }

        return window.caches.keys().then(function (claves) {
            return Promise.all(claves.map(function (clave) {
                return window.caches.open(clave).then(function (cache) {
                    return cache.delete('/testigos/mis-mesas');
                });
            }));
        }).catch(function () {
            // Sin acceso al cache no hay nada que limpiar.
        });
    }

    var api = {
        token: function () {
            try {
                return window.localStorage.getItem(CLAVE_TOKEN);
            } catch (error) {
                return null;
            }
        },

        usuario: function () {
            try {
                return JSON.parse(window.localStorage.getItem(CLAVE_USUARIO) || 'null');
            } catch (error) {
                return null;
            }
        },

        /** Guarda la sesion en localStorage y en IndexedDB (para el trabajador de servicio). */
        guardarSesion: function (token, usuario) {
            window.localStorage.setItem(CLAVE_TOKEN, token);
            window.localStorage.setItem(CLAVE_USUARIO, JSON.stringify(usuario));

            // Un usuario nuevo no debe ver, sin red, las mesas del anterior.
            return limpiarCacheDatos().then(function () {
                return Cola.sesion.guardarToken(token);
            }).catch(function () {
                // Sin IndexedDB solo se pierde el envio con la app cerrada.
            });
        },

        /** Borra el token de los dos sitios y las mesas guardadas en el cache. */
        cerrarSesion: function () {
            try {
                window.localStorage.removeItem(CLAVE_TOKEN);
                window.localStorage.removeItem(CLAVE_USUARIO);
            } catch (error) {
                // localStorage no disponible: nada que borrar ahi.
            }

            return Cola.sesion.borrarToken().catch(function () {
                // Sin IndexedDB no hay copia que borrar.
            }).then(limpiarCacheDatos);
        },

        /** Peticion a la API con el token puesto. */
        pedir: function (metodo, ruta, cuerpo) {
            var opciones = {
                method: metodo,
                headers: { Accept: 'application/json' }
            };

            var token = api.token();

            if (token) {
                opciones.headers.Authorization = 'Bearer ' + token;
            }

            if (cuerpo !== undefined) {
                opciones.headers['Content-Type'] = 'application/json';
                opciones.body = JSON.stringify(cuerpo);
            }

            return fetch(ruta, opciones).then(function (respuesta) {
                return respuesta.json().catch(function () {
                    return {};
                }).then(function (datos) {
                    return {
                        ok: respuesta.ok,
                        estado: respuesta.status,
                        datos: datos,
                        // El trabajador de servicio marca las copias del cache.
                        desdeCache: respuesta.headers.get('X-Desde-Cache') === '1',
                        cacheadoEn: respuesta.headers.get('X-Cacheado-En')
                    };
                });
            });
        }
    };

    /** Registra Background Sync para que el navegador envie la cola aunque se cierre la app. */
    function registrarSincronizacion() {
        if (!('serviceWorker' in navigator)) {
            return;
        }

        navigator.serviceWorker.ready.then(function (registro) {
            if ('sync' in registro) {
                return registro.sync.register('enviar-actas');
            }
        }).catch(function () {
            // Sin Background Sync (iOS/Safari) queda el reintento con backoff.
        });
    }

    /** Guarda en la cola y pide la sincronizacion en segundo plano. */
    function encolar(acta) {
        return cola.encolar(acta).then(function (guardada) {
            registrarSincronizacion();

            return guardada;
        });
    }

    /* ----------------------------------------------------------------
     * Sincronizacion
     * ---------------------------------------------------------------- */

    var RESULTADO_VACIO = {
        omitida: true,
        enviadas: 0,
        duplicadas: 0,
        rechazadas: [],
        avisosNuevos: 0,
        pendientes: 0,
        reintentables: 0,
        sesionVencida: false
    };

    var sincronizando = null;
    var fallosSeguidos = 0;
    var temporizador = null;

    /** Lo define la pantalla de novedades: se llama cada vez que se repinta la cola. */
    var repintarNovedades = null;

    function sincronizar() {
        if (sincronizando) {
            return sincronizando;
        }

        var token = api.token();

        if (!navigator.onLine || !token) {
            return Promise.resolve(RESULTADO_VACIO);
        }

        sincronizando = Cola.enviarCola({ token: token }).then(function (resultado) {
            sincronizando = null;

            return resultado;
        }, function () {
            sincronizando = null;

            return RESULTADO_VACIO;
        });

        return sincronizando;
    }

    /** Avisa de lo que el testigo tiene que saber tras un envio: rechazos, fotos y sesion. */
    function notificarResultado(resultado) {
        if (!resultado) {
            return;
        }

        if (resultado.rechazadas && resultado.rechazadas.length > 0) {
            var primera = resultado.rechazadas[0];
            var cosa = primera.tipo === 'incidencia' ? 'una incidencia'
                : (primera.tipo === 'reclamacion' ? 'una reclamacion' : 'un acta');

            mostrar('[data-aviso]', resultado.rechazadas.length === 1
                ? 'El servidor rechazo ' + cosa + ': ' + primera.motivo + ' Revisa "Pendientes".'
                : 'El servidor rechazo ' + resultado.rechazadas.length + ' envios. Revisa "Pendientes".', 'error');
        } else if (resultado.avisosNuevos > 0) {
            mostrar('[data-aviso]', 'El servidor no acepto algunas fotos. Revisa "Pendientes" y reenvia la foto.', 'error');
        } else if (resultado.sesionVencida) {
            mostrar('[data-aviso]', 'Tu sesion vencio. Sal y vuelve a entrar para enviar lo guardado.', 'error');
        }

        pintarEnlacesReclamar(resultado.alertasCriticas);
    }

    /**
     * Si un acta enviada quedo con alertas CRITICAL (p. ej. la suma no cuadra),
     * ofrece registrar una reclamacion por esa mesa con los datos precargados.
     */
    function pintarEnlacesReclamar(criticas) {
        var contenedor = document.querySelector('[data-reclamar-avisos]');

        if (!contenedor || !criticas || criticas.length === 0) {
            return;
        }

        contenedor.innerHTML = criticas.map(function (critica) {
            var enlace = '/testigos/novedades?reclamar=1&mesa=' + encodeURIComponent(critica.mesaId)
                + '&numero=' + encodeURIComponent(critica.mesaNumero || '')
                + (critica.cargoId ? '&cargo=' + encodeURIComponent(critica.cargoId) : '')
                + (critica.recordId ? '&acta=' + encodeURIComponent(critica.recordId) : '')
                + (critica.tipos.indexOf('SUMA_INVALIDA') >= 0 ? '&causal=error_aritmetico' : '');

            return '<div class="rounded-xl border border-red-300 bg-red-50 p-3">'
                + '<p class="text-sm font-medium text-red-900">El acta de la mesa ' + escapar(critica.mesaNumero || critica.mesaId)
                + ' quedo con una alerta critica (' + escapar(critica.tipos.join(', ')) + ').</p>'
                + '<p class="mt-1 text-xs text-red-900">Si los jurados no la corrigieron, presenta tu reclamacion por escrito '
                + 'antes de firmar el acta y registrala aqui.</p>'
                + '<a href="' + escapar(enlace) + '" class="mt-2 inline-block rounded-lg bg-red-600 px-3 py-1.5 text-xs font-medium text-white">'
                + 'Registrar reclamacion por esta mesa</a></div>';
        }).join('');
        contenedor.classList.remove('hidden');
    }

    /**
     * Un ciclo de envio: sincroniza, repinta y, si quedan actas por fallo
     * pasajero, programa el siguiente intento con backoff exponencial
     * (30 s, 1, 2, 5 y 10 min). Es el respaldo donde no hay Background
     * Sync; los eventos online y visibilitychange lo reinician.
     */
    function ciclo() {
        window.clearTimeout(temporizador);
        temporizador = null;

        return sincronizar().then(function (resultado) {
            if (!resultado.omitida) {
                notificarResultado(resultado);

                if (resultado.enviadas > 0) {
                    fallosSeguidos = 0;
                }

                if (resultado.reintentables > 0 && !resultado.sesionVencida) {
                    fallosSeguidos += 1;
                    temporizador = window.setTimeout(ciclo, Cola.esperaSegundos(fallosSeguidos) * 1000);
                } else {
                    fallosSeguidos = 0;
                }
            }

            return pintarPendientes().then(function () {
                return resultado;
            });
        });
    }

    /* ----------------------------------------------------------------
     * Interfaz
     * ---------------------------------------------------------------- */

    function mostrar(selector, texto, tipo) {
        var nodo = document.querySelector(selector);

        if (!nodo) {
            return;
        }

        nodo.textContent = texto;
        nodo.className = 'mt-3 rounded-lg px-3 py-2 text-sm ' + (tipo === 'error'
            ? 'bg-red-50 text-red-800'
            : 'bg-green-50 text-green-800');
        nodo.classList.remove('hidden');
    }

    function pintarEstadoRed() {
        var nodo = document.querySelector('[data-red]');

        if (!nodo) {
            return;
        }

        var enLinea = navigator.onLine;
        nodo.textContent = enLinea ? 'En linea' : 'Sin conexion';
        nodo.className = 'rounded-full px-2 py-0.5 text-xs ' + (enLinea
            ? 'bg-green-100 text-green-800'
            : 'bg-amber-100 text-amber-800');
    }

    /** Marca visible cuando los datos vienen del cache y no del servidor. */
    function avisarDatosCache(respuesta, puedeOcultar) {
        var nodo = document.querySelector('[data-datos-cache]');

        if (!nodo) {
            return;
        }

        if (respuesta.desdeCache) {
            var fecha = respuesta.cacheadoEn ? new Date(respuesta.cacheadoEn) : null;
            var hora = fecha && !isNaN(fecha.getTime())
                ? fecha.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit' })
                : null;

            nodo.textContent = hora
                ? 'Datos sin conexion, actualizados a las ' + hora + '.'
                : 'Datos sin conexion, sin hora de actualizacion.';
            nodo.classList.remove('hidden');
        } else if (puedeOcultar) {
            nodo.classList.add('hidden');
        }
    }

    function pintarAvisosFotos(contenedor) {
        return Cola.avisos.listar().then(function (lista) {
            if (!contenedor) {
                return;
            }

            contenedor.innerHTML = lista.map(function (aviso) {
                var esNovedad = aviso.tipo === 'incidencia' || aviso.tipo === 'reclamacion';
                var destino = esNovedad
                    ? '/testigos/novedades'
                    : (aviso.mesaId
                        ? '/testigos/acta?mesa=' + encodeURIComponent(aviso.mesaId)
                            + '&numero=' + encodeURIComponent(aviso.mesaNumero || '')
                        : '/testigos/acta');
                var sujeto = aviso.tipo === 'incidencia' ? 'La incidencia'
                    : (aviso.tipo === 'reclamacion' ? 'La reclamacion' : 'El acta');

                return '<div class="rounded-xl border border-amber-300 bg-amber-50 p-3">'
                    + '<p class="text-sm font-medium text-amber-900">Fotos no aceptadas</p>'
                    + '<p class="mt-1 text-sm text-amber-900">' + escapar(sujeto)
                    + (aviso.mesaNumero || aviso.mesaId ? ' de la mesa ' + escapar(aviso.mesaNumero || aviso.mesaId) : '')
                    + (aviso.cargo ? ' (' + escapar(aviso.cargo) + ')' : '')
                    + ' se envio, pero el servidor no acepto ' + escapar(aviso.cantidad)
                    + (Number(aviso.cantidad) === 1 ? ' foto' : ' fotos')
                    + (esNovedad
                        ? '. Debes reenviar la foto: vuelve a registrarla con la foto.</p>'
                        : '. Debes reenviar la foto: vuelve a capturar el acta con las fotos.</p>')
                    + '<div class="mt-2 flex gap-2">'
                    + '<a href="' + escapar(destino) + '" class="rounded-lg bg-amber-600 px-3 py-1.5 text-xs font-medium text-white">Reenviar foto</a>'
                    + '<button type="button" data-aviso-entendido="' + escapar(aviso.id) + '"'
                    + ' class="rounded-lg border border-amber-400 px-3 py-1.5 text-xs font-medium text-amber-900">Entendido</button>'
                    + '</div></div>';
            }).join('');
        });
    }

    /** Titulo de un elemento de la cola: acta, llegada, incidencia o reclamacion. */
    function tituloDeCola(acta) {
        if (acta.tipo === 'llegada') {
            return 'Llegada a ' + (acta.puestoNombre || 'mi puesto');
        }

        if (acta.tipo === 'incidencia' || acta.tipo === 'reclamacion') {
            return (acta.tipo === 'incidencia' ? 'Incidencia' : 'Reclamacion')
                + (acta.etiqueta ? ' - ' + acta.etiqueta : '')
                + (acta.mesaNumero ? ' (mesa ' + acta.mesaNumero + ')' : '');
        }

        return 'Mesa ' + (acta.mesaNumero || acta.cuerpo.polling_table_id)
            + (acta.cargoNombre ? ' - ' + acta.cargoNombre : '');
    }

    function pintarPendientes() {
        var contador = document.querySelector('[data-pendientes-contador]');
        var lista = document.querySelector('[data-pendientes-lista]');
        var avisosFotos = document.querySelector('[data-avisos-lista]');

        return cola.listar().then(function (actas) {
            if (contador) {
                contador.textContent = String(actas.length);
            }

            if (repintarNovedades) {
                repintarNovedades(actas);
            }

            if (!lista) {
                return;
            }

            if (actas.length === 0) {
                lista.innerHTML = '<li class="px-4 py-8 text-center text-sm text-gray-500">'
                    + 'No hay actas esperando. Todo enviado.</li>';

                return;
            }

            lista.innerHTML = actas.map(function (acta) {
                var titulo = tituloDeCola(acta);
                var estado = '';

                if (acta.rechazada) {
                    estado = '<p class="mt-1 rounded-lg bg-red-50 px-2 py-1 text-xs text-red-700">'
                        + '<span class="font-semibold">Rechazada por el servidor:</span> '
                        + escapar(acta.motivoRechazo || acta.ultimoError || 'sin detalle') + '</p>';
                } else if (acta.ultimoError) {
                    estado = '<p class="mt-1 text-xs text-red-600">Ultimo error: ' + escapar(acta.ultimoError) + '</p>';
                }

                return '<li class="border-b border-gray-100 px-4 py-3">'
                    + '<p class="text-sm font-medium text-gray-900">' + escapar(titulo) + '</p>'
                    + '<p class="text-xs text-gray-500">Guardada ' + escapar(new Date(acta.creada).toLocaleString('es-CO'))
                    + ' &middot; intentos: ' + escapar(acta.intentos || 0) + '</p>'
                    + estado
                    + '<div class="mt-2 flex gap-2">'
                    + '<button type="button" data-accion="reintentar" data-id="' + escapar(acta.id) + '"'
                    + ' class="rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-medium text-white">Reintentar ahora</button>'
                    + '<button type="button" data-accion="descartar" data-id="' + escapar(acta.id) + '"'
                    + ' class="rounded-lg border border-red-200 px-3 py-1.5 text-xs font-medium text-red-700">Descartar</button>'
                    + '</div></li>';
            }).join('');
        }).then(function () {
            return pintarAvisosFotos(avisosFotos);
        }).catch(function () {
            // Sin IndexedDB no hay cola que mostrar.
        });
    }

    /* Acciones por acta en Pendientes: reintentar y descartar. */
    var listaPendientes = document.querySelector('[data-pendientes-lista]');

    if (listaPendientes) {
        listaPendientes.addEventListener('click', function (evento) {
            var boton = evento.target.closest('[data-accion]');

            if (!boton) {
                return;
            }

            var id = Number(boton.getAttribute('data-id'));

            if (boton.getAttribute('data-accion') === 'descartar') {
                if (!window.confirm('Descartar este envio? Se borra del telefono y no se enviara.')) {
                    return;
                }

                cola.quitar(id).then(pintarPendientes);

                return;
            }

            boton.disabled = true;

            // Reabrir devuelve una rechazada a la cola activa; en una acta normal no cambia nada.
            cola.reabrir(id).then(ciclo).then(function (resultado) {
                if (resultado.omitida) {
                    mostrar('[data-aviso]', 'Sin conexion o sin sesion: se reintentara solo cuando vuelva la senal.', 'error');
                } else if (resultado.enviadas > 0 && resultado.rechazadas.length === 0) {
                    mostrar('[data-aviso]', 'Enviado.', 'exito');
                }
            });
        });
    }

    var avisosFotosContenedor = document.querySelector('[data-avisos-lista]');

    if (avisosFotosContenedor) {
        avisosFotosContenedor.addEventListener('click', function (evento) {
            var boton = evento.target.closest('[data-aviso-entendido]');

            if (boton) {
                Cola.avisos.quitar(Number(boton.getAttribute('data-aviso-entendido'))).then(pintarPendientes);
            }
        });
    }

    /* ----------------------------------------------------------------
     * Llegada al puesto (dia D)
     * ---------------------------------------------------------------- */

    /** Posicion GPS si el telefono la da a tiempo; si no, null (la llegada se registra igual). */
    function obtenerPosicion() {
        return new Promise(function (resolver) {
            if (!navigator.geolocation) {
                resolver(null);

                return;
            }

            navigator.geolocation.getCurrentPosition(function (posicion) {
                resolver({ latitud: posicion.coords.latitude, longitud: posicion.coords.longitude });
            }, function () {
                resolver(null);
            }, { enableHighAccuracy: true, timeout: 8000, maximumAge: 60000 });
        });
    }

    /**
     * Marca "Llegue a mi puesto". Con red se envia ya; sin red (o si falla) la
     * llegada queda en la misma cola de IndexedDB que las actas, con la hora
     * real en que se toco el boton, y se manda al volver la conexion.
     */
    function registrarLlegada(puestoId, puestoNombre, boton) {
        boton.disabled = true;

        obtenerPosicion().then(function (posicion) {
            var cuerpo = { puesto_id: puestoId, registrada_at: new Date().toISOString() };

            if (posicion) {
                cuerpo.latitud = posicion.latitud;
                cuerpo.longitud = posicion.longitud;
            }

            var guardarEnCola = function () {
                return encolar({ tipo: 'llegada', puestoNombre: puestoNombre, cuerpo: cuerpo }).then(function () {
                    mostrar('[data-aviso]', 'Sin conexion: tu llegada quedo guardada y se enviara sola cuando haya senal.', 'exito');

                    return pintarPendientes();
                });
            };

            if (!navigator.onLine) {
                return guardarEnCola();
            }

            return api.pedir('POST', '/api/testigos/llegada', cuerpo).then(function (respuesta) {
                if (!respuesta.ok) {
                    mostrar('[data-aviso]', respuesta.datos.message || 'No se pudo registrar la llegada.', 'error');

                    return null;
                }

                var datos = respuesta.datos.data || {};
                var avisos = (datos.advertencias || []).map(function (a) {
                    return a.mensaje;
                }).join(' ');

                mostrar('[data-aviso]', 'Llegada registrada. ' + avisos, datos.fuera_de_rango ? 'error' : 'exito');

                return pintarMesas();
            }).catch(guardarEnCola);
        }).then(function () {
            boton.disabled = false;
        });
    }

    function pintarLlegadas(mesas, llegadas) {
        var contenedor = document.querySelector('[data-llegadas]');

        if (!contenedor) {
            return;
        }

        var puestos = {};

        mesas.forEach(function (mesa) {
            if (mesa.puesto_id && !puestos[mesa.puesto_id]) {
                puestos[mesa.puesto_id] = mesa.puesto;
            }
        });

        var hechas = {};

        llegadas.forEach(function (llegada) {
            hechas[llegada.puesto_id] = llegada;
        });

        while (contenedor.firstChild) {
            contenedor.removeChild(contenedor.firstChild);
        }

        Object.keys(puestos).forEach(function (puestoId) {
            var caja = document.createElement('div');
            caja.className = 'flex items-center justify-between gap-3 rounded-xl border border-gray-200 bg-white px-4 py-3';

            var texto = document.createElement('p');
            texto.className = 'text-sm font-medium text-gray-900';
            texto.textContent = puestos[puestoId];
            caja.appendChild(texto);

            var llegada = hechas[puestoId];

            if (llegada && llegada.llegada_at) {
                var listo = document.createElement('span');
                listo.className = 'whitespace-nowrap rounded-full bg-green-100 px-3 py-1 text-xs font-medium text-green-800';
                listo.textContent = 'Llegaste ' + String(llegada.llegada_at).slice(11, 16);
                caja.appendChild(listo);
            } else {
                var boton = document.createElement('button');
                boton.type = 'button';
                boton.setAttribute('data-llegue', puestoId);
                boton.className = 'whitespace-nowrap rounded-lg bg-green-600 px-3 py-2 text-sm font-medium text-white disabled:opacity-50';
                boton.textContent = 'Llegue a mi puesto';
                boton.addEventListener('click', function () {
                    registrarLlegada(Number(puestoId), puestos[puestoId], boton);
                });
                caja.appendChild(boton);
            }

            contenedor.appendChild(caja);
        });
    }

    /** Precarga los cargos de cada mesa asignada (no bloquea ni avisa si falla). */
    function precargarCargosDeMesas(mesas) {
        if (!Cargos || mesas.length === 0) {
            return;
        }

        api.pedir('GET', '/api/preconteo/elecciones').then(function (respuesta) {
            var elecciones = respuesta.ok ? (respuesta.datos.data || []) : [];

            if (elecciones.length > 0) {
                return Cargos.precargarCargos(api.pedir, elecciones[0].id, mesas);
            }
        }).catch(function () {
            // Sin red o con error: la mesa se abrira con el catalogo completo.
        });
    }

    function pintarMesas() {
        var lista = document.querySelector('[data-mesas]');

        if (!lista) {
            return;
        }

        return api.pedir('GET', '/testigos/mis-mesas').then(function (respuesta) {
            avisarDatosCache(respuesta, true);

            if (!respuesta.ok) {
                lista.innerHTML = '<p class="py-8 text-center text-sm text-gray-500">'
                    + 'No se pudieron cargar las mesas. Revisa la conexion.</p>';

                return;
            }

            var mesas = respuesta.datos.data || [];

            // Con red, deja en el cache los cargos filtrados de cada mesa para abrirlas sin senal.
            if (!respuesta.desdeCache) {
                precargarCargosDeMesas(mesas);
            }

            pintarLlegadas(mesas, respuesta.datos.llegadas || []);

            if (mesas.length === 0) {
                lista.innerHTML = '<p class="py-8 text-center text-sm text-gray-500">'
                    + 'No tienes mesas asignadas todavia.</p>';

                return;
            }

            lista.innerHTML = mesas.map(function (mesa) {
                var cargos = (mesa.cargos || []).map(function (cargo) {
                    var color = cargo.estado === 'VALIDADA' ? 'bg-green-100 text-green-800'
                        : (cargo.estado === 'OBSERVADA' ? 'bg-amber-100 text-amber-800'
                            : 'bg-blue-100 text-blue-800');

                    return '<span class="mr-1 rounded-full px-2 py-0.5 text-xs ' + color + '">'
                        + escapar(cargo.cargo || 'Cargo') + ': ' + escapar(cargo.estado) + '</span>';
                }).join('');

                return '<li class="border-b border-gray-100 px-4 py-3">'
                    + '<div class="flex items-start justify-between gap-3"><div>'
                    + '<p class="text-sm font-medium text-gray-900">Mesa ' + escapar(mesa.numero) + '</p>'
                    + '<p class="text-xs text-gray-500">' + escapar(mesa.puesto) + ' &middot; ' + escapar(mesa.municipio) + '</p>'
                    + (cargos ? '<p class="mt-1">' + cargos + '</p>' : '')
                    + '</div>'
                    + '<a href="/testigos/acta?mesa=' + encodeURIComponent(mesa.id) + '&numero=' + encodeURIComponent(mesa.numero)
                    + '" class="whitespace-nowrap rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-medium text-white">'
                    + 'Capturar</a></div></li>';
            }).join('');
        }).catch(function () {
            // Sin red y sin copia en el cache: no hay mesas que mostrar.
            lista.innerHTML = '<p class="py-8 text-center text-sm text-gray-500">'
                + 'No se pudieron cargar las mesas. Revisa la conexion.</p>';
        });
    }

    /* ----------------------------------------------------------------
     * Arranque
     * ---------------------------------------------------------------- */

    function protegerPantalla() {
        var requiereSesion = document.querySelector('[data-requiere-sesion]');

        if (requiereSesion && !api.token()) {
            document.querySelectorAll('[data-si-sesion]').forEach(function (nodo) {
                nodo.classList.add('hidden');
            });
            document.querySelectorAll('[data-sin-sesion]').forEach(function (nodo) {
                nodo.classList.remove('hidden');
            });

            return false;
        }

        document.querySelectorAll('[data-sin-sesion]').forEach(function (nodo) {
            nodo.classList.add('hidden');
        });
        document.querySelectorAll('[data-si-sesion]').forEach(function (nodo) {
            nodo.classList.remove('hidden');
        });

        return true;
    }

    document.addEventListener('DOMContentLoaded', function () {
        pintarEstadoRed();

        if (!protegerPantalla()) {
            return;
        }

        var usuario = api.usuario();

        document.querySelectorAll('[data-usuario]').forEach(function (nodo) {
            nodo.textContent = usuario ? (usuario.full_name || usuario.email) : '';
        });

        // Quien ya habia entrado con la version anterior solo tiene el token
        // en localStorage: se copia a IndexedDB para el trabajador de servicio.
        Cola.sesion.guardarToken(api.token()).catch(function () {
            // Sin IndexedDB solo se pierde el envio con la app cerrada.
        });

        pintarMesas();
        pintarPendientes();
        ciclo();
    });

    window.addEventListener('online', function () {
        pintarEstadoRed();
        fallosSeguidos = 0;
        ciclo();
    });

    // Al volver a la app (iOS no tiene Background Sync) se intenta de nuevo.
    document.addEventListener('visibilitychange', function () {
        if (document.visibilityState === 'visible' && api.token()) {
            ciclo();
        }
    });

    window.addEventListener('offline', pintarEstadoRed);

    /* Entrada */
    var formularioEntrada = document.querySelector('[data-form-entrada]');

    if (formularioEntrada) {
        formularioEntrada.addEventListener('submit', function (evento) {
            evento.preventDefault();

            var datos = new FormData(formularioEntrada);

            // Un solo campo: con "@" es un correo; si no, la cedula del testigo.
            var usuarioEscrito = String(datos.get('email') || '').trim();
            var credenciales = usuarioEscrito.indexOf('@') >= 0
                ? { email: usuarioEscrito }
                : { cedula: usuarioEscrito };
            credenciales.password = datos.get('password');

            api.pedir('POST', '/api/auth/login', credenciales).then(function (respuesta) {
                if (!respuesta.ok) {
                    mostrar('[data-aviso]', respuesta.datos.message || 'No se pudo entrar.', 'error');

                    return;
                }

                return api.guardarSesion(respuesta.datos.data.token, respuesta.datos.data.user).then(function () {
                    window.location.href = '/testigos/';
                });
            }).catch(function () {
                mostrar('[data-aviso]', 'Sin conexion. Para entrar la primera vez hace falta red.', 'error');
            });
        });
    }

    /* Salida */
    var botonSalir = document.querySelector('[data-salir]');

    if (botonSalir) {
        botonSalir.addEventListener('click', function () {
            api.pedir('POST', '/api/auth/logout').catch(function () {
                // Sin red igual se cierra en el dispositivo: el token
                // caduca en el servidor por su cuenta.
            }).then(function () {
                return api.cerrarSesion();
            }).then(function () {
                window.location.href = '/testigos/';
            });
        });
    }

    /* ----------------------------------------------------------------
     * Fotos del acta
     * ---------------------------------------------------------------- */

    /*
     * De cada foto solo se conserva en memoria el Blob ya comprimido y su
     * URL de miniatura. El original se suelta apenas se comprime y el
     * data URL se genera al enviar el formulario, no antes: asi nunca hay
     * dos copias de la misma foto vivas a la vez.
     */
    var fotos = [];
    var secuenciaFoto = 0;

    /*
     * Control de calidad de la foto (testigos-calidad-foto.js): rechaza las claramente
     * ilegibles y aconseja en las mediocres. Sin ese modulo (o si falla) todo sigue como antes.
     */
    var Calidad = window.TestigosCalidadFoto || null;
    var umbralesCalidad = Calidad ? Calidad.umbralesDe(document.body.getAttribute('data-calidad-foto')) : null;
    var rechazos = Calidad ? Calidad.crearContadorRechazos(almacenSesion()) : null;
    /** Clave del acta para contar rechazos seguidos; la fija iniciarFotos. */
    var claveRechazos = function () {
        return 'general';
    };
    /** Ultima foto rechazada: es la que se envia si el testigo usa la valvula de excepcion. */
    var fotoRechazada = null;

    function almacenSesion() {
        try {
            return window.sessionStorage || null;
        } catch (error) {
            return null;
        }
    }

    function guiaOculta() {
        try {
            return window.localStorage.getItem('testigos.guia_encuadre.oculta') === '1';
        } catch (error) {
            return false;
        }
    }

    function reiniciarRechazos() {
        if (rechazos) {
            rechazos.reiniciar(claveRechazos());
        }

        fotoRechazada = null;
        pintarPanelCalidad(null);
    }

    function nodoTexto(etiqueta, clase, texto) {
        var nodo = document.createElement(etiqueta);
        nodo.className = clase;
        nodo.textContent = texto;

        return nodo;
    }

    /** Panel de "foto rechazada": motivo concreto, consejo, "Tomar otra foto" y, tras 3, la valvula. */
    function pintarPanelCalidad(rechazo) {
        var panel = document.querySelector('[data-calidad-panel]');

        if (!panel) {
            return;
        }

        while (panel.firstChild) {
            panel.removeChild(panel.firstChild);
        }

        panel.classList.toggle('hidden', !rechazo);

        if (!rechazo) {
            return;
        }

        var texto = Calidad.mensajeRechazo(rechazo.resultado);
        var caja = document.createElement('div');
        caja.className = 'rounded-lg border border-red-300 bg-red-50 p-3';
        caja.appendChild(nodoTexto('p', 'text-sm font-semibold text-red-800', texto.titulo));

        var lista = document.createElement('ul');
        lista.className = 'mt-1 space-y-1 text-xs text-red-900';
        texto.motivos.forEach(function (m) {
            var item = document.createElement('li');
            item.appendChild(nodoTexto('span', 'font-semibold', m.texto.charAt(0).toUpperCase() + m.texto.slice(1) + '. '));
            item.appendChild(document.createTextNode(m.consejo));
            lista.appendChild(item);
        });
        caja.appendChild(lista);

        var botones = document.createElement('div');
        botones.className = 'mt-3 flex flex-col gap-2';
        var repetir = nodoTexto('button', 'w-full rounded-lg bg-red-600 px-3 py-3 text-sm font-semibold text-white', 'Tomar otra foto');
        repetir.type = 'button';
        repetir.setAttribute('data-calidad-repetir', '');
        botones.appendChild(repetir);

        if (rechazo.permiteExcepcion) {
            var excepcion = document.createElement('div');
            excepcion.className = 'mt-1 rounded-lg border border-red-200 bg-white p-2';
            excepcion.appendChild(nodoTexto('p', 'text-xs text-gray-700',
                'Llevas ' + rechazo.intentos + ' fotos rechazadas. Si tu camara no logra una foto mejor, puedes enviarla para revision manual: '
                + 'un coordinador la revisara y es posible que te pida repetirla.'));

            if (rechazo.confirmando) {
                excepcion.appendChild(nodoTexto('p', 'mt-2 text-xs font-semibold text-red-800',
                    'Confirmas que quieres enviar esta foto aunque fue rechazada por calidad?'));
                var si = nodoTexto('button', 'mt-1 w-full rounded-lg border border-red-600 px-3 py-2 text-xs font-semibold text-red-700', 'Si, enviar para revision manual');
                si.type = 'button';
                si.setAttribute('data-calidad-forzar-ok', '');
                excepcion.appendChild(si);
                var cancelar = nodoTexto('button', 'mt-1 w-full rounded-lg px-3 py-2 text-xs text-gray-600 underline', 'Cancelar');
                cancelar.type = 'button';
                cancelar.setAttribute('data-calidad-forzar-cancelar', '');
                excepcion.appendChild(cancelar);
            } else {
                var pedir = nodoTexto('button', 'mt-2 w-full rounded-lg border border-gray-400 px-3 py-2 text-xs font-medium text-gray-700', 'Enviar para revision manual');
                pedir.type = 'button';
                pedir.setAttribute('data-calidad-forzar', '');
                excepcion.appendChild(pedir);
            }

            botones.appendChild(excepcion);
        }

        caja.appendChild(botones);
        panel.appendChild(caja);
    }

    /** Estado visible del panel segun la ultima foto rechazada (o limpio si no hay). */
    function mostrarRechazo(confirmando) {
        if (!fotoRechazada) {
            pintarPanelCalidad(null);

            return;
        }

        pintarPanelCalidad({
            resultado: fotoRechazada.calidad,
            intentos: fotoRechazada.intentos,
            permiteExcepcion: fotoRechazada.intentos >= Calidad.INTENTOS_PARA_EXCEPCION,
            confirmando: confirmando === true
        });
    }

    /** Acepta la foto rechazada por la valvula de excepcion: viaja marcada como forzada. */
    function aceptarFotoForzada() {
        var f = fotoRechazada;

        if (!f || fotos.length >= Cola.MAX_IMAGENES) {
            return;
        }

        secuenciaFoto += 1;
        fotos.push({
            id: secuenciaFoto, huella: f.huella, blob: f.blob, url: URL.createObjectURL(f.blob), qr: f.qr, meta: f.meta,
            calidad: f.calidad, forzada: true, intentos: f.intentos
        });
        fotoRechazada = null;
        pintarPanelCalidad(null);
        mensajeFotos('Foto agregada para revision manual: un coordinador la revisara.');
        pintarFotos();
    }

    function mensajeFotos(texto) {
        var nodo = document.querySelector('[data-fotos-mensaje]');

        if (!nodo) {
            return;
        }

        nodo.textContent = texto;
        nodo.classList.toggle('hidden', !texto);
    }

    function pintarFotos() {
        var lista = document.querySelector('[data-fotos-miniaturas]');
        var contador = document.querySelector('[data-fotos-contador]');

        if (contador) {
            contador.textContent = fotos.length + ' de ' + Cola.MAX_IMAGENES + ' fotos.';
        }

        if (!lista) {
            return;
        }

        while (lista.firstChild) {
            lista.removeChild(lista.firstChild);
        }

        fotos.forEach(function (foto) {
            var item = document.createElement('li');
            item.className = 'relative overflow-hidden rounded-lg border border-gray-200';

            var imagen = document.createElement('img');
            imagen.src = foto.url;
            imagen.alt = 'Foto del acta';
            imagen.className = 'h-24 w-full object-cover';
            item.appendChild(imagen);

            if (foto.calidad && Calidad) {
                var insignia = foto.forzada
                    ? { texto: 'Revision manual', clase: 'bg-red-600' }
                    : (foto.calidad.nivel === 'aviso'
                        ? { texto: 'Mejorable', clase: 'bg-amber-500' }
                        : { texto: 'Foto buena', clase: 'bg-green-600' });
                item.appendChild(nodoTexto('span', 'absolute bottom-1 left-1 rounded-full px-2 py-0.5 text-xs font-semibold text-white ' + insignia.clase, insignia.texto));
            }

            var quitar = document.createElement('button');
            quitar.type = 'button';
            quitar.setAttribute('data-quitar-foto', String(foto.id));
            quitar.setAttribute('aria-label', 'Quitar foto');
            quitar.className = 'absolute right-1 top-1 rounded-full bg-red-600 px-2 py-0.5 text-xs font-semibold text-white';
            quitar.textContent = 'Quitar';
            item.appendChild(quitar);

            lista.appendChild(item);
        });
    }

    function quitarFoto(id) {
        fotos = fotos.filter(function (foto) {
            if (foto.id === id) {
                URL.revokeObjectURL(foto.url);

                return false;
            }

            return true;
        });

        mensajeFotos('');
        pintarFotos();
    }

    function limpiarFotos() {
        fotos.forEach(function (foto) {
            URL.revokeObjectURL(foto.url);
        });
        fotos = [];
        mensajeFotos('');
        pintarFotos();
    }

    /** Respaldo sin createImageBitmap: el elemento <img> aplica la orientacion EXIF por su cuenta. */
    function cargarConElementoImagen(archivo) {
        return new Promise(function (resolver, rechazar) {
            var url = URL.createObjectURL(archivo);
            var imagen = new Image();

            imagen.onload = function () {
                resolver({
                    fuente: imagen,
                    ancho: imagen.naturalWidth,
                    alto: imagen.naturalHeight,
                    liberar: function () {
                        URL.revokeObjectURL(url);
                        imagen.src = '';
                    }
                });
            };

            imagen.onerror = function () {
                URL.revokeObjectURL(url);
                rechazar(new Error('Imagen no valida'));
            };

            imagen.src = url;
        });
    }

    function cargarImagen(archivo) {
        if (!window.createImageBitmap) {
            return cargarConElementoImagen(archivo);
        }

        return window.createImageBitmap(archivo, { imageOrientation: 'from-image' }).catch(function () {
            return window.createImageBitmap(archivo);
        }).then(function (bitmap) {
            return {
                fuente: bitmap,
                ancho: bitmap.width,
                alto: bitmap.height,
                liberar: function () {
                    if (bitmap.close) {
                        bitmap.close();
                    }
                }
            };
        }).catch(function () {
            return cargarConElementoImagen(archivo);
        });
    }

    /** Reduce al lado largo del tipo de foto (acta 3200 px; novedad 2000 px) y recodifica en JPEG. Resuelve con un Blob. */
    function comprimirImagen(archivo) {
        return procesarImagen(archivo, false).then(function (resultado) {
            return resultado.blob;
        });
    }

    /**
     * Comprime y, si `analizar`, mide la calidad en la misma pasada (sin decodificar dos veces).
     * Resuelve con {blob, calidad}; calidad es null si no se analizo o el analisis fallo.
     * `tipo` ('acta' por defecto, o 'novedad') fija el lado largo maximo (Cola.ladoMaxPara).
     */
    function procesarImagen(archivo, analizar, tipo) {
        return cargarImagen(archivo).then(function (imagen) {
            var lienzo = document.createElement('canvas');
            var calidad = null;

            try {
                var medidas = Cola.calcularDimensiones(imagen.ancho, imagen.alto, Cola.ladoMaxPara(tipo === 'novedad' ? 'novedad' : 'acta'));
                lienzo.width = medidas.ancho;
                lienzo.height = medidas.alto;

                var contexto = lienzo.getContext('2d');
                // Fondo blanco: un PNG con transparencia saldria negro en JPEG.
                contexto.fillStyle = '#ffffff';
                contexto.fillRect(0, 0, medidas.ancho, medidas.alto);
                contexto.drawImage(imagen.fuente, 0, 0, medidas.ancho, medidas.alto);

                // La resolucion se mide en la foto original; el resto, en una version de 800 px.
                if (analizar && Calidad) {
                    calidad = Calidad.analizarFuente(lienzo, imagen.ancho, imagen.alto, umbralesCalidad);
                }
            } finally {
                imagen.liberar();
            }

            return new Promise(function (resolver, rechazar) {
                lienzo.toBlob(function (blob) {
                    // Suelta la memoria del lienzo apenas se tiene el resultado.
                    lienzo.width = 0;
                    lienzo.height = 0;

                    if (blob) {
                        resolver({ blob: blob, calidad: calidad });
                    } else {
                        rechazar(new Error('No se pudo comprimir la imagen'));
                    }
                }, 'image/jpeg', Cola.CALIDAD_JPEG);
            });
        });
    }

    function blobADataUrl(blob) {
        return new Promise(function (resolver, rechazar) {
            var lector = new FileReader();
            lector.onload = function () {
                resolver(String(lector.result));
            };
            lector.onerror = function () {
                rechazar(lector.error);
            };
            lector.readAsDataURL(blob);
        });
    }

    /*
     * Aviso inmediato de autenticidad (solo en el formulario del acta): el E-14
     * trae un QR en la esquina superior izquierda. Si el navegador sabe leer QR
     * (BarcodeDetector) y ninguna foto lo muestra, se avisa sin bloquear el envio.
     */
    var revisarQrActa = false;

    /** true/false si se vio o no el QR en la foto original; null si el navegador no puede comprobarlo. */
    function detectarQr(archivo) {
        if (!revisarQrActa || !('BarcodeDetector' in window) || !window.createImageBitmap) {
            return Promise.resolve(null);
        }

        return Promise.resolve().then(function () {
            var detector = new window.BarcodeDetector({ formats: ['qr_code'] });

            return window.createImageBitmap(archivo).then(function (bitmap) {
                var cerrar = function () {
                    if (bitmap.close) {
                        bitmap.close();
                    }
                };

                return detector.detect(bitmap).then(function (codigos) {
                    cerrar();

                    return codigos.length > 0;
                }, function (error) {
                    cerrar();
                    throw error;
                });
            });
        }).catch(function () {
            return null;
        });
    }

    /** Comprime y agrega las fotos elegidas, de una en una para no disparar la memoria. */
    function agregarArchivos(archivos, porCaptura) {
        var problemas = [];
        var sobrantes = 0;
        var hayRechazo = false;

        return archivos.reduce(function (cadena, archivo) {
            return cadena.then(function () {
                if (fotos.length >= Cola.MAX_IMAGENES) {
                    sobrantes += 1;

                    return null;
                }

                if (archivo.type && archivo.type.indexOf('image/') !== 0) {
                    problemas.push('"' + archivo.name + '" no es una imagen.');

                    return null;
                }

                var huella = [archivo.name, archivo.size, archivo.lastModified].join('|');
                var repetida = fotos.some(function (foto) {
                    return foto.huella === huella;
                });

                if (repetida) {
                    problemas.push('"' + archivo.name + '" ya estaba agregada.');

                    return null;
                }

                var tieneQr = null;
                var metadatos = null;

                return detectarQr(archivo).then(function (visto) {
                    tieneQr = visto;

                    // El EXIF se pierde al comprimir con canvas: se lee del original antes.
                    // Solo el acta lo envia (alertas de autenticidad); nunca bloquea.
                    return revisarQrActa ? Cola.metadatosDeArchivo(archivo, porCaptura) : null;
                }).then(function (leidos) {
                    metadatos = leidos;

                    return procesarImagen(archivo, true, revisarQrActa ? 'acta' : 'novedad');
                }).then(function (procesada) {
                    var blob = procesada.blob;
                    var calidad = procesada.calidad;

                    if (blob.size > Cola.MAX_BYTES_IMAGEN) {
                        problemas.push('"' + archivo.name + '" pesa mas de 10 MB aun comprimida y no se agrego.');

                        return;
                    }

                    // Foto claramente ilegible: no se agrega; se pide otra (con la valvula tras varios rechazos).
                    if (calidad && calidad.nivel === 'mala' && rechazos) {
                        var intentos = rechazos.registrar(claveRechazos());
                        fotoRechazada = { blob: blob, calidad: calidad, huella: huella, qr: tieneQr, meta: metadatos, intentos: intentos };
                        hayRechazo = true;

                        return;
                    }

                    if (calidad && calidad.nivel === 'aviso') {
                        problemas.push('Foto aceptada, pero mejorable. ' + Calidad.textoAviso(calidad));
                    }

                    if (calidad && calidad.nivel !== 'mala' && rechazos) {
                        // Una foto buena corta la racha de rechazos.
                        rechazos.reiniciar(claveRechazos());
                    }

                    secuenciaFoto += 1;
                    fotos.push({ id: secuenciaFoto, huella: huella, blob: blob, url: URL.createObjectURL(blob), qr: tieneQr, meta: metadatos, calidad: calidad });
                }).catch(function () {
                    problemas.push('No se pudo leer "' + archivo.name + '".');
                });
            });
        }, Promise.resolve()).then(function () {
            if (sobrantes > 0) {
                problemas.push('Maximo ' + Cola.MAX_IMAGENES + ' fotos por acta: se ignoraron ' + sobrantes + '.');
            }

            if (revisarQrActa && fotos.length > 0 && fotos.every(function (foto) {
                return foto.qr === false;
            })) {
                problemas.push('No se ve el codigo QR del acta: toma la foto completa y nitida, con la esquina superior izquierda visible. Puedes enviarla igual.');
            }

            if (hayRechazo) {
                mostrarRechazo(false);
            } else if (fotos.length > 0 || archivos.length > 0) {
                pintarPanelCalidad(null);
            }

            mensajeFotos(problemas.join(' '));
            pintarFotos();
        });
    }

    /** Conecta la captura de fotos (miniaturas, quitar, camara y galeria) a un formulario. */
    function iniciarFotos(formulario) {
    revisarQrActa = formulario.hasAttribute('data-form-acta');

    // Los rechazos seguidos se cuentan por acta (mesa y cargo); en novedades, por formulario.
    claveRechazos = function () {
        if (!formulario.hasAttribute('data-form-acta')) {
            return 'novedad';
        }

        var cargo = formulario.querySelector('[name="election_position_id"]');

        return 'acta:' + (new URLSearchParams(window.location.search).get('mesa') || '') + ':' + (cargo ? cargo.value : '');
    };

    /* Guia de encuadre: se puede ocultar para siempre (localStorage). */
    var guia = formulario.querySelector('[data-guia-encuadre]');
    var verGuia = formulario.querySelector('[data-guia-ver]');

    function mostrarGuia(visible) {
        if (guia) {
            guia.classList.toggle('hidden', !visible);
        }

        if (verGuia) {
            verGuia.classList.toggle('hidden', visible);
        }
    }

    if (guia) {
        mostrarGuia(!guiaOculta());

        guia.addEventListener('click', function (evento) {
            if (evento.target.closest('[data-guia-no-mostrar]')) {
                try {
                    window.localStorage.setItem('testigos.guia_encuadre.oculta', '1');
                } catch (error) {
                    // Sin almacenamiento: se oculta solo en esta pantalla.
                }

                mostrarGuia(false);
            } else if (evento.target.closest('[data-guia-ocultar]')) {
                mostrarGuia(false);
            }
        });
    }

    if (verGuia) {
        verGuia.addEventListener('click', function () {
            mostrarGuia(true);
        });
    }

    /* Panel de foto rechazada: tomar otra foto y valvula de excepcion. */
    var panelCalidad = formulario.querySelector('[data-calidad-panel]');

    if (panelCalidad && Calidad) {
        panelCalidad.addEventListener('click', function (evento) {
            if (evento.target.closest('[data-calidad-repetir]')) {
                var camara = formulario.querySelector('input[capture][data-foto-entrada]');

                if (camara) {
                    camara.click();
                }
            } else if (evento.target.closest('[data-calidad-forzar]')) {
                mostrarRechazo(true);
            } else if (evento.target.closest('[data-calidad-forzar-cancelar]')) {
                mostrarRechazo(false);
            } else if (evento.target.closest('[data-calidad-forzar-ok]')) {
                aceptarFotoForzada();
            }
        });
    }

    /* Fotos: miniaturas, quitar y entradas de camara y galeria. */
    pintarFotos();

    formulario.querySelectorAll('[data-foto-entrada]').forEach(function (entrada) {
        entrada.addEventListener('change', function () {
            var archivos = Array.prototype.slice.call(entrada.files || []);

            // Se vacia el campo para poder elegir de nuevo la misma foto
            // y para no retener los archivos originales.
            entrada.value = '';
            // El boton "Tomar foto" es el input con capture: es una sugerencia, el origen se contrasta con lastModified.
            agregarArchivos(archivos, entrada.hasAttribute('capture'));
        });
    });

    var listaMiniaturas = formulario.querySelector('[data-fotos-miniaturas]');

    if (listaMiniaturas) {
        listaMiniaturas.addEventListener('click', function (evento) {
            var boton = evento.target.closest('[data-quitar-foto]');

            if (boton) {
                quitarFoto(Number(boton.getAttribute('data-quitar-foto')));
            }
        });
    }

    window.addEventListener('pagehide', limpiarFotos);
    }

    /* Captura de acta */
    var formularioActa = document.querySelector('[data-form-acta]');

    if (formularioActa) {
        var parametros = new URLSearchParams(window.location.search);
        var mesaId = parametros.get('mesa');
        var mesaNumero = parametros.get('numero');
        var enviandoActa = false;

        if (mesaNumero) {
            document.querySelectorAll('[data-mesa-numero]').forEach(function (nodo) {
                nodo.textContent = mesaNumero;
            });
        }

        function valorCampo(nombre) {
            var campo = formularioActa.querySelector('[name="' + nombre + '"]');

            return campo ? campo.value : '';
        }

        /** Suma del formulario: candidatos + blanco + nulos + no marcados contra sufragantes. */
        function leerSuma() {
            var candidatos = [];

            formularioActa.querySelectorAll('[data-candidato]').forEach(function (campo) {
                candidatos.push(campo.value);
            });

            return Cola.calcularSuma({
                candidatos: candidatos,
                blancos: valorCampo('votos_blanco'),
                nulos: valorCampo('votos_nulos'),
                noMarcados: valorCampo('votos_no_marcados'),
                sufragantes: valorCampo('total_sufragantes')
            });
        }

        function textoDiferencia(suma) {
            return 'La suma (' + suma.suma + ') no coincide con los sufragantes (' + suma.sufragantes
                + '). Diferencia: ' + (suma.diferencia > 0 ? '+' : '') + suma.diferencia + '.';
        }

        /** Avisa, sin bloquear, cuando la suma no cuadra. */
        function actualizarAvisoSuma() {
            var nodo = formularioActa.querySelector('[data-aviso-suma]');

            if (!nodo) {
                return;
            }

            var suma = leerSuma();
            var hayDatos = valorCampo('total_sufragantes') !== '' && formularioActa.querySelector('[data-candidato]');

            if (!hayDatos || suma.cuadra) {
                nodo.classList.add('hidden');

                return;
            }

            nodo.textContent = textoDiferencia(suma);
            nodo.classList.remove('hidden');
        }

        formularioActa.addEventListener('input', actualizarAvisoSuma);

        iniciarFotos(formularioActa);

        /* Cargos y candidatos del catalogo publico (con respaldo en cache sin red). */
        api.pedir('GET', '/api/preconteo/elecciones').then(function (respuesta) {
            avisarDatosCache(respuesta, false);

            var elecciones = (respuesta.datos.data || []);

            if (elecciones.length === 0) {
                return;
            }

            // Solo los cargos que aplican al territorio de la mesa. Sin senal y sin
            // copia de esa mesa, se usa el catalogo completo (el servidor valida igual).
            // Primero la copia de esa mesa (precargada con red); el catalogo completo solo si no hay.
            return Cargos.cargosParaMesa(api.pedir, elecciones[0].id, mesaId)
                .then(function (resultado) {
                    var cargosResp = resultado.respuesta;

                    avisarDatosCache(cargosResp, false);

                    var selector = formularioActa.querySelector('[name="election_position_id"]');

                    (cargosResp.datos.data || []).forEach(function (cargo) {
                        var opcion = document.createElement('option');
                        opcion.value = cargo.id;
                        opcion.textContent = cargo.nombre;
                        selector.appendChild(opcion);
                    });

                    selector.dispatchEvent(new Event('change'));
                });
        }).catch(function () {
            mostrar('[data-aviso]', 'No se pudieron cargar los cargos. Abre esta pantalla una vez con senal.', 'error');
        });

        var selectorCargo = formularioActa.querySelector('[name="election_position_id"]');

        selectorCargo.addEventListener('change', function () {
            var contenedor = formularioActa.querySelector('[data-candidatos]');

            // Sin cargo elegido no hay nada que pedir: no es "un cargo sin candidatos".
            if (!selectorCargo.value) {
                contenedor.innerHTML = '<p class="text-sm text-gray-500">Elige el cargo para ver los candidatos.</p>';
                actualizarAvisoSuma();

                return;
            }

            contenedor.innerHTML = '<p class="text-sm text-gray-500">Cargando candidatos...</p>';

            api.pedir('GET', '/api/preconteo/candidatos?election_position_id=' + selectorCargo.value)
                .then(function (respuesta) {
                    avisarDatosCache(respuesta, false);

                    var candidatos = respuesta.datos.data || [];

                    if (candidatos.length === 0) {
                        contenedor.innerHTML = '<p class="text-sm text-gray-500">'
                            + 'Ese cargo no tiene candidatos registrados.</p>';

                        return;
                    }

                    // Corporaciones con listas: un bloque por lista con su "Total lista" en vivo.
                    var listas = respuesta.datos.listas || [];

                    if (Listas && listas.length > 0) {
                        contenedor.innerHTML = Listas.formularioHtml(candidatos, listas);
                        Listas.enlazar(contenedor);
                        actualizarAvisoSuma();

                        return;
                    }

                    contenedor.innerHTML = candidatos.map(function (candidato) {
                        return '<label class="flex items-center justify-between gap-3 border-b border-gray-100 py-2">'
                            + '<span class="text-sm text-gray-900">'
                            + (candidato.numero_tarjeton ? escapar(candidato.numero_tarjeton) + '. ' : '')
                            + escapar(candidato.nombre) + '</span>'
                            + '<input type="number" min="0" value="0" inputmode="numeric"'
                            + ' data-candidato="' + escapar(candidato.id) + '"'
                            + ' class="w-24 rounded-lg border border-gray-300 px-2 py-1 text-right text-sm"></label>';
                    }).join('');

                    actualizarAvisoSuma();
                }).catch(function () {
                    contenedor.innerHTML = '<p class="text-sm text-gray-500">'
                        + 'No se pudieron cargar los candidatos. Revisa la conexion.</p>';
                });
        });

        formularioActa.addEventListener('submit', function (evento) {
            evento.preventDefault();

            // Un doble toque no debe guardar dos actas (cada una tendria su uuid).
            if (enviandoActa) {
                return;
            }

            var datos = new FormData(formularioActa);
            var resultados = [];

            formularioActa.querySelectorAll('[data-candidato]').forEach(function (campo) {
                resultados.push({
                    candidate_id: Number(campo.getAttribute('data-candidato')),
                    votos: Number(campo.value || 0)
                });
            });

            if (resultados.length === 0) {
                mostrar('[data-aviso]', 'El acta necesita al menos un candidato.', 'error');

                return;
            }

            // La suma no bloquea: el servidor marca la alerta y el coordinador
            // revisa. Pero el testigo tiene que confirmar que lo sabe.
            var suma = leerSuma();

            if (!suma.cuadra && !window.confirm(textoDiferencia(suma)
                + '\n\nEl acta se enviara igual y quedara marcada para revision. Enviar de todos modos?')) {
                return;
            }

            var cuerpo = {
                polling_table_id: Number(mesaId || datos.get('polling_table_id')),
                election_position_id: Number(datos.get('election_position_id')),
                total_sufragantes: Number(datos.get('total_sufragantes') || 0),
                votos_blanco: Number(datos.get('votos_blanco') || 0),
                votos_nulos: Number(datos.get('votos_nulos') || 0),
                votos_no_marcados: Number(datos.get('votos_no_marcados') || 0),
                observaciones: datos.get('observaciones') || null,
                resultados: resultados,
                offline: !navigator.onLine
            };

            var opcionCargo = selectorCargo.options[selectorCargo.selectedIndex];
            var cargoNombre = opcionCargo ? opcionCargo.textContent : null;
            var boton = formularioActa.querySelector('[type="submit"]');

            enviandoActa = true;

            if (boton) {
                boton.disabled = true;
            }

            // Las fotos pasan de Blob a data URL de una en una, solo ahora.
            fotos.reduce(function (cadena, foto) {
                return cadena.then(function (urls) {
                    return blobADataUrl(foto.blob).then(function (url) {
                        urls.push(url);

                        return urls;
                    });
                });
            }, Promise.resolve([])).then(function (urls) {
                if (urls.length > 0) {
                    cuerpo.imagenes_acta = urls;

                    // Mismo indice que imagenes_acta. Viaja dentro del cuerpo, asi que la cola
                    // offline lo guarda y lo reenvia igual que las imagenes. Son indicios del telefono.
                    var metadatos = fotos.map(function (foto) {
                        return foto.meta || {};
                    });

                    if (metadatos.some(function (m) {
                        return m.origen || m.file_last_modified || (m.exif && Object.keys(m.exif).length > 0);
                    })) {
                        cuerpo.metadatos_imagenes = metadatos;
                    }

                    // Resultado del analisis de calidad del telefono, mismo indice que imagenes_acta.
                    // El servidor lo guarda como indicio y hace su propia evaluacion independiente.
                    if (Calidad) {
                        var calidades = fotos.map(function (foto) {
                            return Calidad.resumenParaServidor(foto.calidad, foto.forzada === true, foto.intentos);
                        });

                        if (calidades.some(function (c) {
                            return c && c.nivel;
                        })) {
                            cuerpo.calidad_fotos = calidades;
                        }
                    }
                }
            }).then(function () {
                if (!navigator.geolocation) {
                    return;
                }

                return new Promise(function (resolver) {
                    navigator.geolocation.getCurrentPosition(function (posicion) {
                        cuerpo.gps = {
                            lat: posicion.coords.latitude,
                            lng: posicion.coords.longitude
                        };
                        resolver();
                    }, function () {
                        resolver();
                    }, { timeout: 4000 });
                });
            }).then(function () {
                // Primero a la cola, siempre. Un acta guardada en el
                // dispositivo no se pierde aunque la red falle a medias.
                // El uuid_cliente se asigna aqui y no cambia en los reintentos.
                return encolar({ cuerpo: cuerpo, mesaNumero: mesaNumero, cargoNombre: cargoNombre });
            }).then(function () {
                reiniciarRechazos();
                formularioActa.reset();
                limpiarFotos();
                actualizarAvisoSuma();
                mostrar('[data-aviso]', 'Acta guardada en el dispositivo. Se envia en cuanto haya red.', 'exito');

                return ciclo();
            }).then(function (resultado) {
                if (resultado && resultado.enviadas > 0 && resultado.rechazadas.length === 0
                    && resultado.avisosNuevos === 0) {
                    mostrar('[data-aviso]', 'Acta enviada correctamente.', 'exito');
                }
            }).catch(function () {
                mostrar('[data-aviso]', 'No se pudo guardar el acta en el telefono. No cierres la pantalla e intenta de nuevo.', 'error');
            }).then(function () {
                enviandoActa = false;

                if (boton) {
                    boton.disabled = false;
                }
            });
        });
    }

    /* ----------------------------------------------------------------
     * Novedades: incidencias y reclamaciones ante los jurados
     * ---------------------------------------------------------------- */

    var ESTADOS_INCIDENCIA = {
        abierta: 'Recibida', en_revision: 'En revision', escalada: 'Escalada', resuelta: 'Resuelta', descartada: 'Descartada'
    };
    var ESTADOS_RECLAMACION = {
        abierta: 'Recibida', en_revision_juridica: 'En revision juridica', escalada: 'Escalada', cerrada: 'Cerrada'
    };
    var RESPUESTAS_JURADO = {
        pendiente: 'Jurado: sin respuesta', aceptada: 'Jurado: la acepto', rechazada: 'Jurado: la rechazo', no_recibida: 'Jurado: no la recibio'
    };

    /**
     * Formulario unico con dos modos (incidencia o reclamacion) para compartir
     * la captura de fotos. Todo sale por la cola de IndexedDB: con o sin red se
     * guarda primero en el telefono y se envia despues, con su uuid_cliente.
     */
    function iniciarNovedades(formulario) {
        var parametros = new URLSearchParams(window.location.search);
        var modo = 'incidencia';
        var enviando = false;
        var ubicaciones = [];
        var eleccionId = null;
        var cargosCargadosDe = null;
        var consultando = false;
        var cargoSugerido = parametros.get('cargo') || '';

        function campo(nombre) {
            return formulario.querySelector('[name="' + nombre + '"]');
        }

        function ubicacionElegida() {
            var valor = campo('ubicacion').value;

            return ubicaciones.filter(function (u) {
                return u.valor === valor;
            })[0] || null;
        }

        function textoDe(selector, texto) {
            document.querySelectorAll(selector).forEach(function (nodo) {
                nodo.textContent = texto;
            });
        }

        function pintarUbicaciones() {
            var selector = campo('ubicacion');
            var previa = selector.value;
            var visibles = ubicaciones.filter(function (u) {
                return modo === 'incidencia' || !u.esPuesto;
            });

            while (selector.firstChild) {
                selector.removeChild(selector.firstChild);
            }

            var vacia = document.createElement('option');
            vacia.value = '';
            vacia.textContent = visibles.length === 0
                ? 'No tienes mesas asignadas'
                : (modo === 'incidencia' ? 'Elige la mesa o el puesto' : 'Elige la mesa');
            selector.appendChild(vacia);

            visibles.forEach(function (u) {
                var opcion = document.createElement('option');
                opcion.value = u.valor;
                opcion.textContent = u.texto;
                selector.appendChild(opcion);
            });

            if (visibles.some(function (u) { return u.valor === previa; })) {
                selector.value = previa;
            }
        }

        function cambiarModo(nuevo) {
            modo = nuevo;
            formulario.setAttribute('data-modo', nuevo);

            formulario.querySelectorAll('[data-solo-incidencia]').forEach(function (nodo) {
                nodo.classList.toggle('hidden', nuevo !== 'incidencia');
            });
            formulario.querySelectorAll('[data-solo-reclamacion]').forEach(function (nodo) {
                nodo.classList.toggle('hidden', nuevo !== 'reclamacion');
            });

            document.querySelectorAll('[data-modo-boton]').forEach(function (boton) {
                var activo = boton.getAttribute('data-modo-boton') === nuevo;

                boton.className = 'rounded-lg border px-3 py-3 text-sm font-semibold ' + (activo
                    ? 'border-primary-600 bg-primary-600 text-white'
                    : 'border-gray-300 bg-white text-gray-700');
                boton.setAttribute('aria-selected', activo ? 'true' : 'false');
            });

            var incidencia = nuevo === 'incidencia';

            textoDe('[data-etiqueta-ubicacion]', incidencia ? 'Mesa o puesto donde ocurrio' : 'Mesa de la reclamacion');
            textoDe('[data-etiqueta-texto]', incidencia
                ? 'Describe lo que paso (minimo 10 caracteres)'
                : 'Hechos: que paso, con detalle (minimo 10 caracteres)');
            textoDe('[data-etiqueta-fotos]', incidencia
                ? 'Fotos de lo ocurrido'
                : 'Foto de la reclamacion escrita (tu copia recibida o firmada)');
            textoDe('[data-etiqueta-enviar]', incidencia ? 'Guardar y enviar incidencia' : 'Guardar y enviar reclamacion');

            pintarUbicaciones();

            if (!incidencia) {
                cargarCargos();
            }
        }

        /** Cargos que aplican a la mesa elegida (opcional: sin red se deja "No indicar"). */
        function cargarCargos() {
            var ubicacion = ubicacionElegida();
            var selector = campo('cargo');

            if (!ubicacion || !ubicacion.mesaId) {
                cargosCargadosDe = null;
                selector.innerHTML = '<option value="">No indicar</option>';

                return;
            }

            if (cargosCargadosDe === ubicacion.mesaId) {
                return;
            }

            cargosCargadosDe = ubicacion.mesaId;
            selector.innerHTML = '<option value="">No indicar</option>';

            var buscarEleccion = eleccionId
                ? Promise.resolve(eleccionId)
                : api.pedir('GET', '/api/preconteo/elecciones').then(function (respuesta) {
                    var elecciones = respuesta.ok ? (respuesta.datos.data || []) : [];
                    eleccionId = elecciones.length > 0 ? elecciones[0].id : null;

                    return eleccionId;
                });

            buscarEleccion.then(function (id) {
                if (!id || !Cargos) {
                    return null;
                }

                return Cargos.cargosParaMesa(api.pedir, id, ubicacion.mesaId);
            }).then(function (resultado) {
                // Si mientras tanto eligio otra mesa, esta respuesta ya no sirve.
                if (!resultado || cargosCargadosDe !== ubicacion.mesaId) {
                    return;
                }

                (resultado.respuesta.datos.data || []).forEach(function (cargo) {
                    var opcion = document.createElement('option');
                    opcion.value = cargo.id;
                    opcion.textContent = cargo.nombre;
                    selector.appendChild(opcion);
                });

                if (cargoSugerido && String(parametros.get('mesa')) === String(ubicacion.mesaId)) {
                    selector.value = cargoSugerido;
                }
            }).catch(function () {
                // Sin red el cargo queda como "No indicar": es opcional.
            });
        }

        /** Mesas del testigo como opciones: cada puesto (para incidencias de todo el puesto) y sus mesas. */
        function cargarUbicaciones() {
            return api.pedir('GET', '/testigos/mis-mesas').then(function (respuesta) {
                avisarDatosCache(respuesta, true);

                var mesas = respuesta.ok ? (respuesta.datos.data || []) : [];
                var puestosVistos = {};

                ubicaciones = [];

                mesas.forEach(function (mesa) {
                    if (!puestosVistos[mesa.puesto_id]) {
                        puestosVistos[mesa.puesto_id] = true;
                        ubicaciones.push({
                            valor: 'p:' + mesa.puesto_id,
                            texto: 'Todo el puesto: ' + mesa.puesto + ' (' + mesa.municipio + ')',
                            esPuesto: true,
                            puestoId: mesa.puesto_id
                        });
                    }

                    ubicaciones.push({
                        valor: 'm:' + mesa.id,
                        texto: 'Mesa ' + mesa.numero + ' - ' + mesa.puesto,
                        mesaId: mesa.id,
                        mesaNumero: mesa.numero,
                        puestoId: mesa.puesto_id
                    });
                });
            }).catch(function () {
                ubicaciones = [];
            }).then(function () {
                aplicarPrecarga();
                pintarUbicaciones();
                prellenarUbicacion();
            });
        }

        /** Llegada desde el acta (enlace "Registrar reclamacion por esta mesa"): mesa, cargo y causal ya puestos. */
        function aplicarPrecarga() {
            var mesa = parametros.get('mesa');

            if (!mesa || !parametros.get('reclamar')) {
                return;
            }

            var existe = ubicaciones.some(function (u) {
                return u.valor === 'm:' + mesa;
            });

            if (!existe) {
                ubicaciones.push({
                    valor: 'm:' + mesa,
                    texto: 'Mesa ' + (parametros.get('numero') || mesa),
                    mesaId: Number(mesa),
                    mesaNumero: parametros.get('numero') || null,
                    puestoId: null
                });
            }
        }

        function prellenarUbicacion() {
            var mesa = parametros.get('mesa');

            if (!mesa || !parametros.get('reclamar')) {
                cargarCargos();

                return;
            }

            campo('ubicacion').value = 'm:' + mesa;

            var causal = parametros.get('causal');

            if (causal && formulario.querySelector('[name="causal"] option[value="' + causal + '"]')) {
                campo('causal').value = causal;
                campo('causal').dispatchEvent(new Event('change'));
            }

            var aviso = formulario.querySelector('[data-reclamar-prefill]');

            if (aviso) {
                aviso.textContent = 'Mesa ' + (parametros.get('numero') || mesa)
                    + ': el acta que enviaste quedo con una alerta critica. Si los jurados no la corrigieron, '
                    + 'completa los hechos y toma la foto de tu reclamacion escrita.';
                aviso.classList.remove('hidden');
            }

            cargarCargos();
        }

        /* Modo, texto y causal. */
        document.querySelectorAll('[data-modo-boton]').forEach(function (boton) {
            boton.addEventListener('click', function () {
                cambiarModo(boton.getAttribute('data-modo-boton'));
            });
        });

        campo('ubicacion').addEventListener('change', function () {
            if (modo === 'reclamacion') {
                cargarCargos();
            }
        });

        campo('causal').addEventListener('change', function () {
            var opcion = campo('causal').options[campo('causal').selectedIndex];
            var nodo = formulario.querySelector('[data-causal-explicacion]');
            var texto = opcion ? opcion.getAttribute('data-explicacion') : '';

            if (nodo) {
                nodo.textContent = texto || '';
                nodo.classList.toggle('hidden', !texto);
            }
        });

        campo('texto').addEventListener('input', function () {
            textoDe('[data-texto-contador]', campo('texto').value.length + ' caracteres');
        });

        iniciarFotos(formulario);

        /* Lo que el testigo ya reporto: del servidor (con red) y lo pendiente de enviar (cola). */
        function itemNovedad(titulo, detalle, etiqueta, color, accion) {
            return '<li class="border-b border-gray-100 px-4 py-3">'
                + '<div class="flex items-start justify-between gap-3"><div>'
                + '<p class="text-sm font-medium text-gray-900">' + escapar(titulo) + '</p>'
                + '<p class="text-xs text-gray-500">' + escapar(detalle) + '</p></div>'
                + '<span class="whitespace-nowrap rounded-full px-2 py-0.5 text-xs ' + color + '">' + escapar(etiqueta) + '</span>'
                + '</div>' + (accion || '') + '</li>';
        }

        /** Boton "Adjuntar foto" de una novedad ya enviada (hasta 5 fotos en total). */
        function botonAdjuntar(ruta, id, fotos) {
            var cantidad = Number(fotos) || 0;

            if (cantidad >= Cola.MAX_IMAGENES) {
                return '';
            }

            return '<button type="button" data-adjuntar-foto data-adjuntar-ruta="' + escapar(ruta) + '" data-adjuntar-id="' + Number(id) + '"'
                + ' class="mt-2 rounded-lg border border-gray-300 px-3 py-1 text-xs font-medium text-gray-700 hover:bg-gray-50 disabled:opacity-50">'
                + 'Adjuntar foto (' + cantidad + ' de ' + Cola.MAX_IMAGENES + ')</button>';
        }

        function avisoNovedades(texto) {
            var nodo = document.querySelector('[data-novedades-estado]');

            if (nodo) {
                nodo.textContent = texto;
                nodo.classList.toggle('hidden', !texto);
            }
        }

        function fechaCorta(valor) {
            var fecha = new Date(String(valor || '').replace(' ', 'T'));

            return isNaN(fecha.getTime()) ? '' : fecha.toLocaleString('es-CO');
        }

        var ultimasActas = [];

        function pintarNovedades(actas) {
            ultimasActas = actas || [];
            var lista = document.querySelector('[data-novedades-lista]');
            var estado = document.querySelector('[data-novedades-estado]');

            if (!lista) {
                return;
            }

            var pendientes = (actas || []).filter(function (acta) {
                return acta.tipo === 'incidencia' || acta.tipo === 'reclamacion';
            }).map(function (acta) {
                return acta.rechazada
                    ? itemNovedad(tituloDeCola(acta), 'Rechazada: ' + (acta.motivoRechazo || acta.ultimoError || 'sin detalle'),
                        'No enviada', 'bg-red-100 text-red-800')
                    : itemNovedad(tituloDeCola(acta), 'Guardada ' + fechaCorta(acta.creada), 'Pendiente de enviar', 'bg-amber-100 text-amber-800');
            });

            function mostrarLista(remotas, aviso) {
                var html = pendientes.concat(remotas);

                lista.innerHTML = html.length === 0
                    ? '<li class="px-4 py-6 text-center text-sm text-gray-500">Todavia no has reportado novedades.</li>'
                    : html.join('');

                if (estado) {
                    estado.textContent = aviso || '';
                    estado.classList.toggle('hidden', !aviso);
                }
            }

            if (!navigator.onLine || !api.token()) {
                mostrarLista([], 'Sin conexion: solo se ven las novedades pendientes de enviar.');

                return;
            }

            if (consultando) {
                return;
            }

            consultando = true;

            api.pedir('GET', '/api/testigos/novedades').then(function (respuesta) {
                if (!respuesta.ok) {
                    mostrarLista([], 'No se pudo consultar el estado de tus novedades.');

                    return;
                }

                var datos = respuesta.datos.data || {};
                var items = [];

                (datos.incidencias || []).forEach(function (i) {
                    items.push({ fecha: i.created_at, html: itemNovedad(
                        'Incidencia - ' + i.tipo_etiqueta,
                        (i.mesa_numero ? 'Mesa ' + i.mesa_numero + ' - ' : '') + i.puesto + ' - ' + fechaCorta(i.created_at),
                        ESTADOS_INCIDENCIA[i.estado] || i.estado,
                        i.estado === 'resuelta' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800',
                        botonAdjuntar('incidencias', i.id, i.fotos)
                    ) });
                });

                (datos.reclamaciones || []).forEach(function (r) {
                    items.push({ fecha: r.created_at, html: itemNovedad(
                        'Reclamacion - ' + r.causal_etiqueta,
                        'Mesa ' + r.mesa_numero + ' - ' + (RESPUESTAS_JURADO[r.respuesta_jurado] || '') + ' - ' + fechaCorta(r.created_at),
                        ESTADOS_RECLAMACION[r.estado] || r.estado,
                        r.estado === 'cerrada' ? 'bg-green-100 text-green-800' : 'bg-blue-100 text-blue-800',
                        botonAdjuntar('reclamaciones', r.id, r.fotos)
                    ) });
                });

                items.sort(function (a, b) {
                    return String(b.fecha).localeCompare(String(a.fecha));
                });

                mostrarLista(items.map(function (item) {
                    return item.html;
                }), '');
            }).catch(function () {
                mostrarLista([], 'No se pudo consultar el estado de tus novedades.');
            }).then(function () {
                consultando = false;
            });
        }

        repintarNovedades = pintarNovedades;

        /* Adjuntar una foto a una novedad ya enviada: necesita red (no pasa por la cola). */
        var destinoAdjunto = null;
        var listaNovedades = document.querySelector('[data-novedades-lista]');
        var entradaAdjunto = document.querySelector('[data-adjuntar-entrada]');

        if (listaNovedades && entradaAdjunto) {
            listaNovedades.addEventListener('click', function (evento) {
                var boton = evento.target.closest('[data-adjuntar-foto]');

                if (!boton) {
                    return;
                }

                if (!navigator.onLine) {
                    avisoNovedades('Necesitas conexion para adjuntar una foto.');

                    return;
                }

                destinoAdjunto = {
                    ruta: boton.getAttribute('data-adjuntar-ruta'),
                    id: boton.getAttribute('data-adjuntar-id'),
                    boton: boton
                };
                entradaAdjunto.click();
            });

            entradaAdjunto.addEventListener('change', function () {
                var archivo = entradaAdjunto.files && entradaAdjunto.files[0];
                var destino = destinoAdjunto;

                entradaAdjunto.value = '';
                destinoAdjunto = null;

                if (!archivo || !destino) {
                    return;
                }

                destino.boton.disabled = true;
                avisoNovedades('Adjuntando la foto...');

                var forzada = false;
                var intentosAdjunto = 0;
                var calidadAdjunto = null;

                procesarImagen(archivo, true, 'novedad').then(function (procesada) {
                    var calidad = procesada.calidad;

                    calidadAdjunto = calidad;

                    // Evidencia de una novedad: mismo rechazo y misma valvula (3 rechazos, confirmacion explicita).
                    if (calidad && calidad.nivel === 'mala' && rechazos) {
                        var clave = 'adjunto:' + destino.ruta + ':' + destino.id;
                        var intentos = rechazos.registrar(clave);
                        intentosAdjunto = intentos;
                        var texto = Calidad.mensajeRechazo(calidad).motivos.map(function (m) {
                            return m.texto + ' (' + m.consejo + ')';
                        }).join(' ');

                        if (intentos < Calidad.INTENTOS_PARA_EXCEPCION
                            || !window.confirm('Esta foto fue rechazada por calidad: ' + texto + '\n\nEnviarla para revision manual de todos modos?')) {
                            destino.boton.disabled = false;
                            avisoNovedades('Foto rechazada: ' + texto + ' Toma otra foto.');

                            return null;
                        }

                        forzada = true;
                    }

                    return blobADataUrl(procesada.blob).then(function (url) {
                        var cuerpoAdjunto = { imagenes: [url] };

                        // Indicio de calidad del telefono; el servidor hace su propia evaluacion.
                        if (Calidad) {
                            var resumen = Calidad.resumenParaServidor(calidadAdjunto, forzada, intentosAdjunto || undefined);

                            if (resumen && resumen.nivel) {
                                cuerpoAdjunto.calidad_fotos = [resumen];
                            }
                        }

                        return api.pedir('POST', '/api/testigos/' + destino.ruta + '/' + destino.id + '/evidencias', cuerpoAdjunto);
                    });
                }).then(function (respuesta) {
                    if (!respuesta) {
                        return;
                    }

                    if (respuesta.ok) {
                        if (rechazos) {
                            rechazos.reiniciar('adjunto:' + destino.ruta + ':' + destino.id);
                        }

                        avisoNovedades('');
                        pintarNovedades(ultimasActas);

                        return;
                    }

                    destino.boton.disabled = false;
                    avisoNovedades((respuesta.datos && respuesta.datos.message) || 'No se pudo adjuntar la foto.');
                }).catch(function () {
                    destino.boton.disabled = false;
                    avisoNovedades('No se pudo adjuntar la foto. Intentalo de nuevo con red.');
                });
            });
        }

        /* Envio. */
        formulario.addEventListener('submit', function (evento) {
            evento.preventDefault();

            // Un doble toque no debe guardar dos novedades (cada una tendria su uuid).
            if (enviando) {
                return;
            }

            var ubicacion = ubicacionElegida();
            var texto = String(campo('texto').value || '').trim();
            var error = '';

            if (modo === 'incidencia') {
                if (!campo('tipo').value) {
                    error = 'Elige el tipo de incidencia.';
                } else if (!ubicacion) {
                    error = 'Elige la mesa o el puesto.';
                }
            } else if (!ubicacion || !ubicacion.mesaId) {
                error = 'Elige la mesa de la reclamacion.';
            } else if (!campo('causal').value) {
                error = 'Elige el motivo de la reclamacion.';
            }

            if (!error && texto.length < 10) {
                error = 'Describe lo ocurrido con al menos 10 caracteres.';
            }

            if (error) {
                mostrar('[data-aviso]', error, 'error');

                return;
            }

            var ahora = new Date().toISOString();
            var cuerpo;
            var envio;

            if (modo === 'incidencia') {
                var tipoCampo = campo('tipo');

                cuerpo = { tipo: tipoCampo.value, descripcion: texto, ocurrida_at: ahora };

                if (ubicacion.mesaId) {
                    cuerpo.mesa_id = ubicacion.mesaId;
                } else {
                    cuerpo.puesto_id = ubicacion.puestoId;
                }

                envio = {
                    tipo: 'incidencia',
                    etiqueta: tipoCampo.options[tipoCampo.selectedIndex].textContent,
                    mesaNumero: ubicacion.mesaNumero || null
                };
            } else {
                var causalCampo = campo('causal');
                var cargoElegido = campo('cargo').value;

                cuerpo = {
                    mesa_id: ubicacion.mesaId,
                    causal: causalCampo.value,
                    hechos: texto,
                    presentada_at: ahora,
                    respuesta_jurado: campo('respuesta_jurado').value || 'pendiente'
                };

                if (cargoElegido) {
                    cuerpo.election_position_id = Number(cargoElegido);
                }

                if (campo('peticion').value.trim()) {
                    cuerpo.peticion = campo('peticion').value.trim();
                }

                if (campo('detalle_respuesta').value.trim()) {
                    cuerpo.detalle_respuesta = campo('detalle_respuesta').value.trim();
                }

                if (campo('recuento_realizado').value !== '') {
                    cuerpo.recuento_realizado = campo('recuento_realizado').value === '1';
                }

                // Reclamacion que viene de un acta: se vincula solo si sigue siendo la misma mesa y el mismo cargo.
                var actaVinculada = parametros.get('acta');

                if (actaVinculada && String(parametros.get('mesa')) === String(ubicacion.mesaId)
                    && (!cargoElegido || cargoElegido === cargoSugerido)) {
                    cuerpo.precount_record_id = Number(actaVinculada);
                }

                envio = {
                    tipo: 'reclamacion',
                    etiqueta: causalCampo.options[causalCampo.selectedIndex].textContent,
                    mesaNumero: ubicacion.mesaNumero || null
                };
            }

            var boton = formulario.querySelector('[type="submit"]');

            enviando = true;

            if (boton) {
                boton.disabled = true;
            }

            // Las fotos pasan de Blob a data URL de una en una, solo ahora.
            fotos.reduce(function (cadena, foto) {
                return cadena.then(function (urls) {
                    return blobADataUrl(foto.blob).then(function (url) {
                        urls.push(url);

                        return urls;
                    });
                });
            }, Promise.resolve([])).then(function (urls) {
                if (urls.length > 0) {
                    cuerpo.imagenes = urls;

                    // Calidad medida en el telefono, mismo indice que imagenes. Viaja en el cuerpo,
                    // asi que la cola offline la guarda y la reenvia con las fotos.
                    if (Calidad) {
                        var calidadesNovedad = fotos.map(function (foto) {
                            return Calidad.resumenParaServidor(foto.calidad, foto.forzada === true, foto.intentos);
                        });

                        if (calidadesNovedad.some(function (c) {
                            return c && c.nivel;
                        })) {
                            cuerpo.calidad_fotos = calidadesNovedad;
                        }
                    }
                }

                return modo === 'incidencia' ? obtenerPosicion() : null;
            }).then(function (posicion) {
                if (posicion) {
                    cuerpo.latitud = posicion.latitud;
                    cuerpo.longitud = posicion.longitud;
                }

                envio.cuerpo = cuerpo;

                // Primero a la cola, siempre: nada se pierde aunque la red falle a medias.
                return encolar(envio);
            }).then(function () {
                reiniciarRechazos();
                formulario.reset();
                limpiarFotos();
                textoDe('[data-texto-contador]', '0 caracteres');

                var explicacion = formulario.querySelector('[data-causal-explicacion]');

                if (explicacion) {
                    explicacion.classList.add('hidden');
                }

                mostrar('[data-aviso]', 'Guardada en el telefono. Se envia en cuanto haya red.', 'exito');

                return ciclo();
            }).then(function (resultado) {
                if (resultado && resultado.enviadas > 0 && resultado.rechazadas.length === 0 && resultado.avisosNuevos === 0) {
                    mostrar('[data-aviso]', 'Enviada correctamente.', 'exito');
                }
            }).catch(function () {
                mostrar('[data-aviso]', 'No se pudo guardar en el telefono. No cierres la pantalla e intenta de nuevo.', 'error');
            }).then(function () {
                enviando = false;

                if (boton) {
                    boton.disabled = false;
                }
            });
        });

        window.addEventListener('online', function () {
            cola.listar().then(pintarNovedades);
        });

        cambiarModo(parametros.get('reclamar') ? 'reclamacion' : 'incidencia');
        cargarUbicaciones();
    }

    var formularioNovedad = document.querySelector('[data-form-novedad]');

    if (formularioNovedad) {
        iniciarNovedades(formularioNovedad);
    }

    /* Reenvio manual desde la pantalla de pendientes. */
    var botonSincronizar = document.querySelector('[data-sincronizar]');

    if (botonSincronizar) {
        botonSincronizar.addEventListener('click', function () {
            botonSincronizar.disabled = true;
            fallosSeguidos = 0;

            ciclo().then(function (resultado) {
                botonSincronizar.disabled = false;

                if (resultado.omitida) {
                    mostrar('[data-aviso]', 'Sin conexion o sin sesion: no se puede enviar ahora.', 'error');

                    return;
                }

                mostrar(
                    '[data-aviso]',
                    resultado.enviadas + ' enviadas, ' + resultado.pendientes + ' pendientes.',
                    resultado.pendientes > 0 ? 'error' : 'exito'
                );
            });
        });
    }

    /* Trabajador de servicio: registro y avisos de la cola enviada en segundo plano. */
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/testigos/sw.js', { scope: '/testigos/' }).catch(function () {
            // Sin trabajador de servicio la aplicacion sigue funcionando
            // con red; solo pierde el modo sin conexion.
        });

        navigator.serviceWorker.addEventListener('message', function (evento) {
            var datos = evento.data;

            if (!datos) {
                return;
            }

            if (datos.tipo === 'cola-actualizada') {
                notificarResultado(datos.resultado);

                if (datos.resultado && datos.resultado.reintentables === 0) {
                    window.clearTimeout(temporizador);
                    fallosSeguidos = 0;
                }

                pintarPendientes();
            }
        });
    }

    window.testigos = { api: api, cola: cola, sincronizar: sincronizar, ciclo: ciclo };
})();
