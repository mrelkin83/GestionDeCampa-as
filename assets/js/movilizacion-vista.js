/**
 * Vista de la movilizacion del dia D: funciones PURAS que reciben los datos del servidor
 * (MovilizacionService::resumen y ::listar) y devuelven HTML como texto. No tocan el DOM ni la red, asi que se
 * prueban con node:test (tests/js/movilizacion.test.js).
 *
 * Todo texto que viene de datos (nombres, puestos, lideres) pasa por escapar(). Se registra PARTICIPACION
 * (si la persona voto), nunca por quien voto.
 */
(function (raiz) {
    'use strict';

    function escapar(texto) {
        return String(texto === null || texto === undefined ? '' : texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /** Miles con punto: 11420 -> "11.420". */
    function fmt(n) {
        if (n === null || n === undefined || isNaN(Number(n))) {
            return '—';
        }

        return String(Math.round(Number(n))).replace(/\B(?=(\d{3})+(?!\d))/g, '.');
    }

    /** Porcentaje con una coma decimal: 76.1 -> "76,1 %". */
    function pct(n) {
        var v = Number(n);

        if (isNaN(v)) {
            return '—';
        }

        return (Math.round(v * 10) / 10).toFixed(1).replace('.', ',') + ' %';
    }

    /** Ancho de la barra de avance como clase Tailwind fija (sin estilos en linea: CSP bloqueante). Doceavos. */
    function claseAncho(porcentaje) {
        var n = Math.max(0, Math.min(12, Math.round(Number(porcentaje) / 100 * 12)));
        var anchos = [
            'w-0', 'w-1/12', 'w-2/12', 'w-3/12', 'w-4/12', 'w-5/12', 'w-6/12',
            'w-7/12', 'w-8/12', 'w-9/12', 'w-10/12', 'w-11/12', 'w-full'
        ];

        return anchos[n] || 'w-0';
    }

    function barra(porcentaje) {
        return '<div class="h-2 w-24 rounded-full bg-gray-200" role="img" aria-label="Avance ' + escapar(pct(porcentaje)) + '">'
            + '<div class="h-2 rounded-full bg-primary-600 ' + claseAncho(porcentaje) + '"></div></div>';
    }

    function tarjeta(titulo, valor, detalle, alerta) {
        return '<div class="rounded-lg border bg-white p-4 ' + (alerta ? 'border-red-300' : 'border-gray-200') + '">'
            + '<p class="text-sm font-medium text-gray-500">' + escapar(titulo) + '</p>'
            + '<p class="mt-1 text-2xl font-semibold ' + (alerta ? 'text-red-700' : 'text-gray-900') + '">' + escapar(valor) + '</p>'
            + (detalle ? '<p class="mt-1 text-xs text-gray-500">' + escapar(detalle) + '</p>' : '')
            + '</div>';
    }

    function tarjetasHtml(resumen) {
        var t = resumen.totales || {};
        var tr = resumen.transporte || {};

        return '<div class="grid grid-cols-2 gap-3 lg:grid-cols-5" data-tarjetas>'
            + tarjeta('Universo a movilizar', fmt(t.universo), 'Personas favorables y probables con puesto')
            + tarjeta('Ya votaron', fmt(t.votaron), pct(t.avance_pct) + ' de avance')
            + tarjeta('Faltan por votar', fmt(t.faltan), 'Para llamar o recoger')
            + tarjeta('Avance', pct(t.avance_pct), fmt(t.votaron) + ' de ' + fmt(t.universo))
            + tarjeta('Necesitan transporte', fmt(t.transporte_pendiente), 'Pendientes de llevar; cupos ofrecidos: ' + fmt(tr.cupos_ofrecidos), (tr.deficit || 0) > 0)
            + '</div>';
    }

    function tabla(encabezados, filasHtml, vacio) {
        if (!filasHtml.length) {
            return '<p class="rounded-lg border border-dashed border-gray-300 bg-white px-4 py-8 text-center text-sm text-gray-500">' + escapar(vacio) + '</p>';
        }

        return '<div class="overflow-x-auto rounded-lg border border-gray-200 bg-white"><table class="min-w-full divide-y divide-gray-200 text-sm">'
            + '<thead class="bg-gray-50 text-xs uppercase tracking-wide text-gray-500"><tr>'
            + encabezados.map(function (h) {
                return '<th scope="col" class="px-4 py-3 ' + (h.clase || 'text-left') + '">' + escapar(h.titulo) + '</th>';
            }).join('')
            + '</tr></thead><tbody class="divide-y divide-gray-100">' + filasHtml.join('') + '</tbody></table></div>';
    }

    function tablaPuestosHtml(filas) {
        var cuerpo = (filas || []).map(function (f) {
            var deficit = Number(f.deficit) > 0;

            return '<tr class="' + (deficit ? 'bg-red-50' : '') + '" data-puesto="' + escapar(f.puesto_id) + '">'
                + '<td class="px-4 py-3"><span class="font-medium text-gray-900">' + escapar(f.nombre) + '</span>'
                + '<span class="block text-xs text-gray-500">' + escapar(f.municipio || '') + '</span></td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.universo) + '</td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.votaron) + '</td>'
                + '<td class="px-4 py-3 text-right font-medium">' + fmt(f.faltan) + '</td>'
                + '<td class="px-4 py-3"><div class="flex items-center gap-2">' + barra(f.avance_pct) + '<span class="text-xs text-gray-600">' + escapar(pct(f.avance_pct)) + '</span></div></td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.transporte_pendiente) + '</td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.cupos) + '</td>'
                + '<td class="px-4 py-3 text-right">'
                + (deficit
                    ? '<span class="inline-flex items-center rounded-full bg-red-100 px-2.5 py-0.5 text-xs font-medium text-red-800">Faltan ' + fmt(f.deficit) + ' cupos</span>'
                    : '<span class="text-xs text-gray-400">Sin deficit</span>')
                + '</td></tr>';
        });

        return tabla([
            { titulo: 'Puesto de votacion' }, { titulo: 'Universo', clase: 'text-right' }, { titulo: 'Votaron', clase: 'text-right' },
            { titulo: 'Faltan', clase: 'text-right' }, { titulo: 'Avance' }, { titulo: 'Piden transporte', clase: 'text-right' },
            { titulo: 'Cupos de rutas', clase: 'text-right' }, { titulo: 'Cupos vs. demanda', clase: 'text-right' }
        ], cuerpo, 'No hay votantes del universo en esos filtros.');
    }

    function tablaLideresHtml(filas) {
        var cuerpo = (filas || []).map(function (f) {
            return '<tr data-lider="' + escapar(f.lider_id === null ? '' : f.lider_id) + '">'
                + '<td class="px-4 py-3 font-medium text-gray-900">' + escapar(f.lider) + '</td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.universo) + '</td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.votaron) + '</td>'
                + '<td class="px-4 py-3 text-right font-medium">' + fmt(f.faltan) + '</td>'
                + '<td class="px-4 py-3"><div class="flex items-center gap-2">' + barra(f.avance_pct) + '<span class="text-xs text-gray-600">' + escapar(pct(f.avance_pct)) + '</span></div></td>'
                + '<td class="px-4 py-3 text-right">' + fmt(f.transporte_pendiente) + '</td></tr>';
        });

        return tabla([
            { titulo: 'Lider' }, { titulo: 'Universo', clase: 'text-right' }, { titulo: 'Votaron', clase: 'text-right' },
            { titulo: 'Faltan', clase: 'text-right' }, { titulo: 'Avance' }, { titulo: 'Piden transporte', clase: 'text-right' }
        ], cuerpo, 'Todavia no hay votantes asignados a un lider.');
    }

    function rutasHtml(resumen) {
        var r = resumen.rutas || {};
        var tr = resumen.transporte || {};

        function item(titulo, valor) {
            return '<div class="rounded-lg border border-gray-200 bg-white p-4"><p class="text-xs uppercase tracking-wide text-gray-500">'
                + escapar(titulo) + '</p><p class="mt-1 text-xl font-semibold text-gray-900">' + fmt(valor) + '</p></div>';
        }

        return '<div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-6" data-rutas>'
            + item('Rutas planeadas', r.planeada) + item('En curso', r.en_curso) + item('Finalizadas', r.finalizada)
            + item('Canceladas', r.cancelada) + item('Viajes hechos', tr.viajes) + item('Pasajeros movidos', tr.pasajeros_movidos)
            + '</div>';
    }

    function tableroHtml(resumen) {
        return tarjetasHtml(resumen)
            + '<h2 class="mb-2 mt-6 text-sm font-semibold text-gray-900">Rutas del dia ' + escapar(resumen.fecha || '') + '</h2>' + rutasHtml(resumen)
            + '<h2 class="mb-2 mt-6 text-sm font-semibold text-gray-900">Por puesto de votacion</h2>' + tablaPuestosHtml(resumen.por_puesto)
            + '<h2 class="mb-2 mt-6 text-sm font-semibold text-gray-900">Por lider</h2>' + tablaLideresHtml(resumen.por_lider);
    }

    /** "2026-12-08 14:35:00" -> "14:35". */
    function horaDe(fecha) {
        return fecha ? String(fecha).substring(11, 16) : '';
    }

    /**
     * Tarjeta de un votante para el marcador (pensada para 360 px): boton grande "Ya voto" con deshacer,
     * casilla de transporte y punto de encuentro. El telefono solo aparece si la persona autorizo el contacto.
     */
    function votanteHtml(v, puntos) {
        var id = escapar(v.id);
        var opciones = '<option value="">Punto de encuentro</option>' + (puntos || []).map(function (p) {
            return '<option value="' + escapar(p.id) + '"' + (Number(v.punto_encuentro_id) === Number(p.id) ? ' selected' : '') + '>' + escapar(p.nombre) + '</option>';
        }).join('');

        var accion = v.ya_voto
            ? '<div class="flex items-center justify-between gap-3 rounded-lg bg-green-50 px-3 py-3">'
              + '<p class="text-base font-semibold text-green-800">Ya voto' + (v.ya_voto_at ? ' a las ' + escapar(horaDe(v.ya_voto_at)) : '') + '</p>'
              + '<button type="button" data-accion="deshacer" data-id="' + id + '" class="rounded-lg border border-green-300 bg-white px-4 py-3 text-sm font-medium text-green-800">Deshacer</button></div>'
            : '<button type="button" data-accion="votar" data-id="' + id + '" class="h-14 w-full rounded-lg bg-primary-600 text-lg font-semibold text-white hover:bg-primary-700">Ya voto</button>';

        var contacto = v.telefono
            ? '<a href="tel:' + escapar(String(v.telefono).replace(/[^\d+]/g, '')) + '" class="text-sm font-medium text-primary-700">Llamar ' + escapar(v.telefono) + '</a>'
            : '<span class="text-xs text-gray-400">Sin autorizacion de contacto</span>';

        return '<li class="rounded-lg border border-gray-200 bg-white p-4" data-votante="' + id + '">'
            + '<p class="text-base font-semibold text-gray-900">' + escapar(v.nombre) + '</p>'
            + '<p class="text-sm text-gray-600">CC ' + escapar(v.documento) + '</p>'
            + '<p class="text-sm text-gray-600">' + escapar(v.puesto) + (v.lider ? ' &middot; Lider: ' + escapar(v.lider) : '') + '</p>'
            + '<div class="mt-1">' + contacto + '</div>'
            + '<div class="mt-3">' + accion + '</div>'
            + '<div class="mt-3 grid gap-2 sm:grid-cols-2">'
            + '<label class="flex items-center gap-2 text-sm text-gray-700"><input type="checkbox" data-accion="transporte" data-id="' + id + '" class="h-5 w-5 rounded border-gray-300 text-primary-600"' + (v.necesita_transporte ? ' checked' : '') + '> Necesita transporte</label>'
            + '<select data-accion="punto" data-id="' + id + '" aria-label="Punto de encuentro" class="rounded-lg border border-gray-300 px-3 py-2 text-sm"' + (v.necesita_transporte ? '' : ' disabled') + '>' + opciones + '</select>'
            + '</div></li>';
    }

    var exportado = {
        escapar: escapar,
        fmt: fmt,
        pct: pct,
        claseAncho: claseAncho,
        tarjetasHtml: tarjetasHtml,
        tablaPuestosHtml: tablaPuestosHtml,
        tablaLideresHtml: tablaLideresHtml,
        rutasHtml: rutasHtml,
        tableroHtml: tableroHtml,
        votanteHtml: votanteHtml
    };

    raiz.MovilizacionVista = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
