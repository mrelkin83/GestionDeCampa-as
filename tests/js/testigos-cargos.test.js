/**
 * Pruebas de los cargos por mesa sin conexion (assets/js/testigos-cargos.js).
 * Se corren con: npm run test:js  (node:test, sin dependencias).
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Cargos = require('../../assets/js/testigos-cargos.js');

/** Un `pedir` falso: responde segun la URL y deja el registro de lo pedido. */
function pedirFalso(respuestas) {
    const pedidas = [];
    const pedir = (metodo, ruta) => {
        pedidas.push(ruta);
        const respuesta = respuestas[ruta];

        if (respuesta === undefined || respuesta instanceof Error) {
            return Promise.reject(respuesta || new Error('sin red'));
        }

        return Promise.resolve(respuesta);
    };

    pedir.pedidas = pedidas;

    return pedir;
}

const ok = (datos, extra) => Object.assign({ ok: true, estado: 200, datos: { data: datos }, desdeCache: false }, extra || {});

test('urlCargosDeMesa: filtra por mesa y escapa el identificador', () => {
    assert.equal(Cargos.urlCargosDeMesa(7, 12), '/api/preconteo/elecciones/7/cargos?mesa_id=12');
    assert.equal(Cargos.urlCargosDeMesa(7, 'a&b'), '/api/preconteo/elecciones/7/cargos?mesa_id=a%26b');
});

test('idsDeMesas: sin repetidos ni vacios, en orden', () => {
    assert.deepEqual(Cargos.idsDeMesas([{ id: 3 }, { id: 1 }, { id: 3 }, {}, null, { id: 2 }]), [3, 1, 2]);
    assert.deepEqual(Cargos.idsDeMesas(undefined), []);
});

test('precargarCargos: pide los cargos filtrados de cada mesa asignada', async () => {
    const pedir = pedirFalso({
        '/api/preconteo/elecciones/5/cargos?mesa_id=1': ok([{ id: 1 }]),
        '/api/preconteo/elecciones/5/cargos?mesa_id=2': ok([{ id: 2 }]),
        '/api/preconteo/elecciones/5/cargos?mesa_id=3': ok([{ id: 3 }]),
        '/api/preconteo/elecciones/5/cargos?mesa_id=4': ok([{ id: 4 }]),
    });

    const resultado = await Cargos.precargarCargos(pedir, 5, [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }, { id: 2 }]);

    assert.deepEqual(resultado, { precargadas: 4, fallidas: 0 });
    assert.deepEqual([...pedir.pedidas].sort(), [1, 2, 3, 4].map((id) => '/api/preconteo/elecciones/5/cargos?mesa_id=' + id));
});

test('precargarCargos: un fallo en una mesa no detiene las demas', async () => {
    const pedir = pedirFalso({
        '/api/preconteo/elecciones/5/cargos?mesa_id=1': ok([]),
        '/api/preconteo/elecciones/5/cargos?mesa_id=2': new Error('sin red'),
        '/api/preconteo/elecciones/5/cargos?mesa_id=3': { ok: false, estado: 500, datos: {} },
        '/api/preconteo/elecciones/5/cargos?mesa_id=4': ok([]),
    });

    const resultado = await Cargos.precargarCargos(pedir, 5, [{ id: 1 }, { id: 2 }, { id: 3 }, { id: 4 }]);

    assert.deepEqual(resultado, { precargadas: 2, fallidas: 2 });
    assert.equal(pedir.pedidas.length, 4);
});

test('precargarCargos: sin mesas no pide nada', async () => {
    const pedir = pedirFalso({});

    assert.deepEqual(await Cargos.precargarCargos(pedir, 5, []), { precargadas: 0, fallidas: 0 });
    assert.equal(pedir.pedidas.length, 0);
});

test('cargosParaMesa: con red (o copia de la mesa) usa los cargos filtrados', async () => {
    const pedir = pedirFalso({
        '/api/preconteo/elecciones/5/cargos?mesa_id=9': ok([{ id: 1 }], { desdeCache: true }),
        '/api/preconteo/elecciones/5/cargos': ok([{ id: 1 }, { id: 2 }, { id: 3 }]),
    });

    const r = await Cargos.cargosParaMesa(pedir, 5, 9);

    assert.equal(r.filtrado, true);
    assert.equal(r.respuesta.datos.data.length, 1);
    assert.deepEqual(pedir.pedidas, ['/api/preconteo/elecciones/5/cargos?mesa_id=9']);
});

test('cargosParaMesa: sin copia de esa mesa recurre al catalogo completo', async () => {
    const pedir = pedirFalso({
        '/api/preconteo/elecciones/5/cargos': ok([{ id: 1 }, { id: 2 }, { id: 3 }], { desdeCache: true }),
    });

    const r = await Cargos.cargosParaMesa(pedir, 5, 9);

    assert.equal(r.filtrado, false);
    assert.equal(r.respuesta.datos.data.length, 3);
    assert.deepEqual(pedir.pedidas, [
        '/api/preconteo/elecciones/5/cargos?mesa_id=9',
        '/api/preconteo/elecciones/5/cargos',
    ]);
});

test('cargosParaMesa: una respuesta de error de la mesa tambien cae al catalogo completo', async () => {
    const pedir = pedirFalso({
        '/api/preconteo/elecciones/5/cargos?mesa_id=9': { ok: false, estado: 404, datos: {} },
        '/api/preconteo/elecciones/5/cargos': ok([{ id: 1 }]),
    });

    assert.equal((await Cargos.cargosParaMesa(pedir, 5, 9)).filtrado, false);
});

test('cargosParaMesa: sin mesa pide el catalogo completo directamente', async () => {
    const pedir = pedirFalso({ '/api/preconteo/elecciones/5/cargos': ok([{ id: 1 }]) });

    const r = await Cargos.cargosParaMesa(pedir, 5, null);

    assert.equal(r.filtrado, false);
    assert.deepEqual(pedir.pedidas, ['/api/preconteo/elecciones/5/cargos']);
});
