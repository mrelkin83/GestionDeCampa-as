<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Documentos de incidencias y reclamaciones (Fase E): Excel de los listados
 * y ficha PDF de una reclamacion para el abogado.
 */
final class NovedadDocumentosService
{
    public function __construct(
        private readonly NovedadService $novedades = new NovedadService(),
        private readonly NovedadImagenService $imagenes = new NovedadImagenService()
    ) {
    }

    /** @param array<string, mixed> $filtros los mismos del listado */
    public function reclamacionesExcel(array $filtros): string
    {
        $filas = $this->todas(fn (int $p): array => $this->novedades->listarReclamaciones($filtros, $p, 200));

        Auditoria::registrar('reclamacion.exportar', 'reclamacion', null, ['formato' => 'xlsx', 'filtros' => $filtros, 'filas' => count($filas)]);

        return $this->excel('Reclamaciones', [
            'Mesa' => 'mesa_numero', 'Puesto' => 'puesto', 'Municipio' => 'municipio', 'Cargo' => 'cargo',
            'Causal' => 'causal_etiqueta', 'Hechos' => 'hechos', 'Petición' => 'peticion',
            'Presentada' => 'presentada_at', 'Respuesta del jurado' => 'respuesta_jurado',
            'Detalle de la respuesta' => 'detalle_respuesta', 'Recuento realizado' => 'recuento_realizado',
            'Estado' => 'estado', 'Abogado' => 'abogado_nombre', 'Testigo' => 'presentada_por_nombre', 'Fotos' => 'fotos',
        ], $filas, ['mesa_numero', 'puesto_codigo']);
    }

    /** @param array<string, mixed> $filtros */
    public function incidenciasExcel(array $filtros): string
    {
        $filas = $this->todas(fn (int $p): array => $this->novedades->listarIncidencias($filtros, $p, 200));

        Auditoria::registrar('incidencia.exportar', 'incidencia', null, ['formato' => 'xlsx', 'filtros' => $filtros, 'filas' => count($filas)]);

        return $this->excel('Incidencias', [
            'Gravedad' => 'gravedad', 'Estado' => 'estado', 'Tipo' => 'tipo_etiqueta', 'Mesa' => 'mesa_numero',
            'Puesto' => 'puesto', 'Municipio' => 'municipio', 'Descripción' => 'descripcion', 'Ocurrida' => 'ocurrida_at',
            'Reportada por' => 'reportado_por_nombre', 'Asignada a' => 'asignada_a_nombre',
            'Nota de resolución' => 'nota_resolucion', 'Fotos' => 'fotos',
        ], $filas, ['mesa_numero']);
    }

    /** Ficha PDF de una reclamacion: mesa, acta vinculada con sus votos, fotos en miniatura e historial. */
    public function reclamacionPdf(int $id): ?string
    {
        $reclamacion = $this->novedades->detalleReclamacion($id, static fn (int $e): string => (string) $e);

        if ($reclamacion === null) {
            return null;
        }

        $db = Database::connection();
        $mesa = $db->selectOne(
            'SELECT m.`numero`, m.`votantes_habilitados`, p.`nombre` AS puesto, p.`codigo` AS puesto_codigo, p.`direccion`,'
            . ' mu.`nombre` AS municipio, d.`nombre` AS departamento'
            . ' FROM `mesas` m INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' INNER JOIN `municipios` mu ON mu.`id` = p.`municipio_id`'
            . ' INNER JOIN `departamentos` d ON d.`id` = mu.`departamento_id` WHERE m.`id` = ?',
            [$reclamacion['mesa_id']]
        );

        $acta = null;

        if ($reclamacion['precount_record_id'] !== null) {
            $acta = $db->selectOne(
                'SELECT `id`, `version`, `estado`, `total_sufragantes`, `votos_nulos`, `votos_blanco`, `blanco_reportado`,'
                . ' `votos_no_marcados`, `created_at` FROM `precount_records` WHERE `id` = ?',
                [$reclamacion['precount_record_id']]
            );

            if ($acta !== null) {
                $acta['votos'] = $db->select(
                    'SELECT c.`nombre`, c.`partido_politico`, v.`votos` FROM `precount_votes` v'
                    . ' INNER JOIN `candidates` c ON c.`id` = v.`candidate_id`'
                    . ' WHERE v.`precount_record_id` = ? ORDER BY v.`votos` DESC, c.`nombre`',
                    [(int) $acta['id']]
                );
            }
        }

        $fotos = [];

        foreach ($db->select(
            "SELECT `id`, `ruta`, `sha256` FROM `novedad_evidencias` WHERE `entidad` = 'reclamacion' AND `entidad_id` = ? ORDER BY `id`",
            [$id]
        ) as $e) {
            $fotos[] = ['id' => (int) $e['id'], 'sha256' => $e['sha256'], 'data' => $this->imagenes->dataUri((string) $e['ruta'])];
        }

        Auditoria::registrar('reclamacion.exportar', 'reclamacion', $id, ['formato' => 'pdf']);

        return PdfService::desdeVista('pdf/reclamacion', [
            'r' => $reclamacion,
            'mesa' => $mesa ?? [],
            'acta' => $acta,
            'fotos' => $fotos,
        ], 'letter', 'portrait');
    }

    /**
     * Recorre todas las paginas de un listado.
     *
     * @param callable(int): array{data: list<array<string, mixed>>, meta: array<string, int>} $pagina
     * @return list<array<string, mixed>>
     */
    private function todas(callable $pagina): array
    {
        $primera = $pagina(1);
        $filas = $primera['data'];

        for ($p = 2; $p <= $primera['meta']['last_page']; ++$p) {
            array_push($filas, ...$pagina($p)['data']);
        }

        return $filas;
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

                if (is_bool($valor)) {
                    $valor = $valor ? 'Sí' : 'No';
                }

                if (in_array($campo, $comoTexto, true) || (is_string($valor) && \App\Support\ExportSeguro::empiezaComoFormula($valor))) {
                    // Texto siempre: Excel se come los ceros de la mesa y no debe interpretar formulas del testigo.
                    $h->setCellValueExplicit([$i + 1, $n + 2], (string) $valor, DataType::TYPE_STRING);
                } else {
                    $h->setCellValue([$i + 1, $n + 2], $valor);
                }
            }
        }

        foreach (array_keys($campos) as $i) {
            $h->getColumnDimensionByColumn($i + 1)->setAutoSize(true);
        }

        $temporal = tempnam(sys_get_temp_dir(), 'nov');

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
