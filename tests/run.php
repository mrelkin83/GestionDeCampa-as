<?php

declare(strict_types=1);

/**
 * Ejecuta todas las suites de prueba de integracion y resume el resultado.
 *
 *   php tests/run.php
 *
 * Cada suite se ejecuta en su propio proceso para que no compartan estado
 * estatico (conexion, usuario autenticado, configuracion). Las suites
 * trabajan contra la base de PRUEBAS (DB_TEST_DATABASE, por defecto
 * `gestion_campanas_test`; ver tests/bootstrap.php y tests/README.md) y se
 * niegan a correr si su nombre no termina en `_test`. Prepararla con
 * `php scripts/preparar-bd-pruebas.php`.
 */

require __DIR__ . '/bootstrap.php';

$suites = [
    'Autenticacion y autorizacion' => __DIR__ . '/AutenticacionTest.php',
    'Estructura electoral' => __DIR__ . '/EstructuraElectoralTest.php',
    'CRM de votantes y segmentos' => __DIR__ . '/CrmVotantesTest.php',
    'Campanas y eventos' => __DIR__ . '/CampanasEventosTest.php',
    'Finanzas: donantes, donaciones y gastos' => __DIR__ . '/FinanzasTest.php',
    'Comunicaciones y webhooks' => __DIR__ . '/ComunicacionTest.php',
    'Preconteo del dia D' => __DIR__ . '/PreconteoTest.php',
    'Lectura de E-14 con IA' => __DIR__ . '/LecturaE14Test.php',
    'IA: politica de lectura (todas, alertas, muestra)' => __DIR__ . '/PoliticaLecturaIaTest.php',
    'Dia D G5: autenticidad del E-14 (QR, fotos, cotejo oficial)' => __DIR__ . '/AutenticidadE14Test.php',
    'Dia D G1: blanco, idempotencia, auditoria' => __DIR__ . '/DiaDG1Test.php',
    'Dia D G4: alertas en la interfaz, auditoria e importaciones' => __DIR__ . '/DiaDG4Test.php',
    'Dia D E: incidencias y reclamaciones ante jurados' => __DIR__ . '/DiaDETest.php',
    'Dia D K: anomalias y conciliacion de resultados' => __DIR__ . '/AnomaliasTest.php',
    'Ajustes de IA: proveedores, clave y modelos' => __DIR__ . '/AjustesIaTest.php',
    'IA D4: respaldo, cortacircuitos, precios y salud' => __DIR__ . '/ProveedorIaFailoverTest.php',
    'IA J: resiliencia de la cola ante un proveedor caido (503)' => __DIR__ . '/ResilienciaIaColaTest.php',
    'IA: Claude en Amazon Bedrock y Google Vertex AI como respaldo' => __DIR__ . '/ProveedoresNubeTest.php',
    'Analitica y reportes' => __DIR__ . '/AnalyticsReportesTest.php',
    'Cola y proceso trabajador' => __DIR__ . '/ColaWorkerTest.php',
    'Importador de DIVIPOL' => __DIR__ . '/DivipolImportTest.php',
    'DIVIPOL: mesas oficiales de Arauca 2023' => __DIR__ . '/DivipolArauca2023Test.php',
    'Semillas DANE (departamentos y municipios)' => __DIR__ . '/SemillasDaneTest.php',
    'Elecciones, cargos y candidatos' => __DIR__ . '/EleccionesTest.php',
    'Testigos: gestion, cobertura y llegada' => __DIR__ . '/TestigosTest.php',
    'Seguridad: autorizacion por permiso en todas las rutas' => __DIR__ . '/AutorizacionRutasTest.php',
    'Seguridad: SSE, SNS, IP, version, imagenes, formulas, CSP' => __DIR__ . '/SeguridadComplementariaTest.php',
    'Despliegue: verificador del .env de produccion' => __DIR__ . '/VerificadorEnvProduccionTest.php',
    'Despliegue: configurar-ia.php (proveedor y respaldo)' => __DIR__ . '/ConfigurarIaCliTest.php',
    'Reparto de curules y resultado uninominal (motor puro)' => __DIR__ . '/RepartoCurulesTest.php',
    'Calidad de fotos de celular del E-14 (F1)' => __DIR__ . '/CalidadFotoActaTest.php',
    'Calidad de fotos de novedades (incidencias y reclamaciones)' => __DIR__ . '/NovedadCalidadFotoTest.php',
    'Tablero del Dia D: corporaciones, listas, reparto, sala y territorio (Fase T)' => __DIR__ . '/TableroTest.php',
    'Curules reales de Arauca: configurar-curules.php' => __DIR__ . '/ConfigurarCurulesTest.php',
    'Logistica: catalogos, rutas, permisos, migracion' => __DIR__ . '/LogisticaTest.php',
    'Movilizacion del Dia D: marcas, resumen, privacidad, rendimiento' => __DIR__ . '/MovilizacionTest.php',
    'Logistica entrega 2: costos (combustible, reembolsos, refrigerios)' => __DIR__ . '/LogisticaCostosTest.php',
    'Logistica entrega 2: recursos (inventario, prestamos, actas)' => __DIR__ . '/LogisticaRecursosTest.php',
    'Administracion web: usuarios, roles, campana y salida de testigos' => __DIR__ . '/UsuariosWebTest.php',
    'Finanzas: topes, umbrales, confirmacion y bloqueo duro' => __DIR__ . '/TopesFinanzasTest.php',
    'Finanzas: libro de ingresos y gastos para el CNE y migracion 160' => __DIR__ . '/ReporteCneTest.php',
    'Opt-out: nadie sin consentimiento recibe nada, bajas por canal y enlace de baja' => __DIR__ . '/OptOutComunicacionTest.php',
    'Call center: cola, resultados, supervision y migracion 180' => __DIR__ . '/CallCenterTest.php',
    'Modulos activables (MODULOS_ACTIVOS)' => __DIR__ . '/ModulosTest.php',
    'Voluntarios y equipos: consentimiento, conversion, importacion y migracion 170' => __DIR__ . '/VoluntariosTest.php',
    'Puerta a puerta: territorios, visitas con consentimiento, tablero y rendimiento 100.000' => __DIR__ . '/BrigadasTest.php',
    'Interfaz web' => __DIR__ . '/WebTest.php',
];

$php = PHP_BINARY;
$fallidas = 0;
$totalCorrectas = 0;
$totalFallidas = 0;

foreach ($suites as $nombre => $archivo) {
    if (!is_file($archivo)) {
        echo "SALTADA  {$nombre} (no existe {$archivo})\n";

        continue;
    }

    $salida = [];
    $codigo = 0;
    exec(escapeshellarg($php) . ' ' . escapeshellarg($archivo) . ' 2>&1', $salida, $codigo);

    $texto = implode("\n", $salida);
    $correctas = 0;
    $erroneas = 0;

    if (preg_match('/RESULTADO: (\d+) correctas, (\d+) fallidas/', $texto, $m) === 1) {
        $correctas = (int) $m[1];
        $erroneas = (int) $m[2];
    }

    // Una suite que no reporta su resumen (o no ejecuta ninguna prueba) no cuenta
    // como correcta: asi no se cuela una suite que dejo de comprobar.
    if ($correctas + $erroneas === 0) {
        $erroneas = 1;
        $salida[] = 'FALLA la suite no reporto "RESULTADO: N correctas, M fallidas" o no ejecuto ninguna prueba';
    }

    $totalCorrectas += $correctas;
    $totalFallidas += $erroneas;

    if ($codigo === 0 && $erroneas === 0) {
        printf("OK       %-32s %3d pruebas\n", $nombre, $correctas);

        continue;
    }

    ++$fallidas;
    printf("FALLA    %-32s %d correctas, %d fallidas\n", $nombre, $correctas, $erroneas);

    // Solo las lineas que fallaron, para que el resumen siga siendo legible.
    foreach ($salida as $linea) {
        if (str_contains($linea, 'FALLA') || str_contains($linea, 'Fatal error')) {
            echo '           ' . trim($linea) . "\n";
        }
    }
}

echo str_repeat('-', 62) . "\n";
printf("TOTAL: %d correctas, %d fallidas, %d suites con fallos\n", $totalCorrectas, $totalFallidas, $fallidas);

exit($fallidas === 0 ? 0 : 1);
