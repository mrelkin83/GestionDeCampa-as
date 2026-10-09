/**
 * JavaScript de la interfaz web.
 *
 * Es deliberadamente poco: las paginas se renderizan en el servidor, de
 * modo que aqui solo queda lo que el HTML no sabe hacer solo -abrir el
 * menu en pantallas pequenas, confirmar una accion destructiva- y nada de
 * estado de aplicacion. Sin framework y sin dependencias.
 */
(function () {
    'use strict';

    /* Menu lateral en pantallas pequenas. */
    var sidebar = document.querySelector('[data-sidebar]');
    var fondo = document.querySelector('[data-sidebar-fondo]');
    var boton = document.querySelector('[data-menu-toggle]');

    function alternarMenu(abierto) {
        if (!sidebar || !fondo) {
            return;
        }

        sidebar.classList.toggle('-translate-x-full', !abierto);
        fondo.classList.toggle('hidden', !abierto);
    }

    if (boton) {
        boton.addEventListener('click', function () {
            alternarMenu(sidebar.classList.contains('-translate-x-full'));
        });
    }

    if (fondo) {
        fondo.addEventListener('click', function () {
            alternarMenu(false);
        });
    }

    /* Menu de usuario. */
    var menuUsuario = document.querySelector('[data-menu-usuario]');

    if (menuUsuario) {
        var botonUsuario = menuUsuario.querySelector('[data-menu-usuario-boton]');
        var panelUsuario = menuUsuario.querySelector('[data-menu-usuario-panel]');

        botonUsuario.addEventListener('click', function (evento) {
            evento.stopPropagation();
            panelUsuario.classList.toggle('hidden');
        });

        document.addEventListener('click', function () {
            panelUsuario.classList.add('hidden');
        });
    }

    /* Selectores que recargan al cambiar: campana activa, cargo del dia D. */
    document.querySelectorAll('[data-autoenviar]').forEach(function (campo) {
        campo.addEventListener('change', function () {
            if (campo.form) {
                campo.form.submit();
            }
        });
    });

    /*
     * Confirmacion de acciones sin vuelta atras. El atributo lleva el
     * texto, de modo que cada formulario explica que va a pasar en lugar
     * de un "estas seguro" generico.
     */
    document.querySelectorAll('form[data-confirmar]').forEach(function (formulario) {
        formulario.addEventListener('submit', function (evento) {
            if (!window.confirm(formulario.getAttribute('data-confirmar'))) {
                evento.preventDefault();
            }
        });
    });

    /* Los mensajes de exito se retiran solos; los de error se quedan. */
    document.querySelectorAll('[role="alert"]').forEach(function (alerta) {
        if (alerta.className.indexOf('green') === -1) {
            return;
        }

        window.setTimeout(function () {
            alerta.style.transition = 'opacity .3s';
            alerta.style.opacity = '0';
            window.setTimeout(function () {
                alerta.remove();
            }, 300);
        }, 4000);
    });
})();
