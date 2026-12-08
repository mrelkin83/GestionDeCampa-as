/**
 * Cola de actas de la PWA de testigos: modulo compartido.
 *
 * Lo cargan dos contextos con el mismo codigo:
 *
 *  - la pagina (<script> antes de testigos.js), y
 *  - el trabajador de servicio (importScripts), que vacia la cola con la
 *    aplicacion cerrada cuando el navegador dispara Background Sync.
 *
 * Por eso aqui no hay nada de DOM ni de localStorage: el trabajador de
 * servicio no los tiene. El token de sesion se guarda tambien en
 * IndexedDB (almacen 'sesion') para que el pueda leerlo.
 *
 * Las funciones puras (uuid, espera, clasificacion de respuestas, suma,
 * dimensiones de imagen) se exportan tambien para node:test.
 */
(function (raiz) {
    'use strict';

    var BD = 'testigos';
    var VERSION_BD = 2;
    var ALMACEN = 'actas';
    var ALMACEN_SESION = 'sesion';
    var ALMACEN_AVISOS = 'avisos';

    var MAX_IMAGENES = 5;
    // Tope por foto ya comprimida. Con 5 fotos en base64 (x1,37) dentro de un JSON: 5 x 5 MB -> ~34 MB,
    // por eso nginx admite 40m y PHP post_max_size 41M (deploy/). Una foto de acta a 3200 px pesa
    // normalmente 1,5 a 3,5 MB; 5 MB solo se pasa con ruido de sensor extremo.
    var MAX_BYTES_IMAGEN = 5 * 1024 * 1024;
    // Lado largo maximo tras reducir. El E-14 es una tira muy alta (aspecto ~0,33): fotografiado en un
    // encuadre 3:4 el acta ocupa ~1/3 del ancho, asi que a 2000 px de lado largo quedaba a ~670 px de
    // ancho, por debajo de los ~870 px de los escaneos con que se midio la precision de la IA.
    // A 3200 px queda a ~1070 px. Las fotos de novedades no necesitan tanto.
    var LADO_MAX_ACTA = 3200;
    var LADO_MAX_NOVEDAD = 2000;
    var LADO_MAX = LADO_MAX_ACTA;
    var CALIDAD_JPEG = 0.85;

    /** Espera entre reintentos automaticos, en segundos. El ultimo valor es el techo. */
    var ESPERAS = [30, 60, 120, 300, 600];

    /* ----------------------------------------------------------------
     * Funciones puras
     * ---------------------------------------------------------------- */

    /**
     * UUID v4. Usa crypto.randomUUID() si existe; si no, getRandomValues y,
     * como ultimo recurso, Math.random (navegadores muy viejos).
     */
    function generarUuid(cripto) {
        var c = cripto === undefined ? raiz.crypto : cripto;

        if (c && typeof c.randomUUID === 'function') {
            return c.randomUUID();
        }

        var bytes = new Array(16);

        if (c && typeof c.getRandomValues === 'function') {
            var aleatorios = new Uint8Array(16);
            c.getRandomValues(aleatorios);
            bytes = Array.prototype.slice.call(aleatorios);
        } else {
            for (var i = 0; i < 16; i++) {
                bytes[i] = Math.floor(Math.random() * 256);
            }
        }

        bytes[6] = (bytes[6] & 0x0f) | 0x40;
        bytes[8] = (bytes[8] & 0x3f) | 0x80;

        var hex = bytes.map(function (b) {
            return (b + 0x100).toString(16).slice(1);
        });

        return hex.slice(0, 4).join('') + '-' + hex.slice(4, 6).join('') + '-'
            + hex.slice(6, 8).join('') + '-' + hex.slice(8, 10).join('') + '-'
            + hex.slice(10, 16).join('');
    }

    /** Segundos a esperar tras N fallos consecutivos: 30, 60, 120, 300, 600 y 600 en adelante. */
    function esperaSegundos(fallos) {
        var n = Math.floor(Number(fallos) || 0);

        if (n < 1) {
            n = 1;
        }

        return ESPERAS[Math.min(n, ESPERAS.length) - 1];
    }

    /**
     * Decide que hacer con la respuesta del servidor.
     *
     * Acciones:
     *  - 'exito':      enviada (201, o 200 con duplicada: reintento ya registrado).
     *  - 'definitivo': el servidor la rechaza y reintentar no lo arregla (409, 403, 422, otros 4xx).
     *  - 'descartar':  una llegada rechazada por falta de asignacion: se quita sin mas.
     *  - 'sesion':     token vencido o ausente (401): se detiene el envio.
     *  - 'reintentar': fallo pasajero (5xx, 408, 429).
     *
     * @param {string} tipo   'acta', 'llegada', 'incidencia' o 'reclamacion'
     * @param {number} estado codigo HTTP
     * @param {object} datos  cuerpo JSON de la respuesta
     */
    function clasificarRespuesta(tipo, estado, datos) {
        var cuerpo = datos && typeof datos === 'object' ? datos : {};
        var mensaje = typeof cuerpo.message === 'string' ? cuerpo.message : '';
        var esNovedad = tipo === 'incidencia' || tipo === 'reclamacion';

        if (estado === 200 || estado === 201) {
            var contenido = cuerpo.data && typeof cuerpo.data === 'object' ? cuerpo.data : {};
            var duplicada = cuerpo.duplicada === true || contenido.duplicada === true;

            return { accion: 'exito', motivo: '', duplicada: duplicada };
        }

        if (estado === 401) {
            return { accion: 'sesion', motivo: mensaje || 'Sesion vencida: vuelve a entrar.', duplicada: false };
        }

        if (estado === 409) {
            return {
                accion: 'definitivo',
                motivo: mensaje || (esNovedad
                    ? 'Este envio pertenece a otro usuario y no se puede enviar.'
                    : 'Esta acta pertenece a otro usuario y no se puede enviar.'),
                duplicada: false
            };
        }

        if (estado === 403) {
            return {
                accion: 'definitivo',
                motivo: mensaje || 'No tienes permiso o la mesa no esta asignada a tu usuario.',
                duplicada: false
            };
        }

        if (estado === 422) {
            if (tipo === 'llegada') {
                return { accion: 'descartar', motivo: mensaje, duplicada: false };
            }

            // Una incidencia o reclamacion rechazada NO se descarta en silencio:
            // queda en Pendientes con el motivo (primer error del servidor) a la vista.
            if (esNovedad) {
                return {
                    accion: 'definitivo',
                    motivo: primerError(cuerpo) || mensaje || 'Datos de validacion incorrectos.',
                    duplicada: false
                };
            }

            return {
                accion: 'definitivo',
                motivo: mensaje || 'Datos de validacion incorrectos.',
                duplicada: false
            };
        }

        if (estado === 408 || estado === 429 || estado >= 500) {
            return { accion: 'reintentar', motivo: mensaje || 'Error ' + estado, duplicada: false };
        }

        if (estado >= 400) {
            return { accion: 'definitivo', motivo: mensaje || 'Error ' + estado, duplicada: false };
        }

        return { accion: 'reintentar', motivo: mensaje || 'Error ' + estado, duplicada: false };
    }

    /** Primer mensaje de error por campo de una respuesta 422 ({errors: {campo: [mensaje]}}), o ''. */
    function primerError(cuerpo) {
        var errores = cuerpo && typeof cuerpo.errors === 'object' && cuerpo.errors ? cuerpo.errors : {};
        var campos = Object.keys(errores);

        for (var i = 0; i < campos.length; i++) {
            var lista = errores[campos[i]];

            if (Array.isArray(lista) && lista.length > 0) {
                return String(lista[0]);
            }

            if (typeof lista === 'string' && lista !== '') {
                return lista;
            }
        }

        return '';
    }

    /**
     * Alertas CRITICAL que el servidor devolvio al registrar un acta
     * (p. ej. SUMA_INVALIDA), para ofrecer al testigo registrar una
     * reclamacion. null si no hubo ninguna.
     *
     * @returns {{recordId: number|null, tipos: string[]}|null}
     */
    function alertasCriticas(datos) {
        var contenido = datos && datos.data && typeof datos.data === 'object' ? datos.data : {};
        var alertas = Array.isArray(contenido.alertas) ? contenido.alertas : [];
        var tipos = alertas.filter(function (alerta) {
            return alerta && alerta.severidad === 'CRITICAL';
        }).map(function (alerta) {
            return String(alerta.tipo || '');
        });

        if (tipos.length === 0) {
            return null;
        }

        var recordId = Math.floor(Number(contenido.record_id));

        return { recordId: isFinite(recordId) && recordId > 0 ? recordId : null, tipos: tipos };
    }

    /** Numero de imagenes que el servidor no acepto; admite el campo en la raiz o dentro de data. */
    function leerImagenesRechazadas(datos) {
        if (!datos || typeof datos !== 'object') {
            return 0;
        }

        var valor = datos.imagenes_rechazadas;

        if (valor === undefined && datos.data && typeof datos.data === 'object') {
            valor = datos.data.imagenes_rechazadas;
        }

        valor = Math.floor(Number(valor));

        return isFinite(valor) && valor > 0 ? valor : 0;
    }

    function entero(valor) {
        var n = Math.floor(Number(valor));

        return isFinite(n) && n > 0 ? n : 0;
    }

    /**
     * Suma del acta: candidatos + blancos + nulos + no marcados contra sufragantes.
     * La diferencia es suma - sufragantes (positiva si sobran votos).
     */
    function calcularSuma(entrada) {
        var datos = entrada || {};
        var candidatos = (datos.candidatos || []).reduce(function (total, voto) {
            return total + entero(voto);
        }, 0);
        var suma = candidatos + entero(datos.blancos) + entero(datos.nulos) + entero(datos.noMarcados);
        var sufragantes = entero(datos.sufragantes);

        return {
            candidatos: candidatos,
            suma: suma,
            sufragantes: sufragantes,
            diferencia: suma - sufragantes,
            cuadra: suma === sufragantes
        };
    }

    /** Lado largo maximo segun el tipo de foto: 'acta' (por omision) o 'novedad' (incidencia / reclamacion). */
    function ladoMaxPara(tipo) {
        return tipo === 'novedad' ? LADO_MAX_NOVEDAD : LADO_MAX_ACTA;
    }

    /** Dimensiones tras reducir para que el lado largo no pase de ladoMax (nunca amplia). */
    function calcularDimensiones(ancho, alto, ladoMax) {
        var limite = ladoMax || LADO_MAX;
        var mayor = Math.max(ancho, alto);

        if (!(mayor > limite)) {
            return { ancho: ancho, alto: alto };
        }

        var escala = limite / mayor;

        return {
            ancho: Math.max(1, Math.round(ancho * escala)),
            alto: Math.max(1, Math.round(alto * escala))
        };
    }

    /* ----------------------------------------------------------------
     * Metadatos de la foto (EXIF) previos a la compresion
     *
     * La PWA recomprime cada foto con canvas y el EXIF se pierde. Antes de
     * comprimir se lee, del archivo original, un subconjunto: fecha, software,
     * marca, modelo y GPS. Parser JPEG/APP1 minimo, sin dependencias. Son
     * INDICIOS que aporta el telefono, no prueba: se pueden manipular.
     * ---------------------------------------------------------------- */

    /** Bytes del archivo que se leen para buscar el EXIF (el APP1 cabe en 64 KB y va al inicio). */
    var BYTES_EXIF = 131072;
    /** Un archivo modificado hace menos de esto se considera recien tomado. */
    var MS_ARCHIVO_RECIENTE = 2 * 60 * 1000;

    var TAMANO_TIPO_EXIF = { 1: 1, 2: 1, 3: 2, 4: 4, 5: 8, 7: 1, 9: 4, 10: 8 };

    /** "YYYY:MM:DD HH:MM:SS" del EXIF a "YYYY-MM-DD HH:MM:SS" (sin zona: es hora local del telefono), o null. */
    function fechaExif(texto) {
        var m = /^(\d{4}):(\d{2}):(\d{2}) (\d{2}):(\d{2}):(\d{2})$/.exec(String(texto || '').trim());

        if (!m || m[1] === '0000' || m[2] === '00' || m[3] === '00') {
            return null;
        }

        return m[1] + '-' + m[2] + '-' + m[3] + ' ' + m[4] + ':' + m[5] + ':' + m[6];
    }

    /**
     * Lee de un JPEG (ArrayBuffer o Uint8Array) fecha, software, marca, modelo y GPS.
     * Devuelve {} si no es JPEG (HEIC, PNG...), no trae EXIF o esta danado: nunca lanza.
     * Claves posibles: fecha ('YYYY-MM-DD HH:MM:SS'), software, make, model, gps_lat, gps_lng.
     */
    function leerExif(entrada) {
        try {
            return analizarExif(entrada) || {};
        } catch (e) {
            return {};
        }
    }

    function analizarExif(entrada) {
        if (!entrada) {
            return {};
        }

        var bytes = ArrayBuffer.isView(entrada)
            ? new Uint8Array(entrada.buffer, entrada.byteOffset, entrada.byteLength)
            : new Uint8Array(entrada);
        var largo = bytes.length;

        if (largo < 12 || bytes[0] !== 0xFF || bytes[1] !== 0xD8) {
            return {};
        }

        var vista = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);
        var pos = 2;

        while (pos + 4 <= largo) {
            if (bytes[pos] !== 0xFF) {
                break;
            }

            var marcador = bytes[pos + 1];

            if (marcador === 0xFF) {
                pos += 1;
                continue;
            }

            if (marcador === 0xDA || marcador === 0xD9) {
                break;
            }

            if (marcador === 0x01 || (marcador >= 0xD0 && marcador <= 0xD7)) {
                pos += 2;
                continue;
            }

            var tamano = vista.getUint16(pos + 2, false);

            if (tamano < 2) {
                break;
            }

            if (marcador === 0xE1 && pos + 10 <= largo && bytes[pos + 4] === 0x45 && bytes[pos + 5] === 0x78
                && bytes[pos + 6] === 0x69 && bytes[pos + 7] === 0x66 && bytes[pos + 8] === 0 && bytes[pos + 9] === 0) {
                return leerTiff(vista, pos + 10, Math.min(largo, pos + 2 + tamano));
            }

            pos += 2 + tamano;
        }

        return {};
    }

    function leerTiff(vista, inicio, fin) {
        if (inicio + 8 > fin) {
            return {};
        }

        var orden = vista.getUint16(inicio, false);
        var little = orden === 0x4949;

        if (!little && orden !== 0x4D4D) {
            return {};
        }

        if (vista.getUint16(inicio + 2, little) !== 42) {
            return {};
        }

        function u16(p) {
            return vista.getUint16(p, little);
        }

        function u32(p) {
            return vista.getUint32(p, little);
        }

        /** Entradas de un IFD como mapa etiqueta -> { tipo, cuenta, donde }; maximo 256 por seguridad. */
        function leerIfd(desplazamiento) {
            var entradas = {};
            var base = inicio + desplazamiento;

            if (desplazamiento < 8 || base + 2 > fin) {
                return entradas;
            }

            var n = Math.min(u16(base), 256);

            for (var i = 0; i < n; i += 1) {
                var e = base + 2 + i * 12;

                if (e + 12 > fin) {
                    break;
                }

                var tipo = u16(e + 2);
                var cuenta = u32(e + 4);
                var unidad = TAMANO_TIPO_EXIF[tipo];

                if (!unidad || cuenta > 0xFFFF) {
                    continue;
                }

                var bytesValor = unidad * cuenta;
                var donde = bytesValor <= 4 ? e + 8 : inicio + u32(e + 8);

                if (donde < inicio || donde + bytesValor > fin) {
                    continue;
                }

                entradas[u16(e)] = { tipo: tipo, cuenta: cuenta, donde: donde };
            }

            return entradas;
        }

        function texto(entrada) {
            if (!entrada || entrada.tipo !== 2) {
                return null;
            }

            var salida = '';

            for (var i = 0; i < entrada.cuenta; i += 1) {
                var c = vista.getUint8(entrada.donde + i);

                if (c === 0) {
                    break;
                }

                salida += c >= 32 && c < 127 ? String.fromCharCode(c) : '';
            }

            salida = salida.trim();

            return salida === '' ? null : salida.slice(0, 100);
        }

        /** Tres racionales (grados, minutos, segundos) a grados decimales, o null. */
        function grados(entrada) {
            if (!entrada || entrada.tipo !== 5 || entrada.cuenta < 3) {
                return null;
            }

            var partes = [];

            for (var i = 0; i < 3; i += 1) {
                var numerador = u32(entrada.donde + i * 8);
                var denominador = u32(entrada.donde + i * 8 + 4);

                partes.push(denominador === 0 ? NaN : numerador / denominador);
            }

            var valor = partes[0] + partes[1] / 60 + partes[2] / 3600;

            return isFinite(valor) ? valor : null;
        }

        var resultado = {};
        var ifd0 = leerIfd(u32(inicio + 4));
        var software = texto(ifd0[0x0131]);
        var marca = texto(ifd0[0x010F]);
        var modelo = texto(ifd0[0x0110]);
        var fecha = null;

        if (ifd0[0x8769] && ifd0[0x8769].tipo === 4) {
            var exifIfd = leerIfd(u32(ifd0[0x8769].donde));

            fecha = fechaExif(texto(exifIfd[0x9003])) || fechaExif(texto(exifIfd[0x9004]));
        }

        fecha = fecha || fechaExif(texto(ifd0[0x0132]));

        if (fecha) {
            resultado.fecha = fecha;
        }

        if (software) {
            resultado.software = software;
        }

        if (marca) {
            resultado.make = marca;
        }

        if (modelo) {
            resultado.model = modelo;
        }

        if (ifd0[0x8825] && ifd0[0x8825].tipo === 4) {
            var gps = leerIfd(u32(ifd0[0x8825].donde));
            var lat = grados(gps[2]);
            var lng = grados(gps[4]);
            var refLat = texto(gps[1]);
            var refLng = texto(gps[3]);

            if (lat !== null && lng !== null && Math.abs(lat) <= 90 && Math.abs(lng) <= 180) {
                resultado.gps_lat = (refLat === 'S' ? -1 : 1) * lat;
                resultado.gps_lng = (refLng === 'W' ? -1 : 1) * lng;
            }
        }

        return resultado;
    }

    /**
     * Origen de la foto. 'camara' solo si se eligio con el boton "Tomar foto"
     * (input con capture) Y el archivo es reciente (< 2 min): el atributo capture
     * es una sugerencia que algunos navegadores ignoran y abren la galeria, asi
     * que se contrasta con la fecha de modificacion del archivo. Todo lo demas
     * es 'galeria' (incluida una foto reciente elegida de la galeria).
     */
    function clasificarOrigen(porCaptura, ultimaModificacion, ahora) {
        var edad = (ahora === undefined ? Date.now() : ahora) - Number(ultimaModificacion);

        return porCaptura && isFinite(edad) && edad >= -MS_ARCHIVO_RECIENTE && edad < MS_ARCHIVO_RECIENTE ? 'camara' : 'galeria';
    }

    function leerBytesIniciales(archivo) {
        var trozo = archivo.slice(0, BYTES_EXIF);

        if (typeof trozo.arrayBuffer === 'function') {
            return trozo.arrayBuffer();
        }

        return new Promise(function (resolver, rechazar) {
            var lector = new FileReader();

            lector.onload = function () {
                resolver(lector.result);
            };
            lector.onerror = function () {
                rechazar(lector.error);
            };
            lector.readAsArrayBuffer(trozo);
        });
    }

    /**
     * Metadatos de una foto ANTES de comprimirla: { origen, file_last_modified (ISO), exif }.
     * Siempre resuelve (con exif {} si no se pudo leer): nunca debe bloquear el envio.
     */
    function metadatosDeArchivo(archivo, porCaptura, ahora) {
        var modificado = archivo && isFinite(Number(archivo.lastModified)) && Number(archivo.lastModified) > 0
            ? Number(archivo.lastModified)
            : null;
        var base = {
            origen: clasificarOrigen(!!porCaptura, modificado === null ? NaN : modificado, ahora),
            file_last_modified: modificado === null ? null : new Date(modificado).toISOString(),
            exif: {}
        };

        if (!archivo || typeof archivo.slice !== 'function') {
            return Promise.resolve(base);
        }

        return Promise.resolve().then(function () {
            return leerBytesIniciales(archivo);
        }).then(function (bytes) {
            base.exif = leerExif(bytes);

            return base;
        }).catch(function () {
            return base;
        });
    }

    /** Texto seguro para insertar en HTML: todo dato dinamico pasa por aqui. */
    function escapar(texto) {
        return String(texto === null || texto === undefined ? '' : texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /* ----------------------------------------------------------------
     * IndexedDB
     * ---------------------------------------------------------------- */

    function abrir() {
        return new Promise(function (resolver, rechazar) {
            var peticion = raiz.indexedDB.open(BD, VERSION_BD);

            peticion.onupgradeneeded = function () {
                var bd = peticion.result;

                if (!bd.objectStoreNames.contains(ALMACEN)) {
                    bd.createObjectStore(ALMACEN, { keyPath: 'id', autoIncrement: true });
                }

                if (!bd.objectStoreNames.contains(ALMACEN_SESION)) {
                    bd.createObjectStore(ALMACEN_SESION, { keyPath: 'clave' });
                }

                if (!bd.objectStoreNames.contains(ALMACEN_AVISOS)) {
                    bd.createObjectStore(ALMACEN_AVISOS, { keyPath: 'id', autoIncrement: true });
                }
            };

            peticion.onsuccess = function () {
                var bd = peticion.result;

                // Si otra pestana o el trabajador de servicio necesita
                // actualizar el esquema, esta conexion se cierra para no bloquearlo.
                bd.onversionchange = function () {
                    bd.close();
                };

                resolver(bd);
            };

            peticion.onerror = function () {
                rechazar(peticion.error);
            };
        });
    }

    /**
     * Ejecuta `trabajo(tx, salida)` en una transaccion y resuelve con
     * salida.valor al completarse. La conexion se cierra al terminar.
     */
    function transaccion(almacenes, modo, trabajo) {
        return abrir().then(function (bd) {
            return new Promise(function (resolver, rechazar) {
                var salida = { valor: undefined };
                var tx;

                try {
                    tx = bd.transaction(almacenes, modo);
                    trabajo(tx, salida);
                } catch (error) {
                    bd.close();
                    rechazar(error);

                    return;
                }

                tx.oncomplete = function () {
                    bd.close();
                    resolver(salida.valor);
                };

                tx.onerror = tx.onabort = function () {
                    bd.close();
                    rechazar(tx.error);
                };
            });
        });
    }

    var cola = {
        /**
         * Guarda un acta, una incidencia, una reclamacion o una llegada. Todo
         * lo que no es llegada lleva su uuid_cliente desde aqui y no cambia en
         * ningun reintento: es lo que hace idempotente el envio.
         */
        encolar: function (acta) {
            acta.creada = new Date().toISOString();
            acta.intentos = 0;

            if (acta.tipo !== 'llegada' && acta.cuerpo && !acta.cuerpo.uuid_cliente) {
                acta.cuerpo.uuid_cliente = generarUuid();
            }

            return transaccion(ALMACEN, 'readwrite', function (tx, salida) {
                var peticion = tx.objectStore(ALMACEN).add(acta);
                peticion.onsuccess = function () {
                    salida.valor = peticion.result;
                    acta.id = peticion.result;
                };
            }).then(function () {
                return acta;
            });
        },

        /**
         * Lista la cola en orden de llegada. De paso migra las actas que
         * quedaron guardadas sin uuid_cliente (version anterior de la app):
         * se les asigna uno en la misma transaccion, de modo que dos
         * contextos concurrentes no les den uuid distintos.
         */
        listar: function () {
            return transaccion(ALMACEN, 'readwrite', function (tx, salida) {
                var almacen = tx.objectStore(ALMACEN);
                var peticion = almacen.getAll();

                peticion.onsuccess = function () {
                    var actas = peticion.result || [];

                    actas.forEach(function (acta) {
                        if (acta.tipo !== 'llegada' && acta.cuerpo && !acta.cuerpo.uuid_cliente) {
                            acta.cuerpo.uuid_cliente = generarUuid();
                            almacen.put(acta);
                        }
                    });

                    salida.valor = actas;
                };
            }).then(function (actas) {
                return actas || [];
            });
        },

        quitar: function (id) {
            return transaccion(ALMACEN, 'readwrite', function (tx) {
                tx.objectStore(ALMACEN).delete(id);
            });
        },

        /** Lee, modifica con `cambio(acta)` y guarda, en una sola transaccion. */
        modificar: function (id, cambio) {
            return transaccion(ALMACEN, 'readwrite', function (tx) {
                var almacen = tx.objectStore(ALMACEN);
                var peticion = almacen.get(id);

                peticion.onsuccess = function () {
                    if (peticion.result) {
                        cambio(peticion.result);
                        almacen.put(peticion.result);
                    }
                };
            });
        },

        /** Fallo pasajero: cuenta el intento y deja el motivo visible. */
        marcarIntento: function (id, error) {
            return cola.modificar(id, function (acta) {
                acta.intentos = (acta.intentos || 0) + 1;
                acta.ultimoError = error;
                acta.ultimoIntento = new Date().toISOString();
            });
        },

        /** El servidor la rechaza para siempre: no se reintenta sola. */
        marcarRechazada: function (id, motivo) {
            return cola.modificar(id, function (acta) {
                acta.intentos = (acta.intentos || 0) + 1;
                acta.rechazada = true;
                acta.motivoRechazo = motivo;
                acta.ultimoError = motivo;
                acta.ultimoIntento = new Date().toISOString();
            });
        },

        /** Devuelve una rechazada a la cola activa (reintento manual). */
        reabrir: function (id) {
            return cola.modificar(id, function (acta) {
                acta.rechazada = false;
                acta.motivoRechazo = null;
            });
        }
    };

    /* Avisos locales (fotos que el servidor no acepto). */
    var avisos = {
        agregar: function (aviso) {
            aviso.creado = new Date().toISOString();

            return transaccion(ALMACEN_AVISOS, 'readwrite', function (tx) {
                tx.objectStore(ALMACEN_AVISOS).add(aviso);
            });
        },

        listar: function () {
            return transaccion(ALMACEN_AVISOS, 'readonly', function (tx, salida) {
                var peticion = tx.objectStore(ALMACEN_AVISOS).getAll();
                peticion.onsuccess = function () {
                    salida.valor = peticion.result || [];
                };
            }).then(function (lista) {
                return lista || [];
            });
        },

        quitar: function (id) {
            return transaccion(ALMACEN_AVISOS, 'readwrite', function (tx) {
                tx.objectStore(ALMACEN_AVISOS).delete(id);
            });
        }
    };

    /* Token de sesion para el trabajador de servicio. */
    var sesion = {
        guardarToken: function (token) {
            return transaccion(ALMACEN_SESION, 'readwrite', function (tx) {
                tx.objectStore(ALMACEN_SESION).put({ clave: 'token', valor: token });
            });
        },

        leerToken: function () {
            return transaccion(ALMACEN_SESION, 'readonly', function (tx, salida) {
                var peticion = tx.objectStore(ALMACEN_SESION).get('token');
                peticion.onsuccess = function () {
                    salida.valor = peticion.result ? peticion.result.valor : null;
                };
            }).then(function (valor) {
                return valor || null;
            });
        },

        borrarToken: function () {
            return transaccion(ALMACEN_SESION, 'readwrite', function (tx) {
                tx.objectStore(ALMACEN_SESION).delete('token');
            });
        }
    };

    /* ----------------------------------------------------------------
     * Envio de la cola
     * ---------------------------------------------------------------- */

    var DESTINOS = {
        llegada: '/api/testigos/llegada',
        incidencia: '/api/testigos/incidencias',
        reclamacion: '/api/testigos/reclamaciones',
        acta: '/api/internal/preconteo/acta'
    };

    /** Clase de envio de un elemento de la cola: 'llegada', 'incidencia', 'reclamacion' o 'acta'. */
    function tipoDeEnvio(acta) {
        var tipo = acta && acta.tipo;

        return tipo === 'llegada' || tipo === 'incidencia' || tipo === 'reclamacion' ? tipo : 'acta';
    }

    function destinoDe(acta) {
        return DESTINOS[tipoDeEnvio(acta)];
    }

    function enviarUna(acta, token, peticionar) {
        return peticionar(destinoDe(acta), {
            method: 'POST',
            headers: {
                Accept: 'application/json',
                'Content-Type': 'application/json',
                Authorization: 'Bearer ' + token
            },
            body: JSON.stringify(acta.cuerpo)
        }).then(function (respuesta) {
            return respuesta.json().catch(function () {
                return {};
            }).then(function (datos) {
                return { estado: respuesta.status, datos: datos };
            });
        });
    }

    function procesar(opciones) {
        var peticionar = opciones.fetch || raiz.fetch.bind(raiz);
        var resumen = {
            enviadas: 0,
            duplicadas: 0,
            rechazadas: [],
            avisosNuevos: 0,
            alertasCriticas: [],
            sinSesion: false,
            sesionVencida: false,
            pendientes: 0,
            reintentables: 0
        };

        var obtenerToken = opciones.token
            ? Promise.resolve(opciones.token)
            : sesion.leerToken();

        return obtenerToken.then(function (token) {
            if (!token) {
                resumen.sinSesion = true;

                return null;
            }

            return cola.listar().then(function (actas) {
                var detener = false;

                // De una en una y en orden: el servidor versiona cada acta, y
                // mandarlas en paralelo mezclaria las versiones.
                return actas.filter(function (acta) {
                    return !acta.rechazada;
                }).reduce(function (cadena, acta) {
                    return cadena.then(function () {
                        if (detener) {
                            return null;
                        }

                        var tipo = tipoDeEnvio(acta);

                        return enviarUna(acta, token, peticionar).then(function (respuesta) {
                            var decision = clasificarRespuesta(tipo, respuesta.estado, respuesta.datos);

                            if (decision.accion === 'exito') {
                                resumen.enviadas += 1;

                                if (decision.duplicada) {
                                    resumen.duplicadas += 1;
                                }

                                var rechazadas = leerImagenesRechazadas(respuesta.datos);
                                var registro = Promise.resolve();

                                if (tipo === 'acta' && rechazadas > 0) {
                                    resumen.avisosNuevos += 1;
                                    registro = avisos.agregar({
                                        mesaId: acta.cuerpo.polling_table_id,
                                        mesaNumero: acta.mesaNumero || null,
                                        cargo: acta.cargoNombre || null,
                                        cantidad: rechazadas
                                    });
                                } else if ((tipo === 'incidencia' || tipo === 'reclamacion') && rechazadas > 0) {
                                    // La foto de la reclamacion es la evidencia clave: no se pierde en silencio.
                                    resumen.avisosNuevos += 1;
                                    registro = avisos.agregar({
                                        tipo: tipo,
                                        mesaId: acta.cuerpo.mesa_id || null,
                                        mesaNumero: acta.mesaNumero || null,
                                        cargo: null,
                                        cantidad: rechazadas
                                    });
                                }

                                // Un acta con alertas CRITICAL (p. ej. suma invalida) ofrece registrar una reclamacion.
                                var criticas = tipo === 'acta' ? alertasCriticas(respuesta.datos) : null;

                                if (criticas) {
                                    resumen.alertasCriticas.push({
                                        mesaId: acta.cuerpo.polling_table_id,
                                        mesaNumero: acta.mesaNumero || null,
                                        cargoId: acta.cuerpo.election_position_id || null,
                                        recordId: criticas.recordId,
                                        tipos: criticas.tipos
                                    });
                                }

                                return registro.then(function () {
                                    return cola.quitar(acta.id);
                                });
                            }

                            if (decision.accion === 'descartar') {
                                return cola.quitar(acta.id);
                            }

                            if (decision.accion === 'definitivo') {
                                resumen.rechazadas.push({
                                    id: acta.id,
                                    tipo: tipo,
                                    mesaNumero: acta.mesaNumero || null,
                                    motivo: decision.motivo
                                });

                                return cola.marcarRechazada(acta.id, decision.motivo);
                            }

                            if (decision.accion === 'sesion') {
                                resumen.sesionVencida = true;
                                detener = true;

                                return cola.marcarIntento(acta.id, decision.motivo);
                            }

                            return cola.marcarIntento(acta.id, decision.motivo);
                        }, function () {
                            // Sin red: se cuenta el intento y se corta, para no
                            // gastar bateria con el resto de la cola.
                            detener = true;

                            return cola.marcarIntento(acta.id, 'Sin conexion');
                        });
                    });
                }, Promise.resolve());
            });
        }).then(function () {
            return cola.listar();
        }).then(function (restantes) {
            resumen.pendientes = restantes.length;
            resumen.reintentables = restantes.filter(function (acta) {
                return !acta.rechazada;
            }).length;

            return resumen;
        });
    }

    /**
     * Vacia la cola. Serializa pagina y trabajador de servicio con Web
     * Locks cuando existen; si no, la idempotencia por uuid_cliente cubre
     * el caso de un doble envio (el servidor responde 200 duplicada).
     */
    function enviarCola(opciones) {
        var config = opciones || {};
        var nav = raiz.navigator;

        if (nav && nav.locks && typeof nav.locks.request === 'function') {
            return nav.locks.request('testigos-cola', function () {
                return procesar(config);
            });
        }

        return procesar(config);
    }

    var exportado = {
        MAX_IMAGENES: MAX_IMAGENES,
        MAX_BYTES_IMAGEN: MAX_BYTES_IMAGEN,
        LADO_MAX: LADO_MAX,
        LADO_MAX_ACTA: LADO_MAX_ACTA,
        LADO_MAX_NOVEDAD: LADO_MAX_NOVEDAD,
        ladoMaxPara: ladoMaxPara,
        CALIDAD_JPEG: CALIDAD_JPEG,
        generarUuid: generarUuid,
        esperaSegundos: esperaSegundos,
        clasificarRespuesta: clasificarRespuesta,
        leerImagenesRechazadas: leerImagenesRechazadas,
        primerError: primerError,
        alertasCriticas: alertasCriticas,
        tipoDeEnvio: tipoDeEnvio,
        destinoDe: destinoDe,
        calcularSuma: calcularSuma,
        calcularDimensiones: calcularDimensiones,
        leerExif: leerExif,
        clasificarOrigen: clasificarOrigen,
        metadatosDeArchivo: metadatosDeArchivo,
        escapar: escapar,
        cola: cola,
        avisos: avisos,
        sesion: sesion,
        enviarCola: enviarCola
    };

    raiz.TestigosCola = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
