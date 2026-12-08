<?php

declare(strict_types=1);

namespace App\Services\Electoral;

use App\Core\Database;

/**
 * Logica de scripts/configurar-curules.php, separada del script para probarla en proceso
 * (el script en si solo lee los argumentos y arranca la aplicacion).
 */
final class ConfiguradorCurulesCli
{
    public function __construct(
        private readonly ConfiguradorCurules $servicio = new ConfiguradorCurules()
    ) {
    }

    /**
     * @param array{archivo?: string, eleccion?: string, simular?: bool} $opciones
     * @param callable(string): void $salida lineas informativas
     * @param callable(string): void $error lineas de error
     * @return int codigo de salida: 0 bien, 1 error de archivo/eleccion o filas invalidas, 2 uso incorrecto
     */
    public function ejecutar(array $opciones, string $archivoPorDefecto, callable $salida, callable $error): int
    {
        $archivo = (string) ($opciones['archivo'] ?? $archivoPorDefecto);
        $simular = ($opciones['simular'] ?? false) === true;
        $db = Database::connection();

        if (isset($opciones['eleccion'])) {
            if (preg_match('/^\d+$/', (string) $opciones['eleccion']) !== 1) {
                $error('--eleccion debe ser un numero (ID de la eleccion).');

                return 2;
            }

            $eleccion = $db->selectOne('SELECT `id`, `nombre` FROM `elections` WHERE `id` = ?', [(int) $opciones['eleccion']]);
        } else {
            $eleccion = $db->selectOne('SELECT `id`, `nombre` FROM `elections` WHERE `activa` = 1 ORDER BY `id` DESC LIMIT 1');
        }

        if ($eleccion === null) {
            $error(isset($opciones['eleccion']) ? "No existe la eleccion {$opciones['eleccion']}." : 'No hay una eleccion activa; indique --eleccion=ID.');

            return 1;
        }

        $lectura = $this->servicio->leerCsv($archivo);

        $salida(($simular ? '[SIMULACION: no se escribe nada] ' : '') . "Eleccion {$eleccion['id']}: {$eleccion['nombre']}");
        $salida("Archivo: {$archivo}");

        foreach ($lectura['errores'] as $e) {
            $error('ERROR  ' . $e);
        }

        if ($lectura['filas'] === []) {
            return 1;
        }

        $plan = $this->servicio->planear((int) $eleccion['id'], $lectura['filas']);
        $noEncontrados = 0;
        $aCambiar = 0;

        foreach ($plan['items'] as $item) {
            $etiqueta = $item['corporacion'] . ' ' . $item['territorio'];

            if ($item['estado'] === 'territorio_desconocido') {
                $salida("  ERROR            {$etiqueta}: {$item['detalle']}");
                ++$noEncontrados;

                continue;
            }

            if ($item['estado'] === 'no_encontrado') {
                $salida("  NO ENCONTRADO    {$etiqueta}: la eleccion no tiene ese cargo (no se crea).");
                ++$noEncontrados;

                continue;
            }

            foreach ($item['cargos'] as $c) {
                $antes = $c['curules_antes'] === null ? 'sin curules' : (string) $c['curules_antes'];

                if ($c['cambia']) {
                    ++$aCambiar;
                    $salida(sprintf('  %-16s #%d %s: %s -> %d (corporacion)', $simular ? 'CAMBIARIA' : 'CAMBIA', $c['id'], $c['nombre'], $antes, $item['curules']));
                } else {
                    $salida(sprintf('  SIN CAMBIOS      #%d %s: %d', $c['id'], $c['nombre'], $item['curules']));
                }
            }
        }

        if (!$simular && $aCambiar > 0) {
            $salida('Cargos actualizados: ' . $this->servicio->aplicar($plan) . '.');
        } elseif ($simular) {
            $salida("Cargos que cambiarian: {$aCambiar}.");
        } else {
            $salida('No hay nada que cambiar (ya estaba configurado).');
        }

        if ($noEncontrados > 0) {
            $salida("Atencion: {$noEncontrados} fila(s) sin cargo o sin territorio en la base.");
        }

        if ($plan['sin_curules'] !== []) {
            $salida('Atencion: cargos de concejo o asamblea de la eleccion SIN curules configuradas (el tablero no repartira):');

            foreach ($plan['sin_curules'] as $c) {
                $salida("  - #{$c['id']} {$c['tipo']}: {$c['nombre']}");
            }
        }

        foreach ($plan['avisos'] as $aviso) {
            $salida('AVISO  ' . $aviso);
        }

        $ley = $plan['ley136'];
        $salida($ley['evaluados'] > 0
            ? "Ley 136 de 1994: comparados {$ley['evaluados']} concejo(s) con la poblacion de la base" . ($ley['omitidos'] > 0 ? " ({$ley['omitidos']} sin poblacion, omitidos)." : '.')
            : 'Ley 136 de 1994: omitida; la base no tiene poblacion por municipio (municipios.poblacion vacia).');

        return $lectura['errores'] === [] ? 0 : 1;
    }
}
