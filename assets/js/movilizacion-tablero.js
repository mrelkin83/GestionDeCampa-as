/**
 * Tablero de movilizacion (/logistica/movilizacion): pinta la instantanea inicial (data-inicial) y se refresca
 * sola cada 30 a 60 segundos consultando el endpoint JSON (data-datos-url), con los mismos filtros de la
 * pantalla. Sin SSE. Si una consulta falla avisa y reintenta en el siguiente ciclo, sin perder lo ya pintado.
 * La configuracion viaja en data-* (CSP bloqueante: nada en linea).
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-movilizacion]');
    var Vista = window.MovilizacionVista;

    if (!raiz || !Vista) {
        return;
    }

    var panel = raiz.querySelector('[data-panel]');
    var estadoEl = raiz.querySelector('[data-actualizado]');
    var formulario = raiz.querySelector('[data-filtros]');
    var intervalo = Math.min(60, Math.max(30, parseInt(raiz.getAttribute('data-intervalo') || '45', 10) || 45)) * 1000;
    var urlDatos = raiz.getAttribute('data-datos-url');
    var enCurso = false;

    function hora(fecha) {
        return fecha.toLocaleTimeString('es-CO', { hour: '2-digit', minute: '2-digit', second: '2-digit' });
    }

    function pintar(resumen) {
        panel.innerHTML = Vista.tableroHtml(resumen);
    }

    function consulta() {
        var params = new URLSearchParams(new FormData(formulario));

        return urlDatos + '?' + params.toString();
    }

    function avisar(texto, error) {
        if (!estadoEl) {
            return;
        }

        estadoEl.textContent = texto;
        estadoEl.classList.toggle('text-red-600', !!error);
        estadoEl.classList.toggle('text-gray-500', !error);
    }

    function actualizar() {
        if (enCurso) {
            return;
        }

        enCurso = true;

        fetch(consulta(), { headers: { 'Accept': 'application/json' }, credentials: 'same-origin' })
            .then(function (r) {
                if (!r.ok) {
                    throw new Error('HTTP ' + r.status);
                }

                return r.json();
            })
            .then(function (json) {
                pintar(json.data);
                avisar('Actualizado ' + hora(new Date()) + '. Se refresca cada ' + (intervalo / 1000) + ' s.', false);
            })
            .catch(function () {
                avisar('No se pudo actualizar (revisa la conexion). Se reintenta solo.', true);
            })
            .then(function () {
                enCurso = false;
            });
    }

    try {
        pintar(JSON.parse(raiz.getAttribute('data-inicial') || '{}'));
        avisar('Datos cargados ' + hora(new Date()) + '. Se refresca cada ' + (intervalo / 1000) + ' s.', false);
    } catch (e) {
        avisar('Cargando...', false);
        actualizar();
    }

    window.setInterval(function () {
        if (!document.hidden) {
            actualizar();
        }
    }, intervalo);

    var botonAhora = raiz.querySelector('[data-actualizar-ahora]');

    if (botonAhora) {
        botonAhora.addEventListener('click', actualizar);
    }
})();
