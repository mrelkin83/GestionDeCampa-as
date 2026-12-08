<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Resiliencia del proveedor de IA (Fase D4): cadena de respaldo, cortacircuitos,
 * reintento al conmutar y vigilancia de la cola 'ia'.
 */
return [
    // Un proveedor con error transitorio se reintenta N veces (tras una pausa corta) antes de pasar al siguiente.
    'reintentos_por_proveedor' => (int) Env::get('IA_REINTENTOS_PROVEEDOR', 1),
    'pausa_reintento_ms' => (int) Env::get('IA_PAUSA_REINTENTO_MS', 1500),

    // Cortacircuitos: N fallos transitorios dentro de una ventana de M minutos lo abren X minutos.
    'cortacircuitos' => [
        'fallos' => (int) Env::get('IA_CIRCUITO_FALLOS', 5),
        'ventana_minutos' => (int) Env::get('IA_CIRCUITO_VENTANA_MIN', 2),
        'abierto_minutos' => (int) Env::get('IA_CIRCUITO_ABIERTO_MIN', 3),
        // Segundos que una llamada de prueba (semiabierto) reserva el turno antes de que otra pueda probar.
        'reserva_prueba_segundos' => (int) Env::get('IA_CIRCUITO_RESERVA_PRUEBA_S', 300),
    ],

    // Si TODOS los proveedores caen, la lectura se reencola cada N segundos sin gastar intentos
    // del Worker, hasta que pasen H horas desde que se creo (entonces queda 'fallida' + revision humana).
    'caida_total' => [
        'reencolar_segundos' => (int) Env::get('IA_CAIDA_REENCOLAR_S', 120),
        'max_horas' => (int) Env::get('IA_CAIDA_MAX_HORAS', 6),
    ],

    // Alerta visible en el tablero del Dia D y estado "degradado" del health check.
    'cola_alerta_umbral' => (int) Env::get('IA_COLA_ALERTA_UMBRAL', 50),
];
