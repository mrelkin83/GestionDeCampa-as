/**
 * Pantalla de importacion de DIVIPOL: sube el archivo, muestra el resumen
 * de la simulacion, permite confirmar la importacion real y sigue el
 * progreso consultando el estado cada par de segundos.
 *
 * Habla con las rutas web /electoral/importar* (sesion + token CSRF), no
 * con /api. Todo el texto de la respuesta se inserta con textContent.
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

    var ENTIDADES = [
        ['departamentos', 'Departamentos (vinculo Registraduria)'],
        ['municipios', 'Municipios'],
        ['zonas', 'Zonas'],
        ['puestos', 'Puestos'],
        ['mesas', 'Mesas']
    ];

    var TIPOS = {
        consulado_omitido: 'Puestos del exterior (consulados) omitidos',
        puesto_sin_mesas: 'Puestos sin mesas (el archivo no trae su numero)',
        mesas_sobrantes: 'Puestos con mesas en la base que no estan en el archivo (no se borran)',
        puesto_duplicado: 'Puestos repetidos en el archivo (se uso la primera fila)'
    };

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

    function celda(texto, clase) {
        var td = document.createElement('td');
        td.className = clase;
        td.textContent = texto;

        return td;
    }

    function formato(numero) {
        return Number(numero || 0).toLocaleString('es-CO');
    }

    /** fetch con sesion y CSRF; devuelve {estado, cuerpo}. Un HTML (sesion caducada) se informa claro. */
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

    function pintar(datos, procesamiento) {
        var resumen = datos.resumen || {};
        var real = datos.modo === 'real';

        resultado.classList.remove('hidden');
        el('data-titulo').textContent = (real ? 'Importacion real' : 'Simulacion') + ' #' + datos.id + ' - ' + datos.archivo_original;
        el('data-subtitulo').textContent = 'Perfil: ' + (datos.perfil || '-') + ' (codigos ' + (datos.sistema_codigos || '-') + ')';
        el('data-estado').textContent = ESTADOS[datos.estado] || datos.estado;
        el('data-barra').style.width = (datos.progreso_porcentaje || 0) + '%';
        el('data-progreso').textContent = (datos.progreso_porcentaje || 0) + '% - '
            + formato(resumen.filas_leidas) + ' de ' + formato(datos.total_filas) + ' filas leidas';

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

        ENTIDADES.forEach(function (par) {
            var c = (resumen.entidades || {})[par[0]];

            if (!c) {
                return;
            }

            var fila = document.createElement('tr');
            fila.className = 'border-b border-gray-100';
            fila.appendChild(celda(par[1], 'py-2 pr-4 text-gray-700'));
            [c.creados, c.actualizados, c.sin_cambio].forEach(function (valor) {
                fila.appendChild(celda(formato(valor), 'px-3 py-2 text-right'));
            });
            fila.appendChild(celda(formato(c.errores), 'px-3 py-2 text-right ' + (c.errores ? 'font-medium text-red-600' : '')));
            fila.appendChild(celda(formato(c.advertencias), 'px-3 py-2 text-right ' + (c.advertencias ? 'font-medium text-amber-600' : '')));
            cuerpoTabla.appendChild(fila);
        });

        // Advertencias por tipo.
        var porTipo = resumen.advertencias_por_tipo || {};
        var listaAdv = el('data-lista-advertencias');
        limpiar(listaAdv);
        Object.keys(porTipo).forEach(function (tipo) {
            var li = document.createElement('li');
            li.textContent = (TIPOS[tipo] || tipo) + ': ' + formato(porTipo[tipo]);
            listaAdv.appendChild(li);
        });
        el('data-advertencias').classList.toggle('hidden', Object.keys(porTipo).length === 0);

        // Detalle de filas (se muestran las primeras 100).
        var detalle = datos.errores_detalle || [];
        var listaDet = el('data-lista-detalle');
        limpiar(listaDet);
        detalle.slice(0, 100).forEach(function (item) {
            var li = document.createElement('li');
            li.className = item.nivel === 'error' ? 'text-red-700' : 'text-amber-700';
            li.textContent = (item.fila ? 'Fila ' + item.fila + ': ' : '') + item.mensaje;
            listaDet.appendChild(li);
        });
        el('data-detalle').classList.toggle('hidden', detalle.length === 0);
        el('data-detalle-nota').textContent = detalle.length > 100
            ? '(primeras 100 de ' + detalle.length + (resumen.detalle_truncado ? ', y hay mas sin listar' : '') + ')'
            : (resumen.detalle_truncado ? '(hay mas sin listar)' : '');

        // Confirmar solo tras una simulacion completada.
        var confirmar = el('data-confirmar');
        var puedeConfirmar = datos.modo === 'simulacion' && datos.estado === 'completada';
        confirmar.classList.toggle('hidden', !puedeConfirmar);
        confirmar.classList.toggle('flex', puedeConfirmar);
        confirmar.setAttribute('data-id', puedeConfirmar ? String(datos.id) : '');

        if (puedeConfirmar && resumen.filas_con_error > 0) {
            el('data-aviso').textContent = textoAviso + ' Hay ' + formato(resumen.filas_con_error)
                + ' fila(s) con error: se omitiran al importar.';
            el('data-aviso').classList.remove('hidden');
        }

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

            if (!id || !window.confirm('Se escribiran puestos y mesas en la base de datos. Continuar?')) {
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
