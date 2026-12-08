<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\App;
use App\Core\Database;
use App\Core\Dates;
use App\Models\Reporte;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Throwable;

/**
 * Generacion de reportes exportables.
 *
 * Recopila los datos del tipo pedido y los escribe en PDF, Excel o CSV.
 * Corre de forma sincrona: los volumenes de una sola campana son
 * manejables y asi el registro queda en 'completado' o 'error' antes de
 * responder, sin que el cliente tenga que sondear.
 *
 * PDF y Excel necesitan dompdf y PhpSpreadsheet, las dos unicas librerias
 * de terceros del proyecto. Si no estan instaladas, el reporte queda en
 * 'error' diciendolo; el CSV no depende de nada.
 *
 * 'incluir_comparativas' se guarda en el registro pero todavia no cambia
 * la salida: comparar contra el periodo anterior exige duplicar cada
 * consulta con el rango desplazado y decidir como presentarlo por tipo.
 * El reporte se genera igual, sin esa seccion, en lugar de darse por
 * completado con datos inventados.
 */
final class ReporteService
{
    /** Directorio de los archivos generados, dentro de storage. */
    private const DIRECTORIO = 'reportes';

    public function generar(Reporte $reporte): void
    {
        try {
            $datos = $this->recopilar($reporte);
            $formato = (string) $reporte->getAttribute('formato');

            $ruta = match ($formato) {
                'pdf' => $this->escribirPdf($datos, $reporte),
                'excel' => $this->escribirExcel($datos, $reporte),
                'csv' => $this->escribirCsv($datos, $reporte),
                default => throw new \RuntimeException("Formato no soportado: {$formato}"),
            };

            $reporte->update([
                'estado' => 'completado',
                'archivo_path' => $ruta,
                'fecha_generacion' => Dates::nowString(),
            ]);
        } catch (Throwable $e) {
            $reporte->update([
                'estado' => 'error',
                'mensaje_error' => $e->getMessage(),
            ]);
        }

        $this->auditarExportacionDeVotantes($reporte);
    }

    /** Permiso que exige exportar datos de votantes. */
    public const PERMISO_EXPORTAR_VOTANTES = 'crm.votantes.export';

    /**
     * Deja constancia de toda exportacion de votantes (Ley 1581): quien,
     * cuando, con que filtros y cuantos registros. Nunca se guardan datos
     * personales, solo la cantidad y los filtros.
     */
    private function auditarExportacionDeVotantes(Reporte $reporte): void
    {
        if ((string) $reporte->getAttribute('tipo') !== 'votantes') {
            return;
        }

        try {
            [$filtro, $bindings] = $this->filtroFechas($reporte, 'created_at');
            $fila = Database::connection()->selectOne(
                'SELECT COUNT(*) AS total FROM `votantes` WHERE `campana_id` = ? AND `deleted_at` IS NULL' . $filtro,
                [(int) $reporte->getAttribute('campana_id'), ...$bindings]
            );
            $cantidad = (int) ($fila['total'] ?? 0);
        } catch (Throwable) {
            $cantidad = -1;
        }

        $filtros = $reporte->getAttribute('filtros');

        Auditoria::registrar('votantes.exportar', 'reporte', (int) $reporte->getKey(), [
            'campana_id' => (int) $reporte->getAttribute('campana_id'),
            'formato' => (string) $reporte->getAttribute('formato'),
            'filtros' => is_array($filtros) ? $filtros : [],
            'cantidad' => $cantidad,
            'resultado' => (string) $reporte->getAttribute('estado'),
        ]);
    }

    /** Ruta absoluta del archivo de un reporte. */
    public function rutaAbsoluta(string $rutaRelativa): string
    {
        return App::instance()->storagePath($rutaRelativa);
    }

    // -----------------------------------------------------------------
    // Datos
    // -----------------------------------------------------------------

    /** @return array<string, mixed> */
    private function recopilar(Reporte $reporte): array
    {
        return match ((string) $reporte->getAttribute('tipo')) {
            'votantes' => $this->datosVotantes($reporte),
            'financiero' => $this->datosFinanciero($reporte),
            'comunicacion' => $this->datosComunicacion($reporte),
            'eventos' => $this->datosEventos($reporte),
            'general' => $this->datosGeneral($reporte),
            default => throw new \RuntimeException('Tipo de reporte no soportado.'),
        };
    }

    /**
     * Condicion y parametros del filtro de fechas sobre una columna.
     *
     * @return array{0: string, 1: list<mixed>}
     */
    private function filtroFechas(Reporte $reporte, string $columna): array
    {
        $filtros = $reporte->getAttribute('filtros');
        $filtros = is_array($filtros) ? $filtros : [];

        $sql = '';
        $bindings = [];

        if (!empty($filtros['fecha_inicio'])) {
            $sql .= " AND DATE(`{$columna}`) >= ?";
            $bindings[] = substr((string) $filtros['fecha_inicio'], 0, 10);
        }

        if (!empty($filtros['fecha_fin'])) {
            $sql .= " AND DATE(`{$columna}`) <= ?";
            $bindings[] = substr((string) $filtros['fecha_fin'], 0, 10);
        }

        return [$sql, $bindings];
    }

    /** @return array<string, mixed> */
    private function datosVotantes(Reporte $reporte): array
    {
        $campanaId = (int) $reporte->getAttribute('campana_id');
        [$filtro, $bindings] = $this->filtroFechas($reporte, 'created_at');
        $db = Database::connection();
        $parametros = [$campanaId, ...$bindings];

        $fila = $db->selectOne(
            'SELECT COUNT(*) AS total, SUM(CASE WHEN `es_lider` = 1 THEN 1 ELSE 0 END) AS lideres'
            . ' FROM `votantes` WHERE `campana_id` = ? AND `deleted_at` IS NULL' . $filtro,
            $parametros
        );

        $porIntencion = [];

        foreach ($db->select(
            'SELECT `intencion_voto`, COUNT(*) AS total FROM `votantes`'
            . ' WHERE `campana_id` = ? AND `deleted_at` IS NULL' . $filtro
            . ' GROUP BY `intencion_voto`',
            $parametros
        ) as $f) {
            $porIntencion[(string) ($f['intencion_voto'] ?? 'sin_definir')] = (int) $f['total'];
        }

        $topMunicipios = $db->select(
            'SELECT mu.`nombre`, COUNT(*) AS total FROM `votantes` v'
            . ' INNER JOIN `municipios` mu ON mu.`id` = v.`municipio_id`'
            . ' WHERE v.`campana_id` = ? AND v.`deleted_at` IS NULL'
            . str_replace('`created_at`', 'v.`created_at`', $filtro)
            . ' GROUP BY mu.`nombre` ORDER BY total DESC LIMIT 10',
            $parametros
        );

        return [
            'resumen' => [
                'Total de votantes' => $this->numero((int) ($fila['total'] ?? 0)),
                'Lideres identificados' => $this->numero((int) ($fila['lideres'] ?? 0)),
                'A favor' => $this->numero($porIntencion['a_favor'] ?? 0),
                'En contra' => $this->numero($porIntencion['en_contra'] ?? 0),
                'Indecisos' => $this->numero($porIntencion['indeciso'] ?? 0),
                'Sin definir' => $this->numero($porIntencion['sin_definir'] ?? 0),
            ],
            'graficos' => ['Intencion de voto' => $porIntencion],
            'detalle_titulo' => 'Top 10 municipios por numero de votantes',
            'detalle_columnas' => ['Municipio', 'Votantes'],
            'detalle' => array_map(
                static fn (array $m): array => [(string) $m['nombre'], (int) $m['total']],
                $topMunicipios
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function datosFinanciero(Reporte $reporte): array
    {
        $campanaId = (int) $reporte->getAttribute('campana_id');
        [$filtroDon, $bindDon] = $this->filtroFechas($reporte, 'fecha_donacion');
        [$filtroGas, $bindGas] = $this->filtroFechas($reporte, 'fecha_gasto');
        $db = Database::connection();

        $donaciones = $db->selectOne(
            'SELECT COALESCE(SUM(COALESCE(`valor_estimado_especie`, `monto`)), 0) AS total FROM `donaciones`'
            . " WHERE `campana_id` = ? AND `estado` = 'confirmada' AND `deleted_at` IS NULL" . $filtroDon,
            [$campanaId, ...$bindDon]
        );

        $porCategoria = $db->select(
            'SELECT `categoria`, SUM(`monto`) AS total FROM `gastos`'
            . " WHERE `campana_id` = ? AND `estado` = 'aprobado' AND `deleted_at` IS NULL" . $filtroGas
            . ' GROUP BY `categoria` ORDER BY total DESC',
            [$campanaId, ...$bindGas]
        );

        $totalDonaciones = (float) ($donaciones['total'] ?? 0);
        $totalGastos = array_sum(array_map(static fn (array $f): float => (float) $f['total'], $porCategoria));

        return [
            'resumen' => [
                'Total donaciones confirmadas' => money($totalDonaciones),
                'Total gastos aprobados' => money($totalGastos),
                'Balance' => money($totalDonaciones - $totalGastos),
            ],
            'graficos' => [
                'Gastos por categoria' => array_combine(
                    array_map(static fn (array $f): string => (string) $f['categoria'], $porCategoria),
                    array_map(static fn (array $f): float => (float) $f['total'], $porCategoria)
                ) ?: [],
            ],
            'detalle_titulo' => 'Gastos aprobados por categoria',
            'detalle_columnas' => ['Categoria', 'Total'],
            'detalle' => array_map(
                static fn (array $f): array => [(string) $f['categoria'], money((float) $f['total'])],
                $porCategoria
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function datosComunicacion(Reporte $reporte): array
    {
        $campanaId = (int) $reporte->getAttribute('campana_id');
        [$filtro, $bindings] = $this->filtroFechas($reporte, 'fecha_envio');
        $db = Database::connection();

        // Igual que en la analitica: los mensajes individuales no cuelgan
        // de un envio masivo, asi que la campana sale del votante.
        $from = ' FROM `mensajes` me'
            . ' LEFT JOIN `campanas_comunicacion` cc ON cc.`id` = me.`campana_comunicacion_id`'
            . ' LEFT JOIN `votantes` vo ON vo.`id` = me.`votante_id`'
            . ' WHERE COALESCE(cc.`campana_id`, vo.`campana_id`) = ?'
            . str_replace('`fecha_envio`', 'me.`fecha_envio`', $filtro);

        $parametros = [$campanaId, ...$bindings];

        $fila = $db->selectOne(
            'SELECT COUNT(*) AS total,'
            . ' SUM(CASE WHEN me.`fecha_entrega` IS NOT NULL THEN 1 ELSE 0 END) AS entregados,'
            . ' SUM(CASE WHEN me.`fecha_apertura` IS NOT NULL THEN 1 ELSE 0 END) AS abiertos'
            . $from,
            $parametros
        );

        $porCanal = [];

        foreach ($db->select('SELECT me.`canal`, COUNT(*) AS total' . $from . ' GROUP BY me.`canal`', $parametros) as $f) {
            $porCanal[(string) $f['canal']] = (int) $f['total'];
        }

        $total = (int) ($fila['total'] ?? 0);
        $entregados = (int) ($fila['entregados'] ?? 0);
        $abiertos = (int) ($fila['abiertos'] ?? 0);

        return [
            'resumen' => [
                'Total mensajes enviados' => $this->numero($total),
                'Entregados' => $this->numero($entregados),
                'Tasa de entrega' => $total > 0 ? round($entregados / $total * 100, 1) . '%' : '0%',
                'Tasa de apertura' => $total > 0 ? round($abiertos / $total * 100, 1) . '%' : '0%',
            ],
            'graficos' => ['Mensajes por canal' => $porCanal],
            'detalle_titulo' => 'Mensajes por canal',
            'detalle_columnas' => ['Canal', 'Total'],
            'detalle' => array_map(
                static fn (string $canal, int $valor): array => [$canal, $valor],
                array_keys($porCanal),
                array_values($porCanal)
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function datosEventos(Reporte $reporte): array
    {
        $campanaId = (int) $reporte->getAttribute('campana_id');
        [$filtro, $bindings] = $this->filtroFechas($reporte, 'fecha_inicio');
        $db = Database::connection();
        $parametros = [$campanaId, ...$bindings];

        $fila = $db->selectOne(
            'SELECT COUNT(*) AS total, COALESCE(SUM(`total_asistentes`), 0) AS asistentes FROM `eventos`'
            . ' WHERE `campana_id` = ? AND `deleted_at` IS NULL' . $filtro,
            $parametros
        );

        $porTipo = [];

        foreach ($db->select(
            'SELECT `tipo`, COUNT(*) AS total FROM `eventos`'
            . ' WHERE `campana_id` = ? AND `deleted_at` IS NULL' . $filtro . ' GROUP BY `tipo`',
            $parametros
        ) as $f) {
            $porTipo[(string) $f['tipo']] = (int) $f['total'];
        }

        return [
            'resumen' => [
                'Total de eventos' => $this->numero((int) ($fila['total'] ?? 0)),
                'Total asistentes' => $this->numero((int) ($fila['asistentes'] ?? 0)),
            ],
            'graficos' => ['Eventos por tipo' => $porTipo],
            'detalle_titulo' => 'Eventos por tipo',
            'detalle_columnas' => ['Tipo', 'Cantidad'],
            'detalle' => array_map(
                static fn (string $tipo, int $valor): array => [$tipo, $valor],
                array_keys($porTipo),
                array_values($porTipo)
            ),
        ];
    }

    /** @return array<string, mixed> */
    private function datosGeneral(Reporte $reporte): array
    {
        $modulos = [
            'Votantes' => $this->datosVotantes($reporte),
            'Financiero' => $this->datosFinanciero($reporte),
            'Comunicacion' => $this->datosComunicacion($reporte),
            'Eventos' => $this->datosEventos($reporte),
        ];

        $resumen = [];
        $graficos = [];
        $detalle = [];

        foreach ($modulos as $modulo => $datos) {
            foreach ($datos['resumen'] as $indicador => $valor) {
                $resumen["{$modulo}: {$indicador}"] = $valor;
                $detalle[] = [$modulo, $indicador, $valor];
            }

            foreach ($datos['graficos'] as $titulo => $serie) {
                $graficos["{$modulo}: {$titulo}"] = $serie;
            }
        }

        return [
            'resumen' => $resumen,
            'graficos' => $graficos,
            'detalle_titulo' => 'Resumen por modulo',
            'detalle_columnas' => ['Modulo', 'Indicador', 'Valor'],
            'detalle' => $detalle,
        ];
    }

    // -----------------------------------------------------------------
    // Escritura de archivos
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $datos */
    private function escribirPdf(array $datos, Reporte $reporte): string
    {
        // La generacion del PDF es comun con las credenciales de testigos.
        return $this->guardar($reporte, 'pdf', PdfService::desdeVista('reportes/pdf', [
            'reporte' => $reporte,
            'datos' => $datos,
        ]));
    }

    /** @param array<string, mixed> $datos */
    private function escribirExcel(array $datos, Reporte $reporte): string
    {
        if (!class_exists(Spreadsheet::class)) {
            throw new \RuntimeException('Falta la libreria PhpSpreadsheet: ejecute "composer install".');
        }

        $libro = new Spreadsheet();
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Reporte');

        $linea = 1;
        $this->celdaTexto($hoja, 'A' . $linea, (string) $reporte->getAttribute('nombre'));
        $hoja->getStyle('A' . $linea)->getFont()->setBold(true)->setSize(14);
        $linea += 2;

        $hoja->setCellValue('A' . $linea, 'Indicador');
        $hoja->setCellValue('B' . $linea, 'Valor');
        $hoja->getStyle('A' . $linea . ':B' . $linea)->getFont()->setBold(true);
        ++$linea;

        foreach ($datos['resumen'] as $indicador => $valor) {
            $this->celdaTexto($hoja, 'A' . $linea, (string) $indicador);
            $this->celdaTexto($hoja, 'B' . $linea, (string) $valor);
            ++$linea;
        }

        ++$linea;
        $this->celdaTexto($hoja, 'A' . $linea, (string) ($datos['detalle_titulo'] ?? 'Detalle'));
        $hoja->getStyle('A' . $linea)->getFont()->setBold(true);
        ++$linea;

        $columnas = (array) ($datos['detalle_columnas'] ?? []);
        $this->filaExcel($hoja, $linea, $columnas, true);
        ++$linea;

        foreach ((array) ($datos['detalle'] ?? []) as $fila) {
            $this->filaExcel($hoja, $linea, (array) $fila, false);
            ++$linea;
        }

        foreach (['A', 'B', 'C'] as $columna) {
            $hoja->getColumnDimension($columna)->setAutoSize(true);
        }

        $temporal = tempnam(sys_get_temp_dir(), 'rep');

        if ($temporal === false) {
            throw new \RuntimeException('No se pudo crear el archivo temporal del Excel.');
        }

        (new Xlsx($libro))->save($temporal);
        $contenido = (string) file_get_contents($temporal);
        unlink($temporal);
        $libro->disconnectWorksheets();

        return $this->guardar($reporte, 'xlsx', $contenido);
    }

    /** @param array<string, mixed> $datos */
    private function escribirCsv(array $datos, Reporte $reporte): string
    {
        $puntero = fopen('php://temp', 'w+');

        if ($puntero === false) {
            throw new \RuntimeException('No se pudo abrir el flujo temporal del CSV.');
        }

        // Marca de orden de bytes: sin ella, Excel en Windows muestra las
        // tildes y la ñ corruptas al abrir el CSV directamente.
        fwrite($puntero, "\xEF\xBB\xBF");

        fputcsv($puntero, \App\Support\ExportSeguro::fila([(string) $reporte->getAttribute('nombre')]));
        fputcsv($puntero, []);

        foreach ($datos['resumen'] as $indicador => $valor) {
            fputcsv($puntero, \App\Support\ExportSeguro::fila([(string) $indicador, (string) $valor]));
        }

        fputcsv($puntero, []);
        fputcsv($puntero, \App\Support\ExportSeguro::fila([(string) ($datos['detalle_titulo'] ?? 'Detalle')]));
        fputcsv($puntero, \App\Support\ExportSeguro::fila((array) ($datos['detalle_columnas'] ?? [])));

        foreach ((array) ($datos['detalle'] ?? []) as $fila) {
            fputcsv($puntero, \App\Support\ExportSeguro::fila((array) $fila));
        }

        rewind($puntero);
        $contenido = (string) stream_get_contents($puntero);
        fclose($puntero);

        return $this->guardar($reporte, 'csv', $contenido);
    }

    /**
     * Escribe el archivo y devuelve su ruta relativa a storage.
     */
    private function guardar(Reporte $reporte, string $extension, string $contenido): string
    {
        $campanaId = (int) $reporte->getAttribute('campana_id');
        $relativa = self::DIRECTORIO . '/' . $campanaId;
        $directorio = App::instance()->storagePath($relativa);

        if (!is_dir($directorio) && !mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            throw new \RuntimeException('No se pudo crear el directorio del reporte.');
        }

        $nombre = $reporte->getKey() . '-' . $this->slug((string) $reporte->getAttribute('nombre')) . '.' . $extension;

        if (file_put_contents($directorio . '/' . $nombre, $contenido) === false) {
            throw new \RuntimeException('No se pudo escribir el archivo del reporte.');
        }

        return $relativa . '/' . $nombre;
    }

    /**
     * Escribe texto en una celda SIEMPRE como cadena (nunca como formula) y con el
     * prefijo que neutraliza = + - @ (inyeccion de formulas).
     */
    private function celdaTexto(object $hoja, string $celda, mixed $valor): void
    {
        $hoja->setCellValueExplicit(
            $celda,
            \App\Support\ExportSeguro::texto($valor),
            \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
        );
    }

    /** @param list<mixed> $valores */
    private function filaExcel(object $hoja, int $linea, array $valores, bool $negrita): void
    {
        $columnas = ['A', 'B', 'C', 'D', 'E', 'F'];

        foreach (array_values($valores) as $i => $valor) {
            if (!isset($columnas[$i])) {
                break;
            }

            $celda = $columnas[$i] . $linea;
            // Siempre como texto explicito: una celda que empieza por '=' nunca se evalua como formula.
            if (is_int($valor) || is_float($valor)) {
                $hoja->setCellValue($celda, $valor);
            } else {
                $hoja->setCellValueExplicit(
                    $celda,
                    \App\Support\ExportSeguro::texto($valor),
                    \PhpOffice\PhpSpreadsheet\Cell\DataType::TYPE_STRING
                );
            }

            if ($negrita) {
                $hoja->getStyle($celda)->getFont()->setBold(true);
            }
        }
    }

    private function numero(int $valor): string
    {
        return number_format($valor, 0, ',', '.');
    }

    public function slug(string $texto): string
    {
        $texto = strtr(mb_strtolower($texto, 'UTF-8'), [
            'á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u',
            'ñ' => 'n', 'ü' => 'u', 'ç' => 'c',
        ]);

        $texto = trim((string) preg_replace('/[^a-z0-9]+/', '-', $texto), '-');

        return $texto === '' ? 'reporte' : $texto;
    }
}
