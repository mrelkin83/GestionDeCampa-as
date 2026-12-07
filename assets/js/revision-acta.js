/**
 * Visor de la foto del acta en la pantalla de revision: zoom con botones y
 * con Ctrl + rueda, arrastre para moverse y cambio entre fotos.
 */
(function () {
    'use strict';

    var visor = document.querySelector('[data-visor]');
    var imagen = document.querySelector('[data-imagen]');

    if (!visor || !imagen) {
        return;
    }

    var etiqueta = document.querySelector('[data-zoom-valor]');
    var zoom = 100;

    function aplicar(nuevo) {
        zoom = Math.min(400, Math.max(50, nuevo));
        imagen.style.width = zoom + '%';

        if (etiqueta) {
            etiqueta.textContent = zoom + '%';
        }
    }

    document.querySelectorAll('[data-zoom]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            var accion = boton.getAttribute('data-zoom');

            if (accion === 'mas') {
                aplicar(zoom + 25);
            } else if (accion === 'menos') {
                aplicar(zoom - 25);
            } else {
                aplicar(100);
                visor.scrollTo(0, 0);
            }
        });
    });

    visor.addEventListener('wheel', function (evento) {
        if (!evento.ctrlKey) {
            return;
        }

        evento.preventDefault();
        aplicar(zoom + (evento.deltaY < 0 ? 15 : -15));
    }, { passive: false });

    // Arrastrar para moverse cuando la foto es mas grande que el visor.
    var arrastre = null;

    visor.addEventListener('mousedown', function (evento) {
        arrastre = { x: evento.clientX, y: evento.clientY, left: visor.scrollLeft, top: visor.scrollTop };
        visor.style.cursor = 'grabbing';
        evento.preventDefault();
    });

    window.addEventListener('mousemove', function (evento) {
        if (!arrastre) {
            return;
        }

        visor.scrollLeft = arrastre.left - (evento.clientX - arrastre.x);
        visor.scrollTop = arrastre.top - (evento.clientY - arrastre.y);
    });

    window.addEventListener('mouseup', function () {
        arrastre = null;
        visor.style.cursor = '';
    });

    document.querySelectorAll('[data-foto]').forEach(function (boton) {
        boton.addEventListener('click', function () {
            imagen.src = boton.getAttribute('data-foto');
            aplicar(100);
        });
    });
})();
