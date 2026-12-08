/**
 * Pruebas del control de calidad de la foto del E-14 en la PWA (testigos-calidad-foto.js, Fase F1).
 *
 * Funciones puras con imagenes SINTETICAS (RGBA generado a mano, sin canvas): nitida con "texto",
 * la misma con desenfoque por caja, oscura, quemada, pequena y apaisada. Cubre las tres decisiones
 * (aceptada / aceptada con aviso / rechazada), la valvula de excepcion tras 3 rechazos, el
 * resumen que viaja al servidor y su paso por la cola offline (con y sin el campo calidad_fotos).
 * Se corren con: npm run test:js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const Calidad = require('../../assets/js/testigos-calidad-foto.js');
const Cola = require('../../assets/js/testigos-cola.js');
const { crearIndexedDBFalso } = require('./ayuda-indexeddb.js');

/** Generador pseudoaleatorio determinista (LCG). */
function azar(semilla) {
    let s = semilla >>> 0;

    return () => {
        s = (Math.imul(s, 1664525) + 1013904223) >>> 0;

        return s / 4294967296;
    };
}

/** Hoja con renglones de "texto" (rectangulos oscuros), como ImageData ({data, width, height}). */
function actaSintetica(w, h, { fondo = 250, tinta = 15 } = {}) {
    const rnd = azar(77);
    const gris = new Uint8Array(w * h).fill(fondo);

    for (let y = 8; y < h - 8; y += 9) {
        let x = 8;

        while (x < w - 16) {
            const ancho = 1 + Math.floor(rnd() * 5);
            const alto = 3 + Math.floor(rnd() * 3);

            for (let j = 0; j < alto; j++) {
                for (let i = 0; i <= ancho; i++) {
                    gris[(y + j) * w + x + i] = tinta;
                }
            }

            x += ancho + 2 + Math.floor(rnd() * 4);
        }
    }

    return { gris, width: w, height: h };
}

function aRgba({ gris, width, height }) {
    const data = new Uint8ClampedArray(width * height * 4);

    for (let i = 0; i < gris.length; i++) {
        data[i * 4] = data[i * 4 + 1] = data[i * 4 + 2] = gris[i];
        data[i * 4 + 3] = 255;
    }

    return { data, width, height };
}

/** Desenfoque por caja repetido (radio 1, n pasadas). */
function desenfocar({ gris, width, height }, pasadas) {
    let actual = Float32Array.from(gris);

    for (let p = 0; p < pasadas; p++) {
        const siguiente = new Float32Array(actual.length);

        for (let y = 0; y < height; y++) {
            for (let x = 0; x < width; x++) {
                let suma = 0;
                let n = 0;

                for (let dy = -1; dy <= 1; dy++) {
                    for (let dx = -1; dx <= 1; dx++) {
                        const yy = y + dy;
                        const xx = x + dx;

                        if (yy >= 0 && yy < height && xx >= 0 && xx < width) {
                            suma += actual[yy * width + xx];
                            n++;
                        }
                    }
                }

                siguiente[y * width + x] = suma / n;
            }
        }

        actual = siguiente;
    }

    return { gris: Uint8Array.from(actual, (v) => Math.round(v)), width, height };
}

function oscurecer({ gris, width, height }, factor) {
    return { gris: Uint8Array.from(gris, (v) => Math.round(v * factor)), width, height };
}

/** Analiza una imagen sintetica de 600 x 800 como si la foto original midiera `original`. */
function analizar(imagen, original = { ancho: 3000, alto: 4000 }, umbrales) {
    return Calidad.analizarPixeles(aRgba(imagen), original, umbrales);
}

const nitida = () => actaSintetica(600, 800);

test('aceptada: foto nitida, bien iluminada y vertical da ok sin motivos', () => {
    const r = analizar(nitida());

    assert.equal(r.nivel, 'ok');
    assert.deepEqual(r.motivos, []);
    assert.ok(r.metricas.nitidez > 1000, 'nitidez ' + r.metricas.nitidez);
    assert.ok(r.metricas.contraste > 50);
    assert.equal(r.metricas.lado_corto, 3000);
    assert.equal(r.metricas.aspecto, 0.75);
});

test('rechazada: borrosa (desenfoque por caja) es mala por borrosa', () => {
    const r = analizar(desenfocar(nitida(), 12));

    assert.equal(r.nivel, 'mala');
    assert.ok(r.motivos.includes('borrosa'), JSON.stringify(r));
});

test('aviso: desenfoque leve es aceptable con consejo', () => {
    const base = nitida();
    const medida = (pasadas) => analizar(pasadas === 0 ? base : desenfocar(base, pasadas)).metricas.nitidez;

    // La nitidez baja con el desenfoque y hay un punto intermedio entre ok y mala.
    assert.ok(medida(0) > medida(1) && medida(1) > medida(3) && medida(3) > medida(6));
    const intermedio = [5, 6, 7].map((n) => analizar(desenfocar(base, n))).find((r) => r.nivel === 'aviso');

    assert.ok(intermedio, 'ningun desenfoque intermedio dio aviso');
    assert.deepEqual(intermedio.motivos, ['borrosa']);
});

test('rechazada: oscura (poca luz) es mala por oscura', () => {
    const r = analizar(oscurecer(nitida(), 0.12));

    assert.equal(r.nivel, 'mala');
    assert.ok(r.motivos.includes('oscura'));
});

test('aviso: algo oscura se acepta con consejo', () => {
    const r = analizar(oscurecer(nitida(), 0.4));

    assert.equal(r.nivel, 'aviso');
    assert.deepEqual(r.motivos, ['oscura']);
});

test('rechazada: sobreexpuesta (hoja quemada, texto lavado) es mala', () => {
    const r = analizar(actaSintetica(600, 800, { fondo: 255, tinta: 238 }));

    assert.equal(r.nivel, 'mala');
    assert.ok(r.motivos.includes('sobreexpuesta'));
});

test('un escaneo limpio (papel blanco y tinta negra) NO sale mala', () => {
    const r = analizar(actaSintetica(300, 900, { fondo: 255, tinta: 0 }), { ancho: 870, alto: 2600 });

    assert.notEqual(r.nivel, 'mala', JSON.stringify(r));
});

test('rechazada: resolucion insuficiente (lado corto 450 px)', () => {
    const r = analizar(nitida(), { ancho: 450, alto: 750 });

    assert.equal(r.nivel, 'mala');
    assert.ok(r.motivos.includes('resolucion_baja'));
});

test('aviso: resolucion justa (700 px) se acepta con consejo', () => {
    const r = analizar(nitida(), { ancho: 700, alto: 1200 });

    assert.equal(r.nivel, 'aviso');
    assert.deepEqual(r.motivos, ['resolucion_baja']);
});

test('apaisada: muy apaisada se rechaza, algo apaisada solo avisa', () => {
    const muy = analizar(nitida(), { ancho: 4000, alto: 2400 });
    const algo = analizar(nitida(), { ancho: 4000, alto: 3000 });

    assert.equal(muy.nivel, 'mala');
    assert.ok(muy.motivos.includes('apaisada'));
    assert.equal(algo.nivel, 'aviso');
    assert.deepEqual(algo.motivos, ['apaisada']);
});

test('una mesa oscura en el encuadre no hace oscura la foto (se mide el percentil 95, no la media)', () => {
    const base = actaSintetica(600, 800);

    // La mitad izquierda es mesa casi negra; el papel (mitad derecha) sigue blanco.
    for (let y = 0; y < 800; y++) {
        for (let x = 0; x < 300; x++) {
            base.gris[y * 600 + x] = 20;
        }
    }

    const r = analizar(base);

    assert.ok(r.metricas.brillo < 140);
    assert.ok(!r.motivos.includes('oscura'), JSON.stringify(r));
});

test('clasificar: varios motivos a la vez y mala domina sobre aviso', () => {
    const r = Calidad.clasificar({ lado_corto: 3000, brillo: 150, p95: 40, contraste: 60, nitidez: 200, aspecto: 0.75 });

    assert.equal(r.nivel, 'mala');
    assert.deepEqual(r.motivos, ['oscura', 'borrosa']);
});

test('umbralesDe: acepta los del servidor (objeto o JSON), ignora claves y valores invalidos', () => {
    const u = Calidad.umbralesDe('{"nitidez_malo": 50000, "inventado": 1, "aspecto_malo": "x"}');

    assert.equal(u.nitidez_malo, 50000);
    assert.equal(u.aspecto_malo, Calidad.UMBRALES.aspecto_malo);
    assert.equal(u.inventado, undefined);
    assert.deepEqual(Calidad.umbralesDe('no es json'), Calidad.UMBRALES);
    assert.deepEqual(Calidad.umbralesDe(null), Calidad.UMBRALES);
    // Un umbral mas exigente cambia la decision de la misma foto.
    assert.equal(analizar(nitida(), undefined, u).nivel, 'mala');
});

test('los umbrales por defecto del JavaScript son los de CalidadFotoActa.php', () => {
    const php = fs.readFileSync(path.join(__dirname, '../../app/Services/E14/CalidadFotoActa.php'), 'utf8');
    const bloque = php.match(/public const UMBRALES = \[(.*?)\n    \];/s)[1];
    const delServidor = {};

    for (const [, clave, valor] of bloque.matchAll(/'(\w+)' => ([0-9.]+),/g)) {
        delServidor[clave] = Number(valor);
    }

    assert.deepEqual(Calidad.UMBRALES, delServidor);
});

test('mensajeRechazo: motivo concreto y consejo para corregir', () => {
    const m = Calidad.mensajeRechazo({ nivel: 'mala', motivos: ['borrosa', 'oscura', 'desconocido'] });

    assert.match(m.titulo, /rechazada/i);
    assert.equal(m.motivos.length, 2);
    assert.equal(m.motivos[0].motivo, 'borrosa');
    assert.match(m.motivos[0].consejo, /enfoca/i);
    assert.match(m.motivos[1].consejo, /luz/i);
    assert.match(Calidad.textoAviso({ motivos: ['apaisada'] }), /vertical/i);
});

test('rendimiento: analizar una version de 800 px tarda bien menos de 300 ms', () => {
    const imagen = aRgba(actaSintetica(600, 800));
    const inicio = process.hrtime.bigint();

    Calidad.analizarPixeles(imagen, { ancho: 3000, alto: 4000 });

    const ms = Number(process.hrtime.bigint() - inicio) / 1e6;

    assert.ok(ms < 300, ms.toFixed(1) + ' ms');
});

test('analizarFuente: dibuja reducido, lee los pixeles y analiza (lienzo simulado)', () => {
    const imagen = aRgba(actaSintetica(600, 800));
    let dibujado = null;
    const lienzo = (ancho, alto) => ({
        width: ancho,
        height: alto,
        getContext: () => ({
            drawImage: (fuente, x, y, w, h) => {
                dibujado = { x, y, w, h };
            },
            getImageData: () => imagen,
        }),
    });

    const r = Calidad.analizarFuente({}, 3000, 4000, Calidad.UMBRALES, lienzo);

    assert.deepEqual(dibujado, { x: 0, y: 0, w: 600, h: 800 }, 'lado largo 800 px');
    assert.equal(r.nivel, 'ok');
    assert.equal(Calidad.dimensionesAnalisis(500, 400).ancho, 500, 'no amplia');
    // Si el navegador falla, devuelve null (la foto se acepta y el servidor la evalua).
    assert.equal(Calidad.analizarFuente({}, 3000, 4000, Calidad.UMBRALES, () => {
        throw new Error('sin canvas');
    }), null);
});

// ----------------------------------------------------------------------
// Valvula de excepcion
// ----------------------------------------------------------------------

function almacenFalso() {
    const datos = new Map();

    return {
        getItem: (k) => (datos.has(k) ? datos.get(k) : null),
        setItem: (k, v) => datos.set(k, String(v)),
        removeItem: (k) => datos.delete(k),
    };
}

test('valvula: no se ofrece el envio manual hasta el tercer rechazo seguido del mismo acta', () => {
    const c = Calidad.crearContadorRechazos(almacenFalso());

    assert.equal(Calidad.INTENTOS_PARA_EXCEPCION, 3);
    assert.equal(c.registrar('acta:1:2'), 1);
    assert.equal(c.permiteExcepcion('acta:1:2'), false);
    assert.equal(c.registrar('acta:1:2'), 2);
    assert.equal(c.permiteExcepcion('acta:1:2'), false);
    assert.equal(c.registrar('acta:1:2'), 3);
    assert.equal(c.permiteExcepcion('acta:1:2'), true);
});

test('valvula: los rechazos se cuentan por acta y se reinician al enviar o con una foto buena', () => {
    const c = Calidad.crearContadorRechazos(almacenFalso());

    c.registrar('acta:1:2');
    c.registrar('acta:1:2');
    c.registrar('acta:1:2');
    c.registrar('acta:9:2');

    assert.equal(c.intentos('acta:9:2'), 1);
    assert.equal(c.permiteExcepcion('acta:9:2'), false);
    c.reiniciar('acta:1:2');
    assert.equal(c.intentos('acta:1:2'), 0);
    assert.equal(c.permiteExcepcion('acta:1:2'), false);
});

test('valvula: la cuenta sobrevive a una recarga (almacen de sesion) y funciona sin almacen', () => {
    const almacen = almacenFalso();

    Calidad.crearContadorRechazos(almacen).registrar('a');
    Calidad.crearContadorRechazos(almacen).registrar('a');
    assert.equal(Calidad.crearContadorRechazos(almacen).intentos('a'), 2);

    const roto = { getItem() { throw new Error('bloqueado'); }, setItem() { throw new Error('bloqueado'); }, removeItem() { throw new Error('bloqueado'); } };
    const enMemoria = Calidad.crearContadorRechazos(roto);

    enMemoria.registrar('a');
    enMemoria.registrar('a');
    enMemoria.registrar('a');
    assert.equal(enMemoria.permiteExcepcion('a'), true);
    assert.equal(Calidad.crearContadorRechazos(null).registrar('x'), 1);
});

// ----------------------------------------------------------------------
// Lo que viaja al servidor y su paso por la cola offline
// ----------------------------------------------------------------------

test('resumenParaServidor: compacto, y solo lleva forzada/intentos si se envio por la valvula', () => {
    const r = analizar(desenfocar(nitida(), 12));
    const normal = Calidad.resumenParaServidor(analizar(nitida()), false);
    const forzada = Calidad.resumenParaServidor(r, true, 3);

    assert.equal(normal.nivel, 'ok');
    assert.equal(normal.forzada, undefined);
    assert.equal(forzada.nivel, 'mala');
    assert.equal(forzada.forzada, true);
    assert.equal(forzada.intentos, 3);
    assert.ok(forzada.motivos.includes('borrosa'));
    assert.ok(typeof forzada.metricas.nitidez === 'number');
    assert.deepEqual(Calidad.resumenParaServidor(null, false), {});
    assert.ok(JSON.stringify(forzada).length < 600, 'cabe de sobra en el cuerpo del acta');
});

function respuesta(estado, cuerpo) {
    return { status: estado, json: () => Promise.resolve(cuerpo) };
}

test('cola: calidad_fotos viaja en el cuerpo del acta, y un envio sin el campo sigue funcionando', async () => {
    globalThis.indexedDB = crearIndexedDBFalso();

    const calidades = [Calidad.resumenParaServidor(analizar(nitida()), false), Calidad.resumenParaServidor(analizar(desenfocar(nitida(), 12)), true, 3)];
    const conCampo = { polling_table_id: 1, election_position_id: 2, imagenes_acta: ['data:image/jpeg;base64,AAAA', 'data:image/jpeg;base64,BBBB'], calidad_fotos: calidades };
    const sinCampo = { polling_table_id: 3, election_position_id: 2, imagenes_acta: ['data:image/jpeg;base64,CCCC'] };

    await Cola.cola.encolar({ cuerpo: conCampo, mesaNumero: '001' });
    await Cola.cola.encolar({ cuerpo: sinCampo, mesaNumero: '003' });

    const enviados = [];
    const f = (url, opciones) => {
        enviados.push({ url, cuerpo: JSON.parse(opciones.body) });

        return Promise.resolve(respuesta(201, { data: { record_id: 1, alertas: [] } }));
    };
    const resumen = await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.equal(resumen.enviadas, 2);
    assert.equal(resumen.pendientes, 0);
    assert.equal(enviados[0].url, '/api/internal/preconteo/acta');
    assert.deepEqual(enviados[0].cuerpo.calidad_fotos, calidades, 'el campo llega intacto al servidor');
    assert.equal(enviados[0].cuerpo.calidad_fotos[1].forzada, true);
    assert.equal(enviados[1].cuerpo.calidad_fotos, undefined, 'sin el campo, el envio es igual que antes');
    assert.equal(enviados[1].cuerpo.imagenes_acta.length, 1);
});

test('cola: la alerta CRITICAL de una foto forzada (acta observada) ofrece la reclamacion como cualquier alerta critica', async () => {
    const datos = { data: { record_id: 7, alertas: [{ tipo: 'FOTO_RECHAZADA_FORZADA', severidad: 'CRITICAL' }] } };

    assert.deepEqual(Cola.alertasCriticas(datos), { recordId: 7, tipos: ['FOTO_RECHAZADA_FORZADA'] });
});

test('testigos.js usa el modulo: gate de calidad, valvula y calidad_fotos en el envio del acta', () => {
    const js = fs.readFileSync(path.join(__dirname, '../../assets/js/testigos.js'), 'utf8');

    assert.match(js, /window\.TestigosCalidadFoto/);
    assert.match(js, /calidad\.nivel === 'mala'/);
    assert.match(js, /data-calidad-forzar-ok/);
    assert.match(js, /cuerpo\.calidad_fotos = calidades/);
    assert.match(js, /data-guia-no-mostrar/);
    // Sin "Usar de todos modos": la unica salida de una foto rechazada es otra foto o la revision manual.
    assert.doesNotMatch(js, /Usar de todos modos/);
});

test('cola: calidad_fotos viaja en incidencias y reclamaciones junto a las imagenes', async () => {
    globalThis.indexedDB = crearIndexedDBFalso();

    const calidades = [Calidad.resumenParaServidor(analizar(desenfocar(nitida(), 12)), true, 3)];

    await Cola.cola.encolar({ tipo: 'incidencia', cuerpo: { tipo: 'compra_votos', descripcion: 'x'.repeat(12), imagenes: ['data:image/jpeg;base64,AAAA'], calidad_fotos: calidades } });
    await Cola.cola.encolar({ tipo: 'reclamacion', cuerpo: { mesa_id: 1, causal: 'otra', hechos: 'x'.repeat(12), imagenes: ['data:image/jpeg;base64,BBBB'], calidad_fotos: calidades } });

    const enviados = [];
    const f = (url, opciones) => {
        enviados.push({ url, cuerpo: JSON.parse(opciones.body) });

        return Promise.resolve(respuesta(201, { success: true, data: { id: 1 } }));
    };
    const resumen = await Cola.enviarCola({ token: 'tok', fetch: f });

    assert.equal(resumen.enviadas, 2);
    assert.equal(enviados.length, 2);

    enviados.forEach((e) => {
        assert.deepEqual(e.cuerpo.calidad_fotos, calidades);
        assert.equal(e.cuerpo.calidad_fotos[0].forzada, true);
    });
});

test('testigos.js: las fotos de novedad usan 2000 px y envian calidad_fotos (nuevas y adjuntas)', () => {
    const js = fs.readFileSync(path.join(__dirname, '../../assets/js/testigos.js'), 'utf8');

    assert.equal(Cola.ladoMaxPara('novedad'), 2000);
    assert.equal(Cola.ladoMaxPara('acta'), 3200);
    assert.match(js, /Cola\.ladoMaxPara\(tipo === 'novedad' \? 'novedad' : 'acta'\)/);
    assert.doesNotMatch(js, /calcularDimensiones\([^)]*Cola\.LADO_MAX\)/);
    assert.match(js, /procesarImagen\(archivo, true, revisarQrActa \? 'acta' : 'novedad'\)/);
    assert.match(js, /procesarImagen\(archivo, true, 'novedad'\)/);
    assert.match(js, /cuerpo\.calidad_fotos = calidadesNovedad/);
    assert.match(js, /cuerpoAdjunto\.calidad_fotos = \[resumen\]/);
    assert.doesNotMatch(js, /Reduce a 2000 px/);
});
