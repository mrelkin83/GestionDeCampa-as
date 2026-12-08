<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Modulos activables por instalacion (docs/DISENO-MAESTRO.md, seccion "Modularidad").
 *
 * Cada instalacion es de una sola campana y puede no necesitar todos los modulos. La variable de entorno
 * MODULOS_ACTIVOS (lista de claves separadas por comas) elige cuales se encienden:
 *
 *   - AUSENTE o VACIA  = TODOS los modulos activos (las instalaciones existentes no cambian).
 *   - Un modulo inactivo desaparece del menu y sus rutas web y de API responden 404 (lo aplica el Router, una sola vez).
 *   - Las claves desconocidas se ignoran (y scripts/verificar-env-produccion.php avisa). Si NINGUNA clave de la lista
 *     es valida se tratan como "todos activos": un error de tecleo no puede dejar la plataforma sin modulos.
 *   - Los modulos NUCLEO (auth, ajustes, auditoria, catalogo electoral, webhooks, baja del titular) no se pueden
 *     desactivar: no estan en este catalogo de modulos opcionales y sus rutas no se bloquean nunca.
 *
 * 'prefijos' son los prefijos de la URI DECLARADA de la ruta (web y API). Una ruta cuyo prefijo no esta aqui es nucleo.
 */
$catalogo = [
    'crm' => [
        'nombre' => 'CRM de votantes y segmentos',
        'prefijos' => ['/votantes', '/segmentos', '/api/crm'],
    ],
    'eventos' => [
        'nombre' => 'Eventos y asistencia',
        'prefijos' => ['/eventos', '/api/eventos'],
    ],
    'comunicacion' => [
        'nombre' => 'Comunicacion (plantillas, envios, mensajes)',
        'prefijos' => ['/comunicacion', '/api/comunicacion'],
    ],
    'finanzas' => [
        'nombre' => 'Finanzas: donaciones, gastos, topes y libro CNE',
        'prefijos' => ['/donaciones', '/donantes', '/gastos', '/finanzas', '/api/donaciones', '/api/donantes', '/api/gastos'],
    ],
    'analytics' => [
        'nombre' => 'Analitica y reportes',
        'prefijos' => ['/analytics', '/api/analytics', '/api/reportes'],
    ],
    'dia_d' => [
        'nombre' => 'Dia D: tablero, sala, actas, anomalias, incidencias y reclamaciones',
        'prefijos' => ['/dia-d', '/api/preconteo', '/api/internal/incidencias', '/api/internal/reclamaciones'],
    ],
    'testigos' => [
        'nombre' => 'Testigos electorales (gestion, PWA y reporte de actas)',
        'prefijos' => ['/gestion/testigos', '/gestion/puestos', '/testigos', '/api/testigos', '/api/internal/preconteo', '/api/internal/novedades'],
    ],
    'logistica' => [
        'nombre' => 'Logistica y movilizacion del dia D',
        'prefijos' => ['/logistica', '/api/logistica', '/api/movilizacion'],
    ],
    // Lo esta creando la entrega 3 (voluntarios, equipos y puerta a puerta). Prefijos acordados por convencion.
    'voluntarios_brigadas' => [
        'nombre' => 'Voluntarios, equipos y puerta a puerta',
        'prefijos' => ['/voluntarios', '/equipos', '/brigadas', '/api/voluntarios', '/api/equipos', '/api/brigadas'],
    ],
    'callcenter' => [
        'nombre' => 'Call center',
        'prefijos' => ['/callcenter', '/api/callcenter'],
    ],
];

$pedidos = array_values(array_unique(array_filter(array_map(
    static fn (string $c): string => strtolower(trim($c)),
    explode(',', (string) Env::get('MODULOS_ACTIVOS', ''))
), static fn (string $c): bool => $c !== '')));

$validos = array_values(array_filter($pedidos, static fn (string $c): bool => isset($catalogo[$c])));
$invalidos = array_values(array_diff($pedidos, $validos));

return [
    'catalogo' => $catalogo,

    /** Claves activas. Sin lista valida = todas. */
    'activos' => $validos === [] ? array_keys($catalogo) : $validos,

    /** Claves de MODULOS_ACTIVOS que no existen en el catalogo (se ignoran). */
    'invalidos' => $invalidos,
];
