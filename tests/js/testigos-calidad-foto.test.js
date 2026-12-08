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

// ----------------------------------------------------------------------
// Detalle fino: foto reescalada (ampliada) o pixelada, medida a resolucion nativa
// ----------------------------------------------------------------------

/** Reduce por promedio de cajas k x k (como una camara o un redimensionado "bueno"). */
function reducirCaja({ gris, width, height }, k) {
    const nw = Math.floor(width / k);
    const nh = Math.floor(height / k);
    const salida = new Float64Array(nw * nh);

    for (let y = 0; y < nh; y++) {
        for (let x = 0; x < nw; x++) {
            let suma = 0;

            for (let j = 0; j < k; j++) {
                for (let i = 0; i < k; i++) {
                    suma += gris[(y * k + j) * width + x * k + i];
                }
            }

            salida[y * nw + x] = suma / (k * k);
        }
    }

    return { datos: salida, width: nw, height: nh };
}

/** Amplia por vecino mas cercano: pixeles cuadrados de k x k. */
function ampliarBloques({ datos, width, height }, k) {
    const w = width * k;
    const h = height * k;
    const gris = new Uint8Array(w * h);

    for (let y = 0; y < h; y++) {
        for (let x = 0; x < w; x++) {
            gris[y * w + x] = Math.round(datos[Math.floor(y / k) * width + Math.floor(x / k)]);
        }
    }

    return { gris, width: w, height: h };
}

/** Amplia con interpolacion bilineal (zoom digital, captura ampliada, reenvio). */
function ampliarSuave({ datos, width, height }, k) {
    const w = width * k;
    const h = height * k;
    const gris = new Uint8Array(w * h);

    for (let y = 0; y < h; y++) {
        const fy = Math.min(height - 1, Math.max(0, (y + 0.5) / k - 0.5));
        const y0 = Math.floor(fy);
        const y1 = Math.min(height - 1, y0 + 1);

        for (let x = 0; x < w; x++) {
            const fx = Math.min(width - 1, Math.max(0, (x + 0.5) / k - 0.5));
            const x0 = Math.floor(fx);
            const x1 = Math.min(width - 1, x0 + 1);
            const arriba = datos[y0 * width + x0] * (1 - (fx - x0)) + datos[y0 * width + x1] * (fx - x0);
            const abajo = datos[y1 * width + x0] * (1 - (fx - x0)) + datos[y1 * width + x1] * (fx - x0);

            gris[y * w + x] = Math.round(arriba * (1 - (fy - y0)) + abajo * (fy - y0));
        }
    }

    return { gris, width: w, height: h };
}

/** Foto de 960 x 960 con texto fino (trazos de 1 a 5 px), nitida. */
function fotoNitida960() {
    return actaSintetica(960, 960);
}

/** Recorte central (el que mide el modulo) de una imagen en grises. */
function recorteCentral({ gris, width, height }) {
    const r = Calidad.dimensionesRecorte(width, height);
    const salida = new Uint8Array(r.cw * r.ch);

    for (let y = 0; y < r.ch; y++) {
        for (let x = 0; x < r.cw; x++) {
            salida[y * r.cw + x] = gris[(r.sy + y) * width + r.sx + x];
        }
    }

    return { gris: salida, r };
}

function detalleDe(imagen) {
    const { gris, r } = recorteCentral(imagen);

    return Calidad.metricasDetalle(gris, r.cw, r.ch);
}

/**
 * Pasa una imagen por analizarFuente con un lienzo simulado: el recorte nativo se lee de la imagen tal cual y la
 * pasada principal sale reducida a 800 px (vecino mas cercano). Es el recorrido completo que hace la app.
 */
function analizarFuenteSobre(imagen, umbrales) {
    const fuente = { width: imagen.width, height: imagen.height };
    const lienzo = (ancho, alto) => {
        let args = null;

        return {
            width: ancho,
            height: alto,
            getContext: () => ({
                drawImage: (f, ...a) => {
                    args = a;
                },
                getImageData: () => {
                    const gris = new Uint8Array(ancho * alto);

                    if (args.length === 8) {
                        const [sx, sy, , , , , dw, dh] = args;

                        for (let y = 0; y < dh; y++) {
                            for (let x = 0; x < dw; x++) {
                                gris[y * ancho + x] = imagen.gris[(sy + y) * imagen.width + sx + x];
                            }
                        }
                    } else {
                        for (let y = 0; y < alto; y++) {
                            for (let x = 0; x < ancho; x++) {
                                gris[y * ancho + x] = imagen.gris[Math.floor(y * imagen.height / alto) * imagen.width + Math.floor(x * imagen.width / ancho)];
                            }
                        }
                    }

                    return aRgba({ gris, width: ancho, height: alto });
                },
            }),
        };
    };

    return Calidad.analizarFuente(fuente, imagen.width, imagen.height, umbrales || Calidad.UMBRALES, lienzo);
}

test('detalle: dimensionesRecorte lleva la foto a la escala nativa de envio (3200 px) y centra el recorte', () => {
    assert.deepEqual(Calidad.dimensionesRecorte(1500, 2000), { cw: 512, ch: 512, sw: 512, sh: 512, sx: 494, sy: 744 });
    // Una foto de 6400 x 4800 se envia a 3200 x 2400: el recorte de 512 sale de una region de 1024 px.
    assert.deepEqual(Calidad.dimensionesRecorte(6400, 4800), { cw: 512, ch: 512, sw: 1024, sh: 1024, sx: 2688, sy: 1888 });
    // Una imagen mas chica que el recorte se mide entera.
    assert.deepEqual(Calidad.dimensionesRecorte(300, 400), { cw: 300, ch: 400, sw: 300, sh: 400, sx: 0, sy: 0 });
    assert.equal(Calidad.dimensionesRecorte(10, 10), null);
    assert.equal(Calidad.dimensionesRecorte(0, 0), null);
});

test('detalle: una foto nitida con texto fino no es ampliada (r2 bajo, hay bordes finos)', () => {
    const m = detalleDe(fotoNitida960());

    assert.ok(m.detalle_r2 < 2.1, JSON.stringify(m));
    assert.ok(m.detalle_r4 < 3.2, JSON.stringify(m));
    assert.ok(m.detalle_fino > 0.1, JSON.stringify(m));

    const r = analizarFuenteSobre(fotoNitida960());

    assert.equal(r.nivel, 'ok', JSON.stringify(r));
    assert.ok(!r.motivos.includes('ampliada'));
});

test('detalle: pixelada x6 (vecino mas cercano) = mala por ampliada, sin ningun borde fino', () => {
    const pixelada = ampliarBloques(reducirCaja(fotoNitida960(), 6), 6);
    const m = detalleDe(pixelada);

    assert.equal(m.detalle_fino, 0, JSON.stringify(m));
    assert.ok(m.detalle_r4 >= 3.7, JSON.stringify(m));
    assert.ok(m.detalle_pr <= 0.4, JSON.stringify(m));

    const r = analizarFuenteSobre(pixelada);

    assert.equal(r.nivel, 'mala', JSON.stringify(r));
    assert.ok(r.motivos.includes('ampliada'));
});

test('detalle: ampliada suave (bilineal) x4 y x2 no pasa por buena; x6 es mala', () => {
    const x2 = analizarFuenteSobre(ampliarSuave(reducirCaja(fotoNitida960(), 2), 2));
    const x4 = analizarFuenteSobre(ampliarSuave(reducirCaja(fotoNitida960(), 4), 4));
    const x6 = analizarFuenteSobre(ampliarSuave(reducirCaja(fotoNitida960(), 6), 6));

    assert.equal(x2.nivel, 'aviso', JSON.stringify(x2));
    assert.ok(x2.motivos.includes('ampliada'));
    assert.ok(x2.metricas.detalle_r2 >= 2.6 && x2.metricas.detalle_r4 < 8.8, JSON.stringify(x2.metricas));
    assert.notEqual(x4.nivel, 'ok', JSON.stringify(x4));
    assert.ok(x4.motivos.includes('ampliada'));
    assert.equal(x6.nivel, 'mala', JSON.stringify(x6));
    assert.ok(x6.motivos.includes('ampliada'));
});

test('detalle: reducir una foto grande (reduccion legitima) no dispara la metrica', () => {
    // Texto de 1920 px reducido a la mitad por cajas: queda mas denso, no ampliado.
    const grande = actaSintetica(1920, 1920);
    const { datos, width, height } = reducirCaja(grande, 2);
    const reducida = { gris: Uint8Array.from(datos, (v) => Math.round(v)), width, height };
    const r = analizarFuenteSobre(reducida);

    assert.ok(!r.motivos.includes('ampliada'), JSON.stringify(r));
});

test('detalle: sin bordes (hoja en blanco) o con el recorte ilegible no se juzga: nunca rechaza por eso', () => {
    const blanca = { gris: new Uint8Array(900 * 900).fill(250), width: 900, height: 900 };

    assert.deepEqual(detalleDe(blanca), { detalle_e1: 0 });
    assert.ok(!analizarFuenteSobre(blanca).motivos.includes('ampliada'));

    // Metricas sueltas sin las del detalle (cliente viejo): sin juicio.
    const base = { lado_corto: 3000, brillo: 180, p95: 250, contraste: 60, nitidez: 5000, aspecto: 0.75 };

    assert.equal(Calidad.clasificar(base, Calidad.UMBRALES).nivel, 'ok');
    assert.equal(Calidad.clasificar({ ...base, detalle_e1: 300 }, Calidad.UMBRALES).nivel, 'ok');
});

test('detalle: clasificar. suave por r2/r4, bloques por fino/r4/pr, y las barreras que evitan falsos positivos', () => {
    const base = { lado_corto: 3000, brillo: 180, p95: 250, contraste: 60, nitidez: 5000, aspecto: 0.75 };
    const u = Calidad.UMBRALES;
    const con = (extra) => Calidad.clasificar({ ...base, ...extra }, u);

    // Interpolacion suave: aviso con r4 moderado, mala con r4 alto.
    assert.equal(con({ detalle_e1: 300, detalle_r2: 2.8, detalle_r4: 5.3 }).nivel, 'aviso');
    assert.equal(con({ detalle_e1: 300, detalle_r2: 3.4, detalle_r4: 9.7 }).nivel, 'mala');
    assert.deepEqual(con({ detalle_e1: 300, detalle_r2: 2.8, detalle_r4: 5.3 }).motivos, ['ampliada']);
    // Escaner o foto nitida: r2 ~1.9.
    assert.equal(con({ detalle_e1: 2800, detalle_r2: 1.92, detalle_r4: 2.5, detalle_fino: 0.27, detalle_bordes: 20000, detalle_pr: 0.48 }).nivel, 'ok');
    // Bloques: mala (x4 o mas), aviso (x3).
    const bloques = { detalle_e1: 600, detalle_r2: 2.0, detalle_bordes: 25000, detalle_pr: 0.2 };

    assert.equal(con({ ...bloques, detalle_r4: 4.0, detalle_fino: 0 }).nivel, 'mala');
    assert.equal(con({ ...bloques, detalle_r4: 3.5, detalle_fino: 0.07 }).nivel, 'aviso');
    // Barreras: con bordes finos, con la rejilla repartida, con pocos bordes, sin energia o sin el perfil, no es bloques.
    assert.equal(con({ ...bloques, detalle_r4: 4.0, detalle_fino: 0.3 }).nivel, 'ok');
    assert.equal(con({ ...bloques, detalle_r4: 4.0, detalle_fino: 0, detalle_pr: 0.5 }).nivel, 'ok');
    assert.equal(con({ ...bloques, detalle_r4: 4.0, detalle_fino: 0, detalle_bordes: 50 }).nivel, 'ok');
    assert.equal(con({ ...bloques, detalle_r4: 4.0, detalle_fino: 0, detalle_e1: 20 }).nivel, 'ok');
    assert.equal(con({ detalle_e1: 600, detalle_r2: 2.0, detalle_r4: 4.0, detalle_fino: 0, detalle_bordes: 25000 }).nivel, 'ok');
    // Desenfoque con ruido (r4 alto, fino alto): lo mide la nitidez, no esta regla.
    assert.equal(con({ detalle_e1: 245, detalle_r2: 1.99, detalle_r4: 5.8, detalle_fino: 0.6, detalle_bordes: 49000, detalle_pr: 0.5 }).nivel, 'ok');
});

test('detalle: la foto pixelada se rechaza, entra en la valvula de 3 intentos y su resumen conserva el detalle', () => {
    const r = analizarFuenteSobre(ampliarBloques(reducirCaja(fotoNitida960(), 6), 6));
    const contador = Calidad.crearContadorRechazos(almacenFalso());

    assert.equal(r.nivel, 'mala');
    contador.registrar('acta:9');
    contador.registrar('acta:9');
    assert.equal(contador.permiteExcepcion('acta:9'), false);
    contador.registrar('acta:9');
    assert.equal(contador.permiteExcepcion('acta:9'), true);

    const resumen = Calidad.resumenParaServidor(r, true, 3);

    assert.ok(resumen.motivos.includes('ampliada'));
    assert.equal(resumen.metricas.detalle_fino, 0);
    assert.equal(typeof resumen.metricas.detalle_r4, 'number');
    // Despues de JSON, igual que viaja a la cola.
    assert.deepEqual(JSON.parse(JSON.stringify(resumen)), resumen);
});

test('detalle: texto al testigo y umbrales', () => {
    const t = Calidad.TEXTOS.ampliada;

    assert.match(t.consejo, /muy poca resolucion \(parece ampliada o reenviada\)/);
    assert.match(t.consejo, /Toma la foto directamente con la camara, acercando el celular al acta, sin usar zoom/);

    const m = Calidad.mensajeRechazo({ nivel: 'mala', motivos: ['ampliada'] });

    assert.equal(m.motivos[0].motivo, 'ampliada');
    assert.match(Calidad.textoAviso({ nivel: 'aviso', motivos: ['ampliada'] }), /sin usar zoom/);
    // El servidor puede ajustar los umbrales nuevos desde data-calidad-foto.
    const u = Calidad.umbralesDe('{"detalle_suave_r2": 3.0, "detalle_inventado": 1}');

    assert.equal(u.detalle_suave_r2, 3.0);
    assert.equal(u.detalle_inventado, undefined);
    assert.equal(Calidad.UMBRALES.detalle_suave_r2, 2.6);
});

test('acta: sin cargo elegido la tarjeta dice "Elige el cargo para ver los candidatos."; "no tiene candidatos" solo con un cargo elegido', () => {
    const js = fs.readFileSync(path.join(__dirname, '../../assets/js/testigos.js'), 'utf8');
    const vista = fs.readFileSync(path.join(__dirname, '../../views/pages/testigos/acta.php'), 'utf8');

    assert.match(vista, /Elige el cargo para ver los candidatos\./);
    assert.match(js, /Elige el cargo para ver los candidatos\./);

    const sinCargo = js.indexOf('if (!selectorCargo.value)');
    const pideCandidatos = js.indexOf("'/api/preconteo/candidatos?election_position_id='");
    const sinCandidatos = js.indexOf('Ese cargo no tiene candidatos registrados.');

    assert.ok(sinCargo > 0 && sinCargo < pideCandidatos, 'sin cargo no se pide nada');
    assert.ok(sinCandidatos > pideCandidatos, 'el mensaje de "no tiene candidatos" solo despues de pedir los de un cargo elegido');
});

test('detalle: intermedio (imagecopyresampled x4+): r2 suave pero sin bordes finos = mala; x3, suave x2 y fotos suaves con bordes finos siguen en aviso', () => {
    const base = { lado_corto: 3000, brillo: 180, p95: 250, contraste: 60, nitidez: 5000, aspecto: 0.75 };
    const con = (extra) => Calidad.clasificar({ ...base, detalle_e1: 300, detalle_bordes: 20000, detalle_pr: 0.3, ...extra }, Calidad.UMBRALES);

    // Medidas reales de gob-40-001-01-01-004.png a 1/4 y 1/10 y vuelta con imagecopyresampled.
    assert.equal(con({ detalle_r2: 2.801, detalle_r4: 6.227, detalle_fino: 0.003 }).nivel, 'mala');
    assert.equal(con({ detalle_r2: 2.767, detalle_r4: 6.337, detalle_fino: 0 }).nivel, 'mala');
    assert.equal(con({ detalle_r2: 2.919, detalle_r4: 5.763, detalle_fino: 0.03 }).nivel, 'aviso', 'x3');
    assert.equal(con({ detalle_r2: 2.8, detalle_r4: 5.3, detalle_fino: 0.14 }).nivel, 'aviso', 'suave x2');
    assert.equal(con({ detalle_r2: 2.86, detalle_r4: 3.8, detalle_fino: 0.01 }).nivel, 'aviso', 'foto suave: r4 bajo');
    assert.equal(con({ detalle_r2: 2.8, detalle_r4: 6.2, detalle_fino: 0.01, detalle_pr: 0.6 }).nivel, 'aviso', 'bordes repartidos');
    assert.equal(con({ detalle_r2: 2.8, detalle_r4: 6.2, detalle_fino: 0.01, detalle_bordes: 50 }).nivel, 'aviso', 'pocos bordes');
});
