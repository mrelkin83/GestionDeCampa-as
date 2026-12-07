/**
 * Importacion masiva de candidatos: sube el archivo a la ruta web de la
 * eleccion (sesion + token CSRF, no /api), en simulacion o en modo real, y
 * muestra el resumen. El archivo se queda en el campo, asi que despues de
 * simular basta con pulsar "Importar de verdad". Todo el texto de la
 * respuesta se inserta con textContent.
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-importador-candidatos]');

    if (!raiz) {
        return;
    }

    var url = raiz.getAttribute('data-url');
    var csrf = raiz.getAttribute('data-csrf');
    var formulario = raiz.querySelector('[data-formulario]');
    var botones = raiz.querySelectorAll('[data-modo]');
    var resultado = raiz.querySelector('[data-resultado]');
    var resumen = raiz.querySelector('[data-resumen]');
    var detalle = raiz.querySelector('[data-detalle]');
    var mensaje = raiz.querySelector('[data-mensaje]');

    function mostrarError(texto) {
        mensaje.textContent = texto;
        mensaje.classList.remove('hidden');
        resultado.classList.add('hidden');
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

        return (cuerpo && cuerpo.message) || 'No se pudo completar la importacion.';
    }

    function pintar(datos) {
        var real = datos.modo === 'real';

        resumen.textContent = (real ? 'Importacion aplicada' : 'Simulacion (no se escribio nada)') + ' - ' + datos.archivo + ': '
            + datos.filas_leidas + ' filas, ' + datos.creados + ' por crear, ' + datos.actualizados + ' por actualizar, '
            + datos.sin_cambio + ' sin cambio, ' + datos.errores + ' con error.';

        while (detalle.firstChild) {
            detalle.removeChild(detalle.firstChild);
        }

        (datos.detalle || []).forEach(function (fila) {
            var li = document.createElement('li');
            li.textContent = 'Fila ' + fila.fila + ': ' + fila.mensaje;
            detalle.appendChild(li);
        });

        if (datos.detalle_truncado) {
            var mas = document.createElement('li');
            mas.textContent = 'Hay mas errores de los que se muestran.';
            detalle.appendChild(mas);
        }

        mensaje.classList.add('hidden');
        resultado.classList.remove('hidden');
    }

    function enviar(modo) {
        var archivo = formulario.querySelector('input[type=file]');

        if (!archivo.files.length) {
            mostrarError('Elija el archivo a importar.');

            return;
        }

        if (modo === 'real' && !window.confirm('Se escribiran los candidatos del archivo. Continuar?')) {
            return;
        }

        var datos = new FormData();
        datos.append('archivo', archivo.files[0]);
        datos.append('modo', modo);
        botones.forEach(function (b) { b.disabled = true; });

        fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json', 'X-CSRF-Token': csrf },
            body: datos
        }).then(function (respuesta) {
            return respuesta.text().then(function (texto) {
                var cuerpo = null;

                try {
                    cuerpo = JSON.parse(texto);
                } catch (e) {
                    throw new Error('La sesion caduco o el servidor respondio algo inesperado. Recarga la pagina.');
                }

                if (!respuesta.ok || !cuerpo.success) {
                    throw new Error(textoDeError(cuerpo));
                }

                pintar(cuerpo.data);

                if (modo === 'real') {
                    resumen.textContent += ' Recargue la pagina para ver los cambios en los cargos.';
                }
            });
        }).catch(function (error) {
            mostrarError(error.message);
        }).then(function () {
            botones.forEach(function (b) { b.disabled = false; });
        });
    }

    botones.forEach(function (boton) {
        boton.addEventListener('click', function () {
            enviar(boton.getAttribute('data-modo'));
        });
    });
}());
