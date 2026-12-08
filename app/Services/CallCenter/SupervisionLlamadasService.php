<?php

declare(strict_types=1);

namespace App\Services\CallCenter;

use App\Core\Database;
use App\Core\Dates;
use App\Services\Auditoria;
use App\Support\ExportSeguro;

/**
 * Supervision del call center: avance por campana de llamadas y por operador, y exportaciones.
 *
 * Definiciones (las cifras de la pantalla y del CSV salen de aqui, una sola fuente):
 *  - asignadas: llamadas entregadas a un operador (incluye las que vencieron sin resultado).
 *  - hechas: asignadas con resultado registrado.
 *  - contactados: hechas con resultado "contesto". tasa de contacto = contactados / hechas (0 si no hay hechas).
 *  - bajas: hechas con "no volver a llamar".
 *  - volver a llamar: personas cuya ULTIMA llamada resuelta quedo en "volver a llamar" y siguen sin cerrarse.
 *  - pendientes: personas que todavia podrian llamarse en la campana (contactables, sin resultado que las cierre y con
 *    intentos disponibles), sin importar si hoy estan en espera o asignadas.
 * Los CSV no llevan telefono salvo que quien exporta tenga el permiso de CRM (crm.export).
 */
final class SupervisionLlamadasService
{
    public function __construct(private readonly ColaLlamadasService $cola = new ColaLlamadasService())
    {
    }

    /**
     * Avance por campana de llamadas.
     *
     * @return list<array<string, mixed>>
     */
    public function porCampana(int $campanaId, ?string $ahoraSql = null): array
    {
        $ahoraSql ??= Dates::nowString();
        $db = Database::connection();
        $filas = $db->select(
            "SELECT c.*, g.titulo AS guion FROM `campanas_llamadas` c LEFT JOIN `guiones_llamada` g ON g.id = c.guion_id
             WHERE c.campana_id = ? ORDER BY FIELD(c.estado, 'activa', 'pausada', 'borrador', 'finalizada'), c.id DESC LIMIT 500",
            [$campanaId]
        );
        $r = [];

        foreach ($filas as $c) {
            $t = $db->selectOne(
                "SELECT COUNT(*) AS asignadas,
                        COALESCE(SUM(`resultado` IS NOT NULL), 0) AS hechas,
                        COALESCE(SUM(`resultado` = 'contesto'), 0) AS contactados,
                        COALESCE(SUM(`resultado` = 'no_volver_a_llamar'), 0) AS bajas
                 FROM `llamadas` WHERE `campana_llamada_id` = ?",
                [(int) $c['id']]
            );
            $c['filtros'] = CampanaLlamadasService::decodificarFiltros($c['filtros'] ?? null);
            $r[] = $c + $this->cifras($t) + [
                'volver_a_llamar' => $this->contarVolverALlamar((int) $c['id']),
                'pendientes' => $this->contarPendientes($c, $ahoraSql),
            ];
        }

        return $r;
    }

    /**
     * Avance por operador (opcionalmente de una sola campana de llamadas).
     *
     * @return list<array<string, mixed>>
     */
    public function porOperador(int $campanaId, ?int $campanaLlamadaId = null, ?string $ahoraSql = null): array
    {
        $ahoraSql ??= Dates::nowString();
        $bind = [$campanaId];
        $cond = '';

        if ($campanaLlamadaId !== null) {
            $cond = ' AND l.campana_llamada_id = ?';
            $bind[] = $campanaLlamadaId;
        }

        $filas = Database::connection()->select(
            "SELECT l.user_id, COALESCE(CONCAT_WS(' ', u.first_name, u.last_name), 'Operador eliminado') AS operador,
                    COUNT(*) AS asignadas,
                    COALESCE(SUM(l.resultado IS NOT NULL), 0) AS hechas,
                    COALESCE(SUM(l.resultado = 'contesto'), 0) AS contactados,
                    COALESCE(SUM(l.resultado = 'no_volver_a_llamar'), 0) AS bajas,
                    COALESCE(SUM(l.resultado = 'volver_a_llamar'), 0) AS volver_a_llamar,
                    COALESCE(SUM(l.resultado IS NULL AND l.asignacion_vence_at > ?), 0) AS abiertas
             FROM `llamadas` l LEFT JOIN `users` u ON u.id = l.user_id
             WHERE l.campana_id = ?{$cond}
             GROUP BY l.user_id, operador ORDER BY operador ASC, l.user_id ASC",
            array_merge([$ahoraSql], $bind)
        );

        return array_map(fn (array $f): array => $this->cifras($f) + [
            'user_id' => $f['user_id'] === null ? null : (int) $f['user_id'],
            'operador' => (string) $f['operador'],
            'volver_a_llamar' => (int) $f['volver_a_llamar'],
            'abiertas' => (int) $f['abiertas'],
        ], $filas);
    }

    /**
     * CSV de la supervision. tipo "resumen": una fila por campana de llamadas y operador. tipo "detalle": una fila por
     * llamada (con telefono SOLO si $conTelefono). Textos neutralizados contra formulas; queda en auditoria.
     */
    public function exportarCsv(int $campanaId, string $tipo, bool $conTelefono, ?int $userId = null, ?int $campanaLlamadaId = null): string
    {
        $db = Database::connection();
        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        $filas = 0;

        if ($tipo === 'detalle') {
            $bind = [$campanaId];
            $cond = '';

            if ($campanaLlamadaId !== null) {
                $cond = ' AND l.campana_llamada_id = ?';
                $bind[] = $campanaLlamadaId;
            }

            $encabezado = ['Campana de llamadas', 'Asignada', 'Resuelta', 'Operador', 'Documento', 'Nombre', 'Resultado', 'Duracion (s)', 'Proxima llamada', 'Observaciones'];

            if ($conTelefono) {
                $encabezado[] = 'Telefono';
            }

            fputcsv($salida, $encabezado);

            $lista = $db->select(
                "SELECT cl.nombre AS campana_llamada, l.asignada_at, l.resuelta_at, CONCAT_WS(' ', u.first_name, u.last_name) AS operador,
                        v.documento, CONCAT_WS(' ', v.primer_nombre, v.segundo_nombre, v.primer_apellido, v.segundo_apellido) AS nombre,
                        l.resultado, l.duracion_seg, l.proxima_llamada_at, l.observaciones,
                        COALESCE(NULLIF(v.celular, ''), NULLIF(v.telefono, '')) AS telefono
                 FROM `llamadas` l JOIN `campanas_llamadas` cl ON cl.id = l.campana_llamada_id
                 JOIN `votantes` v ON v.id = l.votante_id LEFT JOIN `users` u ON u.id = l.user_id
                 WHERE l.campana_id = ?{$cond} ORDER BY l.id DESC LIMIT 100000",
                $bind
            );

            foreach ($lista as $f) {
                $fila = [
                    (string) $f['campana_llamada'], (string) $f['asignada_at'], (string) ($f['resuelta_at'] ?? ''), (string) ($f['operador'] ?? ''),
                    (string) $f['documento'], (string) $f['nombre'], (string) ($f['resultado'] ?? 'sin resultado'), (string) ($f['duracion_seg'] ?? ''),
                    (string) ($f['proxima_llamada_at'] ?? ''), (string) ($f['observaciones'] ?? ''),
                ];

                if ($conTelefono) {
                    $fila[] = (string) ($f['telefono'] ?? '');
                }

                fputcsv($salida, ExportSeguro::fila($fila));
                ++$filas;
            }
        } else {
            $tipo = 'resumen';
            fputcsv($salida, ['Campana de llamadas', 'Operador', 'Asignadas', 'Hechas', 'Contactados', 'Tasa de contacto (%)', 'Bajas', 'Volver a llamar']);

            foreach ($this->campanasConOperadores($campanaId, $campanaLlamadaId) as $f) {
                fputcsv($salida, ExportSeguro::fila([
                    $f['campana_llamada'], $f['operador'], $f['asignadas'], $f['hechas'], $f['contactados'], $f['tasa_contacto'], $f['bajas'], $f['volver_a_llamar'],
                ]));
                ++$filas;
            }
        }

        rewind($salida);
        $contenido = (string) stream_get_contents($salida);
        fclose($salida);

        Auditoria::registrar('callcenter.exportar_supervision', 'llamada', null, [
            'campana_id' => $campanaId, 'tipo' => $tipo, 'filas' => $filas, 'con_telefono' => $conTelefono,
        ], null);

        return $contenido;
    }

    /** @return list<array<string, mixed>> */
    private function campanasConOperadores(int $campanaId, ?int $campanaLlamadaId): array
    {
        $bind = [$campanaId];
        $cond = '';

        if ($campanaLlamadaId !== null) {
            $cond = ' AND l.campana_llamada_id = ?';
            $bind[] = $campanaLlamadaId;
        }

        $filas = Database::connection()->select(
            "SELECT cl.nombre AS campana_llamada, COALESCE(CONCAT_WS(' ', u.first_name, u.last_name), 'Operador eliminado') AS operador,
                    COUNT(*) AS asignadas,
                    COALESCE(SUM(l.resultado IS NOT NULL), 0) AS hechas,
                    COALESCE(SUM(l.resultado = 'contesto'), 0) AS contactados,
                    COALESCE(SUM(l.resultado = 'no_volver_a_llamar'), 0) AS bajas,
                    COALESCE(SUM(l.resultado = 'volver_a_llamar'), 0) AS volver_a_llamar
             FROM `llamadas` l JOIN `campanas_llamadas` cl ON cl.id = l.campana_llamada_id LEFT JOIN `users` u ON u.id = l.user_id
             WHERE l.campana_id = ?{$cond}
             GROUP BY cl.id, cl.nombre, l.user_id, operador ORDER BY cl.id, operador",
            $bind
        );

        return array_map(fn (array $f): array => $this->cifras($f) + [
            'campana_llamada' => (string) $f['campana_llamada'], 'operador' => (string) $f['operador'], 'volver_a_llamar' => (int) $f['volver_a_llamar'],
        ], $filas);
    }

    /**
     * @param array<string, mixed>|null $t
     * @return array{asignadas: int, hechas: int, contactados: int, tasa_contacto: float, bajas: int}
     */
    private function cifras(?array $t): array
    {
        $hechas = (int) ($t['hechas'] ?? 0);
        $contactados = (int) ($t['contactados'] ?? 0);

        return [
            'asignadas' => (int) ($t['asignadas'] ?? 0),
            'hechas' => $hechas,
            'contactados' => $contactados,
            'tasa_contacto' => $hechas === 0 ? 0.0 : round($contactados * 100 / $hechas, 1),
            'bajas' => (int) ($t['bajas'] ?? 0),
        ];
    }

    /** Personas cuya ultima llamada resuelta fue "volver a llamar" (siguen abiertas: no hay resultado terminal posterior). */
    private function contarVolverALlamar(int $campanaLlamadaId): int
    {
        $terminales = "'" . implode("', '", ColaLlamadasService::TERMINALES) . "'";
        $f = Database::connection()->selectOne(
            "SELECT COUNT(*) AS n FROM `llamadas` l
             WHERE l.campana_llamada_id = ? AND l.resultado = 'volver_a_llamar'
               AND l.id = (SELECT MAX(l3.id) FROM `llamadas` l3 WHERE l3.campana_llamada_id = l.campana_llamada_id AND l3.votante_id = l.votante_id AND l3.resultado IS NOT NULL)
               AND NOT EXISTS (SELECT 1 FROM `llamadas` l4 WHERE l4.campana_llamada_id = l.campana_llamada_id AND l4.votante_id = l.votante_id AND l4.resultado IN ({$terminales}))",
            [$campanaLlamadaId]
        );

        return (int) ($f['n'] ?? 0);
    }

    /** @param array<string, mixed> $campanaLlamada */
    private function contarPendientes(array $campanaLlamada, string $ahoraSql): int
    {
        [$donde, $bind] = $this->cola->condiciones($campanaLlamada, $ahoraSql, false);
        $f = Database::connection()->selectOne("SELECT COUNT(*) AS n FROM `votantes` v WHERE {$donde}", $bind);

        return (int) ($f['n'] ?? 0);
    }
}
