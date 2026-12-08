/**
 * Hoja de ruta imprimible: el boton "Imprimir" abre el dialogo de impresion (sin JavaScript en linea: CSP bloqueante).
 */
(function () {
    'use strict';

    document.querySelectorAll('[data-imprimir]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            window.print();
        });
    });
})();
