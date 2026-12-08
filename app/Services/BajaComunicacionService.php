<?php

declare(strict_types=1);

namespace App\Services;

use App\Core\Database;
use App\Core\Dates;
use App\Support\ExportSeguro;

/**
 * Registro de bajas (opt-out) POR CANAL: sms, whatsapp, email y llamada.
 *
 * La revocacion general del consentimiento vive en votantes.acepta_comunicaciones (ConsentimientoService). Esta tabla
 * agrega lo que esa columna no puede decir: POR DONDE se dio de baja la persona, cuando, con que palabra y quien lo
 * registro, y permite una baja SOLO de un canal ("no me llamen" no apaga el correo). Es la fuente unica que consultan
 * la seleccion de destinatarios, la guarda final de envio y la cola del call center.
 *
 * Nunca se borra nada: levantar una baja la marca con fecha y usuario.
 */
final class BajaComunicacionService
{
    public const CANALES = ['sms', 'whatsapp', 'email', 'llamada'];

    /** Medio de revocacion (como lo guarda el consentimiento) -> canal de la baja. */
    private const CANAL_DEL_MEDIO = [
        'sms' => 'sms',
        'whatsapp' => 'whatsapp',
        'queja_correo' => 'email',
        'enlace_correo' => 'email',
        'respuesta_correo' => 'email',
        'llamada' => 'llamada',
    ];

    /** Canal que corresponde a un medio de revocacion, o null si no es de un canal concreto (manual, formulario...). */
    public static function canalDelMedio(string $medio): ?string
    {
        return self::CANAL_DEL_MEDIO[$medio] ?? null;
    }

    /** True si el votante tiene una baja VIGENTE (no levantada) en ese canal. */
    public static function activa(int $votanteId, string $canal): bool
    {
        return Database::connection()->selectOne(
            'SELECT 1 AS x FROM `bajas_comunicacion` WHERE `votante_id` = ? AND `canal` = ? AND `levantada_at` IS NULL LIMIT 1',
            [$votanteId, $canal]
        ) !== null;
    }

    /**
     * Registra la baja de un canal. Idempotente: si ya hay una vigente no crea otra.
     *
     * @return int|null id de la baja creada, o null si ya existia (o el votante no existe)
     */
    public function registrar(int $votanteId, string $canal, string $medio, ?string $palabra = null, ?int $userId = null): ?int
    {
        if (!in_array($canal, self::CANALES, true)) {
            return null;
        }

        $db = Database::connection();
        $votante = $db->selectOne('SELECT `id`, `campana_id` FROM `votantes` WHERE `id` = ?', [$votanteId]);

        if ($votante === null || self::activa($votanteId, $canal)) {
            return null;
        }

        $ahora = Dates::nowString();
        $id = $db->insert(
            'INSERT INTO `bajas_comunicacion` (`campana_id`, `votante_id`, `canal`, `medio`, `palabra`, `user_id`, `fecha`, `created_at`, `updated_at`)'
            . ' VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [(int) $votante['campana_id'], $votanteId, $canal, mb_substr($medio, 0, 30), $palabra === null ? null : mb_substr($palabra, 0, 40), $userId, $ahora, $ahora, $ahora]
        );

        Auditoria::registrar('comunicacion.baja', 'votante', $votanteId, [
            'campana_id' => (int) $votante['campana_id'],
            'canal' => $canal,
            'medio' => $medio,
            'palabra' => $palabra,
        ]);

        return $id;
    }

    /** Deja sin efecto una baja de la campana (con fecha y usuario). False si no existe, no es de la campana o ya estaba levantada. */
    public function levantar(int $campanaId, int $bajaId, ?int $userId): bool
    {
        $db = Database::connection();
        $baja = $db->selectOne(
            'SELECT `id`, `votante_id`, `canal` FROM `bajas_comunicacion` WHERE `id` = ? AND `campana_id` = ? AND `levantada_at` IS NULL',
            [$bajaId, $campanaId]
        );

        if ($baja === null) {
            return false;
        }

        $ahora = Dates::nowString();
        $db->affectingStatement(
            'UPDATE `bajas_comunicacion` SET `levantada_at` = ?, `levantada_por` = ?, `updated_at` = ? WHERE `id` = ? AND `levantada_at` IS NULL',
            [$ahora, $userId, $ahora, $bajaId]
        );

        Auditoria::registrar('comunicacion.baja_levantada', 'votante', (int) $baja['votante_id'], [
            'campana_id' => $campanaId,
            'canal' => (string) $baja['canal'],
            'baja_id' => $bajaId,
        ]);

        return true;
    }

    /**
     * Lista unificada de bajas de la campana: las de canal (tabla bajas_comunicacion) y las revocaciones generales
     * del consentimiento (canal 'todos'). Sin telefonos ni correos: solo quien, por donde y cuando.
     *
     * @param array{canal?: string, desde?: string, hasta?: string, q?: string, vigentes?: bool} $filtros
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, int $pagina = 1, int $porPagina = 20): array
    {
        [$sql, $bind] = $this->consulta($campanaId, $filtros);
        $db = Database::connection();
        $total = (int) ($db->selectOne("SELECT COUNT(*) AS n FROM ({$sql}) t", $bind)['n'] ?? 0);
        $ultima = max(1, (int) ceil($total / $porPagina));
        $pagina = max(1, min($pagina, $ultima));
        $filas = $db->select(
            "SELECT * FROM ({$sql}) t ORDER BY t.fecha DESC, t.id DESC LIMIT " . (int) $porPagina . ' OFFSET ' . (int) (($pagina - 1) * $porPagina),
            $bind
        );

        return [
            'data' => $filas,
            'meta' => [
                'current_page' => $pagina, 'last_page' => $ultima, 'per_page' => $porPagina, 'total' => $total,
                'from' => $total === 0 ? 0 : ($pagina - 1) * $porPagina + 1,
                'to' => min($total, $pagina * $porPagina),
            ],
        ];
    }

    /**
     * CSV de las bajas (sin telefonos ni correos). Los textos se neutralizan contra formulas. Queda en auditoria.
     *
     * @param array{canal?: string, desde?: string, hasta?: string, q?: string, vigentes?: bool} $filtros
     */
    public function exportarCsv(int $campanaId, array $filtros, ?int $userId = null): string
    {
        [$sql, $bind] = $this->consulta($campanaId, $filtros);
        $filas = Database::connection()->select("SELECT * FROM ({$sql}) t ORDER BY t.fecha DESC, t.id DESC LIMIT 100000", $bind);

        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, ['Documento', 'Nombre', 'Canal', 'Medio', 'Palabra', 'Fecha de baja', 'Estado', 'Registrada por']);

        foreach ($filas as $f) {
            fputcsv($salida, ExportSeguro::fila([
                (string) $f['documento'],
                (string) $f['nombre'],
                (string) $f['canal'],
                (string) $f['medio'],
                (string) ($f['palabra'] ?? ''),
                (string) $f['fecha'],
                $f['levantada_at'] === null ? 'Vigente' : 'Levantada ' . $f['levantada_at'],
                (string) ($f['usuario'] ?? ''),
            ]));
        }

        rewind($salida);
        $contenido = (string) stream_get_contents($salida);
        fclose($salida);

        Auditoria::registrar('comunicacion.exportar_bajas', 'votante', null, [
            'campana_id' => $campanaId,
            'filas' => count($filas),
            'filtros' => array_filter($filtros, static fn (mixed $v): bool => $v !== '' && $v !== null && $v !== false),
        ], null);

        return $contenido;
    }

    /**
     * @param array{canal?: string, desde?: string, hasta?: string, q?: string, vigentes?: bool} $filtros
     * @return array{0: string, 1: list<mixed>}
     */
    private function consulta(int $campanaId, array $filtros): array
    {
        $nombre = "CONCAT_WS(' ', v.primer_nombre, v.segundo_nombre, v.primer_apellido, v.segundo_apellido)";

        $canal = [];
        $canalBind = [$campanaId];
        $general = [];
        $generalBind = [$campanaId];

        if (($filtros['canal'] ?? '') !== '') {
            $canal[] = 'b.canal = ?';
            $canalBind[] = (string) $filtros['canal'];
            // El canal 'todos' es la revocacion general; cualquier otro canal la excluye.
            if ((string) $filtros['canal'] !== 'todos') {
                $general[] = '1 = 0';
            }
        }

        if (($filtros['canal'] ?? '') === 'todos') {
            $canal[] = '1 = 0';
        }

        if (($filtros['desde'] ?? '') !== '') {
            $canal[] = 'b.fecha >= ?';
            $canalBind[] = $filtros['desde'] . ' 00:00:00';
            $general[] = 'v.consentimiento_revocado_fecha >= ?';
            $generalBind[] = $filtros['desde'] . ' 00:00:00';
        }

        if (($filtros['hasta'] ?? '') !== '') {
            $canal[] = 'b.fecha <= ?';
            $canalBind[] = $filtros['hasta'] . ' 23:59:59';
            $general[] = 'v.consentimiento_revocado_fecha <= ?';
            $generalBind[] = $filtros['hasta'] . ' 23:59:59';
        }

        if (($filtros['q'] ?? '') !== '') {
            $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], (string) $filtros['q']) . '%';
            $cond = "(v.documento LIKE ? OR {$nombre} LIKE ?)";
            $canal[] = $cond;
            $general[] = $cond;
            array_push($canalBind, $like, $like);
            array_push($generalBind, $like, $like);
        }

        if (!empty($filtros['vigentes'])) {
            $canal[] = 'b.levantada_at IS NULL';
        }

        $whereCanal = $canal === [] ? '' : ' AND ' . implode(' AND ', $canal);
        $whereGeneral = $general === [] ? '' : ' AND ' . implode(' AND ', $general);

        $sql = "SELECT b.id AS id, v.id AS votante_id, v.documento, {$nombre} AS nombre, b.canal AS canal, b.medio AS medio,
                       b.palabra AS palabra, b.fecha AS fecha, b.levantada_at AS levantada_at,
                       (SELECT CONCAT_WS(' ', u.first_name, u.last_name) FROM `users` u WHERE u.id = b.user_id) AS usuario
                FROM `bajas_comunicacion` b JOIN `votantes` v ON v.id = b.votante_id
                WHERE b.campana_id = ? AND v.deleted_at IS NULL{$whereCanal}
                UNION ALL
                SELECT 0 AS id, v.id AS votante_id, v.documento, {$nombre} AS nombre, 'todos' AS canal,
                       COALESCE(v.consentimiento_revocado_medio, 'manual') AS medio, NULL AS palabra,
                       v.consentimiento_revocado_fecha AS fecha, NULL AS levantada_at, NULL AS usuario
                FROM `votantes` v
                WHERE v.campana_id = ? AND v.deleted_at IS NULL
                  AND v.consentimiento_revocado_fecha IS NOT NULL
                  AND (v.acepta_comunicaciones <> 1 OR v.consentimiento_fecha IS NULL OR v.consentimiento_fecha <= v.consentimiento_revocado_fecha){$whereGeneral}";

        return [$sql, array_merge($canalBind, $generalBind)];
    }
}
