/**
 * Formulario del acta por listas (corporaciones: Concejo, Asamblea, JAL).
 *
 * Si el cargo tiene listas, el testigo digita igual que en el E-14: un bloque por lista con su encabezado
 * ("Lista N · Nombre (voto preferente | lista cerrada)"), la fila "Votos solo por la agrupacion (logo)" y,
 * si la lista es de voto preferente, una fila por candidato. El "Total lista" se calcula en vivo (solo
 * lectura) para compararlo con el renglon del E-14.
 *
 * El payload NO cambia: cada input lleva data-candidato="<id>" y el envio sigue siendo
 * resultados:[{candidate_id, votos}]. La fila de agrupacion es un candidato mas (tipo 'agrupacion').
 *
 * Funciones puras (sin DOM) para poder probarlas con node:test: agrupar, subtotal, formularioHtml.
 * enlazar() es la unica que toca el DOM.
 */
(function (raiz) {
    'use strict';

    var ETIQUETA_TIPO = { preferente: 'voto preferente', cerrada: 'lista cerrada' };

    /** Escapa texto para HTML (nodos y atributos entre comillas). Siempre devuelve texto. */
    function escapar(texto) {
        return String(texto === null || texto === undefined ? '' : texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /** Entero >= 0 de un valor digitado; lo invalido cuenta 0. */
    function entero(valor) {
        var n = Number(valor);

        return isFinite(n) && n > 0 ? Math.floor(n) : 0;
    }

    /** Suma de los votos digitados de una lista (logo + candidatos). */
    function subtotal(valores) {
        return (valores || []).reduce(function (suma, valor) {
            return suma + entero(valor);
        }, 0);
    }

    function porOrden(a, b) {
        var oa = a.orden_inscripcion === null || a.orden_inscripcion === undefined ? 9999 : Number(a.orden_inscripcion);
        var ob = b.orden_inscripcion === null || b.orden_inscripcion === undefined ? 9999 : Number(b.orden_inscripcion);

        if (oa !== ob) {
            return oa - ob;
        }

        return String(a.numero_tarjeton || '').localeCompare(String(b.numero_tarjeton || ''), 'es', { numeric: true });
    }

    /**
     * Agrupa los candidatos del catalogo por lista.
     *
     * @returns {{grupos: Array, sueltos: Array}|null} null si el cargo no tiene listas (formulario plano).
     *   Cada grupo: {lista, agrupacion (candidato|null), candidatos[]}; `sueltos`: candidatos sin lista.
     */
    function agrupar(candidatos, listas) {
        if (!Array.isArray(listas) || listas.length === 0) {
            return null;
        }

        var porId = {};
        var grupos = listas.map(function (lista) {
            var grupo = { lista: lista, agrupacion: null, candidatos: [] };
            porId[String(lista.id)] = grupo;

            return grupo;
        });
        var sueltos = [];

        (candidatos || []).forEach(function (candidato) {
            var grupo = candidato.lista_id === null || candidato.lista_id === undefined ? null : porId[String(candidato.lista_id)];

            if (!grupo) {
                sueltos.push(candidato);
            } else if (candidato.tipo === 'agrupacion') {
                grupo.agrupacion = candidato;
            } else {
                grupo.candidatos.push(candidato);
            }
        });

        grupos.forEach(function (grupo) {
            grupo.candidatos.sort(porOrden);
        });

        return { grupos: grupos, sueltos: sueltos };
    }

    var CLASE_INPUT = 'w-28 rounded-lg border border-gray-300 px-3 py-3 text-right text-lg';

    function filaHtml(candidato, titulo) {
        var etiqueta = titulo !== undefined ? titulo
            : (candidato.numero_tarjeton ? escapar(candidato.numero_tarjeton) + '. ' : '') + escapar(candidato.nombre);

        return '<label class="flex items-center justify-between gap-3 border-b border-gray-100 px-3 py-2">'
            + '<span class="text-sm text-gray-900">' + etiqueta + '</span>'
            + '<input type="number" min="0" value="0" inputmode="numeric" data-candidato="' + escapar(candidato.id) + '"'
            + ' class="' + CLASE_INPUT + '"></label>';
    }

    /** HTML del formulario agrupado por listas. Todo texto de datos pasa por escapar(). */
    function formularioHtml(candidatos, listas) {
        var agrupado = agrupar(candidatos, listas);

        if (agrupado === null) {
            return '';
        }

        var html = agrupado.grupos.map(function (grupo) {
            var lista = grupo.lista;
            var tipo = lista.tipo === 'cerrada' ? 'cerrada' : 'preferente';
            var filas = '';

            if (grupo.agrupacion) {
                filas += filaHtml(grupo.agrupacion, 'Votos solo por la agrupaci&oacute;n (logo)');
            }

            if (tipo === 'preferente') {
                filas += grupo.candidatos.map(function (c) {
                    return filaHtml(c);
                }).join('');
            }

            return '<section class="mb-4 overflow-hidden rounded-lg border border-gray-200" data-lista-id="' + escapar(lista.id) + '">'
                + '<header class="bg-gray-50 px-3 py-2">'
                + '<h3 class="text-sm font-semibold text-gray-900">Lista ' + escapar(lista.numero) + ' &middot; ' + escapar(lista.nombre) + '</h3>'
                + '<p class="text-xs text-gray-500">' + escapar(ETIQUETA_TIPO[tipo]) + '</p></header>'
                + filas
                + '<div class="flex items-center justify-between bg-gray-50 px-3 py-2">'
                + '<span class="text-sm font-medium text-gray-700">Total lista</span>'
                + '<output data-subtotal-lista class="text-lg font-semibold text-gray-900" aria-live="polite">0</output></div>'
                + '</section>';
        }).join('');

        if (agrupado.sueltos.length > 0) {
            html += '<section class="mb-4 overflow-hidden rounded-lg border border-gray-200">'
                + '<header class="bg-gray-50 px-3 py-2"><h3 class="text-sm font-semibold text-gray-900">Otros</h3></header>'
                + agrupado.sueltos.map(function (c) {
                    return filaHtml(c);
                }).join('') + '</section>';
        }

        return html;
    }

    /** Recalcula el "Total lista" de cada bloque a partir de lo digitado. Solo DOM. */
    function recalcular(contenedor) {
        contenedor.querySelectorAll('[data-lista-id]').forEach(function (bloque) {
            var valores = [];

            bloque.querySelectorAll('[data-candidato]').forEach(function (campo) {
                valores.push(campo.value);
            });

            var salida = bloque.querySelector('[data-subtotal-lista]');

            if (salida) {
                salida.textContent = String(subtotal(valores));
            }
        });
    }

    /** Mantiene vivos los subtotales mientras se digita (un solo oyente por contenedor). */
    function enlazar(contenedor) {
        if (!contenedor.hasAttribute('data-listas-enlazado')) {
            contenedor.setAttribute('data-listas-enlazado', '1');
            contenedor.addEventListener('input', function () {
                recalcular(contenedor);
            });
        }

        recalcular(contenedor);
    }

    var exportado = {
        escapar: escapar,
        subtotal: subtotal,
        agrupar: agrupar,
        formularioHtml: formularioHtml,
        recalcular: recalcular,
        enlazar: enlazar
    };

    raiz.TestigosListas = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
