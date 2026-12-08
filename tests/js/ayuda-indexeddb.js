/**
 * IndexedDB falso en memoria para las pruebas de la cola de la PWA de testigos (copia de la ayuda de
 * testigos-novedades.test.js; lo justo para la cola).
 */
'use strict';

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

module.exports = { crearIndexedDBFalso };
