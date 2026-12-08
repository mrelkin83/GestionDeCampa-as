<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Call center: cola de llamadas del operador.
 *
 * IMPORTANTE: la plataforma NO marca ni graba llamadas. El operador llama desde su propio telefono (el numero de la
 * pantalla es un enlace tel:) y registra aqui el resultado. Nada de lo que se configura abajo cambia eso.
 */
return [
    /** Horario permitido para ASIGNAR llamadas (hora local de la aplicacion, formato HH:MM). Fuera de el, "Siguiente llamada" no asigna. */
    'horario_inicio' => (string) Env::get('CALLCENTER_HORA_INICIO', '08:00'),
    'horario_fin' => (string) Env::get('CALLCENTER_HORA_FIN', '20:00'),

    /** Minutos que un operador tiene para resolver una llamada asignada; pasado el plazo, la persona vuelve a la cola. */
    'asignacion_minutos' => (int) Env::get('CALLCENTER_ASIGNACION_MINUTOS', 15),

    /** Intentos resueltos maximos por persona y campana de llamadas (una campana de llamadas puede fijar el suyo). */
    'max_intentos' => (int) Env::get('CALLCENTER_MAX_INTENTOS', 3),

    /** Minutos de espera antes de reintentar a quien no contesto, estaba ocupado o dejo buzon. */
    'espera_reintento_minutos' => (int) Env::get('CALLCENTER_ESPERA_REINTENTO_MIN', 120),

    /** Si el operador elige "volver a llamar" sin fecha, se programa dentro de estos minutos. */
    'volver_a_llamar_minutos' => (int) Env::get('CALLCENTER_VOLVER_A_LLAMAR_MIN', 240),

    /** Filas por pagina en las listas de gestion. */
    'por_pagina' => 20,
];
