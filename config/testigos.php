<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Modulo de testigos electorales (Fase C).
 */
return [
    /**
     * Distancia maxima, en metros, entre el telefono del testigo y las
     * coordenadas del puesto para dar por buena su llegada. Pasada esa
     * distancia la llegada se registra igual, pero queda marcada "fuera de
     * rango" en la respuesta y en el tablero. Ajustable con
     * TESTIGO_LLEGADA_RADIO_M.
     */
    'llegada_radio_m' => (int) Env::get('TESTIGO_LLEGADA_RADIO_M', 300),

    /**
     * Hasta este numero de filas (estimado al subir el archivo) la
     * importacion de testigos se procesa en la misma peticion; por encima
     * se encola en la cola `importaciones` (trabajo `testigos:importar`).
     */
    'umbral_en_linea' => 2000,

    /** Tamano maximo del archivo de importacion, en MB. */
    'max_archivo_mb' => 20,

    /** Extensiones aceptadas en la importacion. */
    'extensiones' => ['csv', 'xlsx', 'xls'],

    /** Cola donde se encolan las importaciones grandes (la misma que DIVIPOL). */
    'cola' => 'importaciones',

    /** Las importaciones reutilizan el directorio de archivos de DIVIPOL. */
    'directorio' => null,

    /**
     * Maximo de credenciales por PDF. dompdf arma el documento en memoria:
     * para mas, se filtra por puesto o municipio y se descarga por partes.
     */
    'credenciales_max' => 500,

    /** Filas por transaccion al importar. */
    'bloque' => 200,

    /**
     * Longitud de la contrasena inicial / codigo de acceso que genera el
     * sistema. Alfabeto sin caracteres ambiguos (sin 0/O, 1/I/l).
     */
    'clave_longitud' => 8,

    /**
     * Dominio del correo tecnico que se genera cuando el testigo no tiene
     * correo (users.email es obligatorio y unico): <cedula>@<dominio>. El
     * dominio .invalid esta reservado (RFC 2606): nunca recibira correo.
     */
    'correo_tecnico_dominio' => 'testigos.invalid',

    /**
     * Encabezados que reconoce la importacion, por campo logico. Se comparan
     * sin mayusculas, tildes, espacios ni signos (igual que DIVIPOL).
     */
    'importacion_columnas' => [
        'cedula' => ['cedula', 'cc', 'documento', 'numero documento', 'nro documento', 'identificacion'],
        'nombres' => ['nombres', 'nombre', 'primer nombre'],
        'apellidos' => ['apellidos', 'apellido'],
        'telefono' => ['telefono', 'celular', 'movil', 'tel'],
        'email' => ['email', 'correo', 'correo electronico', 'e-mail'],
        'municipio' => ['municipio', 'ciudad'],
        'puesto_codigo' => ['codigo puesto', 'codigo de puesto', 'puesto codigo', 'cod puesto', 'puesto'],
        'mesa' => ['mesa', 'numero mesa', 'nro mesa'],
        'tipo' => ['tipo', 'tipo testigo', 'tipo de testigo'],
    ],

    /**
     * Listado de testigos para la postulacion ante la Registraduria.
     *
     * NO hay plantilla oficial todavia: estas columnas son razonables, no
     * confirmadas. Cuando llegue el formato, basta con reordenar, renombrar
     * (`titulo`) o quitar columnas aqui; nada mas del codigo cambia.
     * `campo` es uno de: cedula, nombres, apellidos, telefono, correo,
     * departamento, municipio, puesto_codigo, puesto, direccion, mesa, tipo,
     * estado, campana.
     */
    'registraduria_columnas' => [
        ['campo' => 'cedula', 'titulo' => 'Cédula'],
        ['campo' => 'nombres', 'titulo' => 'Nombres'],
        ['campo' => 'apellidos', 'titulo' => 'Apellidos'],
        ['campo' => 'telefono', 'titulo' => 'Teléfono'],
        ['campo' => 'departamento', 'titulo' => 'Departamento'],
        ['campo' => 'municipio', 'titulo' => 'Municipio'],
        ['campo' => 'puesto', 'titulo' => 'Puesto de votación'],
        ['campo' => 'mesa', 'titulo' => 'Mesa'],
        ['campo' => 'tipo', 'titulo' => 'Tipo'],
    ],
];
