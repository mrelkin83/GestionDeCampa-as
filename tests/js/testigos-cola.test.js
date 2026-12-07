/**
 * Pruebas de las funciones puras del modulo de cola de la PWA de testigos.
 * Se corren con: npm run test:js  (node:test, sin dependencias).
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Cola = require('../../assets/js/testigos-cola.js');

const UUID_V4 = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

test('uuid: usa crypto.randomUUID si existe', () => {
    const resultado = Cola.generarUuid({ randomUUID: () => 'fijo' });

    assert.equal(resultado, 'fijo');
});

test('uuid: con getRandomValues produce un v4 valido', () => {
    const cripto = {
        getRandomValues(arreglo) {
            arreglo.fill(255);

            return arreglo;
        },
    };

    assert.match(Cola.generarUuid(cripto), UUID_V4);
});

test('uuid: el ultimo recurso (Math.random) tambien es v4 y distinto cada vez', () => {
    const a = Cola.generarUuid(null);
    const b = Cola.generarUuid(null);

    assert.match(a, UUID_V4);
    assert.match(b, UUID_V4);
    assert.notEqual(a, b);
});

test('backoff: 30 s, 1, 2, 5 y 10 min, con techo en 10 min', () => {
    const esperado = [30, 60, 120, 300, 600, 600, 600];

    assert.deepEqual([1, 2, 3, 4, 5, 6, 20].map(Cola.esperaSegundos), esperado);
    assert.equal(Cola.esperaSegundos(0), 30);
    assert.equal(Cola.esperaSegundos(undefined), 30);
});

test('respuestas: 201 es exito', () => {
    const r = Cola.clasificarRespuesta('acta', 201, { duplicada: false });

    assert.equal(r.accion, 'exito');
    assert.equal(r.duplicada, false);
});

test('respuestas: 200 duplicada es exito y se quita de la cola', () => {
    const r = Cola.clasificarRespuesta('acta', 200, { duplicada: true });

    assert.equal(r.accion, 'exito');
    assert.equal(r.duplicada, true);
});

test('respuestas: 409 y 403 son definitivas con su motivo', () => {
    const conflicto = Cola.clasificarRespuesta('acta', 409, { message: 'Otro usuario' });
    const prohibido = Cola.clasificarRespuesta('acta', 403, {});

    assert.equal(conflicto.accion, 'definitivo');
    assert.equal(conflicto.motivo, 'Otro usuario');
    assert.equal(prohibido.accion, 'definitivo');
    assert.ok(prohibido.motivo.length > 0);
});

test('respuestas: 422 es definitiva en un acta y se descarta en una llegada', () => {
    assert.equal(Cola.clasificarRespuesta('acta', 422, { message: 'Datos' }).accion, 'definitivo');
    assert.equal(Cola.clasificarRespuesta('llegada', 422, {}).accion, 'descartar');
});

test('respuestas: 401 detiene el envio y los fallos pasajeros se reintentan', () => {
    assert.equal(Cola.clasificarRespuesta('acta', 401, {}).accion, 'sesion');
    assert.equal(Cola.clasificarRespuesta('acta', 500, {}).accion, 'reintentar');
    assert.equal(Cola.clasificarRespuesta('acta', 503, {}).accion, 'reintentar');
    assert.equal(Cola.clasificarRespuesta('acta', 429, {}).accion, 'reintentar');
    assert.equal(Cola.clasificarRespuesta('acta', 408, {}).accion, 'reintentar');
    assert.equal(Cola.clasificarRespuesta('acta', 413, {}).accion, 'definitivo');
});

test('respuestas: tolera un cuerpo vacio o invalido', () => {
    assert.equal(Cola.clasificarRespuesta('acta', 500, null).accion, 'reintentar');
    assert.equal(Cola.clasificarRespuesta('acta', 201, undefined).accion, 'exito');
});

test('imagenes rechazadas: se lee de la raiz o de data y nunca es negativa', () => {
    assert.equal(Cola.leerImagenesRechazadas({ imagenes_rechazadas: 2 }), 2);
    assert.equal(Cola.leerImagenesRechazadas({ data: { imagenes_rechazadas: 3 } }), 3);
    assert.equal(Cola.leerImagenesRechazadas({ imagenes_rechazadas: 0 }), 0);
    assert.equal(Cola.leerImagenesRechazadas({ imagenes_rechazadas: -1 }), 0);
    assert.equal(Cola.leerImagenesRechazadas({}), 0);
    assert.equal(Cola.leerImagenesRechazadas(null), 0);
});

test('suma: cuadra con candidatos, blanco, nulos y no marcados', () => {
    const r = Cola.calcularSuma({
        candidatos: ['100', 50, '25'],
        blancos: 10,
        nulos: 3,
        noMarcados: 2,
        sufragantes: 190,
    });

    assert.equal(r.suma, 190);
    assert.equal(r.diferencia, 0);
    assert.equal(r.cuadra, true);
});

test('suma: sin el voto en blanco no cuadra y la diferencia es negativa', () => {
    const r = Cola.calcularSuma({ candidatos: [100], blancos: 0, nulos: 0, noMarcados: 0, sufragantes: 112 });

    assert.equal(r.cuadra, false);
    assert.equal(r.diferencia, -12);
});

test('suma: sobran votos da diferencia positiva y los campos vacios cuentan cero', () => {
    const r = Cola.calcularSuma({ candidatos: [60, ''], blancos: '', nulos: 'x', noMarcados: -5, sufragantes: 50 });

    assert.equal(r.suma, 60);
    assert.equal(r.diferencia, 10);
});

test('imagen: reduce el lado largo a 2000 px conservando la proporcion', () => {
    assert.deepEqual(Cola.calcularDimensiones(4000, 3000, 2000), { ancho: 2000, alto: 1500 });
    assert.deepEqual(Cola.calcularDimensiones(3000, 6000, 2000), { ancho: 1000, alto: 2000 });
});

test('imagen: no amplia las imagenes pequenas', () => {
    assert.deepEqual(Cola.calcularDimensiones(800, 600, 2000), { ancho: 800, alto: 600 });
    assert.deepEqual(Cola.calcularDimensiones(2000, 1000, 2000), { ancho: 2000, alto: 1000 });
});

test('escapar: neutraliza HTML y comillas (nombres importados de CSV)', () => {
    assert.equal(
        Cola.escapar('<img src=x onerror="alert(1)">\'&'),
        '&lt;img src=x onerror=&quot;alert(1)&quot;&gt;&#39;&amp;'
    );
    assert.equal(Cola.escapar(null), '');
    assert.equal(Cola.escapar(12), '12');
});
