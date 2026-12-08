<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Comunicaciones: bajas (opt-out) por palabra clave y enlace de baja en el correo.
 *
 * Un mensaje ENTRANTE (SMS o WhatsApp) cuyo texto completo, ya sin tildes, mayusculas ni signos, coincide con alguna de
 * estas palabras o frases se toma como peticion de baja: se revoca la autorizacion del titular con fecha y medio, queda
 * en auditoria y se registra la baja del canal por donde llego. Se compara el texto COMPLETO, no un fragmento: "no puedo
 * ir manana" NO es una baja.
 */
return [
    /**
     * Lista separada por comas en COMUNICACION_PALABRAS_BAJA (por defecto, las de abajo). Se normalizan al cargarlas:
     * "No más" y "no mas" son lo mismo. Si la variable queda vacia se usa la lista por defecto: no se puede dejar al
     * titular sin forma de darse de baja.
     */
    'palabras_baja' => array_values(array_filter(array_map(
        'trim',
        explode(',', (string) Env::get(
            'COMUNICACION_PALABRAS_BAJA',
            'stop,baja,no,parar,cancelar,salir,detener,unsubscribe,no mas,darme de baja,dar de baja'
        ))
    ), static fn (string $p): bool => $p !== '')) ?: ['stop', 'baja', 'no', 'parar', 'cancelar', 'salir', 'detener', 'unsubscribe', 'no mas'],

    /** Dias de vigencia del enlace de baja que se agrega a los correos (el enlace firmado caduca). 0 = no caduca. */
    'enlace_baja_dias' => (int) Env::get('COMUNICACION_ENLACE_BAJA_DIAS', 0),
];
