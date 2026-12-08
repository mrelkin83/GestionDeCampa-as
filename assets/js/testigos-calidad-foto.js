/**
 * Control de calidad de la foto del E-14 en la PWA de testigos (Fase F1).
 *
 * Revisa la foto ANTES de enviarla, sin red y sin librerias: sobre una version reducida
 * (lado largo 800 px) y en escala de grises mide resolucion, brillo, contraste, nitidez
 * (varianza del Laplaciano) y proporcion, y decide:
 *
 *   'ok'    -> aceptada.
 *   'aviso' -> aceptada con un consejo.
 *   'mala'  -> RECHAZADA: no se puede enviar; se pide otra foto con el motivo concreto.
 *
 * Valvula de seguridad: tras INTENTOS_PARA_EXCEPCION rechazos seguidos del mismo acta se
 * ofrece "Enviar para revision manual" (con confirmacion explicita); esa foto viaja marcada
 * con calidad.forzada = true y el numero de intentos, y el servidor genera una alerta
 * de prioridad alta para que el coordinador pida la foto de nuevo.
 *
 * Los mismos criterios los aplica el servidor (app/Services/E14/CalidadFotoActa.php): si
 * cambias una formula o un umbral, cambialo en los dos (hay pruebas que los comparan).
 * Los umbrales por defecto estan aqui; el servidor puede sobrescribirlos con
 * data-calidad-foto en <body> (config/calidad_foto.php).
 *
 * Calibracion (ver docs y el reporte de la fase): se midio sobre el banco de 50 escaneos
 * de la Registraduria (0 % rechazadas) y sobre un banco degradado sintetico tipo celular.
 * Los umbrales de 'mala' son conservadores: solo casos claros. Un testigo frustrado en
 * la mesa es peor que una foto mediocre.
 *
 * Sin DOM ni localStorage en las funciones puras: se prueban con node:test.
 */
(function (raiz) {
    'use strict';

    /** Lado largo de la version sobre la que se mide. */
    var LADO_ANALISIS = 800;

    /** Luminancia (0-255) hasta la que un pixel cuenta como "casi negro". */
    var NEGRO_MAX = 25;

    /** Luminancia desde la que un pixel cuenta como "quemado". */
    var QUEMADO_MIN = 250;

    /** Rechazos seguidos tras los que se ofrece el envio para revision manual. */
    var INTENTOS_PARA_EXCEPCION = 3;

    /**
     * Umbrales por defecto ("malo" = rechazo, "aviso" = consejo).
     *   lado_corto : px del lado corto de la foto original. Un E-14 se lee bien desde ~800 px
     *                de ancho (el banco escaneado mide ~870 px de ancho); por debajo de 600 ya
     *                no se distinguen los digitos manuscritos.
     *   p95        : percentil 95 de la luminancia (lo blanco que sale el papel). Con luz normal > 150.
     *                Se usa en lugar de la media para que una mesa oscura en el encuadre no cuente como foto oscura.
     *   quemado_*  : hoja casi toda blanca (brillo muy alto Y contraste casi nulo). Un papel
     *                blanco bien iluminado tiene brillo alto, pero el texto aporta contraste.
     *   contraste  : desviacion estandar. Escaneo limpio ~85; foto normal 45-75.
     *   nitidez    : varianza del Laplaciano a 800 px. Escaneo ~30000; foto sintetica nitida 700-3300;
     *                con desenfoque creciente (y ruido de sensor) 470, 300, 230, 200 y ~115: los digitos
     *                manuscritos siguen legibles hasta ~200 y dejan de serlo hacia ~120. "malo" < 90 (ilegible
     *                sin duda), "aviso" < 300.
     *   aspecto    : ancho/alto. El E-14 es un documento vertical alto (~0.33-0.75).
     */
    var UMBRALES = {
        lado_corto_malo: 600,
        lado_corto_aviso: 800,
        p95_malo: 70,
        p95_aviso: 120,
        quemado_brillo_malo: 245,
        quemado_contraste_malo: 18,
        quemado_brillo_aviso: 238,
        quemado_contraste_aviso: 35,
        contraste_malo: 14,
        contraste_aviso: 28,
        nitidez_malo: 90,
        nitidez_aviso: 300,
        aspecto_malo: 1.6,
        aspecto_aviso: 1.1
    };

    /** Texto para el testigo: que paso y como corregirlo. */
    var TEXTOS = {
        resolucion_baja: {
            corto: 'resolucion insuficiente',
            consejo: 'La foto tiene muy pocos pixeles. Usa la camara trasera con la resolucion normal (sin zoom digital ni modo ahorro).'
        },
        oscura: {
            corto: 'muy oscura',
            consejo: 'Hay poca luz. Acercate a una ventana o lampara, sin que tu sombra tape el acta.'
        },
        sobreexpuesta: {
            corto: 'sobreexpuesta (demasiada luz)',
            consejo: 'La hoja sale quemada. Apaga el flash, evita el reflejo directo y toma la foto de frente.'
        },
        poco_contraste: {
            corto: 'poco contraste',
            consejo: 'El texto casi no se distingue del papel. Mejora la luz y toma la foto de frente, sin sombras sobre la hoja.'
        },
        borrosa: {
            corto: 'borrosa',
            consejo: 'La foto salio movida o sin enfoque. Apoya los codos, toca la pantalla para enfocar el acta y espera un segundo antes de disparar.'
        },
        apaisada: {
            corto: 'acta incompleta o de lado',
            consejo: 'Gira el celular a vertical y encuadra el acta completa, con las 4 esquinas visibles.'
        }
    };

    /* ----------------------------------------------------------------
     * Funciones puras
     * ---------------------------------------------------------------- */

    /** Une los umbrales por defecto con los que diga el servidor (solo numeros validos y claves conocidas). */
    function umbralesDe(extra) {
        var resultado = {};
        var clave;

        for (clave in UMBRALES) {
            if (Object.prototype.hasOwnProperty.call(UMBRALES, clave)) {
                resultado[clave] = UMBRALES[clave];
            }
        }

        if (typeof extra === 'string') {
            try {
                extra = JSON.parse(extra);
            } catch (e) {
                extra = null;
            }
        }

        if (extra && typeof extra === 'object') {
            for (clave in extra) {
                if (Object.prototype.hasOwnProperty.call(resultado, clave) && typeof extra[clave] === 'number' && isFinite(extra[clave])) {
                    resultado[clave] = extra[clave];
                }
            }
        }

        return resultado;
    }

    /** Tamano de la version de analisis: lado largo LADO_ANALISIS (nunca se agranda). */
    function dimensionesAnalisis(ancho, alto, lado) {
        var tope = lado || LADO_ANALISIS;
        var largo = Math.max(ancho, alto);

        if (!(largo > 0)) {
            return { ancho: 0, alto: 0 };
        }

        var escala = Math.min(1, tope / largo);

        return {
            ancho: Math.max(3, Math.round(ancho * escala)),
            alto: Math.max(3, Math.round(alto * escala))
        };
    }

    /** RGBA (Uint8ClampedArray de getImageData) a luminancia 0-255, igual que el servidor. */
    function aGrises(rgba, ancho, alto) {
        var n = ancho * alto;
        var gris = new Uint8Array(n);

        for (var i = 0, p = 0; i < n; i++, p += 4) {
            gris[i] = Math.floor((rgba[p] * 299 + rgba[p + 1] * 587 + rgba[p + 2] * 114) / 1000);
        }

        return gris;
    }

    function redondear(valor, decimales) {
        var f = Math.pow(10, decimales);

        return Math.round(valor * f) / f;
    }

    /** Brillo, % oscuro, % quemado, contraste y nitidez de una imagen en grises. */
    function calcularMetricas(gris, ancho, alto) {
        var n = ancho * alto;
        var suma = 0;
        var sumaCuadrados = 0;
        var oscuros = 0;
        var quemados = 0;
        var histograma = new Uint32Array(256);
        var i;

        for (i = 0; i < n; i++) {
            var l = gris[i];
            suma += l;
            sumaCuadrados += l * l;
            histograma[l]++;

            if (l <= NEGRO_MAX) {
                oscuros++;
            } else if (l >= QUEMADO_MIN) {
                quemados++;
            }
        }

        var p95 = 255;
        var acumulado = 0;

        for (var nivel = 0; nivel < 256; nivel++) {
            acumulado += histograma[nivel];

            if (acumulado >= 0.95 * n) {
                p95 = nivel;
                break;
            }
        }

        var brillo = suma / n;
        var contraste = Math.sqrt(Math.max(0, sumaCuadrados / n - brillo * brillo));

        // Varianza del Laplaciano (4 vecinos) en el interior.
        var sl = 0;
        var sl2 = 0;
        var m = 0;

        for (var y = 1; y < alto - 1; y++) {
            var fila = y * ancho;

            for (var x = 1; x < ancho - 1; x++) {
                var k = fila + x;
                var v = gris[k - ancho] + gris[k + ancho] + gris[k - 1] + gris[k + 1] - 4 * gris[k];
                sl += v;
                sl2 += v * v;
                m++;
            }
        }

        var nitidez = m > 0 ? Math.max(0, sl2 / m - Math.pow(sl / m, 2)) : 0;

        return {
            brillo: redondear(brillo, 2),
            p95: p95,
            pct_oscuro: redondear(100 * oscuros / n, 2),
            pct_quemado: redondear(100 * quemados / n, 2),
            contraste: redondear(contraste, 2),
            nitidez: redondear(nitidez, 2)
        };
    }

    function incluye(lista, valor) {
        return lista.indexOf(valor) !== -1;
    }

    /**
     * Decide el nivel a partir de las metricas (misma logica que CalidadFotoActa::clasificar).
     *
     * @param {object} m  {lado_corto, brillo, contraste, nitidez, aspecto, ...}
     * @param {object} u  umbrales (umbralesDe)
     * @returns {{nivel: string, motivos: string[], metricas: object}}
     */
    function clasificar(m, u) {
        var umbrales = u || UMBRALES;
        var malos = [];
        var avisos = [];

        var lado = Number(m.lado_corto) || 0;

        if (lado > 0 && lado < umbrales.lado_corto_malo) {
            malos.push('resolucion_baja');
        } else if (lado > 0 && lado < umbrales.lado_corto_aviso) {
            avisos.push('resolucion_baja');
        }

        var brillo = m.brillo === undefined ? 128 : Number(m.brillo);
        var contraste = m.contraste === undefined ? 100 : Number(m.contraste);

        var p95 = m.p95 === undefined ? 255 : Number(m.p95);

        if (p95 < umbrales.p95_malo) {
            malos.push('oscura');
        } else if (p95 < umbrales.p95_aviso) {
            avisos.push('oscura');
        }

        if (brillo > umbrales.quemado_brillo_malo && contraste < umbrales.quemado_contraste_malo) {
            malos.push('sobreexpuesta');
        } else if (brillo > umbrales.quemado_brillo_aviso && contraste < umbrales.quemado_contraste_aviso) {
            avisos.push('sobreexpuesta');
        }

        // El contraste bajo no se suma al de una foto ya clasificada como oscura o quemada.
        if (!incluye(malos, 'oscura') && !incluye(malos, 'sobreexpuesta')) {
            if (contraste < umbrales.contraste_malo) {
                malos.push('poco_contraste');
            } else if (contraste < umbrales.contraste_aviso && !incluye(avisos, 'sobreexpuesta')) {
                avisos.push('poco_contraste');
            }
        }

        var nitidez = m.nitidez === undefined ? 1000 : Number(m.nitidez);

        if (nitidez < umbrales.nitidez_malo) {
            malos.push('borrosa');
        } else if (nitidez < umbrales.nitidez_aviso) {
            avisos.push('borrosa');
        }

        var aspecto = m.aspecto === undefined ? 0.5 : Number(m.aspecto);

        if (aspecto > umbrales.aspecto_malo) {
            malos.push('apaisada');
        } else if (aspecto > umbrales.aspecto_aviso) {
            avisos.push('apaisada');
        }

        var todos = [];
        malos.concat(avisos).forEach(function (motivo) {
            if (!incluye(todos, motivo)) {
                todos.push(motivo);
            }
        });

        return {
            nivel: malos.length > 0 ? 'mala' : (avisos.length > 0 ? 'aviso' : 'ok'),
            motivos: todos,
            metricas: m
        };
    }

    /**
     * Analiza los pixeles ya reducidos (ImageData). `original` son las dimensiones de la foto
     * tal como salio de la camara (la resolucion se mide ahi, no en la version reducida).
     */
    function analizarPixeles(datos, original, umbrales) {
        var gris = aGrises(datos.data, datos.width, datos.height);
        var metricas = calcularMetricas(gris, datos.width, datos.height);
        var ancho = original && original.ancho > 0 ? original.ancho : datos.width;
        var alto = original && original.alto > 0 ? original.alto : datos.height;

        metricas.ancho = ancho;
        metricas.alto = alto;
        metricas.lado_corto = Math.min(ancho, alto);
        metricas.aspecto = redondear(ancho / alto, 3);

        return clasificar(metricas, umbrales || UMBRALES);
    }

    /**
     * Integracion con el navegador: dibuja `fuente` (canvas, bitmap o imagen) reducida a
     * LADO_ANALISIS, lee los pixeles y analiza. `crearLienzo(ancho, alto)` es inyectable para
     * las pruebas; por defecto crea un <canvas>. Devuelve null si algo falla (el analisis nunca
     * debe impedir el envio: sin resultado, la foto se acepta y el servidor la evalua).
     */
    function analizarFuente(fuente, anchoOriginal, altoOriginal, umbrales, crearLienzo) {
        try {
            var medidas = dimensionesAnalisis(anchoOriginal, altoOriginal);
            var lienzo = crearLienzo
                ? crearLienzo(medidas.ancho, medidas.alto)
                : (function () {
                    var c = raiz.document.createElement('canvas');
                    c.width = medidas.ancho;
                    c.height = medidas.alto;

                    return c;
                })();
            var contexto = lienzo.getContext('2d', { willReadFrequently: true });

            if ('imageSmoothingQuality' in contexto) {
                contexto.imageSmoothingQuality = 'high';
            }

            contexto.drawImage(fuente, 0, 0, medidas.ancho, medidas.alto);

            var datos = contexto.getImageData(0, 0, medidas.ancho, medidas.alto);
            var resultado = analizarPixeles(datos, { ancho: anchoOriginal, alto: altoOriginal }, umbrales);

            lienzo.width = 0;
            lienzo.height = 0;

            return resultado;
        } catch (e) {
            return null;
        }
    }

    /** Texto para mostrar al testigo: titulo, motivos concretos y su consejo. */
    function mensajeRechazo(resultado) {
        var motivos = (resultado && resultado.motivos) || [];
        var detalle = motivos.filter(function (motivo) {
            return TEXTOS[motivo];
        }).map(function (motivo) {
            return { motivo: motivo, texto: TEXTOS[motivo].corto, consejo: TEXTOS[motivo].consejo };
        });

        return {
            titulo: 'Foto rechazada: no se puede leer bien',
            motivos: detalle
        };
    }

    /** Consejo corto para una foto aceptada con aviso (una linea). */
    function textoAviso(resultado) {
        return ((resultado && resultado.motivos) || []).filter(function (motivo) {
            return TEXTOS[motivo];
        }).map(function (motivo) {
            return TEXTOS[motivo].corto + ': ' + TEXTOS[motivo].consejo;
        }).join(' ');
    }

    /**
     * Lo que viaja al servidor por foto (compacto). `forzada`/`intentos` solo si la foto se
     * envia por la valvula de excepcion. Devuelve {} si no hubo analisis.
     */
    function resumenParaServidor(resultado, forzada, intentos) {
        if (!resultado || typeof resultado !== 'object') {
            return {};
        }

        var m = resultado.metricas || {};
        var resumen = {
            version: 1,
            nivel: resultado.nivel,
            motivos: resultado.motivos || [],
            metricas: {
                lado_corto: m.lado_corto,
                brillo: m.brillo,
                p95: m.p95,
                pct_oscuro: m.pct_oscuro,
                pct_quemado: m.pct_quemado,
                contraste: m.contraste,
                nitidez: m.nitidez,
                aspecto: m.aspecto
            }
        };

        if (forzada === true) {
            resumen.forzada = true;
            resumen.intentos = Number(intentos) || INTENTOS_PARA_EXCEPCION;
        }

        return resumen;
    }

    /**
     * Cuenta los rechazos seguidos por acta (clave). Guarda en `almacen` (algo con
     * getItem/setItem/removeItem, p.ej. sessionStorage) para sobrevivir a una recarga; si no
     * hay almacen, en memoria.
     */
    function crearContadorRechazos(almacen) {
        var memoria = {};
        var prefijo = 'testigos.calidad.rechazos.';

        function leer(clave) {
            try {
                if (almacen) {
                    var valor = almacen.getItem(prefijo + clave);

                    return valor === null || valor === undefined ? 0 : (parseInt(valor, 10) || 0);
                }
            } catch (e) {
                // Almacen no disponible: se usa la memoria.
            }

            return memoria[clave] || 0;
        }

        function escribir(clave, valor) {
            memoria[clave] = valor;

            try {
                if (almacen) {
                    if (valor > 0) {
                        almacen.setItem(prefijo + clave, String(valor));
                    } else {
                        almacen.removeItem(prefijo + clave);
                    }
                }
            } catch (e) {
                // Sin almacen: queda en memoria.
            }
        }

        return {
            intentos: leer,
            registrar: function (clave) {
                var n = leer(clave) + 1;
                escribir(clave, n);

                return n;
            },
            reiniciar: function (clave) {
                escribir(clave, 0);
            },
            permiteExcepcion: function (clave) {
                return leer(clave) >= INTENTOS_PARA_EXCEPCION;
            }
        };
    }

    var exportado = {
        LADO_ANALISIS: LADO_ANALISIS,
        NEGRO_MAX: NEGRO_MAX,
        QUEMADO_MIN: QUEMADO_MIN,
        INTENTOS_PARA_EXCEPCION: INTENTOS_PARA_EXCEPCION,
        UMBRALES: UMBRALES,
        TEXTOS: TEXTOS,
        umbralesDe: umbralesDe,
        dimensionesAnalisis: dimensionesAnalisis,
        aGrises: aGrises,
        calcularMetricas: calcularMetricas,
        clasificar: clasificar,
        analizarPixeles: analizarPixeles,
        analizarFuente: analizarFuente,
        mensajeRechazo: mensajeRechazo,
        textoAviso: textoAviso,
        resumenParaServidor: resumenParaServidor,
        crearContadorRechazos: crearContadorRechazos
    };

    raiz.TestigosCalidadFoto = exportado;

    if (typeof module !== 'undefined' && module.exports) {
        module.exports = exportado;
    }
})(typeof self !== 'undefined' ? self : (typeof window !== 'undefined' ? window : globalThis));
