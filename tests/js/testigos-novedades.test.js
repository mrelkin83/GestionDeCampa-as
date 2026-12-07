/**
 * Pruebas de la cola para incidencias y reclamaciones (Fase E).
 *
 * Usan un IndexedDB falso en memoria (lo justo para la cola) y un fetch
 * simulado: comprueban que ambos tipos llevan uuid_cliente, que van a su
 * endpoint, que un 422 queda VISIBLE como rechazo definitivo (no se descarta
 * en silencio) y que no se tratan como actas.
 * Se corren con: npm run test:js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Cola = require('../../assets/js/testigos-cola.js');

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/;

/** IndexedDB en memoria: almacenes con keyPath autoincremental y transacciones que se completan solas. */
function crearIndexedDBFalso() {
    const almacenes = {};
    let creada = false;

    function almacen(nombre) {
        return almacenes[nombre];
    }

    function transaccion(nombres) {
        const tx = { pendientes: 0, oncomplete: null, onerror: null, onabort: null, error: null };

        function terminar() {
            tx.pendientes -= 1;

            if (tx.pendientes === 0) {
                setTimeout(() => tx.oncomplete && tx.oncomplete(), 0);
            }
        }

        function peticion(hacer) {
            tx.pendientes += 1;
            const r = { result: undefined, onsuccess: null };

            setTimeout(() => {
                r.result = hacer();
                r.onsuccess && r.onsuccess();
                terminar();
            }, 0);

            return r;
        }

        tx.objectStore = (nombre) => {
            const a = almacen(nombre);

            return {
                add(valor) {
                    return peticion(() => {
                        const clave = a.auto ? (a.secuencia += 1) : valor[a.keyPath];

                        if (a.auto) {
                            valor[a.keyPath] = clave;
                        }

                        a.datos.set(clave, structuredClone(valor));

                        return clave;
                    });
                },
                put(valor) {
                    return peticion(() => {
                        a.datos.set(valor[a.keyPath], structuredClone(valor));

                        return valor[a.keyPath];
                    });
                },
                get(clave) {
                    return peticion(() => {
                        const v = a.datos.get(clave);

                        return v === undefined ? undefined : structuredClone(v);
                    });
                },
                getAll() {
                    return peticion(() => Array.from(a.datos.values()).map((v) => structuredClone(v)));
                },
                delete(clave) {
                    return peticion(() => a.datos.delete(clave));
                },
            };
        };

        return tx;
    }

    const bd = {
        objectStoreNames: { contains: (n) => Boolean(almacenes[n]) },
        createObjectStore(nombre, opciones) {
            almacenes[nombre] = { keyPath: opciones.keyPath, auto: Boolean(opciones.autoIncrement), secuencia: 0, datos: new Map() };
        },
        transaction: (nombres) => transaccion(nombres),
        close() {},
        onversionchange: null,
    };

    return {
        open() {
            const r = { result: bd, onupgradeneeded: null, onsuccess: null, onerror: null };

            setTimeout(() => {
                if (!creada) {
                    creada = true;
                    r.onupgradeneeded && r.onupgradeneeded();
                }

                r.onsuccess && r.onsuccess();
            }, 0);

            return r;
        },
    };
}

function respuesta(estado, cuerpo) {
    return { status: estado, json: () => Promise.resolve(cuerpo) };
}

/** Fetch simulado: anota las llamadas y responde con lo que decida `responder(url, cuerpo)`. */
function fetchSimulado(responder) {
    const llamadas = [];
    const f = (url, opciones) => {
        const cuerpo = JSON.parse(opciones.body);
        llamadas.push({ url, cuerpo, cabeceras: opciones.headers });

        return Promise.resolve(responder(url, cuerpo));
    };
    f.llamadas = llamadas;

    return f;
}

test.beforeEach(() => {
    globalThis.indexedDB = crearIndexedDBFalso();
});

test('encolar: incidencia y reclamacion llevan uuid_cliente; la llegada no', async () => {
    const incidencia = await Cola.cola.encolar({ tipo: 'incidencia', cuerpo: { tipo: 'compra_votos' } });
    const reclamacion = await Cola.cola.encolar({ tipo: 'reclamacion', cuerpo: { causal: 'error_aritmetico' } });
    const llegada = await Cola.cola.encolar({ tipo: 'llegada', cuerpo: { puesto_id: 1 } });

    assert.match(incidencia.cuerpo.uuid_cliente, UUID);
    assert.match(reclamacion.cuerpo.uuid_cliente, UUID);
    assert.notEqual(incidencia.cuerpo.uuid_cliente, reclamacion.cuerpo.uuid_cliente);
    assert.equal(llegada.cuerpo.uuid_cliente, undefined);
});

test('encolar: un uuid ya puesto no se cambia (los reintentos son idempotentes)', async () => {
    const fijo = '0f8fad5b-d9cb-469f-a165-70867728950e';
    const guardada = await Cola.cola.encolar({ tipo: 'reclamacion', cuerpo: { uuid_cliente: fijo } });

    assert.equal(guardada.cuerpo.uuid_cliente, fijo);
});

test('destino: cada tipo va a su endpoint y lo desconocido se trata como acta', () => {
    assert.equal(Cola.destinoDe({ tipo: 'incidencia' }), '/api/testigos/incidencias');
    assert.equal(Cola.destinoDe({ tipo: 'reclamacion' }), '/api/testigos/reclamaciones');
    assert.equal(Cola.destinoDe({ tipo: 'llegada' }), '/api/testigos/llegada');
    assert.equal(Cola.destinoDe({ cuerpo: {} }), '/api/internal/preconteo/acta');
    assert.equal(Cola.tipoDeEnvio({ tipo: 'incidencia' }), 'incidencia');
    assert.equal(Cola.tipoDeEnvio({}), 'acta');
});

test('respuestas: 422 de incidencia o reclamacion es rechazo definitivo con el primer error', () => {
    const cuerpo = { message: 'Datos de validacion incorrectos', errors: { hechos: ['Los hechos deben tener entre 10 y 4000 caracteres.'] } };

    for (const tipo of ['incidencia', 'reclamacion']) {
        const r = Cola.clasificarRespuesta(tipo, 422, cuerpo);

        assert.equal(r.accion, 'definitivo');
        assert.match(r.motivo, /hechos deben tener/);
    }

    // La llegada, en cambio, sigue descartandose.
    assert.equal(Cola.clasificarRespuesta('llegada', 422, cuerpo).accion, 'descartar');
    // Y el acta conserva su comportamiento.
    assert.equal(Cola.clasificarRespuesta('acta', 422, cuerpo).accion, 'definitivo');
});

test('respuestas: 200 duplicada, 201, 403 y 5xx de las novedades', () => {
    assert.deepEqual(
        [Cola.clasificarRespuesta('reclamacion', 201, { data: {} }).accion, Cola.clasificarRespuesta('incidencia', 200, { data: { duplicada: true } }).duplicada],
        ['exito', true]
    );
    assert.equal(Cola.clasificarRespuesta('incidencia', 403, {}).accion, 'definitivo');
    assert.equal(Cola.clasificarRespuesta('incidencia', 503, {}).accion, 'reintentar');
    assert.match(Cola.clasificarRespuesta('incidencia', 409, {}).motivo, /Este envio/);
});

test('primerError: lee el primer mensaje de errors y tolera cuerpos raros', () => {
    assert.equal(Cola.primerError({ errors: { a: [], b: ['uno', 'dos'] } }), 'uno');
    assert.equal(Cola.primerError({}), '');
    assert.equal(Cola.primerError(null), '');
});

test('alertasCriticas: solo CRITICAL, con el id del acta', () => {
    const datos = { data: { record_id: 42, alertas: [{ tipo: 'SUMA_INVALIDA', severidad: 'CRITICAL' }, { tipo: 'X', severidad: 'WARNING' }] } };

    assert.deepEqual(Cola.alertasCriticas(datos), { recordId: 42, tipos: ['SUMA_INVALIDA'] });
    assert.equal(Cola.alertasCriticas({ data: { alertas: [{ tipo: 'X', severidad: 'WARNING' }] } }), null);
    assert.equal(Cola.alertasCriticas({}), null);
});

test('enviarCola: incidencia y reclamacion van a su endpoint con token y uuid, y no se tratan como acta', async () => {
    await Cola.cola.encolar({ tipo: 'incidencia', etiqueta: 'Compra de votos', cuerpo: { tipo: 'compra_votos', mesa_id: 5, descripcion: 'x'.repeat(12) } });
    await Cola.cola.encolar({ tipo: 'reclamacion', etiqueta: 'Las sumas no cuadran', mesaNumero: '001', cuerpo: { mesa_id: 5, causal: 'error_aritmetico', hechos: 'y'.repeat(12) } });

    const f = fetchSimulado(() => respuesta(201, { success: true, data: { id: 1 } }));
    const resumen = await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.deepEqual(f.llamadas.map((l) => l.url), ['/api/testigos/incidencias', '/api/testigos/reclamaciones']);
    assert.ok(f.llamadas.every((l) => UUID.test(l.cuerpo.uuid_cliente)));
    assert.equal(f.llamadas[0].cabeceras.Authorization, 'Bearer tok');
    assert.equal(resumen.enviadas, 2);
    assert.equal(resumen.pendientes, 0);
    assert.deepEqual(resumen.alertasCriticas, []);
    assert.equal(resumen.avisosNuevos, 0);
});

test('enviarCola: un 422 de reclamacion queda visible (rechazada con motivo), no se descarta', async () => {
    await Cola.cola.encolar({ tipo: 'reclamacion', etiqueta: 'Faltan firmas', mesaNumero: '007', cuerpo: { mesa_id: 5, causal: 'firmas_insuficientes', hechos: 'corto' } });

    const f = fetchSimulado(() => respuesta(422, { message: 'Datos de validacion incorrectos', errors: { hechos: ['Los hechos deben tener entre 10 y 4000 caracteres.'] } }));
    const resumen = await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.equal(resumen.enviadas, 0);
    assert.equal(resumen.rechazadas.length, 1);
    assert.equal(resumen.rechazadas[0].tipo, 'reclamacion');
    assert.equal(resumen.rechazadas[0].mesaNumero, '007');
    assert.match(resumen.rechazadas[0].motivo, /hechos deben tener/);

    const restantes = await Cola.cola.listar();

    assert.equal(restantes.length, 1, 'sigue en la cola, a la vista del usuario');
    assert.equal(restantes[0].rechazada, true);
    assert.match(restantes[0].motivoRechazo, /hechos deben tener/);

    // Una rechazada no se reintenta sola.
    const otra = await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.equal(f.llamadas.length, 1);
    assert.equal(otra.reintentables, 0);
});

test('enviarCola: fotos rechazadas de una reclamacion crean un aviso propio, sin leer campos del acta', async () => {
    await Cola.cola.encolar({ tipo: 'reclamacion', etiqueta: 'Recuento negado', mesaNumero: '002', cuerpo: { mesa_id: 9, causal: 'recuento_negado', hechos: 'z'.repeat(12) } });

    const f = fetchSimulado(() => respuesta(201, { success: true, data: { id: 3, imagenes_rechazadas: 1 } }));
    const resumen = await Cola.enviarCola({ token: 'tok', fetch: f });
    const avisos = await Cola.avisos.listar();

    assert.equal(resumen.avisosNuevos, 1);
    assert.equal(avisos.length, 1);
    assert.equal(avisos[0].tipo, 'reclamacion');
    assert.equal(avisos[0].mesaId, 9);
    assert.equal(avisos[0].cantidad, 1);
});

test('enviarCola: un acta con SUMA_INVALIDA CRITICAL ofrece la reclamacion; una incidencia no', async () => {
    await Cola.cola.encolar({
        mesaNumero: '004',
        cuerpo: { polling_table_id: 8, election_position_id: 3, total_sufragantes: 10, resultados: [] },
    });
    await Cola.cola.encolar({ tipo: 'incidencia', cuerpo: { tipo: 'otro', mesa_id: 8, descripcion: 'w'.repeat(12) } });

    const f = fetchSimulado((url) => url === '/api/internal/preconteo/acta'
        ? respuesta(201, { success: true, data: { record_id: 77, alertas: [{ tipo: 'SUMA_INVALIDA', severidad: 'CRITICAL' }] } })
        : respuesta(201, { success: true, data: { id: 2 } }));
    const resumen = await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.equal(resumen.enviadas, 2);
    assert.deepEqual(resumen.alertasCriticas, [{ mesaId: 8, mesaNumero: '004', cargoId: 3, recordId: 77, tipos: ['SUMA_INVALIDA'] }]);
});

test('acta: la cola conserva metadatos_imagenes y los reenvia identicos tras un fallo', async () => {
    const metadatos = [
        { origen: 'camara', file_last_modified: '2026-12-07T19:30:10.000Z', exif: { fecha: '2026-12-07 14:30:05', software: 'Snapseed' } },
        {},
    ];

    await Cola.cola.encolar({
        etiqueta: 'Alcaldia', mesaNumero: '001',
        cuerpo: { polling_table_id: 5, imagenes_acta: ['data:image/jpeg;base64,AAAA', 'data:image/jpeg;base64,BBBB'], metadatos_imagenes: metadatos },
    });

    const guardada = (await Cola.cola.listar())[0];

    assert.deepEqual(guardada.cuerpo.metadatos_imagenes, metadatos);

    // Primer intento: el servidor falla (503); el segundo funciona. El cuerpo no cambia.
    let intento = 0;
    const f = fetchSimulado(() => (++intento === 1 ? respuesta(503, {}) : respuesta(201, { success: true, data: { record_id: 7, alertas: [] } })));

    await Cola.enviarCola({ token: 'tok', fetch: f });
    await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.equal(f.llamadas.length, 2);
    assert.deepEqual(f.llamadas[0].cuerpo.metadatos_imagenes, metadatos);
    assert.deepEqual(f.llamadas[1].cuerpo.metadatos_imagenes, metadatos);
    assert.equal(f.llamadas[0].cuerpo.uuid_cliente, f.llamadas[1].cuerpo.uuid_cliente);
});
