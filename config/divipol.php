<?php

declare(strict_types=1);

/**
 * Importador de DIVIPOL (division politica electoral): perfiles de archivo.
 *
 * Colombia tiene DOS sistemas de codigos incompatibles:
 *
 *   - DANE / DIVIPOLA: Antioquia 05, Bogota 11, Medellin 05001, 88 = San Andres.
 *   - Registraduria:   Antioquia 01, Bogota 16, Valle 31, 88 = CONSULADOS
 *                      (exterior; el "municipio" es un pais), Medellin 01001.
 *
 * La base usa DANE. Un perfil con `sistema` = 'registraduria' se resuelve
 * contra la base por nombre (y guarda el codigo de la Registraduria en
 * `codigo_registraduria` para la siguiente vez). Nunca se adivina: si un
 * municipio no se resuelve, la fila es un error.
 *
 * Codigo de puesto = DD(2) + MMM(3) + ZZ(2) + PP(2) = 9 caracteres. El
 * puesto PUEDE ser alfanumerico (0500199A1): siempre es texto, y si viene
 * numerico sin ceros se rellena por la izquierda. Zonas: 01..NN urbanas,
 * 90 puestos de concentracion, 98 carceles, 99 rural.
 *
 * Cada perfil define:
 *   - sistema:  'dane' | 'registraduria'.
 *   - exterior: true si el archivo es de consulados (se omite por completo
 *               hasta que exista la opcion `incluir_exterior`).
 *   - columnas: campo logico => alias de encabezado. La comparacion ignora
 *               mayusculas, tildes, espacios y signos, asi que 'NUM_MESAS',
 *               'Num Mesas' y 'núm. mesas' son el mismo alias.
 *   - firma:    campos logicos que deben resolverse para que la deteccion
 *               automatica elija este perfil (un elemento puede ser una
 *               lista: basta con uno). Se prueban en el orden de este
 *               archivo, asi que los perfiles mas especificos van primero.
 *   - requeridas: igual que `firma`, pero para aceptar el archivo cuando el
 *               perfil se elige a mano.
 *   - detectar: (opcional) valores que debe tener la primera fila de datos.
 *
 * Campos logicos:
 *   dpto_codigo, dpto_nombre   departamento (acepta tambien '31-VALLE DEL CAUCA')
 *   mun_codigo, mun_nombre     municipio (acepta '055-FLORIDA'; codigo de 3 o de 5)
 *   zona_codigo                zona ('01' o 'ZONA 01')
 *   puesto_codigo              codigo completo de 9 caracteres
 *   pp                         codigo del puesto dentro de la zona (2)
 *   puesto_nombre, direccion, barrio (comuna/localidad), latitud, longitud
 *   potencial, hombres, mujeres  (votantes habilitados; si no hay potencial se suman)
 *   categoria                  Urbano / Rural
 *   mesas                      NUMERO de mesas del puesto (el puesto crea 1..N)
 *   mesa                       numero de UNA mesa (perfil de detalle: una fila por mesa)
 *
 * El codigo del puesto sale de `puesto_codigo` si la fila lo trae; si no, de
 * dpto_codigo + mun_codigo + zona_codigo + pp.
 */
return [
    /** Filas por bloque: una transaccion por bloque y el progreso se guarda al cerrarlo. */
    'bloque' => 500,

    /**
     * Hasta este numero de filas (estimado al subir el archivo) la
     * importacion se procesa en la misma peticion; por encima se encola
     * en la cola `importaciones` y la procesa el trabajador.
     */
    'umbral_en_linea' => 2000,

    /** Maximo de filas con error o advertencia que se guardan en errores_detalle. */
    'max_errores_detalle' => 500,

    'max_archivo_mb' => 50,

    'extensiones' => ['csv', 'xlsx', 'xls'],

    /** Cola del trabajo `divipol:importar`. */
    'cola' => 'importaciones',

    /** Directorio de los archivos subidos (relativo a la raiz del proyecto; protegido por storage/.htaccess). */
    'directorio' => 'storage/importaciones',

    /**
     * Nombres con los que la Registraduria llama a un departamento y que no
     * coinciden con el nombre de la base. Clave: nombre normalizado
     * (mayusculas, sin tildes ni signos); valor: codigo DANE.
     */
    'alias_departamentos' => [
        'BOGOTA' => '11',
        'BOGOTA D C' => '11',
        'BOGOTA DC' => '11',
        'DISTRITO CAPITAL' => '11',
        'VALLE' => '76',
        'NORTE SANTANDER' => '54',
        'GUAJIRA' => '44',
        'SAN ANDRES' => '88',
        'SAN ANDRES PROVIDENCIA' => '88',
        'ARCHIPIELAGO DE SAN ANDRES PROVIDENCIA Y SANTA CATALINA' => '88',
        'SAN ANDRES PROVIDENCIA Y SANTA CATALINA' => '88',
        // El dataset divipole_2023 trunca este nombre a 12 caracteres.
        'NORTE DE SAN' => '54',
    ],

    /**
     * Municipios que los archivos por nombre (divipole_2023, mesas_por_puesto)
     * escriben distinto del DANE y que no se resuelven solos (ni quitando
     * parentesis, articulos o la parte tras un guion). Clave: codigo DANE del
     * departamento + '|' + nombre normalizado tal como viene en el archivo;
     * valor: codigo DANE del municipio. Se amplia al ver filas sin resolver.
     */
    'alias_municipios' => [
        '05|ANTIOQUIA' => '05042',
        '05|BOLIVAR' => '05101',
        '05|DON MATIAS' => '05237',
        '05|SAN ANDRES' => '05647',
        '05|SAN PEDRO' => '05664',
        '05|SAN VICENTE' => '05674',
        '13|CARTAGENA' => '13001',
        '13|ARROYO HONDO' => '13062',
        '13|MOMPOS' => '13468',
        '13|RIOVIEJO' => '13600',
        '15|GUICAN' => '15332',
        '15|VILLA DE LEIVA' => '15407',
        '19|LOPEZ MICAY' => '19418',
        '19|PIENDAMO' => '19548',
        '23|PURISIMA' => '23586',
        '25|UBATE' => '25843',
        '27|EL CARMEN' => '27245',
        '52|TUMACO' => '52835',
        '52|EL TABLON' => '52258',
        '54|CUCUTA' => '54001',
        '68|EL CARMEN' => '68235',
        '70|SINCE' => '70742',
        '70|TOLU' => '70820',
        '70|TOLUVIEJO' => '70823',
        '73|MARIQUITA' => '73443',
        '76|CALI' => '76001',
        '76|BUGA' => '76111',
        '50|SAN MARTIN DE LOS LLANOS' => '50689',
        '50|VISTA HERMOSA' => '50711',
        '97|MORICHAL PAPUNAGUA' => '97777',
        '97|BUENOS AIRES PACOA' => '97511',
    ],

    'perfiles' => [
        /*
         * Una fila por mesa (dataset de detalle por mesa de datos.gov.co).
         * Crea las mesas exactas que lista el archivo. Codigos Registraduria.
         * Ejemplo: DEPARTAMENTO '31-VALLE DEL CAUCA', MUNICIPIO '055-FLORIDA',
         * ZONA VOTACION 'ZONA 01', PUESTO '1', NOMBRE PUESTO, MESA 'MESA 001'.
         */
        'detalle_mesas' => [
            'etiqueta' => 'Detalle por mesa (una fila por mesa)',
            'descripcion' => 'Una fila por mesa; crea exactamente las mesas listadas. Codigos de la Registraduria.',
            'sistema' => 'registraduria',
            'exterior' => false,
            'columnas' => [
                'dpto_codigo' => ['DEPARTAMENTO'],
                'dpto_nombre' => ['DEPARTAMENTO'],
                'mun_codigo' => ['MUNICIPIO'],
                'mun_nombre' => ['MUNICIPIO'],
                'zona_codigo' => ['ZONA VOTACION', 'ZONA_VOTACION', 'COD ZONA'],
                'pp' => ['PUESTO', 'COD PUESTO', 'CODIGO PUESTO'],
                'puesto_nombre' => ['NOMBRE PUESTO', 'NOMBRE_PUESTO', 'NOM PUESTO'],
                'direccion' => ['DIRECCION'],
                'mesa' => ['MESA', 'NUMERO MESA', 'NUM MESA'],
            ],
            'firma' => ['mesa', 'zona_codigo', 'puesto_nombre'],
            'requeridas' => ['dpto_codigo', 'mun_codigo', 'zona_codigo', 'pp', 'puesto_nombre', 'mesa'],
        ],

        /*
         * Archivo de ArcGIS / Esri 2026 con codigos DANE: trae el potencial,
         * la direccion, la comuna y la categoria, pero NO el numero de mesas.
         * Es el perfil que crea los municipios que falten (con codigo y nombre).
         */
        'esri_2026' => [
            'etiqueta' => 'Esri 2026 (codigos DANE)',
            'descripcion' => 'Puestos con codigos DANE, potencial, direccion y categoria. No trae el numero de mesas.',
            'sistema' => 'dane',
            'exterior' => false,
            'columnas' => [
                'dpto_codigo' => ['codigoDepartamentoMGN', 'codigoDepartamento'],
                'dpto_nombre' => ['nombreDepartamento'],
                'mun_codigo' => ['codigoMunicipioCompleto', 'codigoMunicipioMGN'],
                'mun_nombre' => ['nombreMunicipio'],
                'puesto_codigo' => ['codigoPuesto'],
                'puesto_nombre' => ['nombrePuesto'],
                'direccion' => ['direccionPuesto'],
                'barrio' => ['comuna_localidad', 'comunaLocalidad'],
                'hombres' => ['hombres'],
                'mujeres' => ['mujeres'],
                'potencial' => ['potencial'],
                'categoria' => ['categoria'],
                'latitud' => ['latitud', 'latitude', 'lat'],
                'longitud' => ['longitud', 'longitude', 'lon', 'lng'],
                'mesas' => ['mesas', 'numMesas', 'totalMesas'],
            ],
            'firma' => ['puesto_codigo', 'mun_codigo', 'puesto_nombre'],
            'requeridas' => ['puesto_codigo', 'puesto_nombre'],
        ],

        /*
         * Archivo oficial de la Registraduria (DIVIPOL). NO SE PUDO VERIFICAR el
         * nombre real de la columna de mesas ni el resto de encabezados: las
         * columnas de abajo son razonables, no confirmadas. Cuando llegue el
         * archivo oficial hay que ajustar los alias de este perfil (ver
         * docs/PLAN-TESTIGOS-PRECONTEO-IA.md, "Fase B - guia de uso").
         * Codigos de la Registraduria (88 = consulados: se omiten).
         */
        'registraduria_oficial' => [
            'etiqueta' => 'Registraduria: archivo oficial DIVIPOL',
            'descripcion' => 'Archivo oficial con codigos de la Registraduria (dd, mm, zz, pp) y numero de mesas. Alias por confirmar con el archivo real.',
            'sistema' => 'registraduria',
            'exterior' => false,
            'columnas' => [
                'dpto_codigo' => ['DD', 'COD DEPARTAMENTO', 'CODIGO DEPARTAMENTO', 'COD DPTO'],
                'dpto_nombre' => ['DEPARTAMENTO', 'NOMBRE DEPARTAMENTO', 'NOM DEPARTAMENTO'],
                'mun_codigo' => ['MM', 'COD MUNICIPIO', 'CODIGO MUNICIPIO', 'COD MPIO'],
                'mun_nombre' => ['MUNICIPIO', 'NOMBRE MUNICIPIO', 'NOM MUNICIPIO'],
                'zona_codigo' => ['ZZ', 'ZONA', 'COD ZONA', 'CODIGO ZONA'],
                'puesto_codigo' => ['DIVIPOL', 'CODIGO DIVIPOL', 'CODIGO PUESTO COMPLETO'],
                'pp' => ['PP', 'COD PUESTO', 'CODIGO PUESTO'],
                'puesto_nombre' => ['PUESTO', 'NOMBRE PUESTO', 'NOM PUESTO'],
                'direccion' => ['DIRECCION', 'DIRECCION PUESTO'],
                'barrio' => ['COMUNA', 'BARRIO', 'LOCALIDAD'],
                'latitud' => ['LATITUD'],
                'longitud' => ['LONGITUD'],
                'potencial' => ['POTENCIAL', 'TOTAL', 'VOTANTES', 'POTENCIAL ELECTORAL'],
                'hombres' => ['HOMBRES'],
                'mujeres' => ['MUJERES'],
                'mesas' => ['MESAS', 'NUM_MESAS', 'NUMERO MESAS', 'TOTAL MESAS', 'MESA'],
            ],
            'firma' => ['dpto_codigo', 'mun_codigo', 'zona_codigo', 'pp', 'puesto_nombre', 'mesas'],
            'requeridas' => [['puesto_codigo', 'pp'], 'puesto_nombre'],
        ],

        /*
         * Puestos del exterior (consulados). dd = 88 y el "municipio" es un
         * pais. Hoy se reconoce para que la simulacion cuente cuantos hay,
         * pero NO se importan: una opcion `incluir_exterior` futura crearia
         * el pais como municipio. Nunca se inventan municipios.
         */
        'exterior_registraduria' => [
            'etiqueta' => 'Registraduria: puestos del exterior (consulados)',
            'descripcion' => 'Consulados (dd 88, el municipio es un pais). Se reconoce pero se omite por completo.',
            'sistema' => 'registraduria',
            'exterior' => true,
            'columnas' => [
                'dpto_codigo' => ['dd'],
                'dpto_nombre' => ['departamento'],
                'mun_codigo' => ['mm'],
                'mun_nombre' => ['municipio'],
                'zona_codigo' => ['zz'],
                'pp' => ['pp'],
                'puesto_nombre' => ['puesto'],
                'mujeres' => ['mujeres'],
                'hombres' => ['hombres'],
                'potencial' => ['total'],
            ],
            'firma' => ['dpto_codigo', 'mun_codigo', 'zona_codigo', 'pp', 'puesto_nombre', 'mujeres', 'hombres'],
            'requeridas' => ['dpto_codigo', 'mun_codigo', 'zona_codigo', 'pp', 'puesto_nombre'],
            'detectar' => ['dpto_codigo' => '88'],
        ],

        /*
         * Puestos de la Registraduria SIN codigos (dataset abierto mv2e-prx5,
         * "Divipole Elecciones Territoriales 2023 con georreferenciacion").
         * Trae departamento, municipio, nombre del puesto, comuna (prefijo de 2
         * digitos + nombre: '01COMUNA 1 POPULAR'), direccion y coordenadas.
         * NO trae codigos de puesto ni numero de mesas.
         *
         * `tipo` = 'puestos_sin_codigo': departamento y municipio se resuelven
         * por nombre; el puesto se empareja por municipio + nombre normalizado
         * y, si no existe, se crea con un codigo SINTETICO estable (DANE del
         * municipio + 'S' + 3 caracteres) y metadata {codigo_sintetico: true,
         * fuente: divipole_2023}. Un archivo posterior con codigos reales
         * reemplaza el sintetico por el real (reconciliacion). No crea mesas.
         * Va despues de los perfiles con codigos para que la deteccion
         * automatica no lo confunda con ellos.
         */
        'divipole_2023' => [
            'etiqueta' => 'Divipole 2023 (puestos sin codigos)',
            'descripcion' => 'Puestos con departamento, municipio, nombre, comuna, direccion y coordenadas, sin codigos ni mesas. Se emparejan por nombre y reciben un codigo sintetico hasta que llegue el archivo oficial.',
            'sistema' => 'dane',
            'tipo' => 'puestos_sin_codigo',
            'fuente' => 'divipole_2023',
            'exterior' => false,
            'columnas' => [
                'dpto_nombre' => ['DEPARTAMENTO'],
                'mun_nombre' => ['MUNICIPIO'],
                'puesto_nombre' => ['PUESTO', 'NOMBRE PUESTO'],
                'barrio' => ['COMUNA', 'COMUNA LOCALIDAD'],
                'direccion' => ['DIRECCION'],
                'latitud' => ['LATITUD'],
                'longitud' => ['LONGITUD'],
                // Marcas 0/1: en el puesto se vota para esa corporacion. NO son numero de mesas
                // (CANTIDAD ELECCIONES es su suma y tampoco se usa). Van a metadata.corporaciones.
                'corp_alcalde' => ['ALCALDE'],
                'corp_gobernacion' => ['GOBERNACION'],
                'corp_concejo' => ['CONCEJO'],
                'corp_asamblea' => ['ASAMBLEA'],
                'corp_jal' => ['JAL'],
            ],
            'firma' => ['dpto_nombre', 'mun_nombre', 'puesto_nombre', 'direccion', 'latitud', 'longitud'],
            'requeridas' => ['dpto_nombre', 'mun_nombre', 'puesto_nombre'],
        ],

        /*
         * CSV minimo para completar las mesas de puestos que ya existen:
         * codigo_puesto (9 caracteres, sintetico o real) o municipio +
         * nombre_puesto (con departamento o codigo_municipio si el nombre del
         * municipio se repite), numero_mesas y potencial (opcional).
         * `tipo` = 'mesas_por_puesto': NO crea puestos; crea las mesas 1..N con
         * el mismo formato de mesas.numero que los demas perfiles y actualiza
         * votantes_habilitados y numero_mesas.
         */
        'mesas_por_puesto' => [
            'etiqueta' => 'Mesas por puesto (completar mesas)',
            'descripcion' => 'CSV minimo: codigo_puesto o municipio + nombre_puesto, numero_mesas y potencial opcional. Crea las mesas 1..N de puestos que ya existen.',
            'sistema' => 'dane',
            'tipo' => 'mesas_por_puesto',
            'exterior' => false,
            'columnas' => [
                'puesto_codigo' => ['codigo_puesto'],
                'dpto_nombre' => ['departamento'],
                'mun_codigo' => ['codigo_municipio'],
                'mun_nombre' => ['municipio'],
                'puesto_nombre' => ['nombre_puesto'],
                'mesas' => ['numero_mesas'],
                'potencial' => ['potencial'],
            ],
            'firma' => ['mesas', ['puesto_codigo', 'puesto_nombre']],
            'requeridas' => ['mesas', ['puesto_codigo', 'puesto_nombre']],
        ],
    ],
];
