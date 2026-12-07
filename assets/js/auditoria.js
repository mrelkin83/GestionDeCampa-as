/**
 * Consulta de la auditoria (solo lectura).
 *
 * Pide /auditoria/datos con los filtros y la pagina (50 por pagina). Todo lo
 * que llega del servidor, incluido el detalle JSON, se inserta con textContent:
 * un "<script>" en el detalle se ve como texto, nunca se ejecuta.
 */
(function () {
    'use strict';

    var raiz = document.querySelector('[data-auditoria]');

    if (!raiz) {
        return;
    }

    var url = raiz.getAttribute('data-url');
    var formulario = raiz.querySelector('[data-filtros]');
    var cuerpo = raiz.querySelector('[data-filas]');
    var vacio = raiz.querySelector('[data-vacio]');
    var resumen = raiz.querySelector('[data-resumen]');
    var aviso = raiz.querySelector('[data-mensaje]');
    var anterior = raiz.querySelector('[data-anterior]');
    var siguiente = raiz.querySelector('[data-siguiente]');
    var pagina = 1;
    var ultima = 1;

    function celda(texto, clase) {
        var td = document.createElement('td');

        td.className = 'px-3 py-2 align-top ' + (clase || '');
        td.textContent = texto;

        return td;
    }

    /** Resumen corto del detalle: clave=valor separadas por coma, recortado. */
    function resumenDe(datos) {
        if (datos === null || datos === undefined) {
            return '';
        }

        var partes = Object.keys(datos).map(function (clave) {
            var valor = datos[clave];

            return clave + '=' + (typeof valor === 'object' && valor !== null ? JSON.stringify(valor) : String(valor));
        });
        var texto = partes.join(', ');

        return texto.length > 90 ? texto.slice(0, 90) + '...' : texto;
    }

    function fila(registro) {
        var tr = document.createElement('tr');
        var detalle = document.createElement('td');

        tr.appendChild(celda(registro.created_at || '', 'whitespace-nowrap text-gray-600'));
        tr.appendChild(celda((registro.usuario || (registro.user_id ? '#' + registro.user_id : 'sistema')) + (registro.rol ? ' (' + registro.rol + ')' : '')));
        tr.appendChild(celda(registro.accion || '', 'font-medium text-gray-900'));
        tr.appendChild(celda(registro.entidad || ''));
        tr.appendChild(celda(registro.entidad_id === null || registro.entidad_id === undefined ? '' : String(registro.entidad_id)));

        detalle.className = 'px-3 py-2 align-top text-gray-600';

        if (registro.datos === null || registro.datos === undefined) {
            detalle.textContent = '—';
        } else {
            var desplegable = document.createElement('details');
            var titulo = document.createElement('summary');
            var pre = document.createElement('pre');

            titulo.className = 'cursor-pointer text-xs';
            titulo.textContent = resumenDe(registro.datos);
            pre.className = 'mt-2 max-w-xl overflow-x-auto whitespace-pre-wrap rounded bg-gray-50 p-2 text-xs text-gray-800';
            pre.textContent = JSON.stringify(registro.datos, null, 2);
            desplegable.appendChild(titulo);
            desplegable.appendChild(pre);
            detalle.appendChild(desplegable);
        }

        tr.appendChild(detalle);

        return tr;
    }

    function consulta() {
        var parametros = new URLSearchParams();

        Array.prototype.forEach.call(formulario.elements, function (campo) {
            if (campo.name && campo.value !== '') {
                parametros.set(campo.name, campo.value);
            }
        });
        parametros.set('page', String(pagina));
        parametros.set('per_page', '50');

        return parametros.toString();
    }

    function cargar() {
        aviso.classList.add('hidden');

        fetch(url + '?' + consulta(), {
            credentials: 'same-origin',
            headers: { 'Accept': 'application/json' }
        }).then(function (respuesta) {
            return respuesta.text().then(function (texto) {
                var json = null;

                try {
                    json = JSON.parse(texto);
                } catch (e) {
                    throw new Error('La sesion caduco o el servidor respondio algo inesperado. Recarga la pagina.');
                }

                if (!respuesta.ok) {
                    throw new Error((json && json.message) || 'No se pudo consultar la auditoria.');
                }

                return json;
            });
        }).then(function (json) {
            var datos = json.data || json;
            var filas = datos.data || [];

            cuerpo.textContent = '';
            filas.forEach(function (registro) {
                cuerpo.appendChild(fila(registro));
            });

            ultima = datos.last_page || 1;
            vacio.classList.toggle('hidden', filas.length > 0);
            resumen.textContent = (datos.total || 0) + ' registros · pagina ' + (datos.current_page || 1) + ' de ' + ultima;
            anterior.disabled = pagina <= 1;
            siguiente.disabled = pagina >= ultima;
        }).catch(function (e) {
            aviso.textContent = e.message;
            aviso.classList.remove('hidden');
        });
    }

    formulario.addEventListener('submit', function (evento) {
        evento.preventDefault();
        pagina = 1;
        cargar();
    });

    formulario.addEventListener('reset', function () {
        pagina = 1;
        setTimeout(cargar, 0);
    });

    anterior.addEventListener('click', function () {
        if (pagina > 1) {
            pagina -= 1;
            cargar();
        }
    });

    siguiente.addEventListener('click', function () {
        if (pagina < ultima) {
            pagina += 1;
            cargar();
        }
    });

    cargar();
}());
