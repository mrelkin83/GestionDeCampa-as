/**
 * Vista del tablero y del marcador de movilizacion (assets/js/movilizacion-vista.js). Funciones puras.
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Vista = require('../../assets/js/movilizacion-vista.js');

const resumen = {
    totales: { universo: 19, votaron: 9, faltan: 10, avance_pct: 47.4, transporte_pendiente: 8, transporte_total: 9 },
    por_puesto: [
        { puesto_id: 2, nombre: 'Escuela <Santander>', universo: 5, votaron: 0, faltan: 5, avance_pct: 0, transporte_pendiente: 4, cupos: 3, deficit: 1 },
    ],
    por_lider: [{ lider_id: 0, lider: 'Sin lider asignado', universo: 3, votaron: 1, faltan: 2, avance_pct: 33.3, transporte_pendiente: 1 }],
    rutas: { planeada: 1, en_curso: 1, finalizada: 0, cancelada: 0, total: 2 },
    transporte: { cupos_ofrecidos: 13, demanda_pendiente: 8, deficit: 1, viajes: 2, pasajeros_movidos: 8 },
};

test('fmt y pct: miles con punto y decimales con coma', () => {
    assert.equal(Vista.fmt(11420), '11.420');
    assert.equal(Vista.fmt(null), '—');
    assert.equal(Vista.pct(47.4), '47,4 %');
});

test('escapar neutraliza HTML', () => {
    assert.equal(Vista.escapar('<b>"&\'</b>'), '&lt;b&gt;&quot;&amp;&#39;&lt;/b&gt;');
    assert.equal(Vista.escapar(null), '');
});

test('claseAncho devuelve clases Tailwind literales por doceavos', () => {
    assert.equal(Vista.claseAncho(0), 'w-0');
    assert.equal(Vista.claseAncho(50), 'w-6/12');
    assert.equal(Vista.claseAncho(100), 'w-full');
    assert.equal(Vista.claseAncho(250), 'w-full');
});

test('tableroHtml muestra cifras y escapa nombres de puestos', () => {
    const html = Vista.tableroHtml(resumen);
    assert.ok(html.includes('47,4'));
    assert.ok(html.includes('Escuela &lt;Santander&gt;'));
    assert.ok(!html.includes('<Santander>'));
    assert.ok(html.includes('Sin lider asignado'));
});

test('votanteHtml no muestra telefono sin autorizacion y escapa el nombre', () => {
    const html = Vista.votanteHtml({
        id: 5, documento: '1', tipo_documento: 'CC', nombre: '<x>', telefono: null,
        contacto_permitido: false, ya_voto: false, necesita_transporte: true,
    });
    assert.ok(html.includes('&lt;x&gt;'));
    assert.ok(html.includes('Sin autorizacion de contacto'));
    assert.ok(!html.includes('href="tel:'));
});

test('votanteHtml muestra el telefono con autorizacion', () => {
    const html = Vista.votanteHtml({
        id: 6, documento: '2', tipo_documento: 'CC', nombre: 'Ana', telefono: '3001110001',
        contacto_permitido: true, ya_voto: true, necesita_transporte: false,
    });
    assert.ok(html.includes('3001110001'));
});
