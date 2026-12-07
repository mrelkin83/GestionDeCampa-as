/**
 * PWA de testigos: sesion, cola local y captura de actas.
 *
 * Lo esencial del dia D es que un acta no se pierda. Por eso todo lo que
 * el testigo escribe se guarda primero en IndexedDB y solo despues se
 * intenta enviar: si no hay cobertura, el acta espera en la cola y se
 * manda en cuanto vuelva la red. Es el mismo criterio que tenia el
 * SyncService de la PWA anterior, sin framework.
 *
 * El token de la API vive en localStorage porque la aplicacion debe poder
 * arrancar sin red, cuando no hay forma de validar una cookie de sesion
 * contra el servidor.
 */
(function () {
    'use strict';

    var CLAVE_TOKEN = 'testigos.token';
    var CLAVE_USUARIO = 'testigos.usuario';
    var BD = 'testigos';
    var ALMACEN = 'actas';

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

        guardarSesion: function (token, usuario) {
            window.localStorage.setItem(CLAVE_TOKEN, token);
            window.localStorage.setItem(CLAVE_USUARIO, JSON.stringify(usuario));
        },

        cerrarSesion: function () {
            window.localStorage.removeItem(CLAVE_TOKEN);
            window.localStorage.removeItem(CLAVE_USUARIO);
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
                    return { ok: respuesta.ok, estado: respuesta.status, datos: datos };
                });
            });
        }
    };

    /* ----------------------------------------------------------------
     * Cola local sobre IndexedDB
     * ---------------------------------------------------------------- */

    var cola = {
        abrir: function () {
            return new Promise(function (resolver, rechazar) {
                var peticion = window.indexedDB.open(BD, 1);

                peticion.onupgradeneeded = function () {
                    var bd = peticion.result;

                    if (!bd.objectStoreNames.contains(ALMACEN)) {
                        bd.createObjectStore(ALMACEN, { keyPath: 'id', autoIncrement: true });
                    }
                };

                peticion.onsuccess = function () {
                    resolver(peticion.result);
                };

                peticion.onerror = function () {
                    rechazar(peticion.error);
                };
            });
        },

        encolar: function (acta) {
            return cola.abrir().then(function (bd) {
                return new Promise(function (resolver, rechazar) {
                    var tx = bd.transaction(ALMACEN, 'readwrite');
                    acta.creada = new Date().toISOString();
                    acta.intentos = 0;
                    tx.objectStore(ALMACEN).add(acta);
                    tx.oncomplete = function () {
                        resolver();
                    };
                    tx.onerror = function () {
                        rechazar(tx.error);
                    };
                });
            });
        },

        listar: function () {
            return cola.abrir().then(function (bd) {
                return new Promise(function (resolver, rechazar) {
                    var peticion = bd.transaction(ALMACEN, 'readonly').objectStore(ALMACEN).getAll();
                    peticion.onsuccess = function () {
                        resolver(peticion.result || []);
                    };
                    peticion.onerror = function () {
                        rechazar(peticion.error);
                    };
                });
            });
        },

        quitar: function (id) {
            return cola.abrir().then(function (bd) {
                return new Promise(function (resolver) {
                    var tx = bd.transaction(ALMACEN, 'readwrite');
                    tx.objectStore(ALMACEN).delete(id);
                    tx.oncomplete = function () {
                        resolver();
                    };
                });
            });
        },

        marcarIntento: function (acta, error) {
            return cola.abrir().then(function (bd) {
                return new Promise(function (resolver) {
                    var tx = bd.transaction(ALMACEN, 'readwrite');
                    acta.intentos = (acta.intentos || 0) + 1;
                    acta.ultimoError = error;
                    tx.objectStore(ALMACEN).put(acta);
                    tx.oncomplete = function () {
                        resolver();
                    };
                });
            });
        }
    };

    /* ----------------------------------------------------------------
     * Sincronizacion
     * ---------------------------------------------------------------- */

    var sincronizando = false;

    function sincronizar() {
        if (sincronizando || !navigator.onLine || !api.token()) {
            return Promise.resolve({ enviadas: 0, pendientes: 0 });
        }

        sincronizando = true;

        return cola.listar().then(function (actas) {
            var enviadas = 0;

            // De una en una y en orden: el servidor versiona cada acta, y
            // mandarlas en paralelo mezclaria las versiones.
            return actas.reduce(function (cadena, acta) {
                return cadena.then(function () {
                    var esLlegada = acta.tipo === 'llegada';
                    var destino = esLlegada ? '/api/testigos/llegada' : '/api/internal/preconteo/acta';

                    return api.pedir('POST', destino, acta.cuerpo)
                        .then(function (respuesta) {
                            if (respuesta.ok) {
                                enviadas += 1;

                                return cola.quitar(acta.id);
                            }

                            // Una llegada que el servidor rechaza (sin asignacion
                            // activa) no tiene sentido reintentarla: se descarta.
                            if (esLlegada && respuesta.estado === 422) {
                                return cola.quitar(acta.id);
                            }

                            // Un 422 no se arregla reintentando: el acta
                            // tiene un problema de datos y se deja en la
                            // cola con su motivo, visible para el testigo.
                            return cola.marcarIntento(
                                acta,
                                respuesta.datos.message || 'Error ' + respuesta.estado
                            );
                        })
                        .catch(function () {
                            return cola.marcarIntento(acta, 'Sin conexion');
                        });
                });
            }, Promise.resolve()).then(function () {
                return cola.listar().then(function (restantes) {
                    sincronizando = false;

                    return { enviadas: enviadas, pendientes: restantes.length };
                });
            });
        }).catch(function () {
            sincronizando = false;

            return { enviadas: 0, pendientes: 0 };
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

    function pintarPendientes() {
        var contador = document.querySelector('[data-pendientes-contador]');
        var lista = document.querySelector('[data-pendientes-lista]');

        return cola.listar().then(function (actas) {
            if (contador) {
                contador.textContent = String(actas.length);
            }

            if (!lista) {
                return;
            }

            if (actas.length === 0) {
                lista.innerHTML = '<p class="py-8 text-center text-sm text-gray-500">'
                    + 'No hay actas esperando. Todo enviado.</p>';

                return;
            }

            lista.innerHTML = actas.map(function (acta) {
                return '<li class="border-b border-gray-100 px-4 py-3">'
                    + '<p class="text-sm font-medium text-gray-900">'
                    + (acta.tipo === 'llegada'
                        ? 'Llegada a ' + (acta.puestoNombre || 'mi puesto')
                        : 'Mesa ' + (acta.mesaNumero || acta.cuerpo.polling_table_id)) + '</p>'
                    + '<p class="text-xs text-gray-500">Guardada ' + new Date(acta.creada).toLocaleString('es-CO')
                    + ' &middot; intentos: ' + (acta.intentos || 0) + '</p>'
                    + (acta.ultimoError
                        ? '<p class="mt-1 text-xs text-red-600">' + acta.ultimoError + '</p>'
                        : '')
                    + '</li>';
            }).join('');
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
                return cola.encolar({ tipo: 'llegada', puestoNombre: puestoNombre, cuerpo: cuerpo }).then(function () {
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

    function pintarMesas() {
        var lista = document.querySelector('[data-mesas]');

        if (!lista) {
            return;
        }

        return api.pedir('GET', '/testigos/mis-mesas').then(function (respuesta) {
            if (!respuesta.ok) {
                lista.innerHTML = '<p class="py-8 text-center text-sm text-gray-500">'
                    + 'No se pudieron cargar las mesas. Revisa la conexion.</p>';

                return;
            }

            var mesas = respuesta.datos.data || [];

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
                        + (cargo.cargo || 'Cargo') + ': ' + cargo.estado + '</span>';
                }).join('');

                return '<li class="border-b border-gray-100 px-4 py-3">'
                    + '<div class="flex items-start justify-between gap-3"><div>'
                    + '<p class="text-sm font-medium text-gray-900">Mesa ' + mesa.numero + '</p>'
                    + '<p class="text-xs text-gray-500">' + mesa.puesto + ' &middot; ' + mesa.municipio + '</p>'
                    + (cargos ? '<p class="mt-1">' + cargos + '</p>' : '')
                    + '</div>'
                    + '<a href="/testigos/acta?mesa=' + mesa.id + '&numero=' + encodeURIComponent(mesa.numero)
                    + '" class="whitespace-nowrap rounded-lg bg-primary-600 px-3 py-1.5 text-xs font-medium text-white">'
                    + 'Capturar</a></div></li>';
            }).join('');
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

        pintarMesas();
        pintarPendientes();
        sincronizar().then(pintarPendientes);
    });

    window.addEventListener('online', function () {
        pintarEstadoRed();
        sincronizar().then(pintarPendientes);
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

                api.guardarSesion(respuesta.datos.data.token, respuesta.datos.data.user);
                window.location.href = '/testigos/';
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
                api.cerrarSesion();
                window.location.href = '/testigos/';
            });
        });
    }

    /* Captura de acta */
    var formularioActa = document.querySelector('[data-form-acta]');

    if (formularioActa) {
        var parametros = new URLSearchParams(window.location.search);
        var mesaId = parametros.get('mesa');
        var mesaNumero = parametros.get('numero');

        if (mesaNumero) {
            document.querySelectorAll('[data-mesa-numero]').forEach(function (nodo) {
                nodo.textContent = mesaNumero;
            });
        }

        /* Cargos y candidatos del catalogo publico. */
        api.pedir('GET', '/api/preconteo/elecciones').then(function (respuesta) {
            var elecciones = (respuesta.datos.data || []);

            if (elecciones.length === 0) {
                return;
            }

            return api.pedir('GET', '/api/preconteo/elecciones/' + elecciones[0].id + '/cargos')
                .then(function (cargosResp) {
                    var selector = formularioActa.querySelector('[name="election_position_id"]');

                    (cargosResp.datos.data || []).forEach(function (cargo) {
                        var opcion = document.createElement('option');
                        opcion.value = cargo.id;
                        opcion.textContent = cargo.nombre;
                        selector.appendChild(opcion);
                    });

                    selector.dispatchEvent(new Event('change'));
                });
        });

        var selectorCargo = formularioActa.querySelector('[name="election_position_id"]');

        selectorCargo.addEventListener('change', function () {
            var contenedor = formularioActa.querySelector('[data-candidatos]');
            contenedor.innerHTML = '<p class="text-sm text-gray-500">Cargando candidatos...</p>';

            api.pedir('GET', '/api/preconteo/candidatos?election_position_id=' + selectorCargo.value)
                .then(function (respuesta) {
                    var candidatos = respuesta.datos.data || [];

                    if (candidatos.length === 0) {
                        contenedor.innerHTML = '<p class="text-sm text-gray-500">'
                            + 'Ese cargo no tiene candidatos registrados.</p>';

                        return;
                    }

                    contenedor.innerHTML = candidatos.map(function (candidato) {
                        return '<label class="flex items-center justify-between gap-3 border-b border-gray-100 py-2">'
                            + '<span class="text-sm text-gray-900">'
                            + (candidato.numero_tarjeton ? candidato.numero_tarjeton + '. ' : '')
                            + candidato.nombre + '</span>'
                            + '<input type="number" min="0" value="0" inputmode="numeric"'
                            + ' data-candidato="' + candidato.id + '"'
                            + ' class="w-24 rounded-lg border border-gray-300 px-2 py-1 text-right text-sm"></label>';
                    }).join('');
                });
        });

        formularioActa.addEventListener('submit', function (evento) {
            evento.preventDefault();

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

            var cuerpo = {
                polling_table_id: Number(mesaId || datos.get('polling_table_id')),
                election_position_id: Number(datos.get('election_position_id')),
                total_sufragantes: Number(datos.get('total_sufragantes') || 0),
                votos_nulos: Number(datos.get('votos_nulos') || 0),
                votos_no_marcados: Number(datos.get('votos_no_marcados') || 0),
                observaciones: datos.get('observaciones') || null,
                resultados: resultados,
                offline: !navigator.onLine
            };

            var foto = formularioActa.querySelector('[name="imagen"]');
            var pendiente = Promise.resolve();

            if (foto && foto.files && foto.files[0]) {
                pendiente = new Promise(function (resolver) {
                    var lector = new FileReader();
                    lector.onload = function () {
                        cuerpo.imagenes_acta = [String(lector.result)];
                        resolver();
                    };
                    lector.onerror = function () {
                        resolver();
                    };
                    lector.readAsDataURL(foto.files[0]);
                });
            }

            pendiente.then(function () {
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
                return cola.encolar({ cuerpo: cuerpo, mesaNumero: mesaNumero });
            }).then(function () {
                formularioActa.reset();
                mostrar('[data-aviso]', 'Acta guardada en el dispositivo. Se envia en cuanto haya red.', 'exito');

                return sincronizar();
            }).then(function (resultado) {
                if (resultado && resultado.enviadas > 0) {
                    mostrar('[data-aviso]', 'Acta enviada correctamente.', 'exito');
                }

                return pintarPendientes();
            });
        });
    }

    /* Reenvio manual desde la pantalla de pendientes. */
    var botonSincronizar = document.querySelector('[data-sincronizar]');

    if (botonSincronizar) {
        botonSincronizar.addEventListener('click', function () {
            botonSincronizar.disabled = true;

            sincronizar().then(function (resultado) {
                botonSincronizar.disabled = false;
                mostrar(
                    '[data-aviso]',
                    resultado.enviadas + ' enviadas, ' + resultado.pendientes + ' pendientes.',
                    resultado.pendientes > 0 ? 'error' : 'exito'
                );

                return pintarPendientes();
            });
        });
    }

    /* El trabajador de servicio avisa cuando vuelve la red. */
    if ('serviceWorker' in navigator) {
        navigator.serviceWorker.register('/testigos/sw.js', { scope: '/testigos/' }).catch(function () {
            // Sin trabajador de servicio la aplicacion sigue funcionando
            // con red; solo pierde el modo sin conexion.
        });

        navigator.serviceWorker.addEventListener('message', function (evento) {
            if (evento.data && evento.data.tipo === 'sincronizar') {
                sincronizar().then(pintarPendientes);
            }
        });
    }

    window.testigos = { api: api, cola: cola, sincronizar: sincronizar };
})();
