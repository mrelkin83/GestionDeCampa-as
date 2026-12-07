/**
 * Ajustes de IA: elegir proveedor, guardar su clave (cifrada en el servidor),
 * cargar los modelos disponibles y probar la conexion.
 *
 * Habla con las rutas web /ajustes/ia/datos* (sesion + token CSRF), no con /api.
 * Todo lo que llega del servidor se inserta con textContent / value, nunca como
 * HTML. La clave nunca vuelve del servidor: solo su mascara.
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-ajustes-ia]');

    if (!raiz) {
        return;
    }

    var url = raiz.getAttribute('data-url');
    var csrf = raiz.getAttribute('data-csrf');
    var mensaje = raiz.querySelector('[data-mensaje]');
    var selector = raiz.querySelector('[data-proveedor]');
    var activoTexto = raiz.querySelector('[data-activo-texto]');
    var formulario = raiz.querySelector('[data-form]');
    var selectorModelo = raiz.querySelector('[data-modelo]');
    var modelosEstado = raiz.querySelector('[data-modelos-estado]');
    var resultado = raiz.querySelector('[data-resultado]');
    var general = raiz.querySelector('[data-general]');
    var estadoE14 = raiz.querySelector('[data-estado-e14]');
    var botonCargar = raiz.querySelector('[data-cargar-modelos]');
    var botonProbar = raiz.querySelector('[data-probar]');
    var botonActivar = raiz.querySelector('[data-activar]');
    var campoClave = formulario.elements.api_key;

    var proveedores = [];
    var seleccionado = null; // proveedor en edicion; null = uno nuevo
    var modelosCargados = [];
    var modelosDesdeCache = false;
    var ocupado = false;

    var ESTILOS = {
        exito: 'border-green-200 bg-green-50 text-green-800',
        error: 'border-red-200 bg-red-50 text-red-800',
        aviso: 'border-amber-200 bg-amber-50 text-amber-800'
    };

    function avisar(tipo, texto) {
        mensaje.textContent = texto;
        mensaje.className = 'rounded-lg border px-4 py-3 text-sm ' + (ESTILOS[tipo] || ESTILOS.error);
    }

    function limpiarAviso() {
        mensaje.className = 'hidden rounded-lg border px-4 py-3 text-sm';
        mensaje.textContent = '';
    }

    function mostrarResultado(texto) {
        resultado.textContent = texto;
        resultado.classList.toggle('hidden', texto === '');
    }

    /** fetch con sesion y CSRF; devuelve {estado, cuerpo}. Un HTML (sesion caducada) se informa claro. */
    function pedir(ruta, metodo, cuerpo) {
        var opciones = {
            method: metodo,
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf }
        };

        if (cuerpo !== undefined) {
            opciones.headers['Content-Type'] = 'application/json';
            opciones.body = JSON.stringify(cuerpo);
        }

        return fetch(ruta, opciones).then(function (respuesta) {
            return respuesta.text().then(function (texto) {
                var datos = null;

                try {
                    datos = JSON.parse(texto);
                } catch (e) {
                    throw new Error('La sesion caduco o el servidor respondio algo inesperado. Recarga la pagina.');
                }

                return { estado: respuesta.status, cuerpo: datos };
            });
        });
    }

    function textoDeError(cuerpo) {
        if (cuerpo && cuerpo.errors) {
            var partes = [];

            Object.keys(cuerpo.errors).forEach(function (campo) {
                partes = partes.concat(cuerpo.errors[campo]);
            });

            if (partes.length > 0) {
                return partes.join(' ');
            }
        }

        return (cuerpo && cuerpo.message) || 'No se pudo completar la operacion.';
    }

    /** Ejecuta una peticion y deja los botones bloqueados mientras tanto. */
    function conBloqueo(trabajo) {
        if (ocupado) {
            return Promise.resolve();
        }

        ocupado = true;
        raiz.querySelectorAll('button').forEach(function (b) { b.disabled = true; });
        limpiarAviso();

        return trabajo().catch(function (error) {
            avisar('error', error.message);
        }).then(function () {
            ocupado = false;
            raiz.querySelectorAll('button').forEach(function (b) { b.disabled = false; });
            fijarActivar();
        });
    }

    function opcion(valor, texto, extra) {
        var o = document.createElement('option');

        o.value = valor;
        o.textContent = texto;

        if (extra && extra.disabled) {
            o.disabled = true;
        }

        return o;
    }

    function vaciar(nodo) {
        while (nodo.firstChild) {
            nodo.removeChild(nodo.firstChild);
        }
    }

    // ---------------------------------------------------------------
    // Pintar el estado
    // ---------------------------------------------------------------

    function pintarSelector() {
        vaciar(selector);
        selector.appendChild(opcion('nuevo', '+ Nuevo proveedor'));

        proveedores.forEach(function (p) {
            selector.appendChild(opcion(
                String(p.id),
                p.nombre + (p.seleccionado ? ' (activo)' : '') + (p.activo ? '' : ' (deshabilitado)')
            ));
        });

        selector.value = seleccionado ? String(seleccionado.id) : 'nuevo';

        var activo = proveedores.filter(function (p) { return p.seleccionado; })[0];

        activoTexto.textContent = activo
            ? 'Proveedor activo: ' + activo.nombre + (activo.modelo ? ' - modelo ' + activo.modelo : '')
            : 'Ningun proveedor elegido: se usa la configuracion del archivo .env.';
    }

    function pintarModelos() {
        var actual = selectorModelo.value || (seleccionado && seleccionado.modelo) || '';
        var noE14 = seleccionado && !seleccionado.disponible_para_e14;
        var sufijo = noE14 ? ' (no disponible para el E-14)' : '';
        var vistos = {};

        vaciar(selectorModelo);
        selectorModelo.appendChild(opcion('', '(modelo por omision del .env)'));

        function agregar(id, nombre) {
            if (vistos[id]) {
                return;
            }

            vistos[id] = true;
            selectorModelo.appendChild(opcion(id, (nombre && nombre !== id ? nombre + ' - ' + id : id) + sufijo));
        }

        if (actual) {
            agregar(actual, actual);
        }

        modelosCargados.forEach(function (m) { agregar(m.id, m.nombre); });
        selectorModelo.value = actual;
    }

    /** El proveedor que ya esta activo no necesita el boton Activar. */
    function fijarActivar() {
        botonActivar.disabled = !!(seleccionado && seleccionado.seleccionado);
    }

    function llenarFormulario() {
        var p = seleccionado;
        var f = formulario.elements;

        f.nombre.value = p ? p.nombre : '';
        f.formato.value = p ? p.formato : 'anthropic';
        f.base_url.value = p ? p.base_url : '';
        f.api_key.value = '';
        f.api_key.placeholder = p && p.tiene_clave ? p.api_key_mascara : (p ? 'Sin clave guardada' : '');
        f.borrar_clave.checked = false;
        f.precio_entrada_millon.value = p && p.precio_entrada_millon !== null ? p.precio_entrada_millon : '';
        f.precio_salida_millon.value = p && p.precio_salida_millon !== null ? p.precio_salida_millon : '';
        f.soporta_fallback.checked = p ? p.soporta_fallback : false;
        f.soporta_output_config.checked = p ? p.soporta_output_config : true;
        f.soporta_saldo.checked = p ? p.soporta_saldo : false;
        f.activo.checked = p ? p.activo : true;

        vaciar(selectorModelo);
        modelosCargados = [];
        modelosDesdeCache = false;
        modelosEstado.textContent = p
            ? 'Cargar modelos usa la URL y la clave ya guardadas.'
            : 'Guarde el proveedor para poder cargar sus modelos.';
        // Solo se conoce el modelo guardado hasta que se pulse "Cargar modelos".
        pintarModelos();

        botonCargar.classList.toggle('hidden', !p);
        botonProbar.classList.toggle('hidden', !p);
        botonActivar.classList.toggle('hidden', !p);
        fijarActivar();
        mostrarResultado('');
    }

    function pintarGeneral(datos) {
        general.elements.e14_habilitada.checked = !!datos.e14_habilitada;
        general.elements.tope_diario_usd.value = datos.tope_diario_usd;

        var e14 = datos.e14 || {};
        var texto = e14.habilitada
            ? 'La lectura esta habilitada con ' + (e14.proveedor || 'la configuracion del .env') + ' (modelo ' + e14.modelo + ').'
            : 'La lectura esta deshabilitada.';

        if (e14.motivo_bloqueo) {
            texto += ' Motivo: ' + e14.motivo_bloqueo;
        }

        estadoE14.textContent = texto;
    }

    function aplicarEstado(datos, conservarId) {
        proveedores = datos.proveedores || [];

        var id = conservarId !== undefined ? conservarId : (seleccionado ? seleccionado.id : null);

        seleccionado = proveedores.filter(function (p) { return p.id === id; })[0] || null;
        pintarSelector();
        llenarFormulario();
        pintarGeneral(datos.generales);
    }

    // ---------------------------------------------------------------
    // Acciones
    // ---------------------------------------------------------------

    function cargar() {
        return conBloqueo(function () {
            return pedir(url, 'GET').then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                var datos = r.cuerpo.data;
                var activo = datos.proveedores.filter(function (p) { return p.seleccionado; })[0];

                seleccionado = activo || datos.proveedores[0] || null;
                aplicarEstado(datos, seleccionado ? seleccionado.id : null);
            });
        });
    }

    function cuerpoDelFormulario() {
        var f = formulario.elements;
        var numero = function (campo) { return campo.value === '' ? null : Number(campo.value); };
        var cuerpo = {
            nombre: f.nombre.value.trim(),
            formato: f.formato.value,
            base_url: f.base_url.value.trim(),
            modelo: f.modelo.value === '' ? null : f.modelo.value,
            precio_entrada_millon: numero(f.precio_entrada_millon),
            precio_salida_millon: numero(f.precio_salida_millon),
            soporta_fallback: f.soporta_fallback.checked,
            soporta_output_config: f.soporta_output_config.checked,
            soporta_saldo: f.soporta_saldo.checked,
            activo: f.activo.checked
        };

        // Una clave vacia significa "conservar la actual"; borrarla es una accion explicita.
        if (f.api_key.value.trim() !== '') {
            cuerpo.api_key = f.api_key.value.trim();
        }

        if (f.borrar_clave.checked) {
            cuerpo.borrar_clave = true;
        }

        return cuerpo;
    }

    function guardar(evento) {
        evento.preventDefault();

        var creando = seleccionado === null;
        var ruta = url + '/proveedores' + (creando ? '' : '/' + seleccionado.id);

        return conBloqueo(function () {
            return pedir(ruta, creando ? 'POST' : 'PUT', cuerpoDelFormulario()).then(function (r) {
                if (r.estado < 200 || r.estado >= 300) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                var id = r.cuerpo.data.proveedor.id;

                return pedir(url, 'GET').then(function (estado) {
                    aplicarEstado(estado.cuerpo.data, id);
                    var aviso = r.cuerpo.data.aviso;

                    if (typeof aviso === 'string' && aviso !== '') {
                        avisar('aviso', 'Proveedor guardado. ' + aviso);
                    } else {
                        avisar('exito', creando ? 'Proveedor creado.' : 'Proveedor guardado.');
                    }
                });
            });
        });
    }

    function activar() {
        if (!seleccionado) {
            return Promise.resolve();
        }

        return conBloqueo(function () {
            return pedir(url + '/proveedores/' + seleccionado.id + '/activar', 'POST').then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                aplicarEstado(r.cuerpo.data, seleccionado.id);
                avisar(r.cuerpo.message && r.cuerpo.message.indexOf('deshabilitada') !== -1 ? 'error' : 'exito', r.cuerpo.message || 'Proveedor activado.');
            });
        });
    }

    function cargarModelos() {
        if (!seleccionado) {
            return Promise.resolve();
        }

        return conBloqueo(function () {
            // La primera vez se acepta la cache de 10 minutos; si ya vino de cache, se refresca.
            var ruta = url + '/proveedores/' + seleccionado.id + '/modelos' + (modelosDesdeCache ? '?refrescar=1' : '');

            return pedir(ruta, 'GET').then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                var datos = r.cuerpo.data;
                var actual = selectorModelo.value;

                modelosCargados = datos.modelos || [];
                modelosDesdeCache = !!datos.desde_cache;
                selectorModelo.value = actual;
                pintarModelos();
                modelosEstado.textContent = modelosCargados.length + ' modelos'
                    + (datos.desde_cache ? ' (de la cache de 10 minutos; pulse de nuevo para actualizar)' : ' (recien consultados)')
                    + (datos.disponible_para_e14 ? '.' : '. Este proveedor usa el formato OpenAI y no sirve para leer el E-14.');
            });
        });
    }

    function probar() {
        if (!seleccionado) {
            return Promise.resolve();
        }

        return conBloqueo(function () {
            return pedir(url + '/proveedores/' + seleccionado.id + '/probar', 'POST').then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                var d = r.cuerpo.data;
                var texto = (d.ok ? 'Correcto. ' : 'Fallo. ') + d.mensaje;

                if (d.saldo !== null && d.saldo !== undefined) {
                    texto += ' Saldo disponible: USD ' + Number(d.saldo).toFixed(2) + (d.saldo_expira ? ' (vence ' + d.saldo_expira + ')' : '') + '.';
                }

                mostrarResultado(texto);
            });
        });
    }

    function guardarGeneral(evento) {
        evento.preventDefault();

        var tope = general.elements.tope_diario_usd.value;

        return conBloqueo(function () {
            return pedir(url + '/general', 'PUT', {
                e14_habilitada: general.elements.e14_habilitada.checked,
                tope_diario_usd: tope === '' ? 0 : Number(tope)
            }).then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                aplicarEstado(r.cuerpo.data);
                avisar('exito', 'Ajustes guardados.');
            });
        });
    }

    selector.addEventListener('change', function () {
        var id = selector.value === 'nuevo' ? null : Number(selector.value);

        seleccionado = proveedores.filter(function (p) { return p.id === id; })[0] || null;
        limpiarAviso();
        llenarFormulario();
    });

    raiz.querySelector('[data-nuevo]').addEventListener('click', function () {
        seleccionado = null;
        selector.value = 'nuevo';
        limpiarAviso();
        llenarFormulario();
    });

    formulario.addEventListener('submit', guardar);
    general.addEventListener('submit', guardarGeneral);
    botonCargar.addEventListener('click', cargarModelos);
    botonProbar.addEventListener('click', probar);
    botonActivar.addEventListener('click', activar);

    cargar();
}());
