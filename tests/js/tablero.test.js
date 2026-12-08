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

    assert.equal((html.match(/<details /g) || []).length, 5);
    assert.match(html, /Lista 1 · Partido A/);
    assert.match(html, /4\.200 votos · 38,18 %/);
    assert.match(html, /Curules: 4/);
    assert.match(html, /Le faltan 1\.051 votos para la siguiente curul/);
    assert.match(html, /Margen de la última curul: 599 votos/);
    assert.match(html, /No supera el umbral/);
    assert.match(html, /Le faltan 386 votos para el umbral/);
    assert.match(html, /title="Umbral"/);
});

test('corporacion: los candidatos de voto preferente ordenados con los posibles electos marcados', () => {
    const html = Vista.corporacionHtml(concejo);
    const bloqueA = html.slice(html.indexOf('data-lista="'), html.indexOf('</details>'));

    assert.equal((bloqueA.match(/Posible electo/g) || []).length, 4);
    assert.ok(bloqueA.indexOf('Candidato A2') < bloqueA.indexOf('Candidato A3'));
    assert.match(bloqueA, /Voto solo por la agrupación \(logo\): 1\.200/);
});

test('corporacion: el supuesto juridico se informa con el nombre de la regla', () => {
    const html = Vista.corporacionHtml(concejo);

    assert.match(html, /Supuestos jurídicos pendientes/);
    assert.match(html, /umbral_dos_curules/);
    assert.match(html, /docs\/MOTOR-ELECTORAL\.md/);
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
