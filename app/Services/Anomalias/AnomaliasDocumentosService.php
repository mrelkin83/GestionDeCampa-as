<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

use App\Services\Auditoria;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Excel de anomalias y de conciliacion (Fase K). Mismo patron que
 * NovedadDocumentosService: se exporta lo que filtra la pantalla.
 */
final class AnomaliasDocumentosService
{
    public function __construct(private readonly AnomaliasConsultaService $consulta = new AnomaliasConsultaService())
    {
    }

    /** @param array<string, mixed> $filtros los de AnomaliasConsultaService::filtrosAnomalias() */
    public function anomaliasExcel(array $filtros): string
    {
        $filas = $this->consulta->todas($filtros);

        foreach ($filas as &$f) {
            $f['detalle_json'] = (string) json_encode($f['detalle'], JSON_UNESCAPED_UNICODE);
        }
        unset($f);

        Auditoria::registrar('anomalia.exportar', 'anomalia', null, ['formato' => 'xlsx', 'filtros' => $filtros, 'filas' => count($filas)]);

        return $this->excel('Anomalías', [
            'Severidad' => 'severidad', 'Estado' => 'estado', 'Tipo' => 'tipo_etiqueta', 'Código' => 'tipo',
            'Explicación' => 'descripcion', 'Municipio' => 'municipio', 'Código DANE' => 'municipio_codigo',
            'Puesto' => 'puesto', 'Mesa' => 'mesa', 'Cargo' => 'cargo', 'Acta' => 'precount_record_id',
            'Detectada' => 'created_at', 'Actualizada' => 'updated_at', 'Revisada por' => 'revisor',
            'Revisada' => 'revisada_at', 'Nota de revisión' => 'nota_revision', 'Detalle (JSON)' => 'detalle_json',
        ], $filas, ['mesa', 'municipio_codigo']);
    }

    /** @param array<string, mixed> $filtros los de AnomaliasConsultaService::filtrosConciliacion() */
    public function conciliacionExcel(array $filtros): string
    {
        $filas = $this->consulta->todasConciliacion($filtros);

        foreach ($filas as &$f) {
            $f['fuentes_texto'] = implode(' | ', array_map(static fn (array $x): string => (string) ($x['etiqueta'] ?? ''), $f['fuentes']));
        }
        unset($f);

        Auditoria::registrar('conciliacion.exportar', 'conciliacion', null, ['formato' => 'xlsx', 'filtros' => $filtros, 'filas' => count($filas)]);

        return $this->excel('Conciliación', [
            'Estado' => 'estado', 'Municipio' => 'municipio', 'Puesto' => 'puesto', 'Mesa' => 'mesa', 'Cargo' => 'cargo',
            'Acta' => 'precount_record_id', 'Fuentes' => 'fuentes_texto', 'Diferencias' => 'resumen', 'Calculada' => 'calculada_at',
        ], $filas, ['mesa']);
    }

    /**
     * @param array<string, string> $columnas titulo => campo
     * @param list<array<string, mixed>> $filas
     * @param list<string> $comoTexto campos que se escriben siempre como texto (ceros a la izquierda)
     */
    private function excel(string $hoja, array $columnas, array $filas, array $comoTexto): string
    {
        $libro = new Spreadsheet();
        $h = $libro->getActiveSheet();
        $h->setTitle($hoja);
        $campos = array_values($columnas);

        foreach (array_keys($columnas) as $i => $titulo) {
            $h->setCellValue([$i + 1, 1], $titulo);
        }

        $h->getStyle([1, 1, max(1, count($campos)), 1])->getFont()->setBold(true);

        foreach ($filas as $n => $fila) {
            foreach ($campos as $i => $campo) {
                $valor = $fila[$campo] ?? '';

                if (in_array($campo, $comoTexto, true) || (is_string($valor) && \App\Support\ExportSeguro::empiezaComoFormula($valor))) {
                    // Texto siempre: Excel se come los ceros de la mesa y no debe interpretar formulas.
                    $h->setCellValueExplicit([$i + 1, $n + 2], (string) $valor, DataType::TYPE_STRING);
                } else {
                    $h->setCellValue([$i + 1, $n + 2], $valor);
                }
            }
        }

        foreach (array_keys($campos) as $i) {
            $h->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
        }

        $temporal = tempnam(sys_get_temp_dir(), 'ano');

        if ($temporal === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal del Excel.');
        }

        try {
            (new Xlsx($libro))->save($temporal);

            return (string) file_get_contents($temporal);
        } finally {
            @unlink($temporal);
        }
    }
}
