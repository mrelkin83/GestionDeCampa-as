/**
 * Logica PURA de la pantalla "Mi brigada" (puerta a puerta): validar el formulario, armar lo que se envia al servidor,
 * mensajes de error y HTML de las visitas recientes. No toca el DOM ni la red, asi que se prueba con node:test
 * (tests/js/brigada.test.js).
 *
 * Privacidad (Ley 1581; supuestos pendientes de revision juridica): los datos personales SOLO viajan si la visita fue
 * "contactado" Y la persona autorizo guardarlos. La intencion de voto SOLO viaja si ademas autorizo el dato sensible.
 * Sin autorizacion se envia unicamente el conteo (direccion, resultado, observacion).
 */
(function (raiz) {
    'use strict';

    var CAMPOS_PERSONA = ['tipo_documento', 'documento', 'primer_nombre', 'primer_apellido', 'celular'];

    function escapar(texto) {
        return String(texto === null || texto === undefined ? '' : texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function limpio(valor) {
        return String(valor === null || valor === undefined ? '' : valor).trim();
    }

    /** Identificador de la visita (maximo 40 caracteres, solo letras, numeros, guion y guion bajo). */
    function uid(aleatorio) {
        var azar = typeof aleatorio === 'function' ? aleatorio : Math.random;
        var texto = 'v' + Date.now().toString(36) + '-';

        while (texto.length < 28) {
            texto += Math.floor(azar() * 36).toString(36);
        }

        return texto.substring(0, 40);
    }

    function autorizaDatos(v) {
        return v.resultado === 'contactado' && !!v.autoriza_datos;
    }

    /** Lista de problemas del formulario (vacia si esta bien). */
    function validar(v) {
        var errores = [];

        if (limpio(v.direccion) === '') {
            errores.push('Escribe la dirección de la casa.');
        }

        if (!v.resultado) {
            errores.push('Elige qué pasó en la visita.');
        }

        if (autorizaDatos(v)) {
            if (limpio(v.documento) === '') {
                errores.push('Falta el documento de la persona.');
            }

            if (limpio(v.primer_nombre) === '') {
                errores.push('Falta el primer nombre.');
            }

            if (limpio(v.primer_apellido) === '') {
                errores.push('Falta el primer apellido.');
            }
        }

        return errores;
    }

    /**
     * Cuerpo de la peticion. Descarta todo dato personal si no hubo autorizacion.
     *
     * @param {object} v valores del formulario
     * @param {string} clienteUid identificador de la visita (se reutiliza al reintentar)
     * @param {{lat: number, lng: number}|null} ubicacion solo si la persona uso la opcion y el telefono la dio
     */
    function armarPayload(v, clienteUid, ubicacion) {
        var p = {
            direccion: limpio(v.direccion),
            resultado: v.resultado,
            cliente_uid: clienteUid
        };

        if (limpio(v.observaciones) !== '') {
            p.observaciones = limpio(v.observaciones);
        }

        if (ubicacion && isFinite(ubicacion.lat) && isFinite(ubicacion.lng)) {
            p.lat = ubicacion.lat;
            p.lng = ubicacion.lng;
        }

        if (autorizaDatos(v)) {
            p.autoriza_datos = true;

            CAMPOS_PERSONA.forEach(function (campo) {
                if (limpio(v[campo]) !== '') {
                    p[campo] = limpio(v[campo]);
                }
            });

            if (v.autoriza_comunicaciones) {
                p.autoriza_comunicaciones = true;
            }

            if (v.autoriza_sensibles) {
                p.autoriza_sensibles = true;

                if (v.intencion_voto && v.intencion_voto !== 'sin_definir') {
                    p.intencion_voto = v.intencion_voto;
                }
            }
        }

        return p;
    }

    /**
     * La visita quedo guardada solo si el servidor respondio con el sobre de exito. Una sesion vencida o un token
     * caducado redirigen al login: el navegador sigue la redireccion y llega HTML con estado 200, que NO es exito.
     */
    function esExito(estado, cuerpo, redirigido) {
        return !redirigido && estado >= 200 && estado < 300 && !!cuerpo && cuerpo.success === true;
    }

    /** Mensaje claro para cada fallo de la red o del servidor. */
    function mensajeError(estado, cuerpo) {
        if (!estado) {
            return 'No hay conexión. Lo que escribiste sigue aquí: vuelve a tocar "Guardar visita" cuando tengas señal.';
        }

        if (estado === 401 || estado === 419) {
            return 'Tu sesión venció. Entra de nuevo y repite la visita.';
        }

        if (estado === 403) {
            return 'No tienes permiso para registrar visitas.';
        }

        if (estado === 404) {
            return 'Ese territorio no es de tu brigada.';
        }

        if (estado === 429) {
            return 'Vas muy rápido. Espera unos segundos y vuelve a intentar.';
        }

        if (estado === 422 && cuerpo && cuerpo.message) {
            return String(cuerpo.message);
        }

        return 'No se pudo guardar la visita (error ' + estado + '). Intenta de nuevo.';
    }

    function recienteHtml(visita, etiquetas) {
        var nombre = (etiquetas && etiquetas[visita.resultado]) || visita.resultado;

        return '<li class="flex items-center justify-between gap-2 py-2">'
            + '<span class="min-w-0 truncate text-gray-900">' + escapar(visita.direccion) + '</span>'
            + '<span class="shrink-0 text-xs text-gray-500">' + escapar(nombre) + ' · ' + escapar(visita.hora || '') + '</span></li>';
    }

    var exportado = {
        escapar: escapar,
        uid: uid,
        validar: validar,
        armarPayload: armarPayload,
        esExito: esExito,
        mensajeError: mensajeError,
        recienteHtml: recienteHtml
    };

    raiz.BrigadaVista = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
