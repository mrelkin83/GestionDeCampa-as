/**
 * Pantalla "Mi brigada" (/brigadas/mi-brigada), pensada para el celular (360 px): abre el formulario de la visita,
 * muestra los datos de la persona solo si el resultado es "contactado" y ella autoriza, envia con fetch y actualiza el
 * contador del dia. SIN modo offline: si falla la red, avisa y conserva lo escrito (el mismo cliente_uid evita duplicar
 * si el servidor llego a guardar la visita). La configuracion viaja en data-* (CSP bloqueante: nada en linea).
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-brigada]');
    var Vista = window.BrigadaVista;

    if (!raiz || !Vista) {
        return;
    }

    var base = raiz.getAttribute('data-base-url');
    var csrf = raiz.getAttribute('data-csrf');
    var etiquetas = {};

    try {
        etiquetas = JSON.parse(raiz.getAttribute('data-resultados') || '{}');
    } catch (e) {
        etiquetas = {};
    }

    var formulario = raiz.querySelector('[data-formulario]');
    var aviso = raiz.querySelector('[data-aviso]');
    var persona = raiz.querySelector('[data-persona]');
    var datosPersona = raiz.querySelector('[data-datos-persona]');
    var intencion = raiz.querySelector('[data-intencion]');
    var enviar = raiz.querySelector('[data-enviar]');
    var recientes = raiz.querySelector('[data-recientes]');
    var sinRecientes = raiz.querySelector('[data-sin-recientes]');
    var territorio = raiz.querySelector('[data-territorio]');
    var nombreTerritorio = raiz.querySelector('[data-territorio-nombre]');
    var uidActual = null;
    var enviando = false;

    function mostrarAviso(texto, tipo) {
        aviso.textContent = texto || '';
        aviso.classList.toggle('hidden', !texto);
        aviso.classList.remove('border-red-200', 'bg-red-50', 'text-red-800', 'border-green-200', 'bg-green-50', 'text-green-800');

        if (texto) {
            var clases = tipo === 'exito'
                ? ['border-green-200', 'bg-green-50', 'text-green-800']
                : ['border-red-200', 'bg-red-50', 'text-red-800'];

            clases.forEach(function (c) {
                aviso.classList.add(c);
            });
        }
    }

    function valores() {
        var datos = new FormData(formulario);
        var v = {};

        datos.forEach(function (valor, clave) {
            v[clave] = valor;
        });

        v.autoriza_datos = !!formulario.elements.autoriza_datos.checked;
        v.autoriza_comunicaciones = !!formulario.elements.autoriza_comunicaciones.checked;
        v.autoriza_sensibles = !!formulario.elements.autoriza_sensibles.checked;

        return v;
    }

    function actualizarPersona() {
        var elegido = formulario.querySelector('input[name="resultado"]:checked');
        var esContactado = !!elegido && elegido.value === 'contactado';

        persona.classList.toggle('hidden', !esContactado);

        var autoriza = esContactado && formulario.elements.autoriza_datos.checked;

        datosPersona.classList.toggle('hidden', !autoriza);
        intencion.classList.toggle('hidden', !(autoriza && formulario.elements.autoriza_sensibles.checked));
    }

    function abrir(id, nombre) {
        territorio.value = id;
        nombreTerritorio.textContent = nombre ? '· ' + nombre : '';
        formulario.classList.remove('hidden');
        mostrarAviso('');
        formulario.scrollIntoView({ behavior: 'smooth', block: 'start' });
        formulario.elements.direccion.focus();
    }

    function cerrar() {
        formulario.classList.add('hidden');
    }

    function limpiar() {
        var tipo = formulario.elements.tipo_documento.value;
        var idTerritorio = territorio.value;

        formulario.reset();
        formulario.elements.tipo_documento.value = tipo;
        territorio.value = idTerritorio;
        uidActual = null;
        actualizarPersona();
    }

    function ubicacion() {
        if (!formulario.querySelector('[data-ubicacion]').checked || !navigator.geolocation) {
            return Promise.resolve(null);
        }

        return new Promise(function (resolver) {
            navigator.geolocation.getCurrentPosition(
                function (p) { resolver({ lat: p.coords.latitude, lng: p.coords.longitude }); },
                function () { resolver(null); },
                { timeout: 6000, maximumAge: 60000 }
            );
        });
    }

    function pintarContador(c) {
        ['total', 'contactado', 'ausente', 'rechazo', 'volver'].forEach(function (clave) {
            var nodo = raiz.querySelector('[data-contador-' + clave + ']');

            if (nodo && c && c[clave] !== undefined) {
                nodo.textContent = String(c[clave]);
            }
        });
    }

    function agregarReciente(payload) {
        var ahora = new Date();
        var hora = ('0' + ahora.getHours()).slice(-2) + ':' + ('0' + ahora.getMinutes()).slice(-2);
        var contenedor = document.createElement('ul');

        contenedor.innerHTML = Vista.recienteHtml({ direccion: payload.direccion, resultado: payload.resultado, hora: hora }, etiquetas);
        recientes.insertBefore(contenedor.firstChild, recientes.firstChild);

        if (sinRecientes) {
            sinRecientes.classList.add('hidden');
        }
    }

    function guardar(evento) {
        evento.preventDefault();

        if (enviando) {
            return;
        }

        var v = valores();
        var errores = Vista.validar(v);

        if (!territorio.value) {
            errores.unshift('Elige primero el territorio.');
        }

        if (errores.length > 0) {
            mostrarAviso(errores.join(' '), 'error');

            return;
        }

        enviando = true;
        enviar.disabled = true;
        mostrarAviso('');
        uidActual = uidActual || Vista.uid();

        ubicacion().then(function (ubi) {
            var payload = Vista.armarPayload(v, uidActual, ubi);

            return fetch(base + '/territorios/' + encodeURIComponent(territorio.value) + '/visitas', {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify(payload)
            }).then(function (r) {
                return r.json().catch(function () { return {}; }).then(function (cuerpo) {
                    return { estado: r.status, redirigido: r.redirected, cuerpo: cuerpo, payload: payload };
                });
            });
        }).then(function (r) {
            if (!Vista.esExito(r.estado, r.cuerpo, r.redirigido)) {
                mostrarAviso(Vista.mensajeError(r.redirigido || r.estado < 300 ? 401 : r.estado, r.cuerpo), 'error');

                return;
            }

            var datos = (r.cuerpo && r.cuerpo.data) || {};

            pintarContador(datos.contador);

            if (!datos.duplicada) {
                agregarReciente(r.payload);
            }

            var texto = datos.ficha === 'creada'
                ? 'Visita guardada y ficha creada.'
                : (datos.ficha === 'actualizada' ? 'Visita guardada y ficha actualizada.' : 'Visita guardada.');

            limpiar();
            mostrarAviso(texto, 'exito');
            formulario.elements.direccion.focus();
        }).catch(function () {
            mostrarAviso(Vista.mensajeError(0), 'error');
        }).then(function () {
            enviando = false;
            enviar.disabled = false;
        });
    }

    raiz.querySelectorAll('[data-abrir]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            abrir(boton.getAttribute('data-abrir'), boton.getAttribute('data-nombre'));
        });
    });

    raiz.querySelector('[data-cancelar]').addEventListener('click', cerrar);
    formulario.addEventListener('submit', guardar);
    formulario.addEventListener('change', actualizarPersona);
    actualizarPersona();
})();
