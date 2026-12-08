<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Control de topes de gasto y de donacion (Entrega 4).
 *
 * Los VALORES de los topes los digita la campana en /finanzas/topes; aqui solo
 * se configura como reacciona el sistema cuando el consumo se acerca o supera
 * el tope. Nada de esto cambia cifras: son umbrales de aviso.
 */
return [
    /**
     * Porcentajes del tope que disparan cada nivel de aviso.
     *  - aviso:   banda amarilla (por defecto 80 %).
     *  - critico: banda naranja (90 %).
     *  - tope:    100 %. Superarlo (estrictamente) exige confirmacion explicita y un motivo
     *             (queda en auditoria), o se bloquea si 'bloqueo_duro' esta activo.
     */
    'umbrales' => [
        'aviso' => 80.0,
        'critico' => 90.0,
        'tope' => 100.0,
    ],

    /**
     * false (por defecto): superar el tope NO se bloquea; la persona debe confirmar y dar un motivo.
     * true: superar el tope se rechaza (decision de la campana). Variable de entorno FINANZAS_BLOQUEO_DURO.
     */
    'bloqueo_duro' => filter_var(Env::get('FINANZAS_BLOQUEO_DURO', 'false'), FILTER_VALIDATE_BOOLEAN),

    /** Estados de un gasto que cuentan como EJECUTADO (dinero ya comprometido en firme). */
    'estados_gasto_ejecutado' => ['aprobado', 'pagado', 'reportado_cne'],

    /** Estados de un gasto que cuentan como COMPROMETIDO (aun por aprobar). */
    'estados_gasto_comprometido' => ['pendiente'],

    /** Longitud minima del motivo exigido al superar un tope. */
    'motivo_minimo' => 10,
];
