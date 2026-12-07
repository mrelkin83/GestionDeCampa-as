/**
 * Pruebas del parser EXIF minimo de la PWA de testigos (testigos-cola.js).
 * Construye JPEG con un bloque APP1/Exif a mano. Se corren con: npm run test:js
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');

const Cola = require('../../assets/js/testigos-cola.js');

/**
 * JPEG minimo (SOI + APP1 Exif + EOI) con IFD0 {Make, Model, Software, DateTime?, ExifIFD, GPS?}.
 * `little` elige el orden de bytes del TIFF (II/MM).
 */
function construirJpeg({ little = true, make, model, software, dateTime, dateTimeOriginal, gps } = {}) {
    const u16 = (v) => { const b = Buffer.alloc(2); little ? b.writeUInt16LE(v) : b.writeUInt16BE(v); return b; };
    const u32 = (v) => { const b = Buffer.alloc(4); little ? b.writeUInt32LE(v) : b.writeUInt32BE(v); return b; };
    const ascii = (t) => Buffer.from(t + '\0', 'latin1');

    // Un IFD: entradas {tag, tipo, cuenta, datos(Buffer)}; los datos > 4 bytes van tras el IFD.
    function ifd(entradas, desplazamientoBase) {
        entradas.sort((a, b) => a.tag - b.tag);
        let cuerpo = Buffer.concat([u16(entradas.length)]);
        let extra = Buffer.alloc(0);
        const inicioExtra = desplazamientoBase + 2 + entradas.length * 12 + 4;

        for (const e of entradas) {
            let valor;

            if (e.datos.length <= 4) {
                valor = Buffer.concat([e.datos, Buffer.alloc(4 - e.datos.length)]);
            } else {
                valor = u32(inicioExtra + extra.length);
                extra = Buffer.concat([extra, e.datos]);
            }

            cuerpo = Buffer.concat([cuerpo, u16(e.tag), u16(e.tipo), u32(e.cuenta), valor]);
        }

        return Buffer.concat([cuerpo, u32(0), extra]);
    }

    const texto = (tag, t) => ({ tag, tipo: 2, cuenta: t.length + 1, datos: ascii(t) });
    const racionales = (valores) => Buffer.concat(valores.flatMap((v) => [u32(v), u32(1)]));

    // Se calculan los tamanos de los sub-IFD primero para conocer sus desplazamientos.
    const exifEntradas = dateTimeOriginal ? [texto(0x9003, dateTimeOriginal)] : [];
    const gpsEntradas = gps ? [
        texto(1, gps.latRef), { tag: 2, tipo: 5, cuenta: 3, datos: racionales(gps.lat) },
        texto(3, gps.lngRef), { tag: 4, tipo: 5, cuenta: 3, datos: racionales(gps.lng) },
    ] : [];
    const ifd0Entradas = [];

    if (make) ifd0Entradas.push(texto(0x010F, make));
    if (model) ifd0Entradas.push(texto(0x0110, model));
    if (software) ifd0Entradas.push(texto(0x0131, software));
    if (dateTime) ifd0Entradas.push(texto(0x0132, dateTime));

    // Marcadores de posicion (valor LONG inline) para medir el IFD0.
    if (exifEntradas.length) ifd0Entradas.push({ tag: 0x8769, tipo: 4, cuenta: 1, datos: u32(0) });
    if (gpsEntradas.length) ifd0Entradas.push({ tag: 0x8825, tipo: 4, cuenta: 1, datos: u32(0) });

    const largoIfd0 = ifd(ifd0Entradas.map((e) => ({ ...e })), 8).length;
    const desplazamientoExif = 8 + largoIfd0;
    const bloqueExif = exifEntradas.length ? ifd(exifEntradas, desplazamientoExif) : Buffer.alloc(0);
    const desplazamientoGps = desplazamientoExif + bloqueExif.length;
    const bloqueGps = gpsEntradas.length ? ifd(gpsEntradas, desplazamientoGps) : Buffer.alloc(0);

    for (const e of ifd0Entradas) {
        if (e.tag === 0x8769) e.datos = u32(desplazamientoExif);
        if (e.tag === 0x8825) e.datos = u32(desplazamientoGps);
    }

    const tiff = Buffer.concat([
        Buffer.from(little ? 'II' : 'MM', 'latin1'), u16(42), u32(8),
        ifd(ifd0Entradas, 8), bloqueExif, bloqueGps,
    ]);
    const app1 = Buffer.concat([Buffer.from('Exif\0\0', 'latin1'), tiff]);
    const longitud = Buffer.alloc(2);
    longitud.writeUInt16BE(app1.length + 2);

    return Buffer.concat([Buffer.from([0xFF, 0xD8, 0xFF, 0xE1]), longitud, app1, Buffer.from([0xFF, 0xD9])]);
}

test('exif: lee DateTimeOriginal, Software, Make y Model de un JPEG little-endian', () => {
    const jpeg = construirJpeg({
        make: 'samsung', model: 'SM-A515F', software: 'Adobe Photoshop 24.0',
        dateTime: '2026:12:08 09:00:00', dateTimeOriginal: '2026:12:07 14:30:05',
    });

    assert.deepEqual(Cola.leerExif(jpeg), {
        fecha: '2026-12-07 14:30:05', software: 'Adobe Photoshop 24.0', make: 'samsung', model: 'SM-A515F',
    });
});

test('exif: acepta ArrayBuffer y orden de bytes big-endian', () => {
    const jpeg = construirJpeg({ little: false, software: 'Snapseed', dateTimeOriginal: '2026:12:07 08:00:00' });
    const buffer = jpeg.buffer.slice(jpeg.byteOffset, jpeg.byteOffset + jpeg.byteLength);

    assert.deepEqual(Cola.leerExif(buffer), { fecha: '2026-12-07 08:00:00', software: 'Snapseed' });
});

test('exif: sin DateTimeOriginal usa DateTime (IFD0)', () => {
    const jpeg = construirJpeg({ dateTime: '2026:12:07 10:11:12' });

    assert.equal(Cola.leerExif(jpeg).fecha, '2026-12-07 10:11:12');
});

test('exif: GPS con su referencia (S y W son negativos)', () => {
    const jpeg = construirJpeg({ make: 'x', gps: { latRef: 'N', lat: [7, 5, 24], lngRef: 'W', lng: [70, 45, 33] } });
    const exif = Cola.leerExif(jpeg);

    assert.ok(Math.abs(exif.gps_lat - (7 + 5 / 60 + 24 / 3600)) < 1e-9);
    assert.ok(Math.abs(exif.gps_lng - -(70 + 45 / 60 + 33 / 3600)) < 1e-9);

    const sur = Cola.leerExif(construirJpeg({ gps: { latRef: 'S', lat: [1, 0, 0], lngRef: 'E', lng: [2, 0, 0] } }));

    assert.equal(sur.gps_lat, -1);
    assert.equal(sur.gps_lng, 2);
});

test('exif: JPEG sin EXIF, PNG, HEIC, vacio o basura devuelven {}', () => {
    const sinExif = Buffer.from([0xFF, 0xD8, 0xFF, 0xDB, 0x00, 0x04, 0x00, 0x00, 0xFF, 0xDA, 0x00, 0x02, 0xFF, 0xD9]);
    const png = Buffer.concat([Buffer.from([0x89]), Buffer.from('PNG\r\n\x1a\n', 'latin1'), Buffer.alloc(32)]);
    const heic = Buffer.concat([Buffer.alloc(4), Buffer.from('ftypheic', 'latin1'), Buffer.alloc(64)]);

    assert.deepEqual(Cola.leerExif(sinExif), {});
    assert.deepEqual(Cola.leerExif(png), {});
    assert.deepEqual(Cola.leerExif(heic), {});
    assert.deepEqual(Cola.leerExif(Buffer.alloc(0)), {});
    assert.deepEqual(Cola.leerExif(null), {});
    assert.deepEqual(Cola.leerExif(Buffer.from('esto no es una imagen')), {});
});

test('exif: un EXIF truncado o corrupto no lanza', () => {
    const jpeg = construirJpeg({ make: 'samsung', software: 'GIMP 2.10', dateTimeOriginal: '2026:12:07 14:30:05' });

    for (const corte of [12, 20, 30, 45, jpeg.length - 20]) {
        assert.doesNotThrow(() => Cola.leerExif(jpeg.subarray(0, corte)));
    }

    const corrupto = Buffer.from(jpeg);
    corrupto.fill(0xFF, 20, 60);

    assert.doesNotThrow(() => Cola.leerExif(corrupto));
});

test('exif: la fecha en ceros ("0000:00:00") se ignora', () => {
    assert.deepEqual(Cola.leerExif(construirJpeg({ dateTimeOriginal: '0000:00:00 00:00:00' })), {});
});

test('origen: camara solo con captura y archivo reciente; lo demas es galeria', () => {
    const ahora = 1_800_000_000_000;

    assert.equal(Cola.clasificarOrigen(true, ahora - 30_000, ahora), 'camara');
    assert.equal(Cola.clasificarOrigen(true, ahora - 3 * 60_000, ahora), 'galeria', 'capture ignorado por el navegador: archivo viejo');
    assert.equal(Cola.clasificarOrigen(false, ahora - 10_000, ahora), 'galeria');
    assert.equal(Cola.clasificarOrigen(true, NaN, ahora), 'galeria');
});

test('metadatosDeArchivo: lee el EXIF del archivo original y registra origen y fecha del archivo', async () => {
    const jpeg = construirJpeg({ software: 'Adobe Photoshop 24.0', dateTimeOriginal: '2026:12:07 14:30:05' });
    const archivo = new Blob([jpeg], { type: 'image/jpeg' });
    Object.defineProperty(archivo, 'lastModified', { value: Date.UTC(2026, 11, 7, 19, 30, 10) });

    const meta = await Cola.metadatosDeArchivo(archivo, true, Date.UTC(2026, 11, 7, 19, 30, 40));

    assert.equal(meta.origen, 'camara');
    assert.equal(meta.file_last_modified, '2026-12-07T19:30:10.000Z');
    assert.deepEqual(meta.exif, { fecha: '2026-12-07 14:30:05', software: 'Adobe Photoshop 24.0' });
});

test('metadatosDeArchivo: un PNG o un archivo ilegible da exif {} sin fallar', async () => {
    const png = new Blob([Buffer.concat([Buffer.from([0x89]), Buffer.from('PNG', 'latin1'), Buffer.alloc(40)])], { type: 'image/png' });
    const meta = await Cola.metadatosDeArchivo(png, false);

    assert.deepEqual(meta.exif, {});
    assert.equal(meta.origen, 'galeria');

    const roto = { lastModified: 5, slice() { throw new Error('no se puede leer'); } };
    const metaRoto = await Cola.metadatosDeArchivo(roto, false);

    assert.deepEqual(metaRoto.exif, {});
});
