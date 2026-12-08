<?php

declare(strict_types=1);

namespace App\Services\Finanzas;

use App\Core\App;
use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Models\Campana;
use App\Models\ReporteCne;
use App\Models\User;
use App\Services\Auditoria;
use App\Services\PdfService;
use App\Support\ExportSeguro;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use RuntimeException;

/**
 * Libro de ingresos y gastos de campana.
 *
 * ADVERTENCIA: NO es el formato oficial del aplicativo Cuentas Claras del CNE ni es compatible con el. Es un
 * respaldo ordenado de lo que la campana registro en esta plataforma, pensado para que el contador o gerente
 * lo revise y lo transcriba al formulario oficial vigente. La tabla de correspondencia con los codigos
 * oficiales (config/reporte_cne.php) viene VACIA y la diligencia la campana.
 *
 * Ingresos = donaciones confirmadas del periodo. Gastos = aprobados, pagados o ya reportados del periodo.
 * Los pendientes y rechazados no entran al libro (se cuentan aparte para que se vea que quedaron fuera).
 */
final class LibroIngresosGastosService
{
    public const DIRECTORIO = 'reportes_cne';

    public const FORMATOS = ['pdf', 'xlsx', 'csv'];

    public const TIPOS = ['inicial', 'parcial', 'final', 'extraordinario'];

    private const ESTADOS_GASTO = ['aprobado', 'pagado', 'reportado_cne'];

    private const ESTADOS_DONACION = ['confirmada', 'reportada_cne'];

    // -----------------------------------------------------------------
    // Datos del libro
    // -----------------------------------------------------------------

    /**
     * Arma el libro de un periodo: ingresos, gastos, subtotales, totales, comparacion con el tope y pendientes
     * de completar.
     *
     * @return array<string, mixed>
     */
    public function construir(int $campanaId, string $desde, string $hasta): array
    {
        $campana = Campana::find($campanaId);

        if ($campana === null) {
            throw new RuntimeException('La campana no existe.');
        }

        $db = Database::connection();
        $correspondenciaGastos = (array) Config::get('reporte_cne.correspondencia_gastos', []);
        $correspondenciaIngresos = (array) Config::get('reporte_cne.correspondencia_ingresos', []);

        // ------------------------------ Ingresos ------------------------------
        $filasIngreso = $db->select(
            'SELECT d.`id`, d.`fecha_donacion`, d.`tipo`, d.`numero_comprobante`, d.`recibo_url`, d.`estado`, d.`reportada_cne`,'
            . ' d.`concepto`, d.`documentos_soporte`, COALESCE(d.`valor_estimado_especie`, d.`monto`) AS valor,'
            . ' n.`tipo` AS donante_tipo, n.`documento`, n.`tipo_documento`, n.`nit`, n.`razon_social`, n.`nombres`, n.`apellidos`'
            . ' FROM `donaciones` d JOIN `donantes` n ON n.`id` = d.`donante_id`'
            . ' WHERE d.`campana_id` = ? AND d.`deleted_at` IS NULL AND d.`moneda` = ?'
            . " AND d.`estado` IN ('confirmada', 'reportada_cne') AND d.`fecha_donacion` BETWEEN ? AND ?"
            . ' ORDER BY d.`fecha_donacion`, d.`id`',
            [$campanaId, 'COP', $desde, $hasta]
        );

        $ingresos = [];
        $pendientes = [];
        $totalIngresos = 0.0;
        $porForma = [];
        $idsDonaciones = [];

        foreach ($filasIngreso as $f) {
            $esJuridica = (string) $f['donante_tipo'] === 'persona_juridica';
            $identificacion = $esJuridica
                ? trim((string) ($f['nit'] ?? ''))
                : trim(((string) ($f['tipo_documento'] ?? '')) . ' ' . ((string) ($f['documento'] ?? '')));
            $identificacion = trim($identificacion);
            $sinIdentificacion = $esJuridica ? trim((string) ($f['nit'] ?? '')) === '' : trim((string) ($f['documento'] ?? '')) === '';
            $nombre = $esJuridica
                ? trim((string) ($f['razon_social'] ?? ''))
                : trim(((string) ($f['nombres'] ?? '')) . ' ' . ((string) ($f['apellidos'] ?? '')));
            $soporte = trim((string) ($f['numero_comprobante'] ?? '')) !== '' ? (string) $f['numero_comprobante'] : (string) ($f['recibo_url'] ?? '');
            $valor = round((float) $f['valor'], 2);

            $ingresos[] = [
                'id' => (int) $f['id'],
                'identificacion' => $identificacion,
                'nombre' => $nombre,
                'tipo_donante' => $this->etiquetaTipoDonante((string) $f['donante_tipo']),
                'fecha' => (string) $f['fecha_donacion'],
                'valor' => $valor,
                'forma_pago' => (string) $f['tipo'],
                'soporte' => $soporte,
                'codigo_cne' => trim((string) ($correspondenciaIngresos[(string) $f['tipo']] ?? '')),
                'reportado' => (bool) $f['reportada_cne'],
            ];

            $totalIngresos += $valor;
            $porForma[(string) $f['tipo']] = ($porForma[(string) $f['tipo']] ?? ['cantidad' => 0, 'total' => 0.0]);
            $porForma[(string) $f['tipo']]['cantidad']++;
            $porForma[(string) $f['tipo']]['total'] += $valor;
            $idsDonaciones[] = (int) $f['id'];

            $faltan = [];

            if ($sinIdentificacion || (string) $f['donante_tipo'] === 'anonimo') {
                $faltan[] = 'identificacion del donante';
            }

            if ($soporte === '') {
                $faltan[] = 'soporte (comprobante o recibo)';
            }

            if ($faltan !== []) {
                $pendientes[] = [
                    'tipo' => 'ingreso',
                    'id' => (int) $f['id'],
                    'fecha' => (string) $f['fecha_donacion'],
                    'descripcion' => ($nombre !== '' ? $nombre : 'Donante sin nombre') . ' - ' . money($valor),
                    'faltantes' => $faltan,
                ];
            }
        }

        // ------------------------------- Gastos -------------------------------
        $filasGasto = $db->select(
            'SELECT `id`, `fecha_gasto`, `categoria`, `proveedor`, `nit_proveedor`, `numero_factura`, `descripcion`, `monto`,'
            . ' `metodo_pago`, `estado`, `reportado_cne`, `numero_comprobante`'
            . ' FROM `gastos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` = ?'
            . " AND `estado` IN ('aprobado', 'pagado', 'reportado_cne') AND `fecha_gasto` BETWEEN ? AND ?"
            . ' ORDER BY `categoria`, `fecha_gasto`, `id`',
            [$campanaId, 'COP', $desde, $hasta]
        );

        $gastos = [];
        $totalGastos = 0.0;
        $porCategoria = [];
        $idsGastos = [];

        foreach ($filasGasto as $f) {
            $valor = round((float) $f['monto'], 2);
            $categoria = (string) $f['categoria'];

            $gastos[] = [
                'id' => (int) $f['id'],
                'fecha' => (string) $f['fecha_gasto'],
                'categoria' => $categoria,
                'proveedor' => trim((string) ($f['proveedor'] ?? '')),
                'nit' => trim((string) ($f['nit_proveedor'] ?? '')),
                'factura' => trim((string) ($f['numero_factura'] ?? '')),
                'concepto' => (string) $f['descripcion'],
                'valor' => $valor,
                'forma_pago' => (string) ($f['metodo_pago'] ?? ''),
                'estado' => (string) $f['estado'],
                'codigo_cne' => trim((string) ($correspondenciaGastos[$categoria] ?? '')),
                'reportado' => (bool) $f['reportado_cne'],
            ];

            $totalGastos += $valor;
            $porCategoria[$categoria] = ($porCategoria[$categoria] ?? ['cantidad' => 0, 'total' => 0.0]);
            $porCategoria[$categoria]['cantidad']++;
            $porCategoria[$categoria]['total'] += $valor;
            $idsGastos[] = (int) $f['id'];

            $faltan = [];

            if (trim((string) ($f['proveedor'] ?? '')) === '') {
                $faltan[] = 'proveedor';
            }

            if (trim((string) ($f['nit_proveedor'] ?? '')) === '') {
                $faltan[] = 'NIT del proveedor';
            }

            if (trim((string) ($f['numero_factura'] ?? '')) === '') {
                $faltan[] = 'numero de factura';
            }

            if (trim((string) ($f['metodo_pago'] ?? '')) === '') {
                $faltan[] = 'forma de pago';
            }

            if ($faltan !== []) {
                $pendientes[] = [
                    'tipo' => 'gasto',
                    'id' => (int) $f['id'],
                    'fecha' => (string) $f['fecha_gasto'],
                    'descripcion' => mb_substr((string) $f['descripcion'], 0, 80) . ' - ' . money($valor),
                    'faltantes' => $faltan,
                ];
            }
        }

        ksort($porCategoria);
        ksort($porForma);

        // ---------------- Lo que quedo fuera (para que se vea) ----------------
        $fuera = $db->selectOne(
            'SELECT'
            . " (SELECT COUNT(*) FROM `gastos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `estado` = 'pendiente' AND `fecha_gasto` BETWEEN ? AND ?) AS gastos_pendientes,"
            . " (SELECT COUNT(*) FROM `gastos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `estado` = 'rechazado' AND `fecha_gasto` BETWEEN ? AND ?) AS gastos_rechazados,"
            . " (SELECT COUNT(*) FROM `donaciones` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `estado` = 'pendiente' AND `fecha_donacion` BETWEEN ? AND ?) AS donaciones_pendientes,"
            . " (SELECT COUNT(*) FROM `donaciones` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `estado` = 'rechazada' AND `fecha_donacion` BETWEEN ? AND ?) AS donaciones_rechazadas,"
            . " (SELECT COUNT(*) FROM `gastos` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` <> 'COP' AND `fecha_gasto` BETWEEN ? AND ?)"
            . " + (SELECT COUNT(*) FROM `donaciones` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `moneda` <> 'COP' AND `fecha_donacion` BETWEEN ? AND ?) AS otras_monedas",
            [
                $campanaId, $desde, $hasta, $campanaId, $desde, $hasta, $campanaId, $desde, $hasta,
                $campanaId, $desde, $hasta, $campanaId, $desde, $hasta, $campanaId, $desde, $hasta,
            ]
        ) ?? [];

        // ---------------------------- Comparacion con el tope ----------------------------
        $control = new ControlTopesService();
        $consumoGastos = $control->consumoGastos($campanaId);
        $consumoDonaciones = $control->consumoDonaciones($campanaId);

        $correspondenciaVacia = array_filter($correspondenciaGastos, static fn ($v): bool => trim((string) $v) !== '') === [];

        return [
            'campana' => [
                'id' => $campanaId,
                'nombre' => (string) $campana->getAttribute('nombre'),
                'candidato' => (string) $campana->getAttribute('candidato_nombre'),
            ],
            'periodo' => ['desde' => $desde, 'hasta' => $hasta],
            'ingresos' => $ingresos,
            'gastos' => $gastos,
            'subtotales_gastos' => array_map(static fn (array $s): array => ['cantidad' => $s['cantidad'], 'total' => round($s['total'], 2)], $porCategoria),
            'subtotales_ingresos' => array_map(static fn (array $s): array => ['cantidad' => $s['cantidad'], 'total' => round($s['total'], 2)], $porForma),
            'totales' => [
                'ingresos' => round($totalIngresos, 2),
                'gastos' => round($totalGastos, 2),
                'cantidad_ingresos' => count($ingresos),
                'cantidad_gastos' => count($gastos),
                'saldo' => round($totalIngresos - $totalGastos, 2),
            ],
            'tope' => [
                'configurado' => (bool) $consumoGastos['configurado'],
                'tope_gastos' => $consumoGastos['tope'],
                'gastos_del_periodo' => round($totalGastos, 2),
                'gastos_ejecutados_campana' => $consumoGastos['ejecutado'],
                'gastos_comprometidos_campana' => $consumoGastos['comprometido'],
                'porcentaje' => $consumoGastos['porcentaje'],
                'saldo' => $consumoGastos['saldo'],
                'fuente_normativa' => $consumoGastos['fuente_normativa'],
                'fecha_fuente' => $consumoGastos['fecha_fuente'],
                'limite_individual_donacion' => $consumoDonaciones['limite_individual'],
                'limite_efectivo' => $consumoDonaciones['limite_efectivo'],
                'donantes_sobre_limite' => $consumoDonaciones['donantes_excedidos'],
            ],
            'pendientes_de_completar' => $pendientes,
            'excluidos' => [
                'gastos_pendientes' => (int) ($fuera['gastos_pendientes'] ?? 0),
                'gastos_rechazados' => (int) ($fuera['gastos_rechazados'] ?? 0),
                'donaciones_pendientes' => (int) ($fuera['donaciones_pendientes'] ?? 0),
                'donaciones_rechazadas' => (int) ($fuera['donaciones_rechazadas'] ?? 0),
                'otras_monedas' => (int) ($fuera['otras_monedas'] ?? 0),
            ],
            'correspondencia_vacia' => $correspondenciaVacia,
            'ids' => ['gastos' => $idsGastos, 'donaciones' => $idsDonaciones],
        ];
    }

    // -----------------------------------------------------------------
    // Generar y registrar
    // -----------------------------------------------------------------

    /**
     * Genera el archivo, calcula su SHA-256 y registra el libro en reportes_cne. NO marca nada como reportado.
     */
    public function generar(
        int $campanaId,
        User $usuario,
        string $desde,
        string $hasta,
        string $tipo,
        string $formato,
        bool $incluirCodigoCne
    ): ReporteCne {
        if (!in_array($formato, self::FORMATOS, true)) {
            throw new RuntimeException('Formato no permitido.');
        }

        if (!in_array($tipo, self::TIPOS, true)) {
            throw new RuntimeException('Tipo de reporte no permitido.');
        }

        $datos = $this->construir($campanaId, $desde, $hasta);
        $contenido = match ($formato) {
            'pdf' => $this->pdf($datos, $incluirCodigoCne, $usuario),
            'xlsx' => $this->excel($datos, $incluirCodigoCne),
            default => $this->csv($datos, $incluirCodigoCne),
        };

        $hash = hash('sha256', $contenido);
        $relativa = self::DIRECTORIO . '/' . $campanaId;
        $directorio = App::instance()->storagePath($relativa);

        if (!is_dir($directorio) && !mkdir($directorio, 0775, true) && !is_dir($directorio)) {
            throw new RuntimeException('No se pudo crear el directorio del libro.');
        }

        $nombre = 'libro-' . Dates::now()->format('Ymd-His') . '-' . substr($hash, 0, 10) . '.' . $formato;

        if (file_put_contents($directorio . '/' . $nombre, $contenido) === false) {
            throw new RuntimeException('No se pudo escribir el archivo del libro.');
        }

        $resumen = [
            'totales' => $datos['totales'],
            'tope' => $datos['tope'],
            'pendientes_de_completar' => count($datos['pendientes_de_completar']),
            'excluidos' => $datos['excluidos'],
            'correspondencia_vacia' => $datos['correspondencia_vacia'],
            'advertencia' => 'No es el formato oficial de Cuentas Claras.',
        ];

        $reporte = ReporteCne::create([
            'campana_id' => $campanaId,
            'generado_por_id' => (int) $usuario->getKey(),
            'tipo' => $tipo,
            'formato' => $formato,
            'fecha_inicio_periodo' => $desde,
            'fecha_fin_periodo' => $hasta,
            'total_donaciones' => $datos['totales']['cantidad_ingresos'],
            'monto_total_donaciones' => $datos['totales']['ingresos'],
            'total_gastos' => $datos['totales']['cantidad_gastos'],
            'monto_total_gastos' => $datos['totales']['gastos'],
            'archivo_pdf_url' => $formato === 'pdf' ? $relativa . '/' . $nombre : null,
            'archivo_excel_url' => $formato !== 'pdf' ? $relativa . '/' . $nombre : null,
            'archivo_hash' => $hash,
            'archivo_bytes' => strlen($contenido),
            'archivo_ruta' => $relativa . '/' . $nombre,
            'incluye_codigo_cne' => $incluirCodigoCne,
            'resumen' => $resumen,
            'ids_incluidos' => $datos['ids'],
            'estado' => 'generado',
        ]);

        Auditoria::registrar('finanzas.libro_generado', 'reporte_cne', (int) $reporte->getKey(), [
            'campana_id' => $campanaId,
            'periodo' => $desde . ' a ' . $hasta,
            'tipo' => $tipo,
            'formato' => $formato,
            'sha256' => $hash,
            'ingresos' => $datos['totales']['ingresos'],
            'gastos' => $datos['totales']['gastos'],
            'pendientes_de_completar' => count($datos['pendientes_de_completar']),
        ]);

        return $reporte;
    }

    /** Ruta absoluta del archivo de un libro, o null si falta. */
    public function rutaAbsoluta(ReporteCne $reporte): ?string
    {
        $ruta = (string) ($reporte->getAttribute('archivo_ruta') ?? '');

        if ($ruta === '' || str_contains($ruta, '..') || !str_starts_with($ruta, self::DIRECTORIO . '/')) {
            return null;
        }

        $absoluta = App::instance()->storagePath($ruta);

        return is_file($absoluta) ? $absoluta : null;
    }

    /** True si el archivo guardado sigue teniendo el hash registrado (no fue alterado). */
    public function integro(ReporteCne $reporte): bool
    {
        $ruta = $this->rutaAbsoluta($reporte);

        return $ruta !== null && hash_equals((string) $reporte->getAttribute('archivo_hash'), (string) hash_file('sha256', $ruta));
    }

    // -----------------------------------------------------------------
    // Marcar como reportados (accion explicita y separada)
    // -----------------------------------------------------------------

    /**
     * Marca como reportados los registros incluidos en ESTE libro que aun no lo estaban. Los que ya traian una
     * marca (por ejemplo, con un radicado del CNE capturado a mano) se respetan y no se tocan.
     *
     * @return array{gastos: int, donaciones: int}
     */
    public function marcarReportados(ReporteCne $reporte, User $usuario): array
    {
        if ($reporte->estaMarcado()) {
            throw new RuntimeException('Los registros de este libro ya estan marcados como reportados.');
        }

        $ids = (array) $reporte->getAttribute('ids_incluidos');
        $idsGastos = array_map('intval', (array) ($ids['gastos'] ?? []));
        $idsDonaciones = array_map('intval', (array) ($ids['donaciones'] ?? []));
        $campanaId = (int) $reporte->getAttribute('campana_id');
        $reporteId = (int) $reporte->getKey();
        $hoy = Dates::today();
        $ahora = Dates::nowString();
        $db = Database::connection();

        return $db->transaction(function () use ($db, $reporte, $usuario, $idsGastos, $idsDonaciones, $campanaId, $reporteId, $hoy, $ahora): array {
            $gastos = 0;
            $donaciones = 0;

            foreach (array_chunk($idsGastos, 500) as $lote) {
                $marcas = implode(',', array_fill(0, count($lote), '?'));
                $gastos += $db->affectingStatement(
                    'UPDATE `gastos` SET `reportado_cne` = 1, `fecha_reporte_cne` = ?, `numero_reporte_cne` = ?, `reporte_cne_id` = ?, `updated_at` = ?'
                    . " WHERE `campana_id` = ? AND `reportado_cne` = 0 AND `deleted_at` IS NULL AND `estado` IN ('aprobado', 'pagado') AND `id` IN ({$marcas})",
                    array_merge([$hoy, 'LIBRO-' . $reporteId, $reporteId, $ahora, $campanaId], $lote)
                );
            }

            foreach (array_chunk($idsDonaciones, 500) as $lote) {
                $marcas = implode(',', array_fill(0, count($lote), '?'));
                $donaciones += $db->affectingStatement(
                    'UPDATE `donaciones` SET `reportada_cne` = 1, `fecha_reporte_cne` = ?, `numero_reporte_cne` = ?, `reporte_cne_id` = ?, `updated_at` = ?'
                    . " WHERE `campana_id` = ? AND `reportada_cne` = 0 AND `deleted_at` IS NULL AND `estado` = 'confirmada' AND `id` IN ({$marcas})",
                    array_merge([$hoy, 'LIBRO-' . $reporteId, $reporteId, $ahora, $campanaId], $lote)
                );
            }

            $reporte->update([
                'marcado_at' => $ahora,
                'marcado_por_id' => (int) $usuario->getKey(),
                'marcados_gastos' => $gastos,
                'marcados_donaciones' => $donaciones,
                'desmarcado_at' => null,
                'desmarcado_por_id' => null,
                'desmarcado_motivo' => null,
            ]);

            Auditoria::registrar('finanzas.libro_marcado_reportado', 'reporte_cne', $reporteId, [
                'campana_id' => $campanaId,
                'gastos' => $gastos,
                'donaciones' => $donaciones,
                'sha256' => (string) $reporte->getAttribute('archivo_hash'),
            ]);

            return ['gastos' => $gastos, 'donaciones' => $donaciones];
        });
    }

    /**
     * Revierte la marca (solo super_admin; lo exige la ruta): deja sin reportar los registros que ESTE libro marco.
     *
     * @return array{gastos: int, donaciones: int}
     */
    public function desmarcarReportados(ReporteCne $reporte, User $usuario, string $motivo): array
    {
        if (!$reporte->estaMarcado()) {
            throw new RuntimeException('Este libro no tiene registros marcados.');
        }

        $reporteId = (int) $reporte->getKey();
        $ahora = Dates::nowString();
        $db = Database::connection();

        return $db->transaction(function () use ($db, $reporte, $usuario, $motivo, $reporteId, $ahora): array {
            $gastos = $db->affectingStatement(
                'UPDATE `gastos` SET `reportado_cne` = 0, `fecha_reporte_cne` = NULL, `numero_reporte_cne` = NULL, `reporte_cne_id` = NULL, `updated_at` = ?'
                . ' WHERE `reporte_cne_id` = ?',
                [$ahora, $reporteId]
            );
            $donaciones = $db->affectingStatement(
                'UPDATE `donaciones` SET `reportada_cne` = 0, `fecha_reporte_cne` = NULL, `numero_reporte_cne` = NULL, `reporte_cne_id` = NULL, `updated_at` = ?'
                . ' WHERE `reporte_cne_id` = ?',
                [$ahora, $reporteId]
            );

            $reporte->update([
                'desmarcado_at' => $ahora,
                'desmarcado_por_id' => (int) $usuario->getKey(),
                'desmarcado_motivo' => mb_substr($motivo, 0, 255),
            ]);

            Auditoria::registrar('finanzas.libro_desmarcado_reportado', 'reporte_cne', $reporteId, [
                'campana_id' => (int) $reporte->getAttribute('campana_id'),
                'gastos' => $gastos,
                'donaciones' => $donaciones,
                'motivo' => mb_substr($motivo, 0, 255),
            ]);

            return ['gastos' => $gastos, 'donaciones' => $donaciones];
        });
    }

    // -----------------------------------------------------------------
    // Renderizado
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $datos */
    private function pdf(array $datos, bool $incluirCodigo, User $usuario): string
    {
        return PdfService::desdeVista('reportes/libro-cne', [
            'datos' => $datos,
            'incluirCodigo' => $incluirCodigo,
            'generadoPor' => (string) $usuario->getAttribute('full_name'),
            'generadoEn' => Dates::now()->format('d/m/Y H:i'),
        ], 'letter', 'landscape');
    }

    /** @param array<string, mixed> $datos */
    private function csv(array $datos, bool $incluirCodigo): string
    {
        $p = fopen('php://temp', 'w+');

        if ($p === false) {
            throw new RuntimeException('No se pudo abrir el flujo temporal del CSV.');
        }

        // Marca de orden de bytes: sin ella Excel en Windows muestra mal tildes y enies.
        fwrite($p, "\xEF\xBB\xBF");

        $fila = static function (array $valores) use ($p): void {
            fputcsv($p, ExportSeguro::fila($valores));
        };

        $fila(['Libro de ingresos y gastos de campana - ' . $datos['campana']['nombre']]);
        $fila(['NO es el formato oficial de Cuentas Claras del CNE. Respaldo para que el contador lo revise y lo transcriba al formulario vigente.']);
        $fila(['Periodo', $datos['periodo']['desde'], $datos['periodo']['hasta']]);
        $fila([]);

        $fila(['INGRESOS (donaciones confirmadas)']);
        $cabecera = ['Identificacion', 'Nombre', 'Tipo de donante', 'Fecha', 'Valor', 'Forma de pago', 'Soporte'];
        $incluirCodigo && $cabecera[] = 'Codigo/concepto CNE (por diligenciar)';
        $fila($cabecera);

        foreach ($datos['ingresos'] as $i) {
            $linea = [$i['identificacion'], $i['nombre'], $i['tipo_donante'], $i['fecha'], $this->decimal($i['valor']), $i['forma_pago'], $i['soporte']];
            $incluirCodigo && $linea[] = $i['codigo_cne'];
            $fila($linea);
        }

        $fila(['Total ingresos', '', '', '', $this->decimal($datos['totales']['ingresos'])]);
        $fila([]);

        $fila(['GASTOS (aprobados y pagados)']);
        $cabecera = ['Categoria', 'Fecha', 'Proveedor', 'NIT', 'Factura', 'Concepto', 'Valor', 'Forma de pago', 'Estado'];
        $incluirCodigo && $cabecera[] = 'Codigo/concepto CNE (por diligenciar)';
        $fila($cabecera);

        foreach ($datos['gastos'] as $g) {
            $linea = [$g['categoria'], $g['fecha'], $g['proveedor'], $g['nit'], $g['factura'], $g['concepto'], $this->decimal($g['valor']), $g['forma_pago'], $g['estado']];
            $incluirCodigo && $linea[] = $g['codigo_cne'];
            $fila($linea);
        }

        $fila(['Total gastos', '', '', '', '', '', $this->decimal($datos['totales']['gastos'])]);
        $fila([]);

        $fila(['SUBTOTALES DE GASTOS POR CATEGORIA']);
        $fila(['Categoria', 'Cantidad', 'Total']);

        foreach ($datos['subtotales_gastos'] as $categoria => $s) {
            $fila([$categoria, $s['cantidad'], $this->decimal($s['total'])]);
        }

        $fila([]);
        $fila(['SUBTOTALES DE INGRESOS POR FORMA DE PAGO']);
        $fila(['Forma de pago', 'Cantidad', 'Total']);

        foreach ($datos['subtotales_ingresos'] as $forma => $s) {
            $fila([$forma, $s['cantidad'], $this->decimal($s['total'])]);
        }

        $fila([]);
        $fila(['COMPARACION CON EL TOPE DE GASTOS']);

        foreach ($this->filasTope($datos) as $par) {
            $fila($par);
        }

        $fila([]);
        $fila(['PENDIENTES DE COMPLETAR ANTES DE REPORTAR']);
        $fila(['Tipo', 'Id', 'Fecha', 'Registro', 'Falta']);

        foreach ($datos['pendientes_de_completar'] as $pendiente) {
            $fila([$pendiente['tipo'], $pendiente['id'], $pendiente['fecha'], $pendiente['descripcion'], implode('; ', $pendiente['faltantes'])]);
        }

        if ($datos['pendientes_de_completar'] === []) {
            $fila(['Ninguno']);
        }

        rewind($p);
        $contenido = (string) stream_get_contents($p);
        fclose($p);

        return $contenido;
    }

    /** @param array<string, mixed> $datos */
    private function excel(array $datos, bool $incluirCodigo): string
    {
        if (!class_exists(Spreadsheet::class)) {
            throw new RuntimeException('Falta la libreria PhpSpreadsheet: ejecute "composer install".');
        }

        $libro = new Spreadsheet();

        // Hoja 1: resumen
        $hoja = $libro->getActiveSheet();
        $hoja->setTitle('Resumen');
        $linea = 1;
        $this->celda($hoja, 'A' . $linea, 'Libro de ingresos y gastos de campana - ' . $datos['campana']['nombre'], true);
        $hoja->getStyle('A1')->getFont()->setSize(14);
        ++$linea;
        $this->celda($hoja, 'A' . $linea, 'NO es el formato oficial de Cuentas Claras del CNE. Respaldo para revision del contador.', false);
        $linea += 2;
        $this->fila($hoja, $linea++, ['Periodo', $datos['periodo']['desde'], $datos['periodo']['hasta']], false);
        $this->fila($hoja, $linea++, ['Total ingresos', $datos['totales']['ingresos']], false);
        $this->fila($hoja, $linea++, ['Total gastos', $datos['totales']['gastos']], false);
        $this->fila($hoja, $linea++, ['Saldo (ingresos - gastos)', $datos['totales']['saldo']], false);
        ++$linea;
        $this->fila($hoja, $linea++, ['Comparacion con el tope de gastos'], true);

        foreach ($this->filasTope($datos) as $par) {
            $this->fila($hoja, $linea++, $par, false);
        }

        ++$linea;
        $this->fila($hoja, $linea++, ['Pendientes de completar', count($datos['pendientes_de_completar'])], false);
        $hoja->getColumnDimension('A')->setWidth(48);
        $hoja->getColumnDimension('B')->setWidth(28);

        // Hoja 2: ingresos
        $hoja = $libro->createSheet();
        $hoja->setTitle('Ingresos');
        $cabecera = ['Identificacion', 'Nombre', 'Tipo de donante', 'Fecha', 'Valor', 'Forma de pago', 'Soporte'];
        $incluirCodigo && $cabecera[] = 'Codigo/concepto CNE (por diligenciar)';
        $this->fila($hoja, 1, $cabecera, true);
        $linea = 2;

        foreach ($datos['ingresos'] as $i) {
            $valores = [$i['identificacion'], $i['nombre'], $i['tipo_donante'], $i['fecha'], $i['valor'], $i['forma_pago'], $i['soporte']];
            $incluirCodigo && $valores[] = $i['codigo_cne'];
            $this->fila($hoja, $linea++, $valores, false);
        }

        $this->fila($hoja, $linea, ['Total ingresos', '', '', '', $datos['totales']['ingresos']], true);
        $this->anchos($hoja, count($cabecera));

        // Hoja 3: gastos
        $hoja = $libro->createSheet();
        $hoja->setTitle('Gastos');
        $cabecera = ['Categoria', 'Fecha', 'Proveedor', 'NIT', 'Factura', 'Concepto', 'Valor', 'Forma de pago', 'Estado'];
        $incluirCodigo && $cabecera[] = 'Codigo/concepto CNE (por diligenciar)';
        $this->fila($hoja, 1, $cabecera, true);
        $linea = 2;

        foreach ($datos['gastos'] as $g) {
            $valores = [$g['categoria'], $g['fecha'], $g['proveedor'], $g['nit'], $g['factura'], $g['concepto'], $g['valor'], $g['forma_pago'], $g['estado']];
            $incluirCodigo && $valores[] = $g['codigo_cne'];
            $this->fila($hoja, $linea++, $valores, false);
        }

        $this->fila($hoja, $linea, ['Total gastos', '', '', '', '', '', $datos['totales']['gastos']], true);
        $this->anchos($hoja, count($cabecera));

        // Hoja 4: subtotales
        $hoja = $libro->createSheet();
        $hoja->setTitle('Subtotales');
        $this->fila($hoja, 1, ['Gastos por categoria', 'Cantidad', 'Total'], true);
        $linea = 2;

        foreach ($datos['subtotales_gastos'] as $categoria => $s) {
            $this->fila($hoja, $linea++, [$categoria, $s['cantidad'], $s['total']], false);
        }

        ++$linea;
        $this->fila($hoja, $linea++, ['Ingresos por forma de pago', 'Cantidad', 'Total'], true);

        foreach ($datos['subtotales_ingresos'] as $forma => $s) {
            $this->fila($hoja, $linea++, [$forma, $s['cantidad'], $s['total']], false);
        }

        $this->anchos($hoja, 3);

        // Hoja 5: pendientes
        $hoja = $libro->createSheet();
        $hoja->setTitle('Pendientes');
        $this->fila($hoja, 1, ['Tipo', 'Id', 'Fecha', 'Registro', 'Falta'], true);
        $linea = 2;

        foreach ($datos['pendientes_de_completar'] as $pendiente) {
            $this->fila($hoja, $linea++, [$pendiente['tipo'], $pendiente['id'], $pendiente['fecha'], $pendiente['descripcion'], implode('; ', $pendiente['faltantes'])], false);
        }

        $this->anchos($hoja, 5);
        $libro->setActiveSheetIndex(0);

        $temporal = tempnam(sys_get_temp_dir(), 'cne');

        if ($temporal === false) {
            throw new RuntimeException('No se pudo crear el archivo temporal del Excel.');
        }

        (new Xlsx($libro))->save($temporal);
        $contenido = (string) file_get_contents($temporal);
        unlink($temporal);
        $libro->disconnectWorksheets();

        return $contenido;
    }

    /**
     * Pares etiqueta/valor de la comparacion con el tope (iguales en CSV, Excel y PDF).
     *
     * @param array<string, mixed> $datos
     * @return list<list<mixed>>
     */
    public function filasTope(array $datos): array
    {
        $t = $datos['tope'];

        if (!$t['configurado']) {
            return [['Tope de gastos', 'Tope no configurado: defínelo en Finanzas > Topes']];
        }

        $filas = [
            ['Tope de gastos', $t['tope_gastos']],
            ['Gastos del periodo (en este libro)', $t['gastos_del_periodo']],
            ['Gastos ejecutados de la campana (acumulado)', $t['gastos_ejecutados_campana']],
            ['Gastos comprometidos (pendientes)', $t['gastos_comprometidos_campana']],
            ['Porcentaje del tope usado (ejecutado + comprometido)', $t['porcentaje'] . ' %'],
            ['Saldo del tope', $t['saldo']],
        ];

        if (($t['fuente_normativa'] ?? null) !== null) {
            $filas[] = ['Fuente digitada por la campana', $t['fuente_normativa'] . ($t['fecha_fuente'] ? ' (' . $t['fecha_fuente'] . ')' : '')];
        }

        return $filas;
    }

    // -----------------------------------------------------------------
    // Utilidades de hoja de calculo
    // -----------------------------------------------------------------

    private function celda(object $hoja, string $celda, mixed $valor, bool $negrita): void
    {
        if (is_int($valor) || is_float($valor)) {
            $hoja->setCellValue($celda, $valor);
        } else {
            $hoja->setCellValueExplicit($celda, ExportSeguro::texto($valor), DataType::TYPE_STRING);
        }

        if ($negrita) {
            $hoja->getStyle($celda)->getFont()->setBold(true);
        }
    }

    /** @param list<mixed> $valores */
    private function fila(object $hoja, int $linea, array $valores, bool $negrita): void
    {
        $columna = 'A';

        foreach ($valores as $valor) {
            $this->celda($hoja, $columna . $linea, $valor, $negrita);
            ++$columna;
        }
    }

    private function anchos(object $hoja, int $columnas): void
    {
        $columna = 'A';

        for ($i = 0; $i < $columnas; ++$i) {
            $hoja->getColumnDimension($columna)->setAutoSize(true);
            ++$columna;
        }
    }

    private function decimal(float|int $valor): string
    {
        return number_format((float) $valor, 2, '.', '');
    }

    private function etiquetaTipoDonante(string $tipo): string
    {
        return match ($tipo) {
            'persona_natural' => 'Persona natural',
            'persona_juridica' => 'Persona juridica',
            'anonimo' => 'Anonimo',
            default => $tipo,
        };
    }
}
