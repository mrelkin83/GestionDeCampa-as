/**
 * Vista del tablero del Día D y de la sala de situación: funciones PURAS que reciben la instantánea de
 * resultados (ResultadosPreconteoService) y devuelven HTML o SVG como texto. No tocan el DOM ni la red,
 * así que se prueban con node:test (tests/js/tablero.test.js).
 *
 * Todo texto que viene de datos (nombres de listas, candidatos, territorio) pasa por escapar(). Los colores
 * se asignan desde una paleta fija: nunca se interpolan valores del servidor en atributos de estilo.
 */
(function (raiz) {
    'use strict';

    /** Paleta con contraste suficiente sobre blanco y sobre fondo oscuro (sala de situación). */
    var COLORES = ['#1d4ed8', '#dc2626', '#16a34a', '#d97706', '#7c3aed', '#0891b2', '#be185d', '#4d7c0f', '#9a3412', '#475569'];
    var COLOR_SIN_CURUL = '#d1d5db';

    var NOMBRES_METODO = {
        cifra_repartidora: 'Cifra repartidora (D\'Hondt)',
        cociente: 'Cociente electoral (2 curules)',
        mayoria: 'Mayoría (1 curul)',
        mayoria_simple: 'Mayoría simple',
        bogota: 'Regla de Bogotá (40 % y 10 puntos)'
    };

    function escapar(texto) {
        return String(texto === null || texto === undefined ? '' : texto)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    /** Miles con punto (es-CO), sin depender del ICU de quien ejecute. */
    function fmt(n) {
        if (n === null || n === undefined || n === '' || isNaN(Number(n))) {
            return '—';
        }

        var v = Number(n);
        var neg = v < 0;
        var partes = Math.abs(v).toString().split('.');

        partes[0] = partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');

        return (neg ? '-' : '') + partes.join(',');
    }

    /** Decimal con coma y los decimales pedidos. */
    function dec(n, d) {
        if (n === null || n === undefined || isNaN(Number(n))) {
            return '—';
        }

        var partes = Number(n).toFixed(d === undefined ? 1 : d).split('.');

        partes[0] = partes[0].replace(/\B(?=(\d{3})+(?!\d))/g, '.');

        return partes.join(',');
    }

    function pct(n, d) {
        return n === null || n === undefined ? '—' : dec(n, d === undefined ? 1 : d) + ' %';
    }

    function acotar(n) {
        var v = Number(n) || 0;

        return Math.max(0, Math.min(100, v));
    }

    /** Color estable por lista: depende de la posición de su id entre todos los ids, no de los votos. */
    function coloresDeListas(listas) {
        var ids = (listas || []).map(function (l) {
            return Number(l.id);
        }).sort(function (a, b) {
            return a - b;
        });
        var mapa = {};

        ids.forEach(function (id, i) {
            mapa[String(id)] = COLORES[i % COLORES.length];
        });

        return mapa;
    }

    /** Une cada lista con su resultado del reparto (por id). */
    function fusionarListas(snap) {
        var porId = {};
        var reparto = snap && snap.reparto ? snap.reparto : null;

        if (reparto && reparto.listas) {
            reparto.listas.forEach(function (r) {
                porId[String(r.id)] = r;
            });
        }

        return ((snap && snap.listas) || []).map(function (l) {
            return Object.assign({}, l, { r: porId[String(l.id)] || null });
        });
    }

    function tarjeta(titulo, valor, detalle, extra) {
        return '<div class="rounded-lg border border-gray-200 bg-white p-4' + (extra ? ' ' + extra : '') + '">'
            + '<p class="text-xs text-gray-500">' + escapar(titulo) + '</p>'
            + '<p class="text-2xl font-semibold text-gray-900">' + escapar(valor) + '</p>'
            + (detalle ? '<p class="text-xs text-gray-500">' + escapar(detalle) + '</p>' : '')
            + '</div>';
    }

    /** Avance, participación, votos válidos, blanco, nulos y no marcados, y el aviso de resultado provisional. */
    function tarjetasHtml(snap) {
        var t = snap.totales || {};
        var av = snap.avance || {};
        var p = snap.participacion || {};
        var prov = snap.provisional || {};
        var validos = t.votos_validos !== undefined ? t.votos_validos : (Number(t.votos_candidatos) || 0) + (Number(t.votos_blanco) || 0);

        return '<p class="mb-3 rounded-lg border border-amber-300 bg-amber-50 px-4 py-2 text-sm font-medium text-amber-900" role="note">'
            + escapar(prov.nota || 'Preconteo: resultado provisional, no oficial')
            + ' · ' + escapar(pct(prov.pct_mesas_informadas)) + ' de las mesas informadas.</p>'
            + '<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">'
            + tarjeta('Mesas informadas', pct(av.porcentaje_reportadas), fmt(av.mesas_reportadas) + ' de ' + fmt(av.mesas_total) + ' reportadas · ' + fmt(av.mesas_validadas) + ' validadas')
            + tarjeta('Participación', p.porcentaje === null || p.porcentaje === undefined ? '—' : pct(p.porcentaje, 2),
                fmt(p.sufragantes) + ' sufragantes de ' + fmt(p.habilitados) + ' habilitados'
                + (p.porcentaje_sobre_informadas === null || p.porcentaje_sobre_informadas === undefined ? '' : ' · ' + pct(p.porcentaje_sobre_informadas, 2) + ' sobre mesas validadas'))
            + tarjeta('Votos válidos', fmt(validos), 'Candidatos o listas + voto en blanco')
            + tarjeta('Blanco · nulos · no marcados', fmt(t.votos_blanco) + ' · ' + fmt(t.votos_nulos) + ' · ' + fmt(t.votos_no_marcados),
                'Blanco: ' + pct(t.porcentaje_blanco, 2) + ' de los válidos')
            + '</div>';
    }

    function aviso(texto, tono) {
        var clases = {
            rojo: 'border-red-300 bg-red-50 text-red-800',
            ambar: 'border-amber-300 bg-amber-50 text-amber-900',
            azul: 'border-blue-300 bg-blue-50 text-blue-900'
        };

        return '<p class="mb-2 rounded-lg border px-4 py-2 text-sm ' + (clases[tono] || clases.azul) + '" role="note">' + escapar(texto) + '</p>';
    }

    // ------------------------------------------------------------------
    // Uninominal (Alcaldía, Gobernación)
    // ------------------------------------------------------------------

    function uninominalHtml(snap) {
        var r = snap.resultado;

        if (!r || !r.candidatos || r.candidatos.length === 0) {
            return '<p class="py-6 text-center text-sm text-gray-500">Este cargo no tiene candidatos registrados.</p>';
        }

        var html = '';
        var nombres = {};

        r.candidatos.forEach(function (c) {
            nombres[String(c.id)] = c.nombre;
        });

        if (r.repeticion_blanco) {
            html += aviso('El voto en blanco supera la mitad de los votos válidos: la elección se repetiría (art. 258 de la Constitución). Resultado indicativo.', 'rojo');
        } else if (Number(r.pct_blanco) >= 40) {
            html += aviso('Atención: el voto en blanco ya es ' + pct(r.pct_blanco, 2) + ' de los votos válidos.', 'ambar');
        }

        if (r.segunda_vuelta) {
            var finalistas = (r.finalistas || []).map(function (id) {
                return nombres[String(id)] || String(id);
            });

            html += aviso('Bogotá: nadie alcanza el 40 % con 10 puntos de ventaja; iría a segunda vuelta entre ' + finalistas.join(' y ') + '.', 'azul');
        } else if (r.ganador && snap.totales && snap.totales.votos_validos > 0) {
            html += '<div class="mb-3 rounded-lg border-2 border-primary-500 bg-primary-50 p-4">'
                + '<p class="text-xs uppercase text-primary-700">Ganador provisional</p>'
                + '<p class="text-xl font-semibold text-gray-900">' + escapar(r.ganador.nombre) + '</p>'
                + '<p class="text-sm text-gray-700">' + fmt(r.ganador.votos) + ' votos · ' + pct(r.ganador.pct_validos, 2)
                + (r.segundo ? ' · ventaja de ' + fmt(r.diferencia_votos) + ' votos (' + dec(r.diferencia_puntos, 2) + ' puntos) sobre ' + escapar(r.segundo.nombre) : '')
                + '</p></div>';
        }

        (r.sorteos || []).forEach(function () {
            html += aviso('Hay un empate: se define por sorteo (Código Electoral art. 183).', 'ambar');
        });

        var max = Math.max.apply(null, r.candidatos.map(function (c) {
            return Number(c.votos) || 0;
        }).concat([1]));

        html += '<ol class="space-y-3">' + r.candidatos.map(function (c, i) {
            var lider = r.ganador && String(r.ganador.id) === String(c.id);

            return '<li class="' + (lider ? 'rounded-lg border-2 border-primary-500 p-3' : 'p-3') + '">'
                + '<div class="mb-1 flex items-baseline justify-between gap-3"><div>'
                + '<span class="text-sm font-medium text-gray-900">' + (i + 1) + '. ' + escapar(c.nombre) + '</span>'
                + (c.partido ? '<span class="block text-xs text-gray-500">' + escapar(c.partido) + '</span>' : '')
                + '</div><span class="whitespace-nowrap text-sm text-gray-700">' + fmt(c.votos)
                + ' <span class="text-gray-400">(' + pct(c.pct_validos, 2) + ')</span></span></div>'
                + '<div class="h-2.5 w-full rounded-full bg-gray-100"><div class="h-2.5 rounded-full '
                + (lider ? 'bg-primary-600' : 'bg-primary-300') + '" style="width: ' + acotar((Number(c.votos) || 0) * 100 / max) + '%"></div></div></li>';
        }).join('') + '</ol>';

        html += '<p class="mt-3 text-xs text-gray-500">Voto en blanco: ' + fmt(r.votos_blanco) + ' (' + pct(r.pct_blanco, 2) + ' de los válidos).</p>';

        return html;
    }

    // ------------------------------------------------------------------
    // Corporación (Concejo, Asamblea, JAL)
    // ------------------------------------------------------------------

    /** Filas concéntricas según el total de escaños: 1 hasta 15, 2 hasta 35, 3 hasta 60, 4 hasta 80, 5 hasta 120, 6 más. */
    function filasParaTotal(n) {
        if (n <= 15) {
            return 1;
        }

        if (n <= 35) {
            return 2;
        }

        if (n <= 60) {
            return 3;
        }

        return n <= 80 ? 4 : (n <= 120 ? 5 : 6);
    }

    var HEMI = { cx: 200, base: 190, radioExterior: 170, radioUnaFila: 160, pasoMaximo: 36, puntoMaximo: 14 };

    /**
     * Posiciones del hemiciclo (función pura). Filas concéntricas en semicírculo con puestos por fila
     * proporcionales a su radio; los escaños se ordenan por ángulo (de izquierda a derecha, y de afuera hacia
     * adentro a igual ángulo) y los colores se asignan en ese orden: cada partido ocupa un sector contiguo,
     * en el orden en que llegan los `items` (por votos). Los escaños sin asignar quedan al final.
     *
     * @param {number} total escaños del cargo
     * @param {Array<{curules: number, sorteo?: number}>} items reparto en orden de listas por votos
     * @returns {Array<{x: number, y: number, a: number, r: number, fila: number, radio: number, lista: number|null, sorteo: boolean}>}
     *          `lista` es el índice del item (null si el escaño no tiene partido); ya vienen en orden de asignación.
     */
    function posicionesHemiciclo(total, items) {
        var n = Math.max(0, Math.floor(Number(total) || 0));

        if (n === 0) {
            return [];
        }

        var filas = filasParaTotal(n);
        var paso = filas === 1 ? 0 : Math.min(HEMI.pasoMaximo, 110 / (filas - 1));
        var radios = [];
        var suma = 0;

        for (var i = 0; i < filas; i += 1) {
            radios.push(filas === 1 ? HEMI.radioUnaFila : HEMI.radioExterior - paso * (filas - 1 - i));
            suma += radios[i];
        }

        // Puestos por fila proporcionales al radio (mayor resto; a igual resto, la fila exterior).
        var cuotas = radios.map(function (r) {
            return n * r / suma;
        });
        var porFila = cuotas.map(function (c) {
            return Math.floor(c);
        });
        var faltan = n - porFila.reduce(function (a, b) {
            return a + b;
        }, 0);

        cuotas.map(function (c, fila) {
            return { fila: fila, resto: c - Math.floor(c) };
        }).sort(function (p, q) {
            return q.resto - p.resto || q.fila - p.fila;
        }).slice(0, faltan).forEach(function (p) {
            porFila[p.fila] += 1;
        });

        var minimoArco = Infinity;
        var puestos = [];

        radios.forEach(function (r, fila) {
            var m = porFila[fila];

            if (m > 1) {
                minimoArco = Math.min(minimoArco, Math.PI * r / (m - 1));
            }

            for (var j = 0; j < m; j += 1) {
                var angulo = m === 1 ? Math.PI / 2 : Math.PI * (1 - j / (m - 1));

                puestos.push({ x: HEMI.cx + r * Math.cos(angulo), y: HEMI.base - r * Math.sin(angulo), a: angulo, r: r, fila: fila });
            }
        });

        var radio = Math.min(HEMI.puntoMaximo, 0.4 * Math.min(minimoArco, filas > 1 ? paso : Infinity));

        puestos.sort(function (p, q) {
            return Math.abs(p.a - q.a) < 1e-9 ? q.r - p.r : q.a - p.a;
        });

        // Secuencia de colores: firmes de cada partido y luego los que están en sorteo, en el orden recibido.
        var secuencia = [];

        (items || []).forEach(function (it, indice) {
            var c = Math.max(0, Math.floor(Number(it.curules) || 0));
            var s = Math.max(0, Math.floor(Number(it.sorteo) || 0));

            for (var a = 0; a < c; a += 1) {
                secuencia.push({ lista: indice, sorteo: false });
            }

            for (var b = 0; b < s; b += 1) {
                secuencia.push({ lista: indice, sorteo: true });
            }
        });

        return puestos.map(function (p, idx) {
            var s = secuencia[idx];

            p.radio = radio;
            p.lista = s ? s.lista : null;
            p.sorteo = s ? s.sorteo : false;

            return p;
        });
    }

    /**
     * Hemiciclo en SVG: un punto por curul en filas concéntricas; cada partido ocupa un sector contiguo.
     * Las curules en sorteo se dibujan con borde punteado y sin relleno. El texto alternativo trae el reparto.
     *
     * @param {Array<{nombre: string, color: string, curules: number, sorteo?: number}>} items en orden de votos
     * @param {number} total curules del cargo (los puntos sin asignar quedan en gris)
     */
    function hemiciclo(items, total, titulo) {
        var n = Math.max(0, Math.floor(Number(total) || 0));

        if (n === 0) {
            return '';
        }

        var resumen = [];

        (items || []).forEach(function (it) {
            var c = Math.max(0, Math.floor(Number(it.curules) || 0));
            var s = Math.max(0, Math.floor(Number(it.sorteo) || 0));

            if (c > 0 || s > 0) {
                resumen.push(it.nombre + ': ' + c + (s > 0 ? ' (+' + s + ' en sorteo)' : ''));
            }
        });

        var puntos = posicionesHemiciclo(n, items).map(function (p) {
            var it = p.lista === null ? null : items[p.lista];
            var color = it ? it.color : COLOR_SIN_CURUL;

            if (p.sorteo) {
                return '<circle cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="' + p.radio.toFixed(1) + '" fill="none" stroke="' + color
                    + '" stroke-width="2" stroke-dasharray="3 2"/>';
            }

            return '<circle cx="' + p.x.toFixed(1) + '" cy="' + p.y.toFixed(1) + '" r="' + p.radio.toFixed(1) + '" fill="' + color
                + '" stroke="#ffffff" stroke-width="1"/>';
        }).join('');

        var texto = (titulo ? titulo + '. ' : '') + n + ' curules. ' + (resumen.length > 0 ? resumen.join('; ') + '.' : 'Aún no hay curules asignadas.');

        return '<svg viewBox="0 0 400 210" class="mx-auto w-full max-w-md" role="img" aria-label="' + escapar(texto) + '">'
            + '<title>' + escapar(titulo || 'Reparto de curules') + '</title><desc>' + escapar(texto) + '</desc>' + puntos + '</svg>';
    }

    var PALABRAS_VACIAS = ['de', 'del', 'la', 'las', 'el', 'los', 'y', 'e', 'por', 'para', 'en', 'al'];

    /** Nombre corto de una lista para líneas compactas: el nombre si es breve; si no, sus iniciales (máx. 4). */
    function abreviar(nombre) {
        var texto = String(nombre === null || nombre === undefined ? '' : nombre).replace(/\s+/g, ' ').trim();

        if (texto.length <= 10) {
            return texto;
        }

        var iniciales = texto.split(' ').filter(function (palabra) {
            return palabra !== '' && PALABRAS_VACIAS.indexOf(palabra.toLowerCase()) === -1;
        }).map(function (palabra) {
            return palabra.charAt(0).toUpperCase();
        }).slice(0, 4).join('');

        return iniciales.length >= 2 ? iniciales : texto.slice(0, 9) + '…';
    }

    /** Línea compacta de curules por partido: "PLU 4 · AVA 3 (+1 en sorteo)". Sin escapar: el llamador la escapa. */
    function lineaCurules(items) {
        return (items || []).filter(function (it) {
            return (Number(it.curules) || 0) > 0 || (Number(it.sorteo) || 0) > 0;
        }).map(function (it) {
            return abreviar(it.nombre) + ' ' + (Number(it.curules) || 0) + (Number(it.sorteo) > 0 ? ' (+' + Number(it.sorteo) + ')' : '');
        }).join(' · ');
    }

    function leyendaHtml(listas, colores) {
        return '<ul class="mt-2 flex flex-wrap justify-center gap-x-4 gap-y-1 text-xs text-gray-700">' + listas.filter(function (l) {
            return l.r && (l.r.curules_firmes > 0 || l.r.curules_en_sorteo > 0);
        }).map(function (l) {
            return '<li class="flex items-center gap-1"><span class="inline-block h-3 w-3 rounded-full" style="background-color: ' + colores[String(l.id)] + '"></span>'
                + escapar(l.nombre) + ': ' + l.r.curules_firmes + (l.r.curules_en_sorteo > 0 ? ' (+' + l.r.curules_en_sorteo + ')' : '') + '</li>';
        }).join('') + '</ul>';
    }

    function itemsHemiciclo(listas, colores) {
        return listas.filter(function (l) {
            return l.r;
        }).map(function (l) {
            return { nombre: l.nombre, color: colores[String(l.id)], curules: l.r.curules_firmes, sorteo: l.r.curules_en_sorteo };
        });
    }

    function metodoHtml(reparto) {
        // Texto natural (tarjeta() ya escapa: no se escapa aquí para no duplicar entidades).
        var umbralTxt = reparto.umbral === null || reparto.umbral === undefined ? ''
            : reparto.umbral_pct + ' % del cociente · ' + (reparto.umbral_comparacion === '>' ? 'debe superarse' : 'se alcanza con igual o más votos');

        return '<div class="grid gap-3 sm:grid-cols-2 xl:grid-cols-4">'
            + tarjeta('Método', NOMBRES_METODO[reparto.metodo] || reparto.metodo, reparto.curules_reparto + ' curules por repartir de ' + reparto.curules)
            + tarjeta('Cociente electoral', reparto.cociente === null ? '—' : dec(reparto.cociente, 2), 'Votos válidos ÷ curules')
            + tarjeta('Umbral', reparto.umbral === null ? '—' : dec(reparto.umbral, 2), umbralTxt)
            + tarjeta('Cifra repartidora', reparto.cifra_repartidora === null ? '—' : dec(reparto.cifra_repartidora, 2), 'Votos válidos: ' + fmt(reparto.votos_validos))
            + '</div>';
    }

    function avisosCorporacion(snap) {
        var html = '';
        var reparto = snap.reparto;

        if (reparto) {
            if (reparto.repeticion_blanco) {
                html += aviso('El voto en blanco supera la mitad de los votos válidos: se repetiría la elección (art. 258). El reparto es solo indicativo.', 'rojo');
            }

            (reparto.sorteos || []).forEach(function (s) {
                var detalle = s.tipo === 'candidatos_en_lista'
                    ? 'Sorteo pendiente entre candidatos de una misma lista por ' + s.curules_a_sortear + ' curul(es).'
                    : 'Sorteo pendiente entre listas por ' + s.curules_a_sortear + ' curul(es).';

                html += aviso(detalle + ' El tablero no sortea: solo lo reporta.', 'ambar');
            });

            (reparto.avisos || []).forEach(function (t) {
                html += aviso(t, 'ambar');
            });
        }

        var supuestos = snap.supuestos || [];

        if (supuestos.length > 0) {
            html += '<details class="mb-2 rounded-lg border border-blue-300 bg-blue-50 px-4 py-2 text-sm text-blue-900" data-supuestos>'
                + '<summary class="cursor-pointer font-medium">Supuestos jurídicos pendientes de confirmar · ver supuestos (' + supuestos.length + ')</summary>'
                + '<ul class="ml-4 mt-1 list-disc text-xs">'
                + supuestos.map(function (s) {
                    return '<li>' + escapar(s.descripcion || s.resumen || '') + '</li>';
                }).join('')
                + '</ul><p class="mt-1 text-xs">Fundamentos y reglas completas: «Ver traza del cálculo» y docs/MOTOR-ELECTORAL.md.</p></details>';
        }

        return html;
    }

    function candidatosHtml(lista) {
        var r = lista.r;
        var electos = {};
        var sorteo = {};

        if (r) {
            (r.electos || []).forEach(function (e) {
                electos[String(e.id)] = true;
            });

            if (r.candidatos_en_sorteo) {
                (r.candidatos_en_sorteo.candidatos || []).forEach(function (c) {
                    sorteo[String(c.id)] = true;
                });
            }
        }

        if (lista.tipo === 'cerrada') {
            if (lista.candidatos.length === 0) {
                return '<p class="px-3 py-2 text-xs text-gray-500">Lista cerrada: los electos son los primeros del orden de inscripción.</p>';
            }
        } else if (lista.candidatos.length === 0) {
            return '<p class="px-3 py-2 text-xs text-gray-500">Sin candidatos registrados en esta lista.</p>';
        }

        return '<table class="min-w-full text-sm"><caption class="sr-only">Candidatos de la lista ' + escapar(lista.nombre) + '</caption>'
            + '<thead><tr class="text-left text-xs uppercase text-gray-500"><th class="px-3 py-1">' + (lista.tipo === 'cerrada' ? 'Orden' : 'N.º') + '</th>'
            + '<th class="px-3 py-1">Candidato</th>' + (lista.tipo === 'cerrada' ? '' : '<th class="px-3 py-1 text-right">Votos</th>') + '<th class="px-3 py-1">Estado</th></tr></thead><tbody>'
            + lista.candidatos.map(function (c) {
                var estado = electos[String(c.id)] ? '<span class="rounded-full bg-green-100 px-2 py-0.5 text-xs font-medium text-green-800">Posible electo</span>'
                    : (sorteo[String(c.id)] ? '<span class="rounded-full bg-amber-100 px-2 py-0.5 text-xs font-medium text-amber-900">En sorteo</span>' : '');

                return '<tr class="border-t border-gray-100"><td class="px-3 py-1 text-gray-600">'
                    + escapar(lista.tipo === 'cerrada' ? (c.orden_inscripcion === null ? '' : c.orden_inscripcion) : (c.numero || '')) + '</td>'
                    + '<td class="px-3 py-1">' + escapar(c.nombre) + '</td>'
                    + (lista.tipo === 'cerrada' ? '' : '<td class="px-3 py-1 text-right">' + fmt(c.votos) + '</td>')
                    + '<td class="px-3 py-1">' + estado + '</td></tr>';
            }).join('') + '</tbody></table>';
    }

    function listaHtml(lista, color, maxVotos, reparto) {
        var r = lista.r;
        var umbralPos = reparto && reparto.umbral !== null && reparto.umbral !== undefined && maxVotos > 0 ? acotar(reparto.umbral * 100 / maxVotos) : null;
        var detalles = [];

        if (r) {
            if (r.alcanza_umbral === false) {
                detalles.push('<span><strong class="text-red-700">No alcanza el umbral</strong>'
                    + (r.votos_faltan_umbral !== null && r.votos_faltan_umbral !== undefined ? ' · le faltan ' + fmt(r.votos_faltan_umbral) + ' votos' : '') + '</span>');
            } else {
                detalles.push('<span>Supera el umbral</span>');
            }

            detalles.push('<span class="font-semibold text-gray-900">Curules: ' + r.curules_firmes
                + (r.curules_en_sorteo > 0 ? ' (+' + r.curules_en_sorteo + ' en sorteo)' : '') + '</span>');

            if (r.votos_para_curul_adicional !== null && r.votos_para_curul_adicional !== undefined) {
                detalles.push('<span>Le faltan ' + fmt(r.votos_para_curul_adicional) + ' votos para la siguiente curul</span>');
            }

            if (r.margen_ultima_curul !== null && r.margen_ultima_curul !== undefined) {
                detalles.push(Number(r.margen_ultima_curul) === 0
                    ? '<span>Última curul en el límite: sin margen de votos</span>'
                    : '<span>Margen de la última curul: ' + fmt(r.margen_ultima_curul) + ' votos</span>');
            }
        }

        return '<details class="rounded-lg border border-gray-200 bg-white" data-lista="' + escapar(lista.id) + '">'
            + '<summary class="cursor-pointer p-3">'
            + '<div class="flex flex-wrap items-center gap-2"><span class="inline-block h-3 w-3 rounded-full" style="background-color: ' + color + '"></span>'
            + '<span class="font-semibold text-gray-900">Lista ' + escapar(lista.numero) + ' · ' + escapar(lista.nombre) + '</span>'
            + '<span class="rounded bg-gray-100 px-2 py-0.5 text-xs text-gray-600">' + (lista.tipo === 'cerrada' ? 'Lista cerrada' : 'Voto preferente') + '</span>'
            + '<span class="ml-auto font-semibold text-gray-900">' + fmt(lista.votos) + ' votos · ' + pct(lista.pct, 2) + '</span></div>'
            + '<div class="relative mt-2 h-3 w-full rounded bg-gray-100" role="img" aria-label="' + escapar(fmt(lista.votos) + ' votos' + (umbralPos === null ? '' : '; la línea marca el umbral')) + '">'
            + '<div class="h-3 rounded" style="width: ' + acotar(maxVotos > 0 ? lista.votos * 100 / maxVotos : 0) + '%; background-color: ' + color + '"></div>'
            + (umbralPos === null ? '' : '<div class="absolute top-[-3px] h-[18px] w-0.5 bg-gray-900" title="Umbral" style="left: ' + umbralPos + '%"></div>') + '</div>'
            + '<div class="mt-2 flex flex-wrap gap-x-4 gap-y-1 text-xs text-gray-600">' + detalles.join('') + '</div></summary>'
            + '<div class="border-t border-gray-100 py-2"><p class="px-3 pb-1 text-xs text-gray-500">Voto solo por la agrupación (logo): ' + fmt(lista.votos_logo)
            + ' · votos de candidatos: ' + fmt(lista.votos_candidatos) + '</p>' + candidatosHtml(lista) + '</div></details>';
    }

    function corporacionHtml(snap) {
        var listas = fusionarListas(snap);
        var html = '';

        if (listas.length === 0) {
            return aviso(snap.reparto_motivo || 'Configure las listas del cargo.', 'azul')
                + '<p class="py-6 text-center text-sm text-gray-500">Sin listas no hay votos por partido ni reparto de curules.</p>';
        }

        var colores = coloresDeListas(listas);
        var reparto = snap.reparto;
        var maxVotos = Math.max.apply(null, listas.map(function (l) {
            return Number(l.votos) || 0;
        }).concat([0]));

        html += avisosCorporacion(snap);

        if (reparto) {
            html += metodoHtml(reparto);
            html += '<div class="mt-4 rounded-lg border border-gray-200 bg-white p-4"><h3 class="mb-1 text-sm font-semibold text-gray-900">Curules provisionales</h3>'
                + hemiciclo(itemsHemiciclo(listas, colores), reparto.curules, 'Curules provisionales de ' + (snap.cargo ? snap.cargo.nombre : 'la corporación'))
                + leyendaHtml(listas, colores) + '</div>';
        } else {
            html += aviso(snap.reparto_motivo || 'Sin reparto de curules.', 'azul');
        }

        html += '<div class="mt-4 space-y-2">' + listas.map(function (l) {
            return listaHtml(l, colores[String(l.id)], maxVotos, reparto);
        }).join('') + '</div>';

        return html;
    }

    /** Cuerpo completo del tablero según el tipo de elección. */
    function tableroHtml(snap) {
        if (!snap) {
            return '';
        }

        return tarjetasHtml(snap) + '<div class="mt-4">' + (snap.tipo_eleccion === 'corporacion' ? corporacionHtml(snap) : uninominalHtml(snap)) + '</div>';
    }

    // ------------------------------------------------------------------
    // Traza y auditoría
    // ------------------------------------------------------------------

    function filaDl(clave, valor) {
        return '<div class="flex flex-wrap gap-2 border-b border-gray-100 py-1 text-sm"><dt class="w-56 text-gray-500">' + escapar(clave)
            + '</dt><dd class="break-all font-mono text-gray-900">' + escapar(valor) + '</dd></div>';
    }

    /** Traza del cálculo y bloque de auditoría (requiere la instantánea con ?detalle=1). */
    function trazaHtml(snap) {
        var reparto = snap && snap.reparto;
        var r = reparto || (snap && snap.resultado);

        if (!r || !r.traza) {
            return '<p class="text-sm text-gray-500">No hay traza: el reparto solo se calcula sobre la circunscripción completa del cargo.</p>';
        }

        var t = r.traza;
        var a = r.auditoria || {};
        var html = '<dl>';

        if (reparto) {
            html += filaDl('V (votos válidos)', t.V) + filaDl('N (curules)', t.N) + filaDl('N a repartir', t.N_rep) + filaDl('Base del cálculo', t.base_calculo);

            if (t.cociente) {
                html += filaDl('Cociente exacto', t.cociente.numerador + ' / ' + t.cociente.denominador + ' = ' + t.cociente.valor);
            }

            if (t.umbral) {
                html += filaDl('Umbral exacto', t.umbral.pct + ' % (' + t.umbral.comparacion + ', regla ' + t.umbral.regla + ') = ' + t.umbral.numerador + ' / ' + t.umbral.denominador + ' = ' + t.umbral.valor);
            }

            if (t.cifra) {
                html += filaDl('Cifra repartidora', t.cifra.numerador + ' / ' + t.cifra.denominador + ' = ' + t.cifra.valor + ' (posición ' + t.cifra.posicion + ')');
            }

            html += filaDl('Listas habilitadas', (t.habilitadas || []).join(', ') || '—') + '</dl>';

            if ((t.comparaciones || []).length > 0) {
                html += '<h4 class="mt-3 text-sm font-semibold">Comparación con el umbral</h4><ul class="text-xs font-mono">' + t.comparaciones.map(function (c) {
                    return '<li>Lista ' + escapar(c.lista) + ': ' + escapar(c.calculo) + ' → ' + escapar(c.izquierda) + ' ' + (c.alcanza ? 'cumple' : 'no cumple') + ' ' + escapar(c.derecha) + '</li>';
                }).join('') + '</ul>';
            }

            if ((t.tabla_cocientes || []).length > 0) {
                html += '<h4 class="mt-3 text-sm font-semibold">Tabla de cocientes</h4><div class="overflow-x-auto"><table class="min-w-full text-xs"><thead><tr class="text-left uppercase text-gray-500">'
                    + '<th class="px-2 py-1">#</th><th class="px-2 py-1">Lista</th><th class="px-2 py-1">Divisor</th><th class="px-2 py-1">Fracción</th><th class="px-2 py-1">Valor</th><th class="px-2 py-1">Estado</th></tr></thead><tbody>'
                    + t.tabla_cocientes.map(function (f) {
                        return '<tr class="border-t border-gray-100"><td class="px-2 py-1">' + escapar(f.posicion) + '</td><td class="px-2 py-1">' + escapar(f.lista)
                            + '</td><td class="px-2 py-1">' + escapar(f.divisor) + '</td><td class="px-2 py-1 font-mono">' + escapar(f.fraccion)
                            + '</td><td class="px-2 py-1">' + escapar(f.valor) + '</td><td class="px-2 py-1">' + escapar(f.estado) + '</td></tr>';
                    }).join('') + '</tbody></table></div>';
            }

            if ((t.residuos || []).length > 0) {
                html += '<h4 class="mt-3 text-sm font-semibold">Residuos</h4><ul class="text-xs font-mono">' + t.residuos.map(function (x) {
                    return '<li>Lista ' + escapar(x.lista) + ': ' + escapar(x.curules_por_cociente) + ' por cociente, residuo ' + escapar(x.residuo_numerador) + '/' + escapar(x.residuo_denominador) + '</li>';
                }).join('') + '</ul>';
            }

            if ((t.desempates || []).length > 0) {
                html += '<h4 class="mt-3 text-sm font-semibold">Desempates (sorteos pendientes)</h4><ul class="text-xs">' + t.desempates.map(function (d) {
                    return '<li>' + escapar(d.tipo) + ': ' + escapar((d.listas || d.candidatos || []).join(', ')) + ' (' + escapar(d.curules_a_sortear) + ' curul)</li>';
                }).join('') + '</ul>';
            }
        } else {
            html += filaDl('Votos válidos', t.votos_validos !== undefined ? t.votos_validos : r.votos_validos) + '</dl>';
        }

        html += '<h4 class="mt-4 text-sm font-semibold">Auditoría</h4><dl>'
            + filaDl('Versión del motor', a.version_motor) + filaDl('Versión de las reglas', a.version_reglas) + filaDl('Vigencia de las reglas', a.fecha_vigencia_reglas)
            + filaDl('Hash de la entrada (SHA-256)', a.hash_entrada) + filaDl('Hash del resultado (SHA-256)', a.hash_resultado) + '</dl>';

        var reglas = a.reglas_aplicadas || {};
        var claves = Object.keys(reglas);

        if (claves.length > 0) {
            html += '<h4 class="mt-3 text-sm font-semibold">Reglas aplicadas</h4><ul class="text-xs">' + claves.map(function (k) {
                return '<li><strong>' + escapar(k) + '</strong> (' + escapar(reglas[k].estado) + '): ' + escapar(reglas[k].fundamento) + '</li>';
            }).join('') + '</ul>';
        }

        return html;
    }

    // ------------------------------------------------------------------
    // Sala de situación
    // ------------------------------------------------------------------

    /** Tarjeta de un cargo para la sala (alto contraste, tipografía grande). */
    function tarjetaSalaHtml(t) {
        var av = t.avance || {};
        var p = t.participacion || {};
        var corp = t.tipo_eleccion === 'corporacion';
        var colores = {};
        // Orden recibido del servidor: las listas por votos (el hemiciclo y la línea compacta lo respetan).
        var ordenados = (t.curules || []).slice();

        ordenados.slice().sort(function (a, b) {
            return Number(a.lista_id) - Number(b.lista_id);
        }).forEach(function (c, i) {
            colores[String(c.lista_id)] = COLORES[i % COLORES.length];
        });

        var top = (t.top || []).map(function (x, i) {
            return '<li class="flex items-baseline justify-between gap-3 text-xl"><span class="truncate">' + (i + 1) + '. ' + escapar(x.nombre)
                + '</span><span class="whitespace-nowrap font-semibold">' + fmt(x.votos) + ' <span class="text-base text-gray-300">' + pct(x.pct, 1) + '</span></span></li>';
        }).join('');

        var cuerpo = '<ol class="space-y-1">' + (top || '<li class="text-lg text-gray-400">Sin votos aún</li>') + '</ol>';

        if (corp) {
            if (t.curules && t.curules.length > 0 && t.curules_total) {
                var items = ordenados.map(function (c) {
                    return { nombre: c.nombre, color: colores[String(c.lista_id)], curules: c.curules, sorteo: c.en_sorteo };
                });

                cuerpo += hemiciclo(items, t.curules_total, 'Curules provisionales de ' + (t.cargo ? t.cargo.nombre : ''))
                    + '<p class="mt-1 flex flex-wrap items-center gap-x-3 text-base font-semibold text-gray-100" data-linea-curules>'
                    + items.map(function (it) {
                        return '<span class="flex items-center gap-1" title="' + escapar(it.nombre) + '"><span class="inline-block h-3 w-3 rounded-full" style="background-color: ' + it.color + '"></span>'
                            + escapar(abreviar(it.nombre) + ' ' + it.curules + (it.sorteo > 0 ? ' (+' + it.sorteo + ')' : '')) + '</span>';
                    }).join('<span class="text-gray-400" aria-hidden="true">·</span>') + '</p>';
            } else if (t.reparto_motivo) {
                cuerpo += '<p class="mt-2 text-sm text-gray-300">' + escapar(t.reparto_motivo) + '</p>';
            }
        } else if (t.diferencia_votos !== undefined && t.diferencia_votos !== null && (t.top || []).length > 1) {
            cuerpo += '<p class="mt-2 text-lg text-gray-200">Ventaja del primero: ' + fmt(t.diferencia_votos) + ' votos</p>';
        }

        var ambito = t.ambito && t.ambito.etiqueta
            ? '<p class="text-base font-medium text-gray-200" data-ambito-tarjeta>' + (t.ambito.propio === false ? 'Votos de ' : '') + escapar(t.ambito.etiqueta) + '</p>'
            : '';

        return '<article class="rounded-xl border-2 border-gray-600 bg-gray-900 p-5 text-white" data-cargo-sala="' + escapar(t.cargo ? t.cargo.id : '') + '">'
            + '<header class="mb-3"><h2 class="text-2xl font-bold">' + escapar(t.cargo ? t.cargo.nombre : '') + '</h2>' + ambito
            + '<p class="text-base text-gray-300">Mesas informadas ' + pct(av.porcentaje_reportadas) + ' (' + fmt(av.mesas_reportadas) + ' de ' + fmt(av.mesas_total) + ')'
            + ' · Participación ' + (p.porcentaje === null || p.porcentaje === undefined ? '—' : pct(p.porcentaje, 2)) + '</p>'
            + (t.alerta === 'blanco' ? '<p class="mt-1 rounded bg-red-700 px-2 py-1 text-base font-semibold" role="alert">Voto en blanco mayoritario</p>' : '')
            + (t.sorteo_pendiente ? '<p class="mt-1 rounded border border-amber-300 bg-amber-50 px-2 py-1 text-base font-semibold text-amber-900" role="alert">Sorteo pendiente por un empate</p>' : '')
            + '</header>' + cuerpo + '</article>';
    }

    var exportado = {
        escapar: escapar,
        fmt: fmt,
        dec: dec,
        pct: pct,
        COLORES: COLORES,
        coloresDeListas: coloresDeListas,
        fusionarListas: fusionarListas,
        tarjetasHtml: tarjetasHtml,
        uninominalHtml: uninominalHtml,
        corporacionHtml: corporacionHtml,
        tableroHtml: tableroHtml,
        hemiciclo: hemiciclo,
        posicionesHemiciclo: posicionesHemiciclo,
        abreviar: abreviar,
        lineaCurules: lineaCurules,
        trazaHtml: trazaHtml,
        tarjetaSalaHtml: tarjetaSalaHtml
    };

    raiz.TableroVista = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
