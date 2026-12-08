/*
 * Call center: confirmacion antes de "No volver a llamar" y proteccion contra el doble envio del resultado.
 * Sin script en linea (CSP bloqueante): todo viaja en atributos data-*.
 */
(function () {
    'use strict';

    document.querySelectorAll('form[data-callcenter-form]').forEach(function (formulario) {
        var enviado = false;

        formulario.addEventListener('submit', function (evento) {
            var boton = evento.submitter;

            if (boton && boton.hasAttribute('data-confirmar-boton') && !window.confirm(boton.getAttribute('data-confirmar-boton'))) {
                evento.preventDefault();

                return;
            }

            if (enviado) {
                evento.preventDefault();

                return;
            }

            enviado = true;
            formulario.querySelectorAll('button[type="submit"]').forEach(function (b) {
                b.classList.add('opacity-60');
            });
        });
    });
})();
