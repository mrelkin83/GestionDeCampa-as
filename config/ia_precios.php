<?php

declare(strict_types=1);

/**
 * Precios de la IA por modelo, en USD por millon de tokens (Fase D4).
 *
 * Orden de resolucion del precio de una lectura (ver PreciosIaService):
 *   1. Sobrescritura guardada en la BD para ese proveedor + modelo (Ajustes > IA).
 *   2. Esta tabla, por modelo.
 *   3. Desconocido: el costo se marca "desconocido" y el presupuesto diario lo cuenta con
 *      el precio 'conservador' (ver abajo), de modo que la falta de precio nunca permite
 *      superar el tope.
 *
 * Los precios que antes estaban fijos por proveedor (columnas precio_*_millon de
 * ia_proveedores y ANTHROPIC_PRECIO_*_MTOK del .env) YA NO se usan para calcular costos:
 * un precio por proveedor no corresponde al modelo realmente usado (p. ej. 2/10 USD
 * configurados para Sonnet aplicados a una lectura hecha con Opus).
 *
 * Valores: precio de lista de la API de Anthropic (primera parte) segun la referencia oficial
 * de modelos consultada el 2026-12-07 (tabla "Current Models", cache del 2026-11-03).
 * VERIFICAR ANTES DEL DIA D en https://platform.claude.com (Pricing): los precios cambian.
 *
 * Un proveedor revendedor (p. ej. OneProvider) puede cobrar distinto: en la medicion del
 * 2026-12-07 (10 actas, Opus 5.5 + mosaico + relectura) el saldo del proveedor bajo ~1,9 veces
 * lo que dan estos precios. Para ese proveedor fije su precio real en Ajustes > IA (proveedor +
 * modelo); la sobrescritura de la BD tiene prioridad sobre esta tabla.
 *
 * Claude en Amazon Bedrock y en Google Vertex AI: el id se normaliza antes de buscar el precio
 * (ProveedorNube::normalizarModelo), asi 'anthropic.claude-sonnet-5-5', 'us.anthropic.claude-sonnet-5-5',
 * 'global.anthropic.claude-sonnet-5-5' y 'claude-sonnet-5-5@version' cuestan lo mismo que 'claude-sonnet-5-5'.
 * ASUNCION SIN VERIFICAR: el precio de lista en Bedrock/Vertex coincide con el de la API de Anthropic
 * (el perfil regional/geo puede llevar un recargo: confirmelo en la consola del proveedor y, si difiere,
 * fije el precio real en Ajustes > IA para ese proveedor + modelo; la sobrescritura de la BD gana).
 *
 * Las claves son prefijos del id del modelo: 'claude-opus-5-5' tambien casa con
 * 'claude-opus-5-5-20261101' (gana el prefijo mas largo).
 */
return [
    'modelos' => [
        'claude-opus-5-5' => ['entrada' => 4.0, 'salida' => 20.0],
        'claude-sonnet-5-5' => ['entrada' => 2.0, 'salida' => 10.0],
        'claude-haiku-5-5' => ['entrada' => 0.10, 'salida' => 0.50], // hasta 100K tokens de entrada
        'claude-fable-5-2' => ['entrada' => 8.0, 'salida' => 40.0],
    ],

    /*
     * Precio pesimista para contar contra el tope diario las lecturas sin precio. No es el
     * precio de ningun modelo actual: es un techo deliberadamente alto (el de la familia
     * Opus 4) para no subestimar el gasto. Decision: ante la duda se gasta "de mas" en el
     * papel (el tope se alcanza antes), nunca "de menos".
     */
    'conservador' => ['entrada' => 15.0, 'salida' => 75.0],
];
