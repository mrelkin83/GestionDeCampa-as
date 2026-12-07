<?php

declare(strict_types=1);

namespace App\Services\Divipol;

use Generator;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xls;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use RuntimeException;

/**
 * Lee un archivo tabular fila a fila, sea CSV o Excel.
 *
 * Los archivos de DIVIPOL son grandes (unos 13.000 puestos o mas de 120.000
 * filas de mesas), asi que nada se carga entero en memoria:
 *
 *   - CSV: se recorre con fgetcsv. Detecta el separador (coma, punto y
 *     coma o tabulador) y la codificacion (UTF-8 o Windows-1252, que es
 *     la que produce Excel en espanol) y entrega todo en UTF-8.
 *   - XLSX / XLS: PhpSpreadsheet en modo solo lectura, por bloques de filas
 *     con un filtro de lectura. Cada bloque vuelve a abrir el archivo, de
 *     modo que el bloque es grande (5.000 filas) para que el recorrido de
 *     un archivo nacional no se vuelva cuadratico.
 *
 * Entrega cada fila como lista de textos con su numero de fila en el archivo.
 * Las filas completamente vacias se saltan.
 */
final class LectorTabular
{
    /** Filas que se cargan por vez en Excel. */
    private const BLOQUE_EXCEL = 5000;

    /** Bytes que se leen para detectar separador y codificacion. */
    private const MUESTRA = 262144;

    /**
     * Recorre las filas no vacias.
     *
     * @return Generator<int, list<string>> numero de fila (desde 1) => celdas
     */
    public function filas(string $ruta, string $extension, int $bloqueExcel = self::BLOQUE_EXCEL): Generator
    {
        $extension = strtolower($extension);

        if ($extension === 'csv') {
            yield from $this->filasCsv($ruta);

            return;
        }

        if ($extension === 'xlsx' || $extension === 'xls') {
            yield from $this->filasExcel($ruta, $extension, $bloqueExcel);

            return;
        }

        throw new RuntimeException("Extension no soportada: {$extension}.");
    }

    /**
     * Encabezado y primera fila de datos.
     *
     * @return array{0: list<string>, 1: list<string>|null}|null null si el archivo esta vacio
     */
    public function cabecera(string $ruta, string $extension): ?array
    {
        $encabezado = null;
        $primera = null;

        foreach ($this->filas($ruta, $extension, 50) as $fila) {
            if ($encabezado === null) {
                $encabezado = $fila;

                continue;
            }

            $primera = $fila;

            break;
        }

        return $encabezado === null ? null : [$encabezado, $primera];
    }

    /**
     * Cantidad de filas de datos (sin el encabezado). En CSV es exacta; en
     * Excel es la que declara la hoja, que basta para el progreso y para
     * decidir si se procesa en linea o en cola sin recorrer todo el archivo.
     */
    public function contarFilas(string $ruta, string $extension): int
    {
        $extension = strtolower($extension);

        if ($extension === 'csv') {
            $total = 0;

            foreach ($this->filasCsv($ruta) as $_) {
                ++$total;
            }

            return max(0, $total - 1);
        }

        $lector = $this->crearLector($extension);
        $info = $lector->listWorksheetInfo($ruta);

        return max(0, (int) ($info[0]['totalRows'] ?? 0) - 1);
    }

    // -----------------------------------------------------------------
    // CSV
    // -----------------------------------------------------------------

    /** @return Generator<int, list<string>> */
    private function filasCsv(string $ruta): Generator
    {
        $muestra = $this->leerMuestra($ruta);
        $separador = $this->detectarSeparador($muestra);
        $esUtf8 = $this->esUtf8($muestra);

        $manejador = fopen($ruta, 'rb');

        if ($manejador === false) {
            throw new RuntimeException('No se pudo abrir el archivo.');
        }

        try {
            $numero = 0;

            // El parametro escape va vacio: la barra invertida no es un
            // caracter de escape en los CSV de Excel, y desde PHP 8.4 dejarlo
            // por omision esta obsoleto.
            while (($celdas = fgetcsv($manejador, 0, $separador, '"', '')) !== false) {
                ++$numero;

                if ($celdas === [null]) {
                    continue;
                }

                $fila = [];

                foreach ($celdas as $indice => $valor) {
                    $valor = (string) $valor;

                    if ($numero === 1 && $indice === 0) {
                        $valor = preg_replace('/^\xEF\xBB\xBF/', '', $valor) ?? $valor;
                    }

                    $fila[] = $this->aUtf8($valor, $esUtf8);
                }

                if ($this->vacia($fila)) {
                    continue;
                }

                yield $numero => $fila;
            }
        } finally {
            fclose($manejador);
        }
    }

    private function leerMuestra(string $ruta): string
    {
        $muestra = (string) file_get_contents($ruta, false, null, 0, self::MUESTRA);

        // Se corta en el ultimo salto de linea para no partir un caracter
        // multibyte por la mitad, lo que falsearia la deteccion de UTF-8.
        $corte = strrpos($muestra, "\n");

        return $corte === false ? $muestra : substr($muestra, 0, $corte + 1);
    }

    private function esUtf8(string $muestra): bool
    {
        return mb_check_encoding($muestra, 'UTF-8');
    }

    /**
     * Convierte un valor a UTF-8. Si la muestra era UTF-8 valido pero mas
     * adelante aparece un byte suelto de Windows-1252, ese valor se corrige.
     */
    private function aUtf8(string $valor, bool $muestraUtf8): string
    {
        if ($valor === '') {
            return '';
        }

        if ($muestraUtf8 && mb_check_encoding($valor, 'UTF-8')) {
            return $valor;
        }

        return mb_convert_encoding($valor, 'UTF-8', 'Windows-1252');
    }

    private function detectarSeparador(string $muestra): string
    {
        $primera = strtok($muestra, "\n");
        $primera = $primera === false ? '' : $primera;

        // Se cuentan los candidatos fuera de comillas en la linea del encabezado.
        $conteo = [',' => 0, ';' => 0, "\t" => 0];
        $dentro = false;

        foreach (str_split($primera) as $caracter) {
            if ($caracter === '"') {
                $dentro = !$dentro;

                continue;
            }

            if (!$dentro && isset($conteo[$caracter])) {
                ++$conteo[$caracter];
            }
        }

        arsort($conteo);
        $mejor = array_key_first($conteo);

        return $conteo[$mejor] > 0 ? (string) $mejor : ',';
    }

    // -----------------------------------------------------------------
    // Excel
    // -----------------------------------------------------------------

    /** @return Generator<int, list<string>> */
    private function filasExcel(string $ruta, string $extension, int $bloque): Generator
    {
        $lector = $this->crearLector($extension);
        $lector->setReadDataOnly(true);
        $lector->setReadEmptyCells(false);

        $info = $lector->listWorksheetInfo($ruta);
        $total = (int) ($info[0]['totalRows'] ?? 0);
        $hoja = (string) ($info[0]['worksheetName'] ?? '');
        $columnas = max(1, (int) ($info[0]['totalColumns'] ?? 1));
        $ultima = Coordinate::stringFromColumnIndex($columnas);

        if ($hoja !== '') {
            $lector->setLoadSheetsOnly([$hoja]);
        }

        $filtro = new class () implements IReadFilter {
            public int $desde = 1;

            public int $hasta = 1;

            public function readCell(string $columnAddress, int $row, string $worksheetName = ''): bool
            {
                return $row >= $this->desde && $row <= $this->hasta;
            }
        };
        $lector->setReadFilter($filtro);

        for ($inicio = 1; $inicio <= $total; $inicio += $bloque) {
            $fin = min($total, $inicio + $bloque - 1);
            $filtro->desde = $inicio;
            $filtro->hasta = $fin;

            $libro = $lector->load($ruta);
            $filasLeidas = $libro->getActiveSheet()->rangeToArray(
                'A' . $inicio . ':' . $ultima . $fin,
                '',
                false,
                false,
                false
            );

            foreach ($filasLeidas as $desplazamiento => $celdas) {
                $fila = array_map(fn (mixed $valor): string => $this->celdaATexto($valor), $celdas);

                if ($this->vacia($fila)) {
                    continue;
                }

                yield $inicio + $desplazamiento => $fila;
            }

            $libro->disconnectWorksheets();
            unset($libro, $filasLeidas);
        }
    }

    private function crearLector(string $extension): Xlsx|Xls
    {
        return $extension === 'xls' ? new Xls() : new Xlsx();
    }

    /** Un numero entero guardado como decimal (5001.0) se escribe sin ".0". */
    private function celdaATexto(mixed $valor): string
    {
        if ($valor === null) {
            return '';
        }

        if (is_float($valor) && floor($valor) === $valor && abs($valor) < 1e15) {
            return (string) (int) $valor;
        }

        if (is_bool($valor)) {
            return $valor ? '1' : '0';
        }

        return (string) $valor;
    }

    /** @param list<string> $fila */
    private function vacia(array $fila): bool
    {
        foreach ($fila as $valor) {
            if (trim($valor) !== '') {
                return false;
            }
        }

        return true;
    }
}
