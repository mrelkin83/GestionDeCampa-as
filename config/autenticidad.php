<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Autenticidad del E-14 (Fase G5): umbrales de las alertas anti-fraude.
 */
return [
    /**
     * Fragmentos (en minusculas) que, dentro del campo EXIF "Software" de la
     * foto, indican que la imagen paso por un editor. Ajustable con
     * AUTENTICIDAD_EDITORES (lista separada por comas).
     */
    'editores' => array_values(array_filter(array_map(
        'trim',
        explode(',', strtolower((string) Env::get(
            'AUTENTICIDAD_EDITORES',
            'photoshop,gimp,snapseed,picsart,lightroom,canva,pixlr,editor de fotos'
        )))
    ))),

    /** Metros entre el GPS del envio y el puesto a partir de los que se alerta. */
    'distancia_max_m' => (int) Env::get('AUTENTICIDAD_DISTANCIA_MAX_M', 500),

    /**
     * Bits distintos (de 256) entre dos huellas perceptuales a partir de los
     * que dos fotos dejan de considerarse la misma. Dos actas distintas de la
     * misma corporacion estuvieron a 16 bits o mas en las 100 actas reales de
     * prueba; la misma foto recomprimida o reescalada queda a pocos bits.
     */
    'hamming_max' => (int) Env::get('AUTENTICIDAD_HAMMING_MAX', 8),

    /** Hora (del dia siguiente a la eleccion) hasta la que una foto se considera "de la jornada". */
    'jornada_fin_hora' => 6,

    /**
     * Horas antes del envio (o del inicio de la jornada) a partir de las que una
     * foto se considera antigua (alerta FOTO_ANTIGUA). Se basa en la fecha del
     * EXIF o, si no hay, en la de modificacion del archivo que declara el telefono.
     */
    'foto_antigua_horas' => (int) Env::get('AUTENTICIDAD_FOTO_ANTIGUA_HORAS', 12),

    /** Tope de huellas perceptuales que se comparan por foto. */
    'max_comparaciones' => 100000,
];
