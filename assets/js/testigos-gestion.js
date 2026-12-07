/**
 * Ficha de testigo: autocompletar el puesto y cargar sus mesas para asignar.
 *
 * Habla con las rutas web /gestion/testigos/buscar-puestos y
 * /gestion/puestos/{id}/mesas (sesion, no /api). Todo el texto que llega del
 * servidor se inserta con textContent / value, nunca como HTML.
 */
(function () {
    'use strict';

    var formulario = document.querySelector('[data-asignar]');

    if (!formulario) {
        return;
    }

    var buscador = formulario.querySelector('[data-puesto-buscar]');
    var lista = formulario.querySelector('[data-puestos-lista]');
    var campoId = formulario.querySelector('[data-puesto-id]');
    var elegido = formulario.querySelector('[data-puesto-elegido]');
    var selectorMesas = formulario.querySelector('[data-mesas]');
    var temporizador = null;
    var sugeridos = {};

    function pedirJson(url) {
        return fetch(url, {
            credentials: 'same-origin',
            headers: { Accept: 'application/json' }
        }).then(function (respuesta) {
            return respuesta.json();
        });
    }

    function etiqueta(puesto) {
        return puesto.nombre + ' - ' + puesto.municipio + ' (' + puesto.codigo + ')';
    }

    function limpiarMesas() {
        while (selectorMesas.options.length > 1) {
            selectorMesas.remove(1);
        }
    }

    function cargarMesas(puestoId) {
        limpiarMesas();

        pedirJson('/gestion/puestos/' + encodeURIComponent(puestoId) + '/mesas').then(function (cuerpo) {
            (cuerpo.data || []).forEach(function (mesa) {
                var opcion = document.createElement('option');
                opcion.value = String(mesa.id);
                opcion.textContent = 'Mesa ' + mesa.numero;
                selectorMesas.appendChild(opcion);
            });
        });
    }

    buscador.addEventListener('input', function () {
        var texto = buscador.value.trim();

        // Si el texto coincide con una sugerencia, queda elegido.
        if (sugeridos[texto]) {
            campoId.value = String(sugeridos[texto].id);
            elegido.textContent = 'Puesto elegido: ' + texto;
            cargarMesas(sugeridos[texto].id);

            return;
        }

        campoId.value = '';
        elegido.textContent = 'Ningun puesto elegido.';
        limpiarMesas();
        clearTimeout(temporizador);

        if (texto.length < 2) {
            return;
        }

        temporizador = setTimeout(function () {
            pedirJson('/gestion/testigos/buscar-puestos?q=' + encodeURIComponent(texto)).then(function (cuerpo) {
                sugeridos = {};

                while (lista.firstChild) {
                    lista.removeChild(lista.firstChild);
                }

                (cuerpo.data || []).forEach(function (puesto) {
                    var texto = etiqueta(puesto);
                    sugeridos[texto] = puesto;

                    var opcion = document.createElement('option');
                    opcion.value = texto;
                    lista.appendChild(opcion);
                });
            }).catch(function () {
                // Sin red o sesion caducada: el formulario simplemente no sugiere.
            });
        }, 250);
    });

    formulario.addEventListener('submit', function (evento) {
        if (campoId.value === '') {
            evento.preventDefault();
            elegido.textContent = 'Elija un puesto de la lista antes de asignar.';
        }
    });
})();
