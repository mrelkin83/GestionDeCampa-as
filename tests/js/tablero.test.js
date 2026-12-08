/**
 * Vista del tablero del Dia D y de la sala (assets/js/tablero-vista.js) y selector de territorio
 * (assets/js/tablero-territorio.js). Funciones puras: se prueban con instantaneas reales de la API
 * (tests/fixtures/tablero/*.json, generadas por el escenario de tests/TableroTest.php).
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const Vista = require('../../assets/js/tablero-vista.js');
const Territorio = require('../../assets/js/tablero-territorio.js');

const cargar = (nombre) => JSON.parse(fs.readFileSync(path.join(__dirname, '../fixtures/tablero', nombre + '.json'), 'utf8'));
const concejo = cargar('concejo');
const alcaldia = cargar('alcaldia');

test('fmt y dec: miles con punto y decimales con coma', () => {
    assert.equal(Vista.fmt(11420), '11.420');
    assert.equal(Vista.fmt(0), '0');
    assert.equal(Vista.fmt(null), '—');
    assert.equal(Vista.dec(76.13, 2), '76,13');
    assert.equal(Vista.pct(5.5556, 2), '5,56 %');
});

test('escapar neutraliza HTML', () => {
    assert.equal(Vista.escapar('<b>"&\'</b>'), '&lt;b&gt;&quot;&amp;&#39;&lt;/b&gt;');
    assert.equal(Vista.escapar(null), '');
});

test('tarjetas: aviso provisional, avance, participacion y totales', () => {
    const html = Vista.tarjetasHtml(concejo);

    assert.match(html, /Preconteo: resultado provisional, no oficial/);
    assert.match(html, /Mesas informadas/);
    assert.match(html, /100,0 %/);
    assert.match(html, /76,13 %/);
    assert.match(html, /11\.000/);
    assert.match(html, /750 · 300 · 120/);
});

test('corporacion: metodo, cociente, umbral y cifra repartidora', () => {
    const html = Vista.corporacionHtml(concejo);

    assert.match(html, /Cifra repartidora/);
    assert.match(html, /1\.571,43/);
    assert.match(html, /785,71/);
    assert.match(html, /1\.050,00/);
});

test('corporacion: una lista por votos con curules, umbral y votos para la siguiente curul', () => {
    const html = Vista.corporacionHtml(concejo);

    assert.equal((html.match(/<details [^>]*data-lista=/g) || []).length, 5);
    assert.match(html, /Lista 1 · Partido A/);
    assert.match(html, /4\.200 votos · 38,18 %/);
    assert.match(html, /Curules: 4/);
    assert.match(html, /Le faltan 1\.051 votos para la siguiente curul/);
    assert.match(html, /Margen de la última curul: 599 votos/);
    assert.match(html, /No alcanza el umbral<\/strong> · le faltan 386 votos/);
    assert.match(html, /title="Umbral"/);
});

test('corporacion: los candidatos de voto preferente ordenados con los posibles electos marcados', () => {
    const html = Vista.corporacionHtml(concejo);
    const inicio = html.indexOf('data-lista="');
    const bloqueA = html.slice(inicio, html.indexOf('</details>', inicio));

    assert.equal((bloqueA.match(/Posible electo/g) || []).length, 4);
    assert.ok(bloqueA.indexOf('Candidato A2') < bloqueA.indexOf('Candidato A3'));
    assert.match(bloqueA, /Voto solo por la agrupación \(logo\): 1\.200/);
});

test('corporacion: los supuestos van plegados, en lenguaje claro y solo los que intervinieron', () => {
    const html = Vista.corporacionHtml(concejo);

    assert.match(html, /<details [^>]*data-supuestos/);
    assert.match(html, /Supuestos jurídicos pendientes de confirmar · ver supuestos \(1\)/);
    assert.match(html, /Umbral: se da por alcanzado con igual o más votos que el umbral/);
    assert.match(html, /docs\/MOTOR-ELECTORAL\.md/);
    // Nada de claves técnicas ni reglas que no aplican (la de 2 curules en un concejo de 7).
    assert.doesNotMatch(html, /umbral_general|umbral_dos_curules|curul_segundo_base|literal_pendiente/);
    assert.doesNotMatch(html, /2 curules/);
});

test('corporacion sin supuestos: no se pinta el bloque', () => {
    const snap = JSON.parse(JSON.stringify(concejo));

    snap.supuestos = [];

    assert.doesNotMatch(Vista.corporacionHtml(snap), /data-supuestos/);
});

test('umbral: texto natural y sin doble escape', () => {
    const html = Vista.corporacionHtml(concejo);

    assert.match(html, /50 % del cociente · se alcanza con igual o más votos/);
    assert.doesNotMatch(html, /&amp;gt;|&amp;lt;|&amp;amp;|&gt;=/);

    const snap = JSON.parse(JSON.stringify(concejo));

    snap.reparto.umbral_comparacion = '>';

    const estricto = Vista.corporacionHtml(snap);

    assert.match(estricto, /50 % del cociente · debe superarse/);
    assert.doesNotMatch(estricto, /&amp;gt;|&gt;/);
});

test('sin doble escape en ninguna tarjeta ni lista: un nombre con & se escapa una sola vez', () => {
    const snap = JSON.parse(JSON.stringify(concejo));

    snap.listas[0].nombre = 'Ana & Pedro';
    snap.reparto.listas[0].nombre = 'Ana & Pedro';

    const html = Vista.tableroHtml(snap);

    assert.match(html, /Ana &amp; Pedro/);
    assert.doesNotMatch(html, /&amp;amp;/);
    assert.doesNotMatch(Vista.tarjetaSalaHtml({
        cargo: { id: 1, nombre: 'A & B' }, tipo_eleccion: 'corporacion', ambito: { etiqueta: 'Municipio de A & B', propio: true }, avance: {}, participacion: {},
        top: [], curules_total: 3, curules: [{ lista_id: 1, nombre: 'Ana & Pedro', curules: 3, en_sorteo: 0 }],
    }), /&amp;amp;/);
});

test('lista: margen 0 se dice en el limite, sin margen y bajo el umbral se explica cuanto falta', () => {
    const snap = JSON.parse(JSON.stringify(concejo));

    snap.reparto.listas[0].margen_ultima_curul = 0;

    const html = Vista.corporacionHtml(snap);

    assert.match(html, /Última curul en el límite: sin margen de votos/);
    assert.doesNotMatch(html, /Margen de la última curul: 0 votos/);
    assert.match(html, /No alcanza el umbral/);
});

test('corporacion en un puesto: no hay reparto, solo votos por lista y el motivo', () => {
    const html = Vista.corporacionHtml(cargar('concejo-puesto'));

    assert.match(html, /circunscripcion completa/);
    assert.doesNotMatch(html, /Cociente electoral/);
    assert.match(html, /<details /);
});

test('corporacion: sorteos pendientes y repeticion por voto en blanco como avisos', () => {
    const snap = JSON.parse(JSON.stringify(concejo));

    snap.reparto.sorteos = [{ tipo: 'candidatos_en_lista', lista: 1, candidatos: [1, 2], curules_a_sortear: 1 }];
    snap.reparto.repeticion_blanco = true;

    const html = Vista.corporacionHtml(snap);

    assert.match(html, /Sorteo pendiente entre candidatos de una misma lista/);
    assert.match(html, /se repetiría la elección/);
});

test('corporacion sin listas: pide configurarlas', () => {
    const html = Vista.corporacionHtml({ tipo_eleccion: 'corporacion', listas: [], reparto: null, reparto_motivo: 'Configure las listas del cargo.' });

    assert.match(html, /Configure las listas/);
});

test('texto de listas y candidatos se escapa en la corporacion', () => {
    const snap = JSON.parse(JSON.stringify(concejo));
    const malo = '<img src=x onerror=alert(1)>';

    snap.listas[0].nombre = malo;
    snap.listas[0].candidatos[0].nombre = malo;
    snap.reparto.listas[0].nombre = malo;
    snap.scope_nombre = malo;

    const html = Vista.tableroHtml(snap);

    assert.ok(!/<img/i.test(html));
    assert.match(html, /&lt;img src=x onerror=alert\(1\)&gt;/);
});

test('uninominal: ganador provisional, diferencia en votos y puntos, y barras', () => {
    const html = Vista.uninominalHtml(alcaldia);

    assert.match(html, /Ganador provisional/);
    assert.match(html, /Candidato a/);
    assert.match(html, /ventaja de 500 votos \(5,56 puntos\) sobre Candidato b/);
    assert.match(html, /width: 100%/);
    assert.match(html, /Voto en blanco: 500/);
});

test('uninominal: segunda vuelta de Bogota y blanco mayoritario', () => {
    const snap = JSON.parse(JSON.stringify(alcaldia));

    snap.resultado.segunda_vuelta = true;
    snap.resultado.finalistas = [snap.resultado.candidatos[0].id, snap.resultado.candidatos[1].id];

    assert.match(Vista.uninominalHtml(snap), /segunda vuelta entre Candidato a y Candidato b/);

    snap.resultado.segunda_vuelta = false;
    snap.resultado.repeticion_blanco = true;

    assert.match(Vista.uninominalHtml(snap), /se repetiría/);
});

test('hemiciclo: SVG accesible con un punto por curul y color por lista', () => {
    const svg = Vista.hemiciclo([
        { nombre: 'Uno', color: '#1d4ed8', curules: 4, sorteo: 0 },
        { nombre: 'Dos', color: '#dc2626', curules: 2, sorteo: 1 },
    ], 8, 'Concejo');

    assert.match(svg, /^<svg /);
    assert.match(svg, /role="img"/);
    assert.match(svg, /<title>Concejo<\/title>/);
    assert.match(svg, /Uno: 4; Dos: 2 \(\+1 en sorteo\)/);
    assert.equal((svg.match(/<circle /g) || []).length, 8);
    assert.equal((svg.match(/fill="#1d4ed8"/g) || []).length, 4);
    assert.equal(Vista.hemiciclo([], 0, 'x'), '');
});

test('hemiciclo: los puestos sin asignar quedan en gris', () => {
    const svg = Vista.hemiciclo([{ nombre: 'Uno', color: '#1d4ed8', curules: 1 }], 5, 'x');

    assert.equal((svg.match(/fill="#1d4ed8"/g) || []).length, 1);
    assert.equal((svg.match(/fill="#d1d5db"/g) || []).length, 4);
});

test('hemiciclo: el nombre del partido no rompe el SVG', () => {
    const svg = Vista.hemiciclo([{ nombre: '"><script>x</script>', color: '#1d4ed8', curules: 1 }], 1, 'T');

    assert.ok(!/<script/.test(svg));
});

test('traza: V, cociente exacto, umbral, tabla de cocientes, cifra y auditoria', () => {
    const html = Vista.trazaHtml(cargar('concejo-detalle'));

    assert.match(html, /Cociente exacto/);
    assert.match(html, /11000 \/ 7 = 1571\.4286/);
    assert.match(html, /Umbral exacto/);
    assert.match(html, /Tabla de cocientes/);
    assert.match(html, /Cifra repartidora/);
    assert.match(html, /Auditoría/);
    assert.match(html, /MOTOR-ELECTORAL/);
    assert.match(html, /[0-9a-f]{64}/);
});

test('traza: sin detalle avisa que no hay traza', () => {
    assert.match(Vista.trazaHtml(concejo), /No hay traza/);
});

test('sala: tarjeta de una corporacion con curules y de una alcaldia', () => {
    const corp = Vista.tarjetaSalaHtml({
        cargo: { id: 2, nombre: 'Concejo <b>' }, tipo_eleccion: 'corporacion',
        avance: { porcentaje_reportadas: 80, mesas_reportadas: 4, mesas_total: 5 }, participacion: { porcentaje: 55.5 },
        top: [{ nombre: 'Partido A', votos: 4200, pct: 38.2 }], curules_total: 7,
        curules: [{ lista_id: 1, nombre: 'Partido A', curules: 4, en_sorteo: 0 }, { lista_id: 2, nombre: 'Partido B', curules: 3, en_sorteo: 1 }],
    });

    assert.match(corp, /Concejo &lt;b&gt;/);
    assert.match(corp, /<svg /);
    assert.match(corp, /Partido B 3 \(\+1\)/);
    assert.match(corp, /data-linea-curules/);
    assert.match(corp, /Participación 55,50 %/);

    const alc = Vista.tarjetaSalaHtml({
        cargo: { id: 1, nombre: 'Alcaldia' }, tipo_eleccion: 'uninominal', avance: {}, participacion: {},
        top: [{ nombre: 'A', votos: 10, pct: 50 }, { nombre: 'B', votos: 5, pct: 25 }], diferencia_votos: 5, alerta: 'blanco',
    });

    assert.match(alc, /Ventaja del primero: 5 votos/);
    assert.match(alc, /Voto en blanco mayoritario/);
});

test('territorio: padre de cada nivel (el puesto cuelga de la comuna o, sin ella, del municipio)', () => {
    assert.equal(Territorio.padreDe('departamento', {}), null);
    assert.deepEqual(Territorio.padreDe('municipio', { departamento: 5 }), { id: 5, tipo: 'departamento' });
    assert.deepEqual(Territorio.padreDe('puesto', { municipio: 7 }), { id: 7, tipo: 'municipio' });
    assert.deepEqual(Territorio.padreDe('puesto', { municipio: 7, comuna: 3 }), { id: 3, tipo: 'comuna' });
    assert.equal(Territorio.padreDe('mesa', {}), null);
});

test('territorio: URL de opciones escapada y ambito del nivel mas profundo', () => {
    assert.equal(Territorio.urlOpciones('puesto', { id: 3, tipo: 'comuna' }, 9), '/dia-d/territorio?nivel=puesto&padre=3&padre_tipo=comuna&cargo=9');
    assert.equal(Territorio.urlOpciones('departamento', null, ''), '/dia-d/territorio?nivel=departamento');
    assert.deepEqual(Territorio.ambitoSeleccionado({ departamento: '1', municipio: '2', comuna: '', puesto: '', mesa: '' }), { ambito: 'MUNICIPIO', id: 2 });
    assert.deepEqual(Territorio.ambitoSeleccionado({ departamento: '1', comuna: '4' }), { ambito: 'COMUNA', id: 4 });
    assert.deepEqual(Territorio.ambitoSeleccionado({ mesa: '8', puesto: '7' }), { ambito: 'MESA', id: 8 });
    assert.equal(Territorio.ambitoSeleccionado({}), null);
});

// ---------------------------------------------------------------------
// Hemiciclo (posiciones puras) y textos de la sala
// ---------------------------------------------------------------------

/** Reparto de prueba: n escaños repartidos en `partes` partidos lo más parejo posible (el primero se lleva el resto). */
function repartoDe(n, partes) {
    const items = [];
    let queda = n;

    for (let i = 0; i < partes; i += 1) {
        const c = i === partes - 1 ? queda : Math.ceil(queda / (partes - i));

        items.push({ nombre: 'P' + i, color: Vista.COLORES[i], curules: c, sorteo: 0 });
        queda -= c;
    }

    return items;
}

for (const n of [1, 5, 7, 11, 13, 15, 21, 45]) {
    test('hemiciclo ' + n + ': la suma de escaños es N, hay simetría y cada partido ocupa un sector contiguo', () => {
        const items = repartoDe(n, Math.min(4, n));
        const puntos = Vista.posicionesHemiciclo(n, items);

        assert.equal(puntos.length, n);
        assert.equal(puntos.filter((p) => p.lista !== null).length, n);

        for (let i = 0; i < items.length; i += 1) {
            assert.equal(puntos.filter((p) => p.lista === i).length, items[i].curules, 'escaños del partido ' + i);
        }

        // Simetría: cada posición tiene su espejo respecto del eje vertical (x = 200).
        for (const p of puntos) {
            assert.ok(puntos.some((q) => Math.abs(q.x - (400 - p.x)) < 1e-6 && Math.abs(q.y - p.y) < 1e-6), 'sin espejo para ' + p.x + ',' + p.y);
        }

        // Contigüidad angular: ningún escaño de otro partido cae estrictamente dentro del rango angular de un partido.
        for (let i = 0; i < items.length; i += 1) {
            const propios = puntos.filter((p) => p.lista === i).map((p) => p.a);
            const min = Math.min(...propios);
            const max = Math.max(...propios);

            for (const q of puntos.filter((x) => x.lista !== i)) {
                assert.ok(!(q.a > min + 1e-9 && q.a < max - 1e-9), 'el partido ' + i + ' no es contiguo');
            }
        }

        // El orden de asignación es de izquierda a derecha (ángulo decreciente) y los partidos van en el orden recibido.
        for (let k = 1; k < puntos.length; k += 1) {
            assert.ok(puntos[k - 1].a >= puntos[k].a - 1e-9);
            assert.ok(puntos[k - 1].lista <= puntos[k].lista);
        }
    });
}

test('hemiciclo: filas según el total y sin escaños fuera del semicírculo', () => {
    const filas = (n) => new Set(Vista.posicionesHemiciclo(n, []).map((p) => p.fila)).size;

    assert.equal(filas(15), 1);
    assert.equal(filas(21), 2);
    assert.equal(filas(35), 2);
    assert.equal(filas(45), 3);

    for (const p of Vista.posicionesHemiciclo(45, [])) {
        assert.ok(p.y <= 190 + 1e-6 && p.x >= 0 && p.x <= 400);
    }
});

test('hemiciclo: sin curules asignadas, curules en sorteo y exceso de partidos', () => {
    const puntos = Vista.posicionesHemiciclo(7, [{ curules: 3, sorteo: 1 }, { curules: 1 }]);

    assert.equal(puntos.filter((p) => p.sorteo).length, 1);
    assert.equal(puntos.filter((p) => p.lista === null).length, 2);
    assert.deepEqual(Vista.posicionesHemiciclo(0, [{ curules: 3 }]), []);
    // Más curules asignadas que escaños: se recorta, nunca se agregan puestos.
    assert.equal(Vista.posicionesHemiciclo(3, [{ curules: 5 }]).length, 3);
});

test('hemiciclo: el SVG dibuja las curules en sorteo con borde punteado y sin relleno, y describe el reparto', () => {
    const svg = Vista.hemiciclo([
        { nombre: 'Uno', color: '#1d4ed8', curules: 3, sorteo: 0 },
        { nombre: 'Dos', color: '#dc2626', curules: 2, sorteo: 1 },
    ], 7, 'Concejo de prueba');

    assert.equal((svg.match(/<circle /g) || []).length, 7);
    assert.equal((svg.match(/stroke-dasharray="3 2"/g) || []).length, 1);
    assert.match(svg, /fill="none" stroke="#dc2626"/);
    assert.match(svg, /aria-label="Concejo de prueba\. 7 curules\. Uno: 3; Dos: 2 \(\+1 en sorteo\)\."/);
    assert.match(svg, /<desc>/);
});

test('abreviar y linea compacta de curules', () => {
    assert.equal(Vista.abreviar('Partido A'), 'Partido A');
    assert.equal(Vista.abreviar('Partido Liberal Colombiano'), 'PLC');
    assert.equal(Vista.abreviar('Alianza Verde y de la Esperanza Ciudadana'), 'AVEC');
    assert.equal(Vista.abreviar('Independientes_por_Arauca'), 'Independi…');
    assert.equal(Vista.abreviar(null), '');
    assert.equal(Vista.lineaCurules([
        { nombre: 'Partido Liberal Colombiano', curules: 4, sorteo: 0 },
        { nombre: 'Alianza Verde', curules: 3, sorteo: 1 },
        { nombre: 'Sin curules', curules: 0, sorteo: 0 },
    ]), 'PLC 4 · AV 3 (+1)');
});

test('sala: la tarjeta indica el ambito propio, la linea de curules y los avisos de sorteo y blanco', () => {
    const html = Vista.tarjetaSalaHtml({
        cargo: { id: 2, nombre: 'Concejo de Arauca' }, tipo_eleccion: 'corporacion',
        ambito: { scope: 'MUNICIPIO', nombre: 'Arauca', etiqueta: 'Municipio de Arauca', propio: true },
        avance: { porcentaje_reportadas: 80, mesas_reportadas: 4, mesas_total: 5 }, participacion: { porcentaje: 55.5 },
        top: [{ nombre: 'Partido Liberal Colombiano', votos: 4200, pct: 38.2 }], curules_total: 11, alerta: 'blanco', sorteo_pendiente: true,
        curules: [
            { lista_id: 1, nombre: 'Partido Liberal Colombiano', curules: 4, en_sorteo: 0 },
            { lista_id: 2, nombre: 'Alianza Verde', curules: 3, en_sorteo: 1 },
        ],
    });

    assert.match(html, /data-ambito-tarjeta>Municipio de Arauca</);
    assert.match(html, /PLC 4/);
    assert.match(html, />AV 3 \(\+1\)</);
    assert.match(html, /Sorteo pendiente/);
    assert.match(html, /Voto en blanco mayoritario/);
    assert.equal((html.match(/<circle /g) || []).length, 11);

    const ajeno = Vista.tarjetaSalaHtml({
        cargo: { id: 2, nombre: 'Concejo de Arauca' }, tipo_eleccion: 'corporacion',
        ambito: { etiqueta: 'Puesto Colegio', propio: false }, avance: {}, participacion: {}, top: [],
        reparto_motivo: 'El reparto se calcula sobre la circunscripcion completa del cargo.', curules: [],
    });

    assert.match(ajeno, /Votos de Puesto Colegio/);
    assert.match(ajeno, /circunscripcion completa/);
});
