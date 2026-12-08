/**
 * Formulario del acta agrupado por listas (assets/js/testigos-listas.js).
 * Se corren con: npm run test:js  (node:test, sin dependencias).
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Listas = require('../../assets/js/testigos-listas.js');

const listas = [
    { id: 1, numero: '1', nombre: 'Partido Uno', tipo: 'preferente' },
    { id: 2, numero: '2', nombre: 'Movimiento Dos', tipo: 'cerrada' },
];

const candidatos = [
    { id: 10, lista_id: 1, tipo: 'agrupacion', nombre: 'Votos solo por la agrupación (logo)', numero_tarjeton: null, orden_inscripcion: 0 },
    { id: 12, lista_id: 1, tipo: 'candidato', nombre: 'Beto', numero_tarjeton: '2', orden_inscripcion: 2 },
    { id: 11, lista_id: 1, tipo: 'candidato', nombre: 'Ana', numero_tarjeton: '1', orden_inscripcion: 1 },
    { id: 20, lista_id: 2, tipo: 'agrupacion', nombre: 'Votos solo por la agrupación (logo)', numero_tarjeton: null, orden_inscripcion: 0 },
    { id: 21, lista_id: 2, tipo: 'candidato', nombre: 'Carla', numero_tarjeton: '1', orden_inscripcion: 1 },
];

test('agrupar: sin listas devuelve null (formulario plano como siempre)', () => {
    assert.equal(Listas.agrupar(candidatos, []), null);
    assert.equal(Listas.agrupar(candidatos, undefined), null);
    assert.equal(Listas.formularioHtml(candidatos, []), '');
});

test('agrupar: un grupo por lista con su agrupacion y candidatos por orden de inscripcion', () => {
    const a = Listas.agrupar(candidatos, listas);

    assert.equal(a.grupos.length, 2);
    assert.equal(a.grupos[0].agrupacion.id, 10);
    assert.deepEqual(a.grupos[0].candidatos.map((c) => c.id), [11, 12]);
    assert.deepEqual(a.sueltos, []);
});

test('agrupar: un candidato sin lista queda suelto', () => {
    const a = Listas.agrupar(candidatos.concat([{ id: 99, lista_id: null, tipo: 'candidato', nombre: 'Suelto' }]), listas);

    assert.deepEqual(a.sueltos.map((c) => c.id), [99]);
});

test('subtotal: suma lo digitado e ignora lo invalido o negativo', () => {
    assert.equal(Listas.subtotal(['10', 5, '', 'abc', -3, '2.9']), 17);
    assert.equal(Listas.subtotal([]), 0);
    assert.equal(Listas.subtotal(undefined), 0);
});

test('formularioHtml: encabezado, fila de agrupacion, candidatos y total de la lista preferente', () => {
    const html = Listas.formularioHtml(candidatos, listas);

    assert.match(html, /Lista 1 &middot; Partido Uno/);
    assert.match(html, /voto preferente/);
    assert.match(html, /Votos solo por la agrupaci&oacute;n \(logo\)/);
    assert.match(html, /data-candidato="10"/);
    assert.match(html, /data-candidato="11"/);
    assert.match(html, /1\. Ana/);
    assert.match(html, /Total lista/);
    assert.match(html, /inputmode="numeric"/);
});

test('formularioHtml: la lista cerrada solo trae la fila de agrupacion', () => {
    const html = Listas.formularioHtml(candidatos, listas);
    const cerrada = html.slice(html.indexOf('data-lista-id="2"'));

    assert.match(cerrada, /lista cerrada/);
    assert.match(cerrada, /data-candidato="20"/);
    assert.doesNotMatch(cerrada, /data-candidato="21"/);
});

test('formularioHtml: cada input conserva data-candidato (el payload no cambia)', () => {
    const html = Listas.formularioHtml(candidatos, listas);
    const ids = [...html.matchAll(/data-candidato="(\d+)"/g)].map((m) => Number(m[1]));

    assert.deepEqual(ids, [10, 11, 12, 20]);
});

test('formularioHtml: escapa nombres de lista y de candidato (sin XSS)', () => {
    const malo = '"><img src=x onerror=alert(1)><script>alert(2)</script>';
    const html = Listas.formularioHtml(
        [{ id: 5, lista_id: 7, tipo: 'candidato', nombre: malo, numero_tarjeton: malo, orden_inscripcion: 1 }],
        [{ id: 7, numero: malo, nombre: malo, tipo: 'preferente' }]
    );

    assert.ok(!/<img|<script/i.test(html), html);
    assert.match(html, /&lt;script&gt;/);
});

test('recalcular: pone el Total lista de cada bloque a partir de los inputs', () => {
    const campo = (valor) => ({ value: valor });
    const salida = { textContent: '' };
    const bloque = {
        querySelectorAll: () => [campo('3'), campo('4'), campo('')],
        querySelector: () => salida,
    };
    const contenedor = { querySelectorAll: () => [bloque] };

    Listas.recalcular(contenedor);

    assert.equal(salida.textContent, '7');
});
