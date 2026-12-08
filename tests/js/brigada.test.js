/**
 * Logica pura de "Mi brigada" (assets/js/brigada-vista.js): validacion, cuerpo de la peticion con privacidad,
 * deteccion de exito real, mensajes de error y escape de HTML.
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Vista = require('../../assets/js/brigada-vista.js');

const base = { direccion: ' Calle 5 # 3-21 ', resultado: 'ausente', observaciones: '  Nadie abrió ' };

test('validar: pide direccion y resultado', () => {
    assert.deepEqual(Vista.validar({ direccion: '  ', resultado: '' }), ['Escribe la dirección de la casa.', 'Elige qué pasó en la visita.']);
    assert.deepEqual(Vista.validar(base), []);
});

test('validar: con autorizacion de una persona contactada exige documento y nombres', () => {
    const v = { direccion: 'Calle 1', resultado: 'contactado', autoriza_datos: true };

    assert.equal(Vista.validar(v).length, 3);
    assert.deepEqual(Vista.validar({ ...v, documento: '123', primer_nombre: 'Ana', primer_apellido: 'Pérez' }), []);
    // Sin autorizacion no se exige nada de la persona: solo cuenta la visita.
    assert.deepEqual(Vista.validar({ direccion: 'Calle 1', resultado: 'contactado', autoriza_datos: false }), []);
});

test('armarPayload: sin autorizacion NO viaja ningun dato personal', () => {
    const p = Vista.armarPayload({
        ...base, resultado: 'contactado', autoriza_datos: false, documento: '123', primer_nombre: 'Ana',
        primer_apellido: 'Pérez', celular: '300', autoriza_comunicaciones: true, autoriza_sensibles: true, intencion_voto: 'a_favor',
    }, 'v1', null);

    assert.deepEqual(Object.keys(p).sort(), ['cliente_uid', 'direccion', 'observaciones', 'resultado']);
    assert.equal(p.direccion, 'Calle 5 # 3-21');
    assert.equal(p.observaciones, 'Nadie abrió');
});

test('armarPayload: un resultado distinto de contactado descarta los datos aunque la casilla este marcada', () => {
    const p = Vista.armarPayload({ ...base, resultado: 'ausente', autoriza_datos: true, documento: '123', primer_nombre: 'Ana' }, 'v1', null);

    assert.equal(p.documento, undefined);
    assert.equal(p.autoriza_datos, undefined);
});

test('armarPayload: con autorizacion viajan los datos, y la intencion solo con dato sensible autorizado', () => {
    const v = {
        direccion: 'Calle 1', resultado: 'contactado', autoriza_datos: true, tipo_documento: 'CC', documento: ' 123 ',
        primer_nombre: 'Ana', primer_apellido: 'Pérez', celular: '', intencion_voto: 'a_favor',
    };
    const sin = Vista.armarPayload(v, 'v1', null);

    assert.equal(sin.autoriza_datos, true);
    assert.equal(sin.documento, '123');
    assert.equal(sin.celular, undefined);
    assert.equal(sin.intencion_voto, undefined);
    assert.equal(sin.autoriza_sensibles, undefined);

    const con = Vista.armarPayload({ ...v, autoriza_sensibles: true, autoriza_comunicaciones: true }, 'v1', null);

    assert.equal(con.intencion_voto, 'a_favor');
    assert.equal(con.autoriza_sensibles, true);
    assert.equal(con.autoriza_comunicaciones, true);

    const indefinida = Vista.armarPayload({ ...v, autoriza_sensibles: true, intencion_voto: 'sin_definir' }, 'v1', null);

    assert.equal(indefinida.intencion_voto, undefined);
});

test('armarPayload: la ubicacion es opcional y solo viaja si es valida', () => {
    assert.equal(Vista.armarPayload(base, 'v1', null).lat, undefined);
    assert.equal(Vista.armarPayload(base, 'v1', { lat: NaN, lng: 1 }).lat, undefined);

    const p = Vista.armarPayload(base, 'v1', { lat: 7.08, lng: -70.76 });

    assert.equal(p.lat, 7.08);
    assert.equal(p.lng, -70.76);
});

test('uid: cabe en 40 caracteres y solo trae caracteres permitidos', () => {
    const a = Vista.uid();
    const b = Vista.uid();

    assert.match(a, /^[A-Za-z0-9_-]{10,40}$/);
    assert.notEqual(a, b);
});

test('esExito: una redireccion al login con HTML y estado 200 NO es exito', () => {
    assert.equal(Vista.esExito(201, { success: true }, false), true);
    assert.equal(Vista.esExito(200, { success: true }, true), false);
    assert.equal(Vista.esExito(200, {}, false), false);
    assert.equal(Vista.esExito(422, { success: false }, false), false);
});

test('mensajeError: cada fallo tiene un mensaje claro', () => {
    assert.match(Vista.mensajeError(0), /No hay conexión/);
    assert.match(Vista.mensajeError(419), /sesión venció/);
    assert.match(Vista.mensajeError(403), /permiso/);
    assert.match(Vista.mensajeError(404), /no es de tu brigada/);
    assert.match(Vista.mensajeError(429), /muy rápido/);
    assert.equal(Vista.mensajeError(422, { message: 'Falta el documento.' }), 'Falta el documento.');
    assert.match(Vista.mensajeError(500), /error 500/);
});

test('recienteHtml escapa el contenido que viene de datos', () => {
    const html = Vista.recienteHtml({ direccion: '<img src=x onerror=alert(1)>', resultado: 'ausente', hora: '10:30' }, { ausente: 'Ausente' });

    assert.ok(!html.includes('<img'));
    assert.ok(html.includes('&lt;img'));
    assert.ok(html.includes('Ausente · 10:30'));
});
