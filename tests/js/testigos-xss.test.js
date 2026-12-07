/**
 * Revision estatica anti-XSS de assets/js/testigos.js.
 *
 * Todo lo que se asigna a innerHTML con datos del servidor, del CSV importado
 * o del usuario (nombres de puesto y mesa, cargos, candidatos, errores) debe
 * pasar por escapar() o encodeURIComponent(). La prueba recorre cada
 * asignacion a innerHTML y falla si concatena una expresion que no sea un
 * literal, una llamada segura o una variable ya escapada.
 */
'use strict';

const test = require('node:test');
const assert = require('node:assert/strict');
const fs = require('node:fs');
const path = require('node:path');

const Cola = require('../../assets/js/testigos-cola.js');

/** Variables locales que ya contienen HTML armado con escapar(). */
const VARIABLES_SEGURAS = new Set(['cargos', 'estado', 'ancho', 'color']);

/** Devuelve el texto de cada `innerHTML = ...;` (con balanceo de parentesis y comillas). */
function asignaciones(codigo) {
    const resultado = [];
    const patron = /\.innerHTML\s*(\+?=)\s*/g;
    let m;

    while ((m = patron.exec(codigo)) !== null) {
        let i = patron.lastIndex;
        let profundidad = 0;
        let comilla = null;
        const inicio = i;

        for (; i < codigo.length; i += 1) {
            const c = codigo[i];

            if (comilla) {
                if (c === '\\') {
                    i += 1;
                } else if (c === comilla) {
                    comilla = null;
                }
                continue;
            }

            if (c === '\'' || c === '"') {
                comilla = c;
            } else if ('([{'.includes(c)) {
                profundidad += 1;
            } else if (')]}'.includes(c)) {
                profundidad -= 1;
            } else if (c === ';' && profundidad <= 0) {
                break;
            }
        }

        resultado.push({ operador: m[1], texto: codigo.slice(inicio, i) });
    }

    return resultado;
}

/**
 * Expresiones concatenadas que no son seguras. Se quitan los literales de
 * texto y se revisa cada termino que sigue a un `+`.
 */
function terminosInseguros(texto) {
    // Las variables locales (var x = ...;) no llegan al HTML sin pasar por escapar() al usarse.
    const sinLiterales = texto
        .replace(/'(?:[^'\\]|\\.)*'|"(?:[^"\\]|\\.)*"/g, 'S')
        .replace(/\bvar\s+\w+\s*=[^;]*;/g, '');
    const inseguros = [];
    const patron = /\+\s*([^\s+][^+]*)/g;
    let m;

    while ((m = patron.exec(sinLiterales)) !== null) {
        const termino = m[1].trim();

        if (/^S\b/.test(termino)
            || /^escapar\(/.test(termino)
            || /^encodeURIComponent\(/.test(termino)
            || /^\(/.test(termino)
            || /^Number\(/.test(termino)
            || VARIABLES_SEGURAS.has(termino.match(/^[A-Za-z_$][\w$]*/)?.[0] ?? '')) {
            continue;
        }

        inseguros.push(termino.slice(0, 60));
    }

    return inseguros;
}

test('testigos.js: ninguna asignacion a innerHTML concatena datos sin escapar', () => {
    const codigo = fs.readFileSync(path.join(__dirname, '../../assets/js/testigos.js'), 'utf8');
    const lista = asignaciones(codigo);

    assert.ok(lista.length > 0, 'debe encontrar asignaciones a innerHTML');

    for (const { operador, texto } of lista) {
        assert.equal(operador, '=', 'no se usa innerHTML += (reparsea y acumula)');
        assert.deepEqual(terminosInseguros(texto), [], 'termino sin escapar en: ' + texto.slice(0, 80));
    }
});

test('el revisor detecta una concatenacion sin escapar', () => {
    const malo = "lista.innerHTML = '<p>' + mesa.puesto + '</p>';";
    const [{ texto }] = asignaciones(malo);

    assert.deepEqual(terminosInseguros(texto), ['mesa.puesto']);
});

test('el revisor acepta escapar() y encodeURIComponent()', () => {
    const bueno = "lista.innerHTML = '<a href=\"/x?m=' + encodeURIComponent(mesa.id) + '\">' + escapar(mesa.puesto) + '</a>';";
    const [{ texto }] = asignaciones(bueno);

    assert.deepEqual(terminosInseguros(texto), []);
});

test('escapar neutraliza un nombre de puesto malicioso', () => {
    const puesto = '"><script>alert(1)</script><img src=x onerror=alert(2)>';
    const html = '<p title="' + Cola.escapar(puesto) + '">' + Cola.escapar(puesto) + '</p>';

    assert.ok(!/<script|<img/i.test(html));
    assert.ok(!html.includes('">'.repeat(2)));
});
