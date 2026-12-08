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

test('imagen: las fotos de acta se reducen a 3200 px y las de novedades a 2000 px', () => {
    assert.equal(Cola.LADO_MAX_ACTA, 3200);
    assert.equal(Cola.LADO_MAX_NOVEDAD, 2000);
    assert.equal(Cola.ladoMaxPara('acta'), 3200);
    assert.equal(Cola.ladoMaxPara(), 3200);
    assert.equal(Cola.ladoMaxPara('novedad'), 2000);
    // Sin tipo, calcularDimensiones usa el lado de acta.
    assert.equal(Cola.LADO_MAX, 3200);
    assert.deepEqual(Cola.calcularDimensiones(3000, 4000), { ancho: 2400, alto: 3200 });
});

test('imagen: una foto de acta 3:4 conserva ~60 % mas ancho que a 2000 px (E-14 sobre ~870 px)', () => {
    // Foto de movil 3000x4000 (12 MP) en vertical; el E-14 ocupa ~45 % del ancho del encuadre.
    const nueva = Cola.calcularDimensiones(3000, 4000, Cola.ladoMaxPara('acta'));
    const vieja = Cola.calcularDimensiones(3000, 4000, 2000);
    const anchoActaNueva = nueva.ancho * 0.45;
    const anchoActaVieja = vieja.ancho * 0.45;

    assert.ok(anchoActaNueva / anchoActaVieja >= 1.59);
    assert.ok(anchoActaNueva >= 1000);
    assert.ok(anchoActaVieja < 700);
});

test('imagen: el tamano estimado de 5 fotos de acta cabe en los limites de subida', () => {
    // 3200x2400 (7,7 MP) a JPEG 0,85 de un documento con texto: 0,2 a 0,45 bytes/pixel -> 1,5 a 3,5 MB.
    const medidas = Cola.calcularDimensiones(4000, 3000, Cola.ladoMaxPara('acta'));
    const pixeles = medidas.ancho * medidas.alto;
    const tipico = pixeles * 0.45;
    const base64 = (bytes) => Math.ceil(bytes / 3) * 4;

    assert.deepEqual(medidas, { ancho: 3200, alto: 2400 });
    assert.ok(tipico < Cola.MAX_BYTES_IMAGEN);
    // Peor caso: 5 fotos en el tope del cliente, en base64, dentro de nginx client_max_body_size 40m.
    const peorCaso = 5 * base64(Cola.MAX_BYTES_IMAGEN) + 64 * 1024;
    assert.ok(peorCaso < 40 * 1024 * 1024, 'el peor caso (' + peorCaso + ' bytes) debe caber en 40 MB');
    // Y una foto de 40 MP (limite del servidor) no se produce: 3200 px de lado largo son ~13,6 MP como maximo.
    assert.ok(Cola.ladoMaxPara('acta') * Math.round(Cola.ladoMaxPara('acta') * 0.75) < 40000000);
});

test('escapar: neutraliza HTML y comillas (nombres importados de CSV)', () => {
    assert.equal(
        Cola.escapar('<img src=x onerror="alert(1)">\'&'),
        '&lt;img src=x onerror=&quot;alert(1)&quot;&gt;&#39;&amp;'
    );
    assert.equal(Cola.escapar(null), '');
    assert.equal(Cola.escapar(12), '12');
});
