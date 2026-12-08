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
    var politica = raiz.querySelector('[data-politica]');
    var estimacionPolitica = raiz.querySelector('[data-estimacion-politica]');
    var estadoE14 = raiz.querySelector('[data-estado-e14]');
    var botonCargar = raiz.querySelector('[data-cargar-modelos]');
    var botonProbar = raiz.querySelector('[data-probar]');
    var botonActivar = raiz.querySelector('[data-activar]');
    var campoClave = formulario.elements.api_key;
    var notaProbar = raiz.querySelector('[data-probar-nota]');
    var FORMATOS_NUBE = ['bedrock', 'vertex'];

    var proveedores = [];
    var seleccionado = null; // proveedor en edicion; null = uno nuevo
    var modelosCargados = [];
    var modelosDesdeCache = false;
    var ocupado = false;

    // Fase D4: resiliencia (cadena de respaldo, cortacircuitos) y precios por modelo.
    var contenedorRespaldo = raiz.querySelector('[data-respaldo]');
    var contenedorCircuitos = raiz.querySelector('[data-circuitos]');
    var estadoSalud = raiz.querySelector('[data-salud]');
    var formPrecio = raiz.querySelector('[data-form-precio]');
    var listaPrecios = raiz.querySelector('[data-lista-precios]');
    var listaModelos = raiz.querySelector('[data-modelos-conocidos]');
    var avisoPrecios = raiz.querySelector('[data-aviso-precios]');
    var respaldoOrden = []; // ids de proveedores de respaldo, en orden de uso
    var estadoCompleto = {};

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
        selectorModelo.appendChild(opcion('', esNube(formulario.elements.formato.value)
            ? '(modelo por omision: Claude Sonnet 5.5)'
            : '(modelo por omision del .env)'));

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

    function esNube(formato) {
        return FORMATOS_NUBE.indexOf(formato) !== -1;
    }

    /**
     * Muestra solo los campos del formato elegido (data-solo="anthropic openai", "bedrock", "vertex") y
     * deshabilita los demas: un campo oculto y obligatorio (la URL base) no debe bloquear el envio.
     */
    function aplicarFormato() {
        var formato = formulario.elements.formato.value;

        formulario.querySelectorAll('[data-solo]').forEach(function (bloque) {
            var visible = bloque.getAttribute('data-solo').split(' ').indexOf(formato) !== -1;

            bloque.classList.toggle('hidden', !visible);
            bloque.querySelectorAll('input, select, textarea').forEach(function (campo) {
                campo.disabled = !visible;
            });
        });

        formulario.elements.base_url.required = !esNube(formato);

        if (notaProbar) {
            notaProbar.classList.toggle('hidden', !esNube(formato) || !seleccionado);
        }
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

        // Bedrock / Vertex: datos no secretos. Las credenciales nunca vuelven del servidor: solo su etiqueta.
        f.region_bedrock.value = p && p.formato === 'bedrock' ? (p.region || '') : '';
        f.region_vertex.value = p && p.formato === 'vertex' ? (p.region || '') : '';
        f.variante.value = p && p.variante ? p.variante : 'mantle';
        f.proyecto.value = p && p.proyecto ? p.proyecto : '';
        f.aws_access_key_id.value = '';
        f.aws_secret_access_key.value = '';
        f.aws_session_token.value = '';
        f.cuenta_servicio_json.value = '';
        f.borrar_clave_nube.checked = false;

        var etiquetaNube = p && esNube(p.formato) ? (p.tiene_clave ? 'Guardadas (' + p.api_key_mascara + '): vacio = conservar' : 'Sin credenciales guardadas') : '';

        f.aws_access_key_id.placeholder = etiquetaNube;
        f.aws_secret_access_key.placeholder = etiquetaNube !== '' && p.tiene_clave ? 'Guardado: vacio = conservar' : '';
        f.cuenta_servicio_json.placeholder = etiquetaNube;
        aplicarFormato();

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

    // Politica de lectura (todas | alertas | muestra) y estimacion de actas/costo con datos reales.
    function textoEstimacion(p) {
        var e = p.estimacion || {};
        var texto;

        if (p.politica === 'alertas') {
            texto = 'Se leeran solo las actas con alguna senal de riesgo; cuantas son depende de la jornada.';
        } else if (e.fraccion === null || e.fraccion === undefined) {
            texto = '';
        } else if (e.actas === null || e.actas === undefined) {
            texto = 'Fraccion de actas a leer: ' + Math.round(e.fraccion * 100) + ' % (no hay mesas de una eleccion activa para estimar cuantas).';
        } else {
            texto = 'De unas ' + e.actas + ' actas de la eleccion activa se leeran al menos ' + e.actas_a_leer
                + ' (' + Math.round(e.fraccion * 100) + ' %)'
                + (p.politica === 'muestra' ? ', mas las que tengan senales de riesgo' : '') + '.';
        }

        if (e.costo_estimado_usd !== null && e.costo_estimado_usd !== undefined && e.costo_promedio_usd !== null) {
            texto += ' Costo estimado: USD ' + Number(e.costo_estimado_usd).toFixed(2)
                + ' (promedio de las lecturas ya hechas: USD ' + Number(e.costo_promedio_usd).toFixed(4) + ' por acta).';
        } else if (texto !== '') {
            texto += ' Sin lecturas previas no hay costo por acta para estimar.';
        }

        return texto;
    }

    function pintarPolitica(p) {
        if (!politica || !p) {
            return;
        }

        politica.querySelectorAll('input[name="politica_lectura"]').forEach(function (radio) {
            radio.checked = radio.value === p.politica;
        });
        politica.elements.muestra_porcentaje.value = p.muestra_porcentaje;
        politica.elements.muestra_porcentaje.disabled = p.politica !== 'muestra';
        estimacionPolitica.textContent = textoEstimacion(p);
    }

    function guardarPolitica(evento) {
        evento.preventDefault();

        var elegida = politica.querySelector('input[name="politica_lectura"]:checked');
        var carga = { politica_lectura: elegida ? elegida.value : 'todas' };

        if (carga.politica_lectura === 'muestra') {
            carga.muestra_porcentaje = Number(politica.elements.muestra_porcentaje.value);
        }

        return conBloqueo(function () {
            return pedir(url + '/general', 'PUT', carga).then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                aplicarEstado(r.cuerpo.data);
                avisar('exito', 'Politica de lectura guardada.');
            });
        });
    }

    // ---------------------------------------------------------------
    // Resiliencia: cadena de respaldo, cortacircuitos y precios por modelo
    // ---------------------------------------------------------------

    function nombreDe(id) {
        var p = proveedores.filter(function (x) { return x.id === id; })[0];

        return p ? p.nombre : (id === 0 ? 'Configuracion del .env' : 'Proveedor ' + id);
    }

    function boton(texto, clase, accion) {
        var b = document.createElement('button');

        b.type = 'button';
        b.textContent = texto;
        b.className = clase || 'rounded border border-gray-300 bg-white px-2 py-1 text-xs text-gray-700 hover:bg-gray-50 disabled:opacity-50';
        b.addEventListener('click', accion);

        return b;
    }

    function fechaCorta(epoch) {
        return epoch ? new Date(epoch * 1000).toLocaleString() : '-';
    }

    function pintarRespaldo() {
        vaciar(contenedorRespaldo);

        var activo = proveedores.filter(function (p) { return p.seleccionado; })[0];
        var lista = document.createElement('ol');

        lista.className = 'space-y-2 text-sm text-gray-800';

        var primero = document.createElement('li');

        primero.className = 'rounded-lg border border-gray-200 bg-gray-50 px-3 py-2';
        primero.textContent = '1. ' + (activo ? activo.nombre : 'Configuracion del .env') + ' (principal: es el proveedor activo)';
        lista.appendChild(primero);

        respaldoOrden.forEach(function (id, i) {
            var li = document.createElement('li');
            var etiqueta = document.createElement('span');

            li.className = 'flex flex-wrap items-center gap-2 rounded-lg border border-gray-200 px-3 py-2';
            etiqueta.className = 'flex-1';
            etiqueta.textContent = (i + 2) + '. ' + nombreDe(id) + ' (respaldo)';
            li.appendChild(etiqueta);
            li.appendChild(boton('Subir', null, function () { moverRespaldo(i, -1); }));
            li.appendChild(boton('Bajar', null, function () { moverRespaldo(i, 1); }));
            li.appendChild(boton('Quitar', null, function () { respaldoOrden.splice(i, 1); pintarRespaldo(); }));
            lista.appendChild(li);
        });

        contenedorRespaldo.appendChild(lista);

        var elegibles = proveedores.filter(function (p) {
            return p.activo && p.disponible_para_e14 && !p.seleccionado && respaldoOrden.indexOf(p.id) === -1;
        });
        var fila = document.createElement('div');
        var sel = document.createElement('select');

        fila.className = 'mt-3 flex flex-wrap items-center gap-2';
        sel.className = 'rounded-lg border border-gray-300 bg-white px-3 py-2 text-sm';
        elegibles.forEach(function (p) {
            sel.appendChild(opcion(String(p.id), p.nombre + (p.tiene_clave ? '' : ' (sin clave: se omitira)')));
        });

        if (elegibles.length > 0) {
            fila.appendChild(sel);
            fila.appendChild(boton('Agregar al respaldo', null, function () {
                respaldoOrden.push(Number(sel.value));
                pintarRespaldo();
            }));
        }

        fila.appendChild(boton('Guardar cadena de respaldo', 'rounded-lg bg-primary-600 px-4 py-2 text-sm font-medium text-white shadow-sm hover:bg-primary-700 disabled:opacity-50', guardarRespaldo));
        contenedorRespaldo.appendChild(fila);
    }

    function moverRespaldo(i, delta) {
        var j = i + delta;

        if (j < 0 || j >= respaldoOrden.length) {
            return;
        }

        var tmp = respaldoOrden[i];

        respaldoOrden[i] = respaldoOrden[j];
        respaldoOrden[j] = tmp;
        pintarRespaldo();
    }

    function pintarCircuitos(circuitos) {
        vaciar(contenedorCircuitos);

        var colores = {
            cerrado: 'bg-green-100 text-green-800',
            abierto: 'bg-red-100 text-red-800',
            semiabierto: 'bg-amber-100 text-amber-800'
        };
        var ids = [0].concat(proveedores.map(function (p) { return p.id; }));

        ids.forEach(function (id) {
            var c = (circuitos || {})[id];

            // El del .env solo interesa si ya tiene historial.
            if (!c || (id === 0 && !c.cambiado_at && !c.ultimo_error && !c.ultimo_exito_at)) {
                return;
            }

            var fila = document.createElement('div');
            var cabecera = document.createElement('div');
            var nombre = document.createElement('span');
            var insignia = document.createElement('span');
            var detalle = document.createElement('p');

            fila.className = 'rounded-lg border border-gray-200 px-3 py-2 text-sm';
            cabecera.className = 'flex flex-wrap items-center gap-2';
            nombre.className = 'font-medium text-gray-900';
            nombre.textContent = nombreDe(id);
            insignia.className = 'rounded-full px-2 py-0.5 text-xs font-medium ' + (colores[c.estado] || colores.cerrado);
            insignia.textContent = c.estado;
            cabecera.appendChild(nombre);
            cabecera.appendChild(insignia);

            if (c.estado !== 'cerrado') {
                cabecera.appendChild(boton('Restablecer', null, function () { restablecer(id); }));
            }

            detalle.className = 'mt-1 text-xs text-gray-500';
            detalle.textContent = 'Fallos recientes: ' + c.fallos_recientes
                + (c.estado === 'abierto' && c.reabre_en_segundos !== null ? ' | reabre en ' + c.reabre_en_segundos + ' s' : '')
                + ' | ultimo exito: ' + fechaCorta(c.ultimo_exito_at)
                + (c.ultimo_error ? ' | ultimo error (' + fechaCorta(c.ultimo_error_at) + '): ' + c.ultimo_error : '');
            fila.appendChild(cabecera);
            fila.appendChild(detalle);
            contenedorCircuitos.appendChild(fila);
        });

        if (!contenedorCircuitos.firstChild) {
            contenedorCircuitos.textContent = 'Sin incidentes registrados: todos los proveedores estan cerrados (funcionando).';
        }
    }

    function pintarSalud(salud) {
        if (!salud) {
            return;
        }

        estadoSalud.textContent = 'Estado de la IA: ' + salud.estado + ' | principal: ' + salud.primario
            + ' | respaldos disponibles: ' + salud.respaldos_disponibles
            + ' | lecturas en la cola: ' + salud.cola_pendiente + ' (alerta desde ' + salud.cola_umbral + ')';
        estadoSalud.className = 'text-sm ' + (salud.alerta ? 'font-medium text-red-700' : 'text-gray-600');
    }

    function pintarPrecios(precios) {
        precios = precios || { sobrescritos: [], defecto: {}, modelos_conocidos: [], conservador: {} };
        vaciar(listaPrecios);
        vaciar(listaModelos);

        (precios.modelos_conocidos || []).forEach(function (m) { listaModelos.appendChild(opcion(m, m)); });
        proveedores.forEach(function (p) {
            if (p.modelo) {
                listaModelos.appendChild(opcion(p.modelo, p.modelo));
            }
        });

        var selProv = formPrecio.elements.proveedor_id;
        var actual = selProv.value;

        vaciar(selProv);
        proveedores.forEach(function (p) { selProv.appendChild(opcion(String(p.id), p.nombre)); });

        if (actual) {
            selProv.value = actual;
        }

        var sinPrecio = Object.keys(precios.defecto || {}).length === 0;

        avisoPrecios.textContent = (sinPrecio ? 'Ningun modelo tiene precio por defecto: configure el de cada modelo y proveedor. ' : '')
            + 'Un modelo sin precio se cuenta contra el tope diario con el precio conservador (USD '
            + (precios.conservador.entrada || 0) + ' / ' + (precios.conservador.salida || 0) + ' por millon) y su costo se marca desconocido.';

        (precios.sobrescritos || []).forEach(function (f) {
            var fila = document.createElement('div');
            var texto = document.createElement('span');

            fila.className = 'flex flex-wrap items-center gap-2 rounded-lg border border-gray-200 px-3 py-2 text-sm';
            texto.className = 'flex-1';
            texto.textContent = nombreDe(f.proveedor_id) + ' - ' + f.modelo + ': entrada USD ' + f.precio_entrada_millon + ', salida USD ' + f.precio_salida_millon + ' por millon';
            fila.appendChild(texto);
            fila.appendChild(boton('Editar', null, function () {
                formPrecio.elements.proveedor_id.value = String(f.proveedor_id);
                formPrecio.elements.modelo.value = f.modelo;
                formPrecio.elements.precio_entrada_millon.value = f.precio_entrada_millon;
                formPrecio.elements.precio_salida_millon.value = f.precio_salida_millon;
            }));
            fila.appendChild(boton('Quitar', null, function () { guardarPrecio(f.proveedor_id, f.modelo, null, null); }));
            listaPrecios.appendChild(fila);
        });

        Object.keys(precios.defecto || {}).forEach(function (m) {
            var fila = document.createElement('p');

            fila.className = 'text-xs text-gray-500';
            fila.textContent = 'Por defecto (config/ia_precios.php) ' + m + ': entrada USD ' + precios.defecto[m].entrada + ', salida USD ' + precios.defecto[m].salida;
            listaPrecios.appendChild(fila);
        });
    }

    function pintarResiliencia(datos) {
        estadoCompleto = datos;
        respaldoOrden = (datos.respaldo || []).slice();
        pintarRespaldo();
        pintarCircuitos(datos.circuitos);
        pintarSalud(datos.salud);
        pintarPrecios(datos.precios);
    }

    function guardarRespaldo() {
        return conBloqueo(function () {
            return pedir(url + '/respaldo', 'PUT', { orden: respaldoOrden }).then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                aplicarEstado(r.cuerpo.data);
                avisar('exito', 'Cadena de respaldo guardada.');
            });
        });
    }

    function restablecer(id) {
        return conBloqueo(function () {
            return pedir(url + '/circuitos/' + id + '/restablecer', 'POST').then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                aplicarEstado(r.cuerpo.data);
                avisar('exito', 'Cortacircuitos restablecido.');
            });
        });
    }

    function guardarPrecio(proveedorId, modelo, entrada, salida) {
        return conBloqueo(function () {
            return pedir(url + '/precios', 'PUT', {
                proveedor_id: Number(proveedorId),
                modelo: modelo,
                precio_entrada_millon: entrada,
                precio_salida_millon: salida
            }).then(function (r) {
                if (r.estado !== 200) {
                    throw new Error(textoDeError(r.cuerpo));
                }

                aplicarEstado(r.cuerpo.data);
                avisar('exito', 'Precio guardado.');
            });
        });
    }

    function aplicarEstado(datos, conservarId) {
        proveedores = datos.proveedores || [];

        var id = conservarId !== undefined ? conservarId : (seleccionado ? seleccionado.id : null);

        seleccionado = proveedores.filter(function (p) { return p.id === id; })[0] || null;
        pintarSelector();
        llenarFormulario();
        pintarGeneral(datos.generales);
        pintarPolitica(datos.politica_lectura);
        pintarResiliencia(datos);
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
        var formato = f.formato.value;
        var nube = esNube(formato);
        var cuerpo = {
            nombre: f.nombre.value.trim(),
            formato: formato,
            modelo: f.modelo.value === '' ? null : f.modelo.value,
            precio_entrada_millon: numero(f.precio_entrada_millon),
            precio_salida_millon: numero(f.precio_salida_millon),
            soporta_output_config: f.soporta_output_config.checked,
            activo: f.activo.checked
        };

        if (nube) {
            // Sin URL base ni respaldo del servidor ni saldo: no existen en Bedrock ni en Vertex.
            var region = (formato === 'bedrock' ? f.region_bedrock : f.region_vertex).value.trim();

            cuerpo.region = region === '' ? null : region;

            if (formato === 'bedrock') {
                cuerpo.variante = f.variante.value;
                ['aws_access_key_id', 'aws_secret_access_key', 'aws_session_token'].forEach(function (campo) {
                    if (f[campo].value.trim() !== '') {
                        cuerpo[campo] = f[campo].value.trim();
                    }
                });
            } else {
                cuerpo.proyecto = f.proyecto.value.trim() === '' ? null : f.proyecto.value.trim();

                if (f.cuenta_servicio_json.value.trim() !== '') {
                    cuerpo.cuenta_servicio_json = f.cuenta_servicio_json.value.trim();
                }
            }

            if (f.borrar_clave_nube.checked) {
                cuerpo.borrar_clave = true;
            }

            return cuerpo;
        }

        cuerpo.base_url = f.base_url.value.trim();
        cuerpo.soporta_fallback = f.soporta_fallback.checked;
        cuerpo.soporta_saldo = f.soporta_saldo.checked;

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
                    + (datos.disponible_para_e14 ? '.' : '. Este proveedor usa el formato OpenAI y no sirve para leer el E-14.')
                    + (esNube(datos.formato) ? ' Lista fija: Bedrock y Vertex no tienen API de modelos.' : '');
            });
        });
    }

    function probar() {
        if (!seleccionado) {
            return Promise.resolve();
        }

        return conBloqueo(function () {
            // Bedrock/Vertex no tienen API de modelos: el boton hace una llamada minima de verdad.
            var carga = esNube(seleccionado.formato) ? { llamada: true } : undefined;

            return pedir(url + '/proveedores/' + seleccionado.id + '/probar', 'POST', carga).then(function (r) {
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

    formulario.elements.formato.addEventListener('change', aplicarFormato);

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

    formPrecio.addEventListener('submit', function (evento) {
        evento.preventDefault();

        var f = formPrecio.elements;
        var numero = function (campo) { return campo.value === '' ? null : Number(campo.value); };

        guardarPrecio(f.proveedor_id.value, f.modelo.value.trim(), numero(f.precio_entrada_millon), numero(f.precio_salida_millon));
    });

    formulario.addEventListener('submit', guardar);
    general.addEventListener('submit', guardarGeneral);

    if (politica) {
        politica.addEventListener('submit', guardarPolitica);
        politica.addEventListener('change', function () {
            var elegida = politica.querySelector('input[name="politica_lectura"]:checked');

            politica.elements.muestra_porcentaje.disabled = !elegida || elegida.value !== 'muestra';
        });
    }
    botonCargar.addEventListener('click', cargarModelos);
    botonProbar.addEventListener('click', probar);
    botonActivar.addEventListener('click', activar);

    cargar();
}());
