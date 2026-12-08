<?php

declare(strict_types=1);

/**
 * Movilizacion del dia D (logistica de transporte y seguimiento de participacion).
 *
 * UNIVERSO DE MOVILIZACION = votantes de la campana, activos (estado 'activo', no borrados), con puesto de
 * votacion asignado y con intencion de voto favorable. Esta es la decision que se tomo con los valores reales
 * de `votantes.intencion_voto` (a_favor, en_contra, indeciso, sin_definir):
 *
 *   - 'a_favor' siempre entra: es la persona que dijo que votara por la campana ("favorable").
 *   - 'indeciso' entra solo si su `probabilidad_voto` (0-100) es >= indeciso_probabilidad_minima: es el
 *     "probable", alguien a quien vale la pena recordarle que vote. Con el valor por defecto (60) un
 *     indeciso poco probable queda fuera. Ponga null para excluir a TODOS los indecisos, o 0 para
 *     incluirlos a todos.
 *   - 'sin_definir' y 'en_contra' no entran por defecto ("por definir" se puede incluir agregando
 *     'sin_definir' a intenciones_incluidas; no se recomienda: no se moviliza a quien no se ha contactado).
 *
 * Esto es participacion y logistica, no persuasion: el sistema nunca registra por quien voto una persona.
 */
return [
    // Intenciones que entran siempre al universo.
    'intenciones_incluidas' => ['a_favor'],

    // Un 'indeciso' entra si su probabilidad_voto es >= a este valor. null = ningun indeciso.
    'indeciso_probabilidad_minima' => 60,

    // Refresco automatico del tablero (segundos). Se acota a 30-60 en la pantalla.
    'refresco_segundos' => 45,

    // Tamano de pagina de la lista de pendientes y del marcador.
    'por_pagina' => 20,

    // Maximo de cedulas por importacion CSV.
    'importacion_max_filas' => 20000,
];
