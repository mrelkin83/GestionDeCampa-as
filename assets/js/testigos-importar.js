/**
 * Pantalla de importacion de testigos: sube el archivo, muestra el resumen
 * de la simulacion, permite confirmar la importacion real y sigue el
 * progreso consultando el estado cada par de segundos.
 *
 * Habla con las rutas web /gestion/testigos/importar* (sesion + token CSRF),
 * no con /api. Todo el texto de la respuesta se inserta con textContent.
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-importador]');

    if (!raiz) {
        return;
    }

    var url = raiz.getAttribute('data-url');
    var csrf = raiz.getAttribute('data-csrf');
    var formulario = raiz.querySelector('[data-formulario]');
    var boton = raiz.querySelector('[data-enviar]');
    var mensaje = raiz.querySelector('[data-mensaje]');
    var resultado = raiz.querySelector('[data-resultado]');
    var temporizador = null;

    var ESTADOS = {
        pendiente: 'Pendiente',
        procesando: 'Procesando',
        completada: 'Completada',
        fallida: 'Fallida'
    };

    function el(id) {
        return resultado.querySelector('[' + id + ']');
    }

    function limpiar(nodo) {
        while (nodo.firstChild) {
            nodo.removeChild(nodo.firstChild);
        }
    }

    function formato(numero) {
        return Number(numero || 0).toLocaleString('es-CO');
    }

    function pedir(ruta, opciones) {
        opciones = opciones || {};
        opciones.credentials = 'same-origin';
        opciones.headers = Object.assign({
            'Accept': 'application/json',
            'X-CSRF-Token': csrf
        }, opciones.headers || {});

        return fetch(ruta, opciones).then(function (respuesta) {
            return respuesta.text().then(function (texto) {
                var cuerpo = null;

                try {
                    cuerpo = JSON.parse(texto);
                } catch (e) {
                    throw new Error('La sesion caduco o el servidor respondio algo inesperado. Recarga la pagina.');
                }

                return { estado: respuesta.status, cuerpo: cuerpo };
            });
        });
    }

    function textoDeError(cuerpo) {
        if (cuerpo && cuerpo.errors) {
            var partes = [];

            Object.keys(cuerpo.errors).forEach(function (campo) {
                partes = partes.concat(cuerpo.errors[campo]);
            });

            if (partes.length) {
                return partes.join(' ');
            }
        }

        return (cuerpo && cuerpo.message) || 'No se pudo completar la operacion.';
    }

    function fila(concepto, valor, clase) {
        var tr = document.createElement('tr');
        tr.className = 'border-b border-gray-100';
        var a = document.createElement('td');
        a.className = 'py-2 pr-4 text-gray-700';
        a.textContent = concepto;
        var b = document.createElement('td');
        b.className = 'px-3 py-2 text-right ' + (clase || '');
        b.textContent = formato(valor);
        tr.appendChild(a);
        tr.appendChild(b);

        return tr;
    }

    function pintar(datos, procesamiento) {
        var resumen = datos.resumen || {};
        var testigos = resumen.testigos || {};
        var asignaciones = resumen.asignaciones || {};
        var real = datos.modo === 'real';

        resultado.classList.remove('hidden');
        el('data-titulo').textContent = (real ? 'Importacion real' : 'Simulacion') + ' #' + datos.id + ' - ' + datos.archivo_original;
        el('data-subtitulo').textContent = formato(resumen.filas_leidas) + ' de ' + formato(datos.total_filas) + ' filas leidas';
        el('data-estado').textContent = ESTADOS[datos.estado] || datos.estado;
        el('data-barra').style.width = (datos.progreso_porcentaje || 0) + '%';
        el('data-progreso').textContent = (datos.progreso_porcentaje || 0) + '%';

        var aviso = el('data-aviso');
        var textoAviso = '';

        if (datos.estado === 'fallida') {
            textoAviso = 'La importacion fallo: ' + (resumen.error || 'error desconocido') + '.';
        } else if (procesamiento === 'cola' && datos.estado === 'pendiente') {
            textoAviso = 'El archivo es grande: quedo en cola y lo procesara el trabajador en segundo plano. Esta pagina se actualiza sola.';
        } else if (datos.estado === 'completada' && !real) {
            textoAviso = 'Esto fue una simulacion: no se escribio nada en la base de datos.';
        }

        aviso.textContent = textoAviso;
        aviso.classList.toggle('hidden', textoAviso === '');

        var cuerpoTabla = el('data-filas');
        limpiar(cuerpoTabla);
        cuerpoTabla.appendChild(fila('Testigos nuevos', testigos.creados));
        cuerpoTabla.appendChild(fila('Testigos actualizados', testigos.actualizados));
        cuerpoTabla.appendChild(fila('Testigos sin cambio', testigos.sin_cambio));
        cuerpoTabla.appendChild(fila('Asignaciones nuevas', asignaciones.creadas));
        cuerpoTabla.appendChild(fila('Asignaciones que ya existian', asignaciones.sin_cambio));
        cuerpoTabla.appendChild(fila('Filas con error (se omiten)', resumen.filas_con_error, resumen.filas_con_error ? 'font-medium text-red-600' : ''));
        cuerpoTabla.appendChild(fila('Filas con advertencia', resumen.filas_con_advertencia, resumen.filas_con_advertencia ? 'font-medium text-amber-600' : ''));

        var detalle = datos.errores_detalle || [];
        var lista = el('data-lista-detalle');
        limpiar(lista);
        detalle.slice(0, 100).forEach(function (item) {
            var li = document.createElement('li');
            li.className = item.nivel === 'error' ? 'text-red-700' : 'text-amber-700';
            li.textContent = (item.fila ? 'Fila ' + item.fila + ': ' : '') + (item.cedula ? '[' + item.cedula + '] ' : '') + item.mensaje;
            lista.appendChild(li);
        });
        el('data-detalle').classList.toggle('hidden', detalle.length === 0);
        el('data-detalle-nota').textContent = detalle.length > 100
            ? '(primeras 100 de ' + detalle.length + (resumen.detalle_truncado ? ', y hay mas sin listar' : '') + ')'
            : (resumen.detalle_truncado ? '(hay mas sin listar)' : '');

        var confirmar = el('data-confirmar');
        var puedeConfirmar = datos.modo === 'simulacion' && datos.estado === 'completada';
        confirmar.classList.toggle('hidden', !puedeConfirmar);
        confirmar.classList.toggle('flex', puedeConfirmar);
        confirmar.setAttribute('data-id', puedeConfirmar ? String(datos.id) : '');

        resultado.scrollIntoView({ behavior: 'smooth', block: 'start' });
    }

    function seguir(id, procesamiento) {
        clearTimeout(temporizador);

        pedir(url + '/' + id).then(function (r) {
            if (r.estado !== 200 || !r.cuerpo.success) {
                throw new Error(textoDeError(r.cuerpo));
            }

            pintar(r.cuerpo.data, procesamiento);

            if (r.cuerpo.data.estado === 'pendiente' || r.cuerpo.data.estado === 'procesando') {
                temporizador = setTimeout(function () {
                    seguir(id, procesamiento);
                }, 2000);
            }
        }).catch(function (error) {
            mensaje.textContent = error.message;
        });
    }

    function recibir(r) {
        if ((r.estado !== 201 && r.estado !== 200) || !r.cuerpo.success) {
            throw new Error(textoDeError(r.cuerpo));
        }

        pintar(r.cuerpo.data, r.cuerpo.procesamiento);

        if (r.cuerpo.data.estado === 'pendiente' || r.cuerpo.data.estado === 'procesando') {
            seguir(r.cuerpo.data.id, r.cuerpo.procesamiento);
        }
    }

    if (formulario) {
        formulario.addEventListener('submit', function (evento) {
            evento.preventDefault();
            mensaje.textContent = 'Subiendo y procesando...';
            boton.disabled = true;

            var datos = new FormData(formulario);
            datos.append('_token', csrf);

            pedir(url, { method: 'POST', body: datos }).then(recibir).then(function () {
                mensaje.textContent = '';
            }).catch(function (error) {
                mensaje.textContent = error.message;
            }).then(function () {
                boton.disabled = false;
            });
        });
    }

    var botonConfirmar = raiz.querySelector('[data-boton-confirmar]');

    if (botonConfirmar) {
        botonConfirmar.addEventListener('click', function () {
            var id = el('data-confirmar').getAttribute('data-id');

            if (!id || !window.confirm('Se crearan y actualizaran testigos y asignaciones en la base de datos. Continuar?')) {
                return;
            }

            botonConfirmar.disabled = true;

            var datos = new FormData();
            datos.append('_token', csrf);

            pedir(url + '/' + id + '/confirmar', { method: 'POST', body: datos }).then(recibir).catch(function (error) {
                mensaje.textContent = error.message;
            }).then(function () {
                botonConfirmar.disabled = false;
            });
        });
    }

    raiz.querySelectorAll('[data-ver]').forEach(function (enlace) {
        enlace.addEventListener('click', function () {
            seguir(enlace.getAttribute('data-ver'), null);
        });
    });
})();
