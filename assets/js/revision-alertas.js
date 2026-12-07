/**
 * Resolver alertas del acta desde la pantalla de revision.
 *
 * Llama a POST /dia-d/alertas/{id}/resolver/datos (sesion + token CSRF). La nota
 * es obligatoria (minimo 10 caracteres). Todo texto que llega del servidor se
 * inserta con textContent, nunca como HTML.
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-alertas]');

    if (!raiz) {
        return;
    }

    var csrf = raiz.getAttribute('data-csrf');
    var mensaje = raiz.querySelector('[data-alertas-mensaje]');

    function avisar(tipo, texto) {
        mensaje.textContent = texto;
        mensaje.className = 'mb-2 rounded-lg border px-3 py-2 text-sm '
            + (tipo === 'exito' ? 'border-green-200 bg-green-50 text-green-800' : 'border-red-200 bg-red-50 text-red-800');
    }

    function textoDeError(estado, cuerpo) {
        if (estado === 409) {
            return 'La alerta ya estaba resuelta. Recarga la pagina para verla.';
        }

        if (cuerpo && cuerpo.errors) {
            var partes = [];

            Object.keys(cuerpo.errors).forEach(function (campo) {
                partes = partes.concat(cuerpo.errors[campo]);
            });

            if (partes.length > 0) {
                return partes.join(' ');
            }
        }

        return (cuerpo && cuerpo.message) || 'No se pudo resolver la alerta.';
    }

    function marcarResuelta(item, nota, usuario) {
        var boton = item.querySelector('[data-resolver]');
        var formulario = item.querySelector('[data-form-resolver]');
        var resolucion = document.createElement('p');

        if (boton) {
            boton.remove();
        }

        if (formulario) {
            formulario.remove();
        }

        resolucion.className = 'ml-1 mt-1 rounded bg-green-50 px-2 py-1 text-xs text-green-800';
        resolucion.setAttribute('data-resolucion', '');
        resolucion.textContent = 'Resuelta' + (usuario ? ' por ' + usuario : '') + '. Nota: ' + nota;
        item.appendChild(resolucion);
    }

    raiz.querySelectorAll('[data-alerta]').forEach(function (item) {
        var boton = item.querySelector('[data-resolver]');
        var formulario = item.querySelector('[data-form-resolver]');

        if (!boton || !formulario) {
            return;
        }

        var campo = formulario.elements.nota;
        var error = formulario.querySelector('[data-error]');

        function mostrarError(texto) {
            error.textContent = texto;
            error.classList.toggle('hidden', texto === '');
        }

        boton.addEventListener('click', function () {
            formulario.classList.remove('hidden');
            formulario.classList.add('flex');
            campo.focus();
        });

        formulario.querySelector('[data-cancelar]').addEventListener('click', function () {
            formulario.classList.add('hidden');
            formulario.classList.remove('flex');
            mostrarError('');
        });

        formulario.addEventListener('submit', function (evento) {
            evento.preventDefault();

            var nota = campo.value.trim();

            if (nota.length < 10) {
                mostrarError('La nota debe tener al menos 10 caracteres.');

                return;
            }

            mostrarError('');
            var enviar = formulario.querySelector('[type="submit"]');
            enviar.disabled = true;

            fetch(item.getAttribute('data-url'), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json', 'Content-Type': 'application/json', 'X-CSRF-Token': csrf },
                body: JSON.stringify({ nota: nota })
            }).then(function (respuesta) {
                return respuesta.text().then(function (texto) {
                    var cuerpo = null;

                    try {
                        cuerpo = JSON.parse(texto);
                    } catch (e) {
                        throw new Error('La sesion caduco o el servidor respondio algo inesperado. Recarga la pagina.');
                    }

                    return { estado: respuesta.status, cuerpo: cuerpo };
                });
            }).then(function (r) {
                if (r.estado >= 200 && r.estado < 300) {
                    marcarResuelta(item, nota, '');
                    avisar('exito', 'Alerta resuelta.');

                    return;
                }

                mostrarError(textoDeError(r.estado, r.cuerpo));
                enviar.disabled = false;
            }).catch(function (e) {
                mostrarError(e.message);
                enviar.disabled = false;
            });
        });
    });
}());
