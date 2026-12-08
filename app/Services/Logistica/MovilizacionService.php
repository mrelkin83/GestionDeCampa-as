<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Database;
use App\Support\CacheCorta;
use App\Core\Dates;
use App\Core\Model;
use App\Core\Request;
use App\Core\ValidationException;
use App\Models\PuntoEncuentro;
use App\Models\Votante;
use App\Services\Auditoria;
use App\Support\ExportSeguro;

/**
 * Movilizacion del dia D: seguimiento de PARTICIPACION (quien ya voto) y de la demanda de transporte.
 *
 * Reglas de fondo:
 *  - Se registra SI la persona voto, nunca POR QUIEN voto.
 *  - El transporte es un servicio logistico: no se condiciona al voto ni a la intencion.
 *  - El universo se define en config/movilizacion.php (favorables y probables por defecto).
 *  - El telefono solo se muestra o exporta si la persona autorizo el contacto y no lo revoco (Ley 1581).
 *  - Cada marca/desmarca deja una fila inmutable en votante_voto_marcas y una entrada de auditoria.
 */
final class MovilizacionService
{
    public const ORIGENES = ['web', 'importacion', 'api'];

    /** @param array<string, mixed>|null $config reemplaza config/movilizacion.php (pruebas) */
    public function __construct(private readonly ?array $config = null)
    {
    }

    /** @return mixed */
    private function cfg(string $clave, mixed $porDefecto = null): mixed
    {
        if ($this->config !== null) {
            return $this->config[$clave] ?? $porDefecto;
        }

        return config('movilizacion.' . $clave, $porDefecto);
    }

    // -----------------------------------------------------------------
    // Universo y filtros
    // -----------------------------------------------------------------

    /**
     * Normaliza los filtros a enteros positivos (0 = sin filtro).
     *
     * @param array<string, mixed> $filtros
     * @return array{municipio_id: int, zona_id: int, puesto_id: int, lider_id: int, fecha: string}
     */
    public function filtros(array $filtros): array
    {
        $fecha = (string) ($filtros['fecha'] ?? '');

        return [
            'municipio_id' => max(0, (int) ($filtros['municipio_id'] ?? 0)),
            'zona_id' => max(0, (int) ($filtros['zona_id'] ?? 0)),
            'puesto_id' => max(0, (int) ($filtros['puesto_id'] ?? 0)),
            'lider_id' => max(0, (int) ($filtros['lider_id'] ?? 0)),
            'fecha' => preg_match('/^\d{4}-\d{2}-\d{2}$/', $fecha) === 1 ? $fecha : Dates::today(),
        ];
    }

    /**
     * Condicion SQL del universo de movilizacion (alias v = votantes, p = puestos_votacion) y sus parametros.
     * Incluye los filtros de municipio, zona, puesto y lider.
     *
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: list<mixed>}
     */
    private function universo(int $campanaId, array $filtros): array
    {
        $f = $this->filtros($filtros);
        $partes = [];
        $bind = [];

        $incluidas = array_values(array_filter((array) $this->cfg('intenciones_incluidas', ['a_favor']), 'is_string'));

        if ($incluidas !== []) {
            $partes[] = 'v.intencion_voto IN (' . implode(',', array_fill(0, count($incluidas), '?')) . ')';
            array_push($bind, ...$incluidas);
        }

        $minimo = $this->cfg('indeciso_probabilidad_minima');

        if ($minimo !== null && is_numeric($minimo)) {
            $partes[] = "(v.intencion_voto = 'indeciso' AND v.probabilidad_voto >= ?)";
            $bind[] = (int) $minimo;
        }

        $intencion = $partes === [] ? '1 = 0' : '(' . implode(' OR ', $partes) . ')';

        $sql = "v.campana_id = ? AND v.deleted_at IS NULL AND v.estado = 'activo' AND v.puesto_votacion_id IS NOT NULL AND {$intencion}";
        $params = array_merge([$campanaId], $bind);

        if ($f['municipio_id'] > 0) {
            $sql .= ' AND p.municipio_id = ?';
            $params[] = $f['municipio_id'];
        }

        if ($f['zona_id'] > 0) {
            $sql .= ' AND p.zona_electoral_id = ?';
            $params[] = $f['zona_id'];
        }

        if ($f['puesto_id'] > 0) {
            $sql .= ' AND v.puesto_votacion_id = ?';
            $params[] = $f['puesto_id'];
        }

        if ($f['lider_id'] > 0) {
            $sql .= ' AND v.lider_asignado_id = ?';
            $params[] = $f['lider_id'];
        }

        return [$sql, $params];
    }

    /**
     * Condicion del universo sobre `votantes` SIN join (alias v): los filtros de municipio y zona se resuelven
     * antes a una lista de puestos. Devuelve null si el filtro no deja ningun puesto.
     *
     * @param array<string, mixed> $filtros
     * @return array{0: string, 1: list<mixed>}|null
     */
    private function universoSinJoin(int $campanaId, array $filtros): ?array
    {
        $f = $this->filtros($filtros);
        [$sql, $params] = $this->universo($campanaId, array_merge($f, ['municipio_id' => 0, 'zona_id' => 0]));

        if ($f['municipio_id'] > 0 || $f['zona_id'] > 0) {
            $where = [];
            $bind = [];

            if ($f['municipio_id'] > 0) {
                $where[] = 'municipio_id = ?';
                $bind[] = $f['municipio_id'];
            }

            if ($f['zona_id'] > 0) {
                $where[] = 'zona_electoral_id = ?';
                $bind[] = $f['zona_id'];
            }

            $ids = array_map(
                static fn (array $r): int => (int) $r['id'],
                Database::connection()->select('SELECT id FROM `puestos_votacion` WHERE ' . implode(' AND ', $where), $bind)
            );

            if ($ids === []) {
                return null;
            }

            $sql .= ' AND v.puesto_votacion_id IN (' . implode(',', $ids) . ')';
        }

        return [$sql, $params];
    }

    /** Descripcion legible del universo (para mostrarla en pantalla). */
    public function descripcionUniverso(): string
    {
        $incluidas = array_values(array_filter((array) $this->cfg('intenciones_incluidas', ['a_favor']), 'is_string'));
        $texto = $incluidas === [] ? 'ninguna intencion fija' : 'intencion ' . implode(' o ', str_replace('_', ' ', $incluidas));
        $minimo = $this->cfg('indeciso_probabilidad_minima');

        if ($minimo !== null && is_numeric($minimo)) {
            $texto .= ' + indecisos con probabilidad de votar de ' . (int) $minimo . '% o mas';
        }

        return 'Votantes activos con puesto de votacion asignado y ' . $texto . '.';
    }

    // -----------------------------------------------------------------
    // Resumen del tablero
    // -----------------------------------------------------------------

    /**
     * Resumen con cache corta (10 s por campana y filtros): el tablero lo consulta cada ~45 s por cada
     * coordinador conectado y todos ven lo mismo. No se invalida al marcar: el desfase maximo es el TTL.
     * Con APP_ENV=testing CacheCorta no cachea.
     *
     * @param array<string, mixed> $filtros
     * @return array<string, mixed>
     */
    public function resumenCorto(int $campanaId, array $filtros = [], int $ttlSegundos = 10): array
    {
        $f = $this->filtros($filtros);

        return CacheCorta::recordar(
            'movilizacion.resumen:' . $campanaId . ':' . sha1((string) json_encode($f)),
            $ttlSegundos,
            fn (): array => $this->resumen($campanaId, $f)
        );
    }

    /**
     * @param array<string, mixed> $filtros municipio_id, zona_id, puesto_id, lider_id, fecha (rutas y viajes)
     * @return array<string, mixed>
     */
    public function resumen(int $campanaId, array $filtros = []): array
    {
        $f = $this->filtros($filtros);
        $db = Database::connection();

        // Una sola pasada agregada por puesto y otra por lider, sobre los indices cubrientes
        // (votantes_movil_*_cover_index): sin joins por fila; los nombres se resuelven aparte por id.
        $condV = $this->universoSinJoin($campanaId, $f);

        if ($condV === null) {
            $filasPuesto = [];
            $filasLider = [];
        } else {
            [$cond, $bind] = $condV;
            $agregados = "COUNT(*) AS universo, COALESCE(SUM(v.ya_voto), 0) AS votaron,
                    COALESCE(SUM(v.necesita_transporte = 1 AND v.ya_voto = 0), 0) AS transporte_pendiente,
                    COALESCE(SUM(v.necesita_transporte = 1), 0) AS transporte_total";
            $filasPuesto = $db->select(
                "SELECT v.puesto_votacion_id AS puesto_id, {$agregados} FROM `votantes` v WHERE {$cond} GROUP BY v.puesto_votacion_id",
                $bind
            );
            $filasLider = $db->select(
                "SELECT v.lider_asignado_id AS lider_id, {$agregados} FROM `votantes` v WHERE {$cond} GROUP BY v.lider_asignado_id",
                $bind
            );
        }

        $universo = 0;
        $votaron = 0;
        $transPendiente = 0;
        $transTotal = 0;

        foreach ($filasPuesto as $fp) {
            $universo += (int) $fp['universo'];
            $votaron += (int) $fp['votaron'];
            $transPendiente += (int) $fp['transporte_pendiente'];
            $transTotal += (int) $fp['transporte_total'];
        }

        $t = ['transporte_pendiente' => $transPendiente, 'transporte_total' => $transTotal];

        $nombresPuesto = [];

        if ($filasPuesto !== []) {
            $ids = array_map(static fn (array $x): int => (int) $x['puesto_id'], $filasPuesto);

            foreach ($db->select(
                'SELECT p.id, p.nombre, p.codigo, m.nombre AS municipio FROM `puestos_votacion` p
                 LEFT JOIN `municipios` m ON m.id = p.municipio_id WHERE p.id IN (' . implode(',', $ids) . ')'
            ) as $np) {
                $nombresPuesto[(int) $np['id']] = $np;
            }
        }

        $porPuesto = [];

        foreach ($filasPuesto as $fp) {
            $np = $nombresPuesto[(int) $fp['puesto_id']] ?? [];
            $porPuesto[] = $fp + ['nombre' => $np['nombre'] ?? '', 'codigo' => $np['codigo'] ?? null, 'municipio' => $np['municipio'] ?? null];
        }

        usort($porPuesto, static function (array $a, array $b): int {
            $faltaA = (int) $a['universo'] - (int) $a['votaron'];
            $faltaB = (int) $b['universo'] - (int) $b['votaron'];

            return $faltaB <=> $faltaA ?: strcmp((string) $a['nombre'], (string) $b['nombre']);
        });
        $porPuesto = array_slice($porPuesto, 0, 500);

        $nombresLider = [];
        $idsLider = array_values(array_filter(array_map(static fn (array $x): int => (int) $x['lider_id'], $filasLider)));

        if ($idsLider !== []) {
            foreach ($db->select(
                "SELECT id, CONCAT_WS(' ', primer_nombre, primer_apellido) AS lider FROM `votantes` WHERE id IN (" . implode(',', $idsLider) . ')'
            ) as $nl) {
                $nombresLider[(int) $nl['id']] = (string) $nl['lider'];
            }
        }

        $porLider = [];

        foreach ($filasLider as $fl) {
            $porLider[] = $fl + ['lider' => $nombresLider[(int) $fl['lider_id']] ?? ''];
        }

        usort($porLider, static function (array $a, array $b): int {
            $faltaA = (int) $a['universo'] - (int) $a['votaron'];
            $faltaB = (int) $b['universo'] - (int) $b['votaron'];

            return $faltaB <=> $faltaA ?: strcmp((string) $a['lider'], (string) $b['lider']);
        });
        $porLider = array_slice($porLider, 0, 500);

        // Rutas, cupos y viajes del dia: se filtran por municipio, zona y puesto (no por lider).
        $condRutas = 'r.campana_id = ? AND r.fecha = ?';
        $bindRutas = [$campanaId, $f['fecha']];

        if ($f['municipio_id'] > 0) {
            $condRutas .= ' AND p.municipio_id = ?';
            $bindRutas[] = $f['municipio_id'];
        }

        if ($f['zona_id'] > 0) {
            $condRutas .= ' AND p.zona_electoral_id = ?';
            $bindRutas[] = $f['zona_id'];
        }

        if ($f['puesto_id'] > 0) {
            $condRutas .= ' AND r.puesto_votacion_id = ?';
            $bindRutas[] = $f['puesto_id'];
        }

        $desdeRutas = 'FROM `rutas_transporte` r JOIN `puestos_votacion` p ON p.id = r.puesto_votacion_id';

        $rutas = ['planeada' => 0, 'en_curso' => 0, 'finalizada' => 0, 'cancelada' => 0];

        foreach ($db->select("SELECT r.estado, COUNT(*) AS n {$desdeRutas} WHERE {$condRutas} GROUP BY r.estado", $bindRutas) as $fila) {
            $rutas[(string) $fila['estado']] = (int) $fila['n'];
        }

        $rutas['total'] = array_sum($rutas);

        $cupos = [];

        foreach ($db->select(
            "SELECT r.puesto_votacion_id AS puesto_id, COALESCE(SUM(vh.capacidad_pasajeros), 0) AS cupos, COUNT(*) AS rutas
             {$desdeRutas} JOIN `vehiculos` vh ON vh.id = r.vehiculo_id
             WHERE {$condRutas} AND r.estado IN ('planeada', 'en_curso')
             GROUP BY r.puesto_votacion_id",
            $bindRutas
        ) as $fila) {
            $cupos[(int) $fila['puesto_id']] = ['cupos' => (int) $fila['cupos'], 'rutas' => (int) $fila['rutas']];
        }

        $viajes = $db->selectOne(
            "SELECT COUNT(*) AS viajes, COALESCE(SUM(vt.pasajeros), 0) AS pasajeros
             {$desdeRutas} JOIN `viajes_transporte` vt ON vt.ruta_id = r.id
             WHERE {$condRutas}",
            $bindRutas
        ) ?? [];

        $deficitTotal = 0;

        foreach ($porPuesto as &$fila) {
            $fila['puesto_id'] = (int) $fila['puesto_id'];
            $fila['universo'] = (int) $fila['universo'];
            $fila['votaron'] = (int) $fila['votaron'];
            $fila['faltan'] = $fila['universo'] - $fila['votaron'];
            $fila['avance_pct'] = $this->porcentaje($fila['votaron'], $fila['universo']);
            $fila['transporte_pendiente'] = (int) $fila['transporte_pendiente'];
            $fila['cupos'] = $cupos[$fila['puesto_id']]['cupos'] ?? 0;
            $fila['rutas_activas'] = $cupos[$fila['puesto_id']]['rutas'] ?? 0;
            $fila['deficit'] = max(0, $fila['transporte_pendiente'] - $fila['cupos']);
            $deficitTotal += $fila['deficit'];
        }
        unset($fila);

        foreach ($porLider as &$fila) {
            $fila['lider_id'] = $fila['lider_id'] === null ? null : (int) $fila['lider_id'];
            $fila['lider'] = $fila['lider_id'] === null ? 'Sin lider asignado' : trim((string) $fila['lider']);
            $fila['universo'] = (int) $fila['universo'];
            $fila['votaron'] = (int) $fila['votaron'];
            $fila['faltan'] = $fila['universo'] - $fila['votaron'];
            $fila['avance_pct'] = $this->porcentaje($fila['votaron'], $fila['universo']);
            $fila['transporte_pendiente'] = (int) $fila['transporte_pendiente'];
        }
        unset($fila);

        $cuposTotales = array_sum(array_column($cupos, 'cupos'));

        return [
            'generado_at' => Dates::nowString(),
            'fecha' => $f['fecha'],
            'filtros' => $f,
            'universo_descripcion' => $this->descripcionUniverso(),
            'totales' => [
                'universo' => $universo,
                'votaron' => $votaron,
                'faltan' => $universo - $votaron,
                'avance_pct' => $this->porcentaje($votaron, $universo),
                'transporte_pendiente' => (int) ($t['transporte_pendiente'] ?? 0),
                'transporte_total' => (int) ($t['transporte_total'] ?? 0),
            ],
            'por_puesto' => $porPuesto,
            'por_lider' => $porLider,
            'rutas' => $rutas,
            'transporte' => [
                'cupos_ofrecidos' => (int) $cuposTotales,
                'demanda_pendiente' => (int) ($t['transporte_pendiente'] ?? 0),
                'deficit' => $deficitTotal,
                'viajes' => (int) ($viajes['viajes'] ?? 0),
                'pasajeros_movidos' => (int) ($viajes['pasajeros'] ?? 0),
            ],
        ];
    }

    private function porcentaje(int $parte, int $total): float
    {
        return $total <= 0 ? 0.0 : round($parte * 100 / $total, 1);
    }

    /**
     * Catalogos para los filtros del tablero y del marcador: solo lo que existe en el universo de la campana.
     *
     * @return array{municipios: list<array<string, mixed>>, zonas: list<array<string, mixed>>, puestos: list<array<string, mixed>>, lideres: list<array<string, mixed>>}
     */
    public function catalogoFiltros(int $campanaId): array
    {
        $db = Database::connection();

        $puestos = $db->select(
            'SELECT p.id, p.nombre, p.municipio_id, p.zona_electoral_id
             FROM `puestos_votacion` p
             WHERE p.id IN (SELECT DISTINCT v.puesto_votacion_id FROM `votantes` v WHERE v.campana_id = ? AND v.puesto_votacion_id IS NOT NULL AND v.deleted_at IS NULL)
             ORDER BY p.nombre ASC LIMIT 2000',
            [$campanaId]
        );

        $municipios = $db->select(
            'SELECT DISTINCT m.id, m.nombre FROM `municipios` m
             WHERE m.id IN (SELECT p.municipio_id FROM `puestos_votacion` p WHERE p.id IN
                (SELECT DISTINCT v.puesto_votacion_id FROM `votantes` v WHERE v.campana_id = ? AND v.puesto_votacion_id IS NOT NULL AND v.deleted_at IS NULL))
             ORDER BY m.nombre ASC LIMIT 1200',
            [$campanaId]
        );

        $zonas = $db->select(
            'SELECT z.id, z.nombre, z.municipio_id FROM `zonas_electorales` z
             WHERE z.id IN (SELECT p.zona_electoral_id FROM `puestos_votacion` p WHERE p.zona_electoral_id IS NOT NULL AND p.id IN
                (SELECT DISTINCT v.puesto_votacion_id FROM `votantes` v WHERE v.campana_id = ? AND v.puesto_votacion_id IS NOT NULL AND v.deleted_at IS NULL))
             ORDER BY z.nombre ASC LIMIT 1000',
            [$campanaId]
        );

        $lideres = $db->select(
            "SELECT v.id, CONCAT_WS(' ', v.primer_nombre, v.primer_apellido) AS nombre FROM `votantes` v
             WHERE v.campana_id = ? AND v.es_lider = 1 AND v.deleted_at IS NULL
             ORDER BY v.primer_apellido ASC, v.primer_nombre ASC LIMIT 1000",
            [$campanaId]
        );

        return ['municipios' => $municipios, 'zonas' => $zonas, 'puestos' => $puestos, 'lideres' => $lideres];
    }

    // -----------------------------------------------------------------
    // Lista de votantes (pendientes / marcador)
    // -----------------------------------------------------------------

    /**
     * Votantes del universo, paginados, con busqueda por cedula o nombre.
     * El telefono solo viaja si la persona autorizo el contacto y no lo revoco.
     *
     * @param array<string, mixed> $filtros municipio_id, zona_id, puesto_id, lider_id
     * @param string $estado pendientes | votaron | todos
     * @return array{data: list<array<string, mixed>>, meta: array<string, int>}
     */
    public function listar(int $campanaId, array $filtros, string $estado = 'pendientes', string $q = '', int $pagina = 1, int $porPagina = 20): array
    {
        [$cond, $bind] = $this->universo($campanaId, $filtros);
        [$cond, $bind] = $this->condicionLista($cond, $bind, $estado, $q);

        $db = Database::connection();
        $desde = 'FROM `votantes` v JOIN `puestos_votacion` p ON p.id = v.puesto_votacion_id';

        $total = (int) ($db->selectOne("SELECT COUNT(*) AS n {$desde} WHERE {$cond}", $bind)['n'] ?? 0);
        $porPagina = max(1, min($porPagina, 100));
        $pagina = max(1, $pagina);

        $filas = $db->select(
            $this->seleccionLista($desde) . " WHERE {$cond}
             ORDER BY v.primer_apellido ASC, v.primer_nombre ASC, v.id ASC
             LIMIT {$porPagina} OFFSET " . (($pagina - 1) * $porPagina),
            $bind
        );

        $ultima = (int) max(1, (int) ceil($total / $porPagina));

        return [
            'data' => array_map($this->darFormato(...), $filas),
            'meta' => [
                'current_page' => $pagina,
                'per_page' => $porPagina,
                'total' => $total,
                'last_page' => $ultima,
                'from' => $total === 0 ? 0 : (($pagina - 1) * $porPagina) + 1,
                'to' => min($pagina * $porPagina, $total),
            ],
        ];
    }

    /**
     * @param list<mixed> $bind
     * @return array{0: string, 1: list<mixed>}
     */
    private function condicionLista(string $cond, array $bind, string $estado, string $q): array
    {
        if ($estado === 'pendientes') {
            $cond .= ' AND v.ya_voto = 0';
        } elseif ($estado === 'votaron') {
            $cond .= ' AND v.ya_voto = 1';
        }

        $q = trim($q);

        if ($q !== '') {
            if (preg_match('/^[\d.\s]+$/', $q) === 1) {
                $cond .= ' AND v.documento LIKE ?';
                $bind[] = $this->escaparLike(preg_replace('/\D/', '', $q) ?? '') . '%';
            } else {
                foreach (array_slice(preg_split('/\s+/u', $q) ?: [], 0, 4) as $palabra) {
                    $cond .= ' AND (v.primer_nombre LIKE ? OR v.segundo_nombre LIKE ? OR v.primer_apellido LIKE ? OR v.segundo_apellido LIKE ?)';
                    $like = '%' . $this->escaparLike($palabra) . '%';
                    array_push($bind, $like, $like, $like, $like);
                }
            }
        }

        return [$cond, $bind];
    }

    private function escaparLike(string $texto): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $texto);
    }

    private function seleccionLista(string $desde): string
    {
        return "SELECT v.id, v.documento, CONCAT_WS(' ', v.primer_nombre, v.segundo_nombre, v.primer_apellido, v.segundo_apellido) AS nombre,
                       v.puesto_votacion_id, p.nombre AS puesto, m.nombre AS municipio, v.lider_asignado_id,
                       (SELECT CONCAT_WS(' ', l.primer_nombre, l.primer_apellido) FROM `votantes` l WHERE l.id = v.lider_asignado_id) AS lider,
                       v.ya_voto, v.ya_voto_at, v.necesita_transporte, v.punto_encuentro_id, pe.nombre AS punto_encuentro,
                       (v.acepta_comunicaciones = 1 AND v.consentimiento_revocado_fecha IS NULL) AS contacto_permitido,
                       CASE WHEN v.acepta_comunicaciones = 1 AND v.consentimiento_revocado_fecha IS NULL
                            THEN COALESCE(NULLIF(v.celular, ''), NULLIF(v.telefono, '')) END AS telefono
                {$desde}
                LEFT JOIN `municipios` m ON m.id = p.municipio_id
                LEFT JOIN `puntos_encuentro` pe ON pe.id = v.punto_encuentro_id";
    }

    /**
     * @param array<string, mixed> $fila
     * @return array<string, mixed>
     */
    private function darFormato(array $fila): array
    {
        $fila['id'] = (int) $fila['id'];
        $fila['puesto_votacion_id'] = (int) $fila['puesto_votacion_id'];
        $fila['ya_voto'] = (int) $fila['ya_voto'] === 1;
        $fila['necesita_transporte'] = (int) $fila['necesita_transporte'] === 1;
        $fila['contacto_permitido'] = (int) $fila['contacto_permitido'] === 1;
        $fila['punto_encuentro_id'] = $fila['punto_encuentro_id'] === null ? null : (int) $fila['punto_encuentro_id'];
        $fila['nombre'] = trim((string) $fila['nombre']);

        return $fila;
    }

    /**
     * CSV de los pendientes (los que faltan por votar) para llamar o recoger. Solo incluye telefono de quien
     * autorizo el contacto. Los textos se neutralizan contra inyeccion de formulas.
     *
     * @param array<string, mixed> $filtros
     */
    public function exportarPendientesCsv(int $campanaId, array $filtros, ?int $userId = null): string
    {
        [$cond, $bind] = $this->universo($campanaId, $filtros);
        [$cond, $bind] = $this->condicionLista($cond, $bind, 'pendientes', '');

        $filas = Database::connection()->select(
            $this->seleccionLista('FROM `votantes` v JOIN `puestos_votacion` p ON p.id = v.puesto_votacion_id')
            . " WHERE {$cond} ORDER BY p.nombre ASC, v.primer_apellido ASC, v.primer_nombre ASC, v.id ASC LIMIT 100000",
            $bind
        );

        $salida = fopen('php://temp', 'r+');
        fwrite($salida, "\xEF\xBB\xBF");
        fputcsv($salida, ['Documento', 'Nombre', 'Municipio', 'Puesto', 'Lider', 'Telefono (solo con autorizacion)', 'Necesita transporte', 'Punto de encuentro']);

        foreach ($filas as $fila) {
            $f = $this->darFormato($fila);
            fputcsv($salida, ExportSeguro::fila([
                $f['documento'],
                $f['nombre'],
                $f['municipio'] ?? '',
                $f['puesto'],
                $f['lider'] ?? '',
                $f['telefono'] ?? '',
                $f['necesita_transporte'] ? 'Si' : 'No',
                $f['punto_encuentro'] ?? '',
            ]));
        }

        rewind($salida);
        $contenido = (string) stream_get_contents($salida);
        fclose($salida);

        Auditoria::registrar('movilizacion.exportar_pendientes', 'votante', null, [
            'campana_id' => $campanaId,
            'filas' => count($filas),
            'filtros' => $this->filtros($filtros),
        ]);

        return $contenido;
    }

    // -----------------------------------------------------------------
    // Marcas
    // -----------------------------------------------------------------

    /**
     * Marca o desmarca "ya voto". Idempotente: si ya esta en el estado pedido no cambia nada ni escribe bitacora.
     * Transaccional: actualiza el votante y escribe la bitacora inmutable en la misma transaccion.
     *
     * @return array{votante_id: int, ya_voto: bool, cambio: bool, ya_voto_at: string|null}|null null si el votante no es de la campana
     */
    public function marcarVoto(int $campanaId, int $votanteId, bool $voto, ?int $userId, string $origen = 'web', ?int $electionId = null): ?array
    {
        if (!in_array($origen, self::ORIGENES, true)) {
            throw new ValidationException(['origen' => ['Origen de la marca no valido.']]);
        }

        $db = Database::connection();

        $resultado = $db->transaction(function () use ($db, $campanaId, $votanteId, $voto, $userId, $origen, $electionId): ?array {
            $actual = $db->selectOne(
                'SELECT `ya_voto`, `ya_voto_at` FROM `votantes` WHERE `id` = ? AND `campana_id` = ? AND `deleted_at` IS NULL FOR UPDATE',
                [$votanteId, $campanaId]
            );

            if ($actual === null) {
                return null;
            }

            $yaVoto = (int) $actual['ya_voto'] === 1;

            if ($yaVoto === $voto) {
                return [
                    'votante_id' => $votanteId,
                    'ya_voto' => $yaVoto,
                    'cambio' => false,
                    'ya_voto_at' => $actual['ya_voto_at'] === null ? null : (string) $actual['ya_voto_at'],
                ];
            }

            $ahora = Dates::nowString();

            $db->affectingStatement(
                'UPDATE `votantes` SET `ya_voto` = ?, `ya_voto_at` = ?, `ya_voto_por` = ?, `updated_at` = ? WHERE `id` = ? AND `campana_id` = ?',
                [$voto ? 1 : 0, $voto ? $ahora : null, $userId, $ahora, $votanteId, $campanaId]
            );

            $db->insert(
                'INSERT INTO `votante_voto_marcas` (`campana_id`, `votante_id`, `election_id`, `accion`, `user_id`, `origen`, `ip`, `created_at`, `updated_at`)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)',
                [$campanaId, $votanteId, $electionId, $voto ? 'marcar' : 'desmarcar', $userId, $origen, $this->ip(), $ahora, $ahora]
            );

            return ['votante_id' => $votanteId, 'ya_voto' => $voto, 'cambio' => true, 'ya_voto_at' => $voto ? $ahora : null];
        });

        if (is_array($resultado) && $resultado['cambio']) {
            Auditoria::registrar($voto ? 'movilizacion.marcar_voto' : 'movilizacion.desmarcar_voto', 'votante', $votanteId, [
                'campana_id' => $campanaId,
                'origen' => $origen,
            ]);
        }

        return is_array($resultado) ? $resultado : null;
    }

    /**
     * Actualiza "necesita transporte" y el punto de encuentro de un votante.
     * Si se desmarca el transporte se limpia el punto. El punto debe ser de la campana y estar activo.
     *
     * @return array{votante_id: int, necesita_transporte: bool, punto_encuentro_id: int|null}|null null si el votante no es de la campana
     */
    public function actualizarTransporte(int $campanaId, int $votanteId, bool $necesita, ?int $puntoEncuentroId, ?int $userId = null): ?array
    {
        $db = Database::connection();

        $existe = $db->selectOne(
            'SELECT `id` FROM `votantes` WHERE `id` = ? AND `campana_id` = ? AND `deleted_at` IS NULL',
            [$votanteId, $campanaId]
        );

        if ($existe === null) {
            return null;
        }

        if (!$necesita) {
            $puntoEncuentroId = null;
        }

        if ($puntoEncuentroId !== null) {
            $punto = PuntoEncuentro::query()->where('id', '=', $puntoEncuentroId)->where('campana_id', '=', $campanaId)->first();

            if (!$punto instanceof Model || (string) $punto->getAttribute('estado') !== 'activo') {
                throw new ValidationException(['punto_encuentro_id' => ['Ese punto de encuentro no existe en esta campana o esta inactivo.']]);
            }
        }

        $db->affectingStatement(
            'UPDATE `votantes` SET `necesita_transporte` = ?, `punto_encuentro_id` = ?, `updated_at` = ? WHERE `id` = ? AND `campana_id` = ?',
            [$necesita ? 1 : 0, $puntoEncuentroId, Dates::nowString(), $votanteId, $campanaId]
        );

        Auditoria::registrar('movilizacion.transporte', 'votante', $votanteId, [
            'campana_id' => $campanaId,
            'necesita_transporte' => $necesita,
            'punto_encuentro_id' => $puntoEncuentroId,
        ]);

        return ['votante_id' => $votanteId, 'necesita_transporte' => $necesita, 'punto_encuentro_id' => $puntoEncuentroId];
    }

    /**
     * Historial de marcas de un votante (la bitacora), mas reciente primero.
     *
     * @return list<array<string, mixed>>
     */
    public function bitacora(int $campanaId, int $votanteId, int $limite = 20): array
    {
        return Database::connection()->select(
            "SELECT b.accion, b.origen, b.created_at, CONCAT_WS(' ', u.first_name, u.last_name) AS usuario
             FROM `votante_voto_marcas` b LEFT JOIN `users` u ON u.id = b.user_id
             WHERE b.campana_id = ? AND b.votante_id = ?
             ORDER BY b.id DESC LIMIT " . max(1, min($limite, 100)),
            [$campanaId, $votanteId]
        );
    }

    /**
     * Quien hizo la ultima marca de "ya voto" de un votante (para la ficha), o null.
     *
     * @return array{nombre: string, fecha: string|null}|null
     */
    public function ultimaMarca(int $campanaId, int $votanteId): ?array
    {
        $fila = Database::connection()->selectOne(
            "SELECT v.ya_voto_at, CONCAT_WS(' ', u.first_name, u.last_name) AS usuario
             FROM `votantes` v LEFT JOIN `users` u ON u.id = v.ya_voto_por
             WHERE v.id = ? AND v.campana_id = ? AND v.ya_voto = 1",
            [$votanteId, $campanaId]
        );

        return $fila === null ? null : ['nombre' => trim((string) ($fila['usuario'] ?? '')), 'fecha' => $fila['ya_voto_at'] === null ? null : (string) $fila['ya_voto_at']];
    }

    // -----------------------------------------------------------------
    // Importacion masiva de "ya voto" por CSV de cedulas
    // -----------------------------------------------------------------

    /**
     * Marca como "ya voto" a las cedulas de un CSV (una por linea; la primera columna es la cedula y puede
     * llevar una cabecera "documento" o "cedula"). Solo MARCA: nunca desmarca. Cada marca queda en la bitacora.
     * Con $aplicar = false solo simula y devuelve el conteo.
     *
     * @return array{modo: string, leidas: int, validas: int, duplicadas: int, invalidas: int, encontradas: int, por_marcar: int, ya_marcadas: int, marcadas: int, no_encontradas: int, ejemplos_no_encontradas: list<string>}
     */
    public function importarYaVoto(int $campanaId, string $contenido, bool $aplicar, ?int $userId): array
    {
        $maximo = (int) $this->cfg('importacion_max_filas', 20000);
        $lineas = preg_split('/\r\n|\r|\n/', trim((string) preg_replace('/^\xEF\xBB\xBF/', '', $contenido))) ?: [];
        $lineas = array_values(array_filter($lineas, static fn (string $l): bool => trim($l) !== ''));

        $documentos = [];
        $leidas = 0;
        $invalidas = 0;
        $duplicadas = 0;

        foreach ($lineas as $i => $linea) {
            $celda = trim((string) preg_split('/[;,\t]/', $linea)[0], " \t\"'");

            // Cabecera opcional.
            if ($i === 0 && preg_match('/^(documento|cedula|c[eé]dula|cc|identificacion)$/iu', $celda) === 1) {
                continue;
            }

            ++$leidas;

            if ($leidas > $maximo) {
                throw new ValidationException(['archivo' => ["El archivo tiene mas de {$maximo} cedulas; dividalo en partes."]]);
            }

            $doc = (string) preg_replace('/\D/', '', $celda);

            if ($doc === '' || strlen($doc) > 20) {
                ++$invalidas;

                continue;
            }

            if (isset($documentos[$doc])) {
                ++$duplicadas;

                continue;
            }

            $documentos[$doc] = true;
        }

        $db = Database::connection();
        $encontradas = 0;
        $yaMarcadas = 0;
        $marcadas = 0;
        $noEncontradas = [];
        $lista = array_map('strval', array_keys($documentos));

        foreach (array_chunk($lista, 500) as $bloque) {
            $in = implode(',', array_fill(0, count($bloque), '?'));
            $filas = $db->select(
                "SELECT `id`, `documento`, `ya_voto` FROM `votantes` WHERE `campana_id` = ? AND `deleted_at` IS NULL AND `documento` IN ({$in})",
                array_merge([$campanaId], $bloque)
            );

            $halladas = [];
            $pendientes = [];

            foreach ($filas as $fila) {
                $halladas[(string) $fila['documento']] = true;
                ++$encontradas;

                if ((int) $fila['ya_voto'] === 1) {
                    ++$yaMarcadas;
                } else {
                    $pendientes[] = (int) $fila['id'];
                }
            }

            foreach ($bloque as $doc) {
                if (!isset($halladas[$doc])) {
                    $noEncontradas[] = $doc;
                }
            }

            if ($aplicar && $pendientes !== []) {
                $marcadas += $this->marcarLote($campanaId, $pendientes, $userId);
            }
        }

        $resultado = [
            'modo' => $aplicar ? 'aplicado' : 'simulacion',
            'leidas' => $leidas,
            'validas' => count($lista),
            'duplicadas' => $duplicadas,
            'invalidas' => $invalidas,
            'encontradas' => $encontradas,
            'por_marcar' => $encontradas - $yaMarcadas,
            'ya_marcadas' => $yaMarcadas,
            'marcadas' => $marcadas,
            'no_encontradas' => count($noEncontradas),
            'ejemplos_no_encontradas' => array_slice($noEncontradas, 0, 20),
        ];

        if ($aplicar) {
            Auditoria::registrar('movilizacion.importar_ya_voto', 'votante', null, [
                'campana_id' => $campanaId,
                'leidas' => $leidas,
                'marcadas' => $marcadas,
                'no_encontradas' => count($noEncontradas),
            ]);
        }

        return $resultado;
    }

    /**
     * Marca un lote de votantes (ya validados como de la campana y aun sin marcar) con su bitacora.
     *
     * @param list<int> $ids
     */
    private function marcarLote(int $campanaId, array $ids, ?int $userId): int
    {
        $db = Database::connection();
        $ahora = Dates::nowString();
        $ip = $this->ip();

        return (int) $db->transaction(function () use ($db, $campanaId, $ids, $userId, $ahora, $ip): int {
            $in = implode(',', array_fill(0, count($ids), '?'));

            // Se bloquean y se releen los que siguen sin marcar: otro usuario pudo marcarlos entre medias.
            $libres = array_map('intval', array_column($db->select(
                "SELECT `id` FROM `votantes` WHERE `campana_id` = ? AND `ya_voto` = 0 AND `id` IN ({$in}) FOR UPDATE",
                array_merge([$campanaId], $ids)
            ), 'id'));

            if ($libres === []) {
                return 0;
            }

            $inLibres = implode(',', array_fill(0, count($libres), '?'));
            $db->affectingStatement(
                "UPDATE `votantes` SET `ya_voto` = 1, `ya_voto_at` = ?, `ya_voto_por` = ?, `updated_at` = ? WHERE `campana_id` = ? AND `id` IN ({$inLibres})",
                array_merge([$ahora, $userId, $ahora, $campanaId], $libres)
            );

            $valores = implode(',', array_fill(0, count($libres), "(?, ?, NULL, 'marcar', ?, 'importacion', ?, ?, ?)"));
            $params = [];

            foreach ($libres as $id) {
                array_push($params, $campanaId, $id, $userId, $ip, $ahora, $ahora);
            }

            $db->affectingStatement(
                "INSERT INTO `votante_voto_marcas` (`campana_id`, `votante_id`, `election_id`, `accion`, `user_id`, `origen`, `ip`, `created_at`, `updated_at`) VALUES {$valores}",
                $params
            );

            return count($libres);
        });
    }

    private function ip(): ?string
    {
        $ip = Request::actual()?->ip();

        return $ip === null || $ip === '' ? null : mb_substr($ip, 0, 45);
    }
}
