<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

use App\Core\Config;
use App\Core\Database;
use App\Core\Dates;
use App\Core\Logger;
use App\Core\Queue;
use App\Models\PrecountRecord;
use App\Services\E14\LecturaActaService;
use App\Models\PrecountValidation;
use App\Services\Autenticidad\AlertaActa;
use Throwable;

/**
 * Deteccion de anomalias y conciliacion (Fase K): orquesta la carga de actas,
 * las reglas (ReglasMesa), la conciliacion de fuentes y la persistencia.
 *
 * 100 % determinista y auditable: sin IA. Cada hallazgo es un INDICIO para
 * revision humana; nada de esto cambia el resultado del preconteo.
 *
 * Ejecucion: trabajos de la cola `anomalias` encolados con antirrebote cuando
 * entra o cambia un acta (anomalias:mesa y anomalias:puesto), mas la pasada
 * completa `scripts/anomalias.php --recalcular-todo` (cron cada 5 minutos).
 *
 * Idempotencia: la huella (tipo + ambito + cargo) es unica; reevaluar actualiza
 * el detalle sin duplicar y NO reabre lo que un humano ya reviso, salvo que el
 * acta vigente haya cambiado. Lo que ya no se cumple y sigue 'abierta' se borra.
 */
final class AnomaliasService
{
    public const COLA = 'anomalias';
    public const TRABAJO_MESA = 'anomalias:mesa';
    public const TRABAJO_PUESTO = 'anomalias:puesto';

    public const ULTIMO_DIGITO = 'ULTIMO_DIGITO_SOSPECHOSO';
    public const DIFERENCIA_FUENTES = 'DIFERENCIA_FUENTES';

    /** Etiquetas legibles de cada tipo (pantallas, Excel y manual). */
    public const ETIQUETAS = [
        'PARTICIPACION_IMPOSIBLE' => 'Participación imposible',
        'PARTICIPACION_ATIPICA' => 'Participación atípica',
        'CONCENTRACION_EXTREMA' => 'Concentración extrema de votos',
        'VOTOS_CERO_ATIPICO' => 'Candidato con cero votos atípico',
        'RESULTADOS_CLONADOS' => 'Resultados clonados entre mesas',
        'NULOS_ALTOS' => 'Votos nulos altos',
        'NO_MARCADOS_ALTOS' => 'No marcados altos',
        'DIFERENCIA_FUENTES' => 'Diferencia entre fuentes',
        'ULTIMO_DIGITO_SOSPECHOSO' => 'Último dígito sospechoso (municipio)',
    ];

    public function __construct(
        private readonly ContextoActas $contexto = new ContextoActas(),
        private readonly ConciliacionService $conciliacion = new ConciliacionService(),
        private readonly AlertaActa $alertas = new AlertaActa(),
        private readonly ?ReglasMesa $reglasFijas = null
    ) {
    }

    private function reglas(): ReglasMesa
    {
        return $this->reglasFijas ?? ReglasMesa::desdeConfig();
    }

    // -----------------------------------------------------------------
    // Cola con antirrebote
    // -----------------------------------------------------------------

    /**
     * Encola la evaluacion de la mesa y la de su puesto (las reglas comparan con
     * el puesto). Si ya hay un trabajo pendiente para el mismo ambito no encola
     * otro: el pendiente leera el estado mas reciente cuando se ejecute. Nunca
     * lanza: un fallo aqui no debe tumbar la captura del acta.
     *
     * @return int trabajos nuevos encolados (0 a 2)
     */
    public function encolarActa(int $mesaId, int $cargoId): int
    {
        try {
            $n = $this->encolarUnico(self::TRABAJO_MESA, ['mesa_id' => $mesaId, 'cargo_id' => $cargoId], (int) Config::get('anomalias.espera_mesa_s', 5));
            $puesto = Database::connection()->selectOne('SELECT `puesto_votacion_id` FROM `mesas` WHERE `id` = ?', [$mesaId]);

            if ($puesto !== null) {
                $n += $this->encolarUnico(
                    self::TRABAJO_PUESTO,
                    ['puesto_id' => (int) $puesto['puesto_votacion_id'], 'cargo_id' => $cargoId],
                    (int) Config::get('anomalias.espera_puesto_s', 30)
                );
            }

            return $n;
        } catch (Throwable $e) {
            Logger::error('No se pudo encolar la deteccion de anomalias', ['mesa_id' => $mesaId, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    /** @param array<string, int> $datos */
    private function encolarUnico(string $tipo, array $datos, int $espera): int
    {
        // Misma codificacion que Queue::push, para poder comparar la carga util tal cual.
        $payload = (string) json_encode(['tipo' => $tipo, 'datos' => $datos], JSON_UNESCAPED_UNICODE);
        $pendiente = Database::connection()->selectOne(
            'SELECT `id` FROM `jobs` WHERE `queue` = ? AND `reserved_at` IS NULL AND `payload` = ? LIMIT 1',
            [self::COLA, $payload]
        );

        if ($pendiente !== null) {
            return 0;
        }

        Queue::push($tipo, $datos, self::COLA, $espera);

        return 1;
    }

    // -----------------------------------------------------------------
    // Trabajos
    // -----------------------------------------------------------------

    /**
     * Evalua una mesa y cargo (reglas 1 a 7 y conciliacion).
     *
     * @return array<string, int>
     */
    public function procesarMesa(int $mesaId, int $cargoId): array
    {
        $mesa = Database::connection()->selectOne('SELECT `puesto_votacion_id` FROM `mesas` WHERE `id` = ?', [$mesaId]);

        if ($mesa === null) {
            return $this->estadisticas();
        }

        $ctxs = $this->contexto->cargar($cargoId, ['puesto_id' => (int) $mesa['puesto_votacion_id']]);

        if (!isset($ctxs[$mesaId])) {
            // La mesa ya no tiene acta vigente: lo abierto de ella deja de tener sentido.
            return $this->limpiarMesa($mesaId, $cargoId);
        }

        return $this->evaluarMesas($cargoId, $ctxs, [$mesaId], null);
    }

    /**
     * Evalua todas las mesas de un puesto (sus actas son comparables entre si) y la
     * prueba del ultimo digito de su municipio.
     *
     * @return array<string, int>
     */
    public function procesarPuesto(int $puestoId, int $cargoId): array
    {
        $ctxs = $this->contexto->cargar($cargoId, ['puesto_id' => $puestoId]);

        if ($ctxs === []) {
            return $this->estadisticas();
        }

        $stats = $this->evaluarMesas($cargoId, $ctxs, array_keys($ctxs), null);
        $primera = reset($ctxs);
        $this->ultimoDigitoMunicipio((int) $primera['municipio_id'], (string) $primera['municipio_codigo'], $cargoId, $stats);

        return $stats;
    }

    /**
     * Recalcula todo (uno o todos los cargos con actas). Carga las actas de cada
     * cargo de una vez y agrupa por puesto y municipio en memoria.
     *
     * @param (callable(string): void)|null $progreso recibe una linea de avance
     * @return array<string, int>
     */
    public function recalcularTodo(?int $cargoId = null, ?callable $progreso = null): array
    {
        $db = Database::connection();
        $cargos = $cargoId !== null
            ? [$cargoId]
            : array_map(static fn (array $f): int => (int) $f['election_position_id'], $db->select('SELECT DISTINCT `election_position_id` FROM `precount_records` ORDER BY 1'));
        $total = $this->estadisticas();

        foreach ($cargos as $cargo) {
            $ctxs = $this->contexto->cargar($cargo);
            $ids = array_keys($ctxs);

            // Mesas del cargo que tenian conciliacion y ya no tienen acta.
            $conciliadas = array_map(static fn (array $f): int => (int) $f['mesa_id'], $db->select(
                'SELECT `mesa_id` FROM `conciliacion_mesas` WHERE `election_position_id` = ?',
                [$cargo]
            ));
            $this->conciliacion->olvidar($cargo, array_values(array_diff($conciliadas, $ids)));

            // Resultados clonados: se agrupan por municipio en memoria.
            $porMunicipio = [];

            foreach ($ctxs as $ctx) {
                $porMunicipio[(int) $ctx['municipio_id']][] = ContextoActas::paraReglas($ctx);
            }

            $clonadas = [];

            foreach ($porMunicipio as $mesas) {
                foreach ($this->reglas()->agruparClonadas($mesas) as $grupo) {
                    foreach ($grupo as $mesa) {
                        $clonadas[(int) $mesa['mesa_id']] = array_values(array_filter(
                            $grupo,
                            static fn (array $o): bool => (int) $o['mesa_id'] !== (int) $mesa['mesa_id']
                        ));
                    }
                }
            }

            $stats = $this->evaluarMesas($cargo, $ctxs, $ids, $clonadas, true);

            foreach ($porMunicipio as $municipioId => $mesas) {
                $primera = $ctxs[(int) $mesas[0]['mesa_id']];
                $this->ultimoDigitoMunicipio($municipioId, (string) $primera['municipio_codigo'], $cargo, $stats);
            }

            foreach ($stats as $k => $v) {
                $total[$k] += $v;
            }

            if ($progreso !== null) {
                $progreso(sprintf(
                    'Cargo %d: %d mesas, %d anomalías nuevas, %d actualizadas, %d eliminadas',
                    $cargo,
                    $stats['mesas'],
                    $stats['nuevas'],
                    $stats['actualizadas'],
                    $stats['eliminadas']
                ));
            }
        }

        return $total + ['cargos' => count($cargos)];
    }

    // -----------------------------------------------------------------
    // Evaluacion
    // -----------------------------------------------------------------

    /** @return array<string, int> */
    private function estadisticas(): array
    {
        return ['mesas' => 0, 'nuevas' => 0, 'actualizadas' => 0, 'eliminadas' => 0, 'alertas' => 0];
    }

    /**
     * Evalua las mesas indicadas y persiste anomalias y conciliacion.
     *
     * @param array<int, array<string, mixed>> $ctxs contexto de todas las mesas del alcance (para comparar con el puesto)
     * @param list<int> $mesaIds mesas a evaluar
     * @param array<int, list<array<string, mixed>>>|null $clonadas mesa => mesas con el mismo vector; null = buscarlas en la base
     * @return array<string, int>
     */
    private function evaluarMesas(int $cargoId, array $ctxs, array $mesaIds, ?array $clonadas, bool $cargoCompleto = false): array
    {
        $reglas = $this->reglas();
        $porPuesto = [];

        foreach ($ctxs as $mesaId => $ctx) {
            $porPuesto[(int) $ctx['puesto_id']][$mesaId] = ContextoActas::paraReglas($ctx);
        }

        $filas = [];
        $conciliaciones = [];
        $evaluadas = [];
        $socios = [];

        foreach ($mesaIds as $mesaId) {
            $ctx = $ctxs[$mesaId] ?? null;

            if ($ctx === null) {
                continue;
            }

            $evaluadas[] = (int) $mesaId;
            $mesa = $porPuesto[(int) $ctx['puesto_id']][$mesaId];
            $otras = array_values(array_diff_key($porPuesto[(int) $ctx['puesto_id']], [$mesaId => true]));
            $iguales = $clonadas === null ? $this->clonadasDe($cargoId, $ctx, $mesa) : ($clonadas[$mesaId] ?? []);

            foreach ($iguales as $i) {
                $socios[(int) $i['mesa_id']] = true;
            }

            $hallazgos = $reglas->evaluar($mesa, $otras, $iguales);
            $c = ConciliacionService::deContexto($ctx);

            if ($c !== null) {
                $conciliaciones[] = ['mesa_id' => (int) $mesaId, 'record_id' => (int) $ctx['vigente']['record_id'], 'conciliacion' => $c];

                if ($c['estado'] === ConciliacionService::DISCREPANTE) {
                    $comparadas = array_filter($c['fuentes'], static fn (array $f): bool => (bool) $f['comparar']);
                    $hallazgos[] = [
                        'tipo' => self::DIFERENCIA_FUENTES,
                        'severidad' => 'CRITICAL',
                        'detalle' => [
                            'fuentes_comparadas' => $c['fuentes_comparadas'],
                            'discrepancias' => $c['discrepancias'],
                            'fuentes' => array_values(array_map(static fn (array $f): string => (string) $f['etiqueta'], $comparadas)),
                        ],
                    ];
                }
            }

            foreach ($hallazgos as $h) {
                $filas[] = [
                    'nivel' => 'mesa',
                    'mesa_id' => (int) $mesaId,
                    'puesto_id' => (int) $ctx['puesto_id'],
                    'municipio_id' => (int) $ctx['municipio_id'],
                    'municipio_codigo' => (string) $ctx['municipio_codigo'],
                    'cargo_id' => $cargoId,
                    'record_id' => (int) $ctx['vigente']['record_id'],
                    'tipo' => $h['tipo'],
                    'severidad' => $h['severidad'],
                    'detalle' => $h['detalle'] + ['mesa' => $ctx['numero']],
                ];
            }
        }

        $viejosSocios = $clonadas === null ? $this->sociosAnteriores($cargoId, $evaluadas) : [];
        $stats = $this->persistir($cargoId, $evaluadas, $filas, null, $cargoCompleto);
        $this->conciliacion->guardar($cargoId, $conciliaciones);
        $stats['mesas'] = count($evaluadas);
        $stats['alertas'] = $this->alertarCriticas($filas);

        // Las mesas que comparten (o compartian) vector con estas deben reflejarlo tambien.
        if ($clonadas === null) {
            $otrosSocios = array_values(array_diff(array_keys($socios + array_flip($viejosSocios)), $evaluadas));

            if ($otrosSocios !== []) {
                $extra = $this->sincronizarClonadas($cargoId, $otrosSocios);
                $stats['nuevas'] += $extra['nuevas'];
                $stats['eliminadas'] += $extra['eliminadas'];
                $stats['alertas'] += $extra['alertas'];
            }
        }

        return $stats;
    }

    /**
     * Mesas del municipio con el mismo vector de votos que $mesa (buscadas en la base
     * por los totales y confirmadas comparando el vector completo del acta vigente).
     *
     * @param array<string, mixed> $ctx
     * @param array<string, mixed> $mesa
     * @return list<array<string, mixed>>
     */
    private function clonadasDe(int $cargoId, array $ctx, array $mesa): array
    {
        if (ReglasMesa::urna($mesa) < (int) $this->reglas()->umbrales()['clonadas_min_total']) {
            return [];
        }

        $candidatas = Database::connection()->select(
            'SELECT DISTINCT r.`polling_table_id` AS mesa_id FROM `precount_records` r'
            . ' INNER JOIN `mesas` m ON m.`id` = r.`polling_table_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . " WHERE p.`municipio_id` = ? AND r.`election_position_id` = ? AND r.`estado` <> 'REEMPLAZADA'"
            . ' AND r.`polling_table_id` <> ? AND r.`total_sufragantes` = ? AND r.`votos_nulos` = ? AND r.`votos_blanco` = ?'
            . ' AND r.`votos_no_marcados` = ?',
            [(int) $ctx['municipio_id'], $cargoId, (int) $mesa['mesa_id'], $mesa['sufragantes'], $mesa['nulos'], $mesa['blanco'], $mesa['no_marcados']]
        );

        if ($candidatas === []) {
            return [];
        }

        $firma = ReglasMesa::firma($mesa);
        $iguales = [];
        $ids = array_map(static fn (array $f): int => (int) $f['mesa_id'], $candidatas);

        foreach ($this->contexto->cargar($cargoId, ['mesa_ids' => $ids], false) as $otro) {
            $m = ContextoActas::paraReglas($otro);

            if (ReglasMesa::firma($m) === $firma) {
                $iguales[] = ['mesa_id' => $m['mesa_id'], 'numero' => $m['numero'], 'puesto_id' => $m['puesto_id']];
            }
        }

        return $iguales;
    }

    /**
     * Mesas que figuraban como iguales en anomalias RESULTADOS_CLONADOS de las evaluadas.
     *
     * @param list<int> $mesaIds
     * @return list<int>
     */
    private function sociosAnteriores(int $cargoId, array $mesaIds): array
    {
        $socios = [];

        foreach (array_chunk($mesaIds, 500) as $lote) {
            foreach (Database::connection()->select(
                "SELECT `detalle` FROM `anomalias` WHERE `nivel` = 'mesa' AND `tipo` = ? AND `election_position_id` = ? AND `mesa_id` IN ("
                . implode(',', array_map('intval', $lote)) . ')',
                [ReglasMesa::RESULTADOS_CLONADOS, $cargoId]
            ) as $f) {
                $detalle = json_decode((string) $f['detalle'], true);

                foreach ((array) ($detalle['mesas_iguales'] ?? []) as $i) {
                    $socios[(int) ($i['mesa_id'] ?? 0)] = true;
                }
            }
        }

        unset($socios[0]);

        return array_keys($socios);
    }

    /**
     * Reevalua solo la regla de resultados clonados de unas mesas (las que comparten
     * vector con una mesa recien evaluada).
     *
     * @param list<int> $mesaIds
     * @return array<string, int>
     */
    private function sincronizarClonadas(int $cargoId, array $mesaIds): array
    {
        $ctxs = $this->contexto->cargar($cargoId, ['mesa_ids' => $mesaIds], false);
        $filas = [];

        foreach ($ctxs as $mesaId => $ctx) {
            $mesa = ContextoActas::paraReglas($ctx);
            $detalle = $this->reglas()->resultadosClonados($mesa, $this->clonadasDe($cargoId, $ctx, $mesa));

            if ($detalle !== null) {
                $filas[] = [
                    'nivel' => 'mesa', 'mesa_id' => (int) $mesaId, 'puesto_id' => (int) $ctx['puesto_id'],
                    'municipio_id' => (int) $ctx['municipio_id'], 'municipio_codigo' => (string) $ctx['municipio_codigo'],
                    'cargo_id' => $cargoId, 'record_id' => (int) $ctx['vigente']['record_id'],
                    'tipo' => ReglasMesa::RESULTADOS_CLONADOS, 'severidad' => 'CRITICAL', 'detalle' => $detalle + ['mesa' => $ctx['numero']],
                ];
            }
        }

        // Las mesas sin acta ya no tienen contexto: su anomalia abierta tambien se retira.
        $stats = $this->persistir($cargoId, $mesaIds, $filas, [ReglasMesa::RESULTADOS_CLONADOS], false);
        $stats['alertas'] = $this->alertarCriticas($filas);

        return $stats;
    }

    // -----------------------------------------------------------------
    // Ultimo digito (municipio)
    // -----------------------------------------------------------------

    /**
     * Prueba chi-cuadrado del ultimo digito sobre los votos por candidato de las actas
     * vigentes del municipio (INFO). Es un indicio DEBIL, no una prueba.
     *
     * @param array<string, int> $stats
     */
    private function ultimoDigitoMunicipio(int $municipioId, string $codigo, int $cargoId, array &$stats): void
    {
        $minVotos = (int) Config::get('anomalias.ultimo_digito_min_votos', 10);
        $votos = array_map(static fn (array $f): int => (int) $f['votos'], Database::connection()->select(
            'SELECT v.`votos` FROM `precount_votes` v'
            . ' INNER JOIN `mesa_cargo_status` cs ON cs.`precount_record_id` = v.`precount_record_id` AND cs.`cargo_id` = ?'
            . ' INNER JOIN `mesas` m ON m.`id` = cs.`mesa_id`'
            . ' INNER JOIN `puestos_votacion` p ON p.`id` = m.`puesto_votacion_id`'
            . ' WHERE p.`municipio_id` = ? AND v.`votos` >= ?',
            [$cargoId, $municipioId, $minVotos]
        ));

        $r = Estadistica::ultimoDigito($votos, $minVotos, (int) Config::get('anomalias.ultimo_digito_min_obs', 100));
        $umbral = (float) Config::get('anomalias.ultimo_digito_p', 0.001);
        $filas = [];

        if ($r['aplica'] && $r['p'] < $umbral) {
            $filas[] = [
                'nivel' => 'municipio', 'mesa_id' => null, 'puesto_id' => null, 'municipio_id' => $municipioId,
                'municipio_codigo' => $codigo, 'cargo_id' => $cargoId, 'record_id' => null,
                'tipo' => self::ULTIMO_DIGITO, 'severidad' => 'INFO',
                'detalle' => [
                    'observaciones' => $r['observaciones'], 'conteos_por_digito' => $r['conteos'],
                    'esperado_por_digito' => round($r['observaciones'] / 10, 2), 'chi2' => round($r['chi2'], 3),
                    'grados_libertad' => $r['gl'], 'p_valor' => $r['p'], 'umbral_p' => $umbral, 'minimo_votos_por_candidato' => $minVotos,
                    'advertencia' => 'Indicio débil, no prueba: los testigos tienden a redondear y con pocas observaciones el resultado es inestable.',
                ],
            ];
        }

        $existentes = Database::connection()->select(
            "SELECT `id`, `huella`, `estado` FROM `anomalias` WHERE `nivel` = 'municipio' AND `municipio_id` = ? AND `election_position_id` = ? AND `tipo` = ?",
            [$municipioId, $cargoId, self::ULTIMO_DIGITO]
        );
        $s = $this->aplicar($existentes, $filas, $cargoId);
        $stats['nuevas'] += $s['nuevas'];
        $stats['actualizadas'] += $s['actualizadas'];
        $stats['eliminadas'] += $s['eliminadas'];
    }

    // -----------------------------------------------------------------
    // Persistencia
    // -----------------------------------------------------------------

    /** Huella unica de un hallazgo: tipo + ambito + cargo. */
    public static function huella(string $tipo, string $nivel, int $ambitoId, int $cargoId): string
    {
        return hash('sha256', implode('|', [$tipo, $nivel, $ambitoId, $cargoId]));
    }

    /**
     * @param list<int> $mesaIds mesas cuyo estado se reevalua
     * @param list<array<string, mixed>> $filas hallazgos de nivel mesa
     * @param list<string>|null $tipos limita el borrado de obsoletas a estos tipos (null = todos)
     * @return array<string, int>
     */
    private function persistir(int $cargoId, array $mesaIds, array $filas, ?array $tipos, bool $cargoCompleto): array
    {
        $db = Database::connection();
        $existentes = [];

        if ($cargoCompleto) {
            $existentes = $db->select(
                "SELECT `id`, `huella`, `estado`, `tipo` FROM `anomalias` WHERE `nivel` = 'mesa' AND `election_position_id` = ?",
                [$cargoId]
            );
        } else {
            foreach (array_chunk($mesaIds, 500) as $lote) {
                array_push($existentes, ...$db->select(
                    "SELECT `id`, `huella`, `estado`, `tipo` FROM `anomalias` WHERE `nivel` = 'mesa' AND `election_position_id` = ? AND `mesa_id` IN ("
                    . implode(',', array_map('intval', $lote)) . ')',
                    [$cargoId]
                ));
            }
        }

        if ($tipos !== null) {
            $existentes = array_values(array_filter($existentes, static fn (array $e): bool => in_array($e['tipo'], $tipos, true)));
        }

        return $this->aplicar($existentes, $filas, $cargoId);
    }

    /**
     * Inserta o actualiza los hallazgos y borra los abiertos que ya no se cumplen.
     *
     * @param list<array<string, mixed>> $existentes filas de anomalias del alcance (id, huella, estado)
     * @param list<array<string, mixed>> $filas
     * @return array<string, int>
     */
    private function aplicar(array $existentes, array $filas, int $cargoId): array
    {
        $db = Database::connection();
        $ahora = Dates::nowString();
        $previas = array_column($existentes, 'estado', 'huella');
        $nuevas = 0;
        $actualizadas = 0;
        $vigentes = [];

        foreach ($filas as &$f) {
            $f['huella'] = self::huella((string) $f['tipo'], (string) $f['nivel'], (int) ($f['nivel'] === 'mesa' ? $f['mesa_id'] : $f['municipio_id']), $cargoId);
            $vigentes[$f['huella']] = true;
            isset($previas[$f['huella']]) ? ++$actualizadas : ++$nuevas;
        }
        unset($f);

        foreach (array_chunk($filas, 200) as $lote) {
            $valores = [];
            $bind = [];

            foreach ($lote as $f) {
                $valores[] = "(?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 'abierta', ?, ?, ?)";
                array_push(
                    $bind,
                    $f['nivel'], $f['mesa_id'], $f['puesto_id'], $f['municipio_id'], $f['municipio_codigo'], $cargoId, $f['record_id'],
                    $f['tipo'], $f['severidad'], json_encode($f['detalle'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR),
                    $f['huella'], $ahora, $ahora
                );
            }

            // El estado solo se reabre si el acta vigente cambio; el orden de las asignaciones importa
            // (precount_record_id va al final para comparar con el valor anterior).
            $db->affectingStatement(
                'INSERT INTO `anomalias` (`nivel`, `mesa_id`, `puesto_id`, `municipio_id`, `municipio_codigo`, `election_position_id`,'
                . ' `precount_record_id`, `tipo`, `severidad`, `detalle`, `estado`, `huella`, `created_at`, `updated_at`)'
                . ' VALUES ' . implode(', ', $valores)
                . ' ON DUPLICATE KEY UPDATE `severidad` = VALUES(`severidad`), `detalle` = VALUES(`detalle`),'
                . " `estado` = IF(`precount_record_id` <=> VALUES(`precount_record_id`), `estado`, 'abierta'),"
                . ' `precount_record_id` = VALUES(`precount_record_id`), `updated_at` = VALUES(`updated_at`)',
                $bind
            );
        }

        // Anomalia nueva en una mesa: una acta que la politica de lectura omitio debe leerse ahora.
        $avisadas = [];

        foreach ($filas as $f) {
            if ($f['nivel'] === 'mesa' && !isset($previas[$f['huella']]) && !isset($avisadas[(int) $f['mesa_id']])) {
                $avisadas[(int) $f['mesa_id']] = true;
                LecturaActaService::reevaluarSeguro((int) $f['mesa_id'], $cargoId, 'anomalia');
            }
        }

        $obsoletas = [];

        foreach ($existentes as $e) {
            if (!isset($vigentes[$e['huella']]) && $e['estado'] === 'abierta') {
                $obsoletas[] = (int) $e['id'];
            }
        }

        foreach (array_chunk($obsoletas, 500) as $lote) {
            $db->affectingStatement("DELETE FROM `anomalias` WHERE `estado` = 'abierta' AND `id` IN (" . implode(',', $lote) . ')');
        }

        return ['nuevas' => $nuevas, 'actualizadas' => $actualizadas, 'eliminadas' => count($obsoletas), 'mesas' => 0, 'alertas' => 0];
    }

    /**
     * Limpia lo abierto de una mesa que ya no tiene acta.
     *
     * @return array<string, int>
     */
    private function limpiarMesa(int $mesaId, int $cargoId): array
    {
        $db = Database::connection();
        $n = $db->affectingStatement(
            "DELETE FROM `anomalias` WHERE `nivel` = 'mesa' AND `mesa_id` = ? AND `election_position_id` = ? AND `estado` = 'abierta'",
            [$mesaId, $cargoId]
        );
        $db->affectingStatement('DELETE FROM `conciliacion_mesas` WHERE `mesa_id` = ? AND `election_position_id` = ?', [$mesaId, $cargoId]);

        return ['mesas' => 0, 'nuevas' => 0, 'actualizadas' => 0, 'eliminadas' => $n, 'alertas' => 0];
    }

    // -----------------------------------------------------------------
    // Alerta en el acta (CRITICAL de mesa)
    // -----------------------------------------------------------------

    /**
     * Las anomalias de mesa CRITICAL tambien salen como alerta del acta (tipos
     * reservados: no las ve el publico ni el testigo) y pasan el acta a OBSERVADA.
     * AlertaActa no repite una alerta del mismo tipo sobre el mismo acta.
     *
     * @param list<array<string, mixed>> $filas
     * @return int alertas nuevas
     */
    private function alertarCriticas(array $filas): int
    {
        $n = 0;

        foreach ($filas as $f) {
            if ($f['nivel'] !== 'mesa' || $f['severidad'] !== 'CRITICAL' || !in_array($f['tipo'], PrecountValidation::TIPOS_ANOMALIA, true)) {
                continue;
            }

            $record = PrecountRecord::find((int) $f['record_id']);

            if ($record !== null && $this->alertas->crear($record, (string) $f['tipo'], 'CRITICAL', self::mensajeAlerta((string) $f['tipo'], (array) $f['detalle'])) !== null) {
                ++$n;
            }
        }

        return $n;
    }

    /**
     * Texto de la alerta del acta.
     *
     * @param array<string, mixed> $d detalle de la anomalia
     */
    public static function mensajeAlerta(string $tipo, array $d): string
    {
        $pie = ' Es un indicio para revisión humana: compárelo con la foto del E-14.';

        return match ($tipo) {
            ReglasMesa::PARTICIPACION_IMPOSIBLE => sprintf(
                'Anomalía: los sufragantes (%d) o los votos en urna (%d) superan los votantes habilitados de la mesa (%d).',
                (int) ($d['sufragantes'] ?? 0),
                (int) ($d['votos_urna'] ?? 0),
                (int) ($d['habilitados'] ?? 0)
            ) . $pie,
            ReglasMesa::RESULTADOS_CLONADOS => sprintf(
                'Anomalía: esta mesa tiene exactamente los mismos resultados (%d votos) que la(s) mesa(s) %s del municipio. Indicio de copia.',
                (int) ($d['total_votos'] ?? 0),
                implode(', ', array_map(static fn (array $m): string => (string) ($m['numero'] ?? $m['mesa_id']), (array) ($d['mesas_iguales'] ?? [])))
            ) . $pie,
            default => 'Anomalía: las fuentes de esta mesa no coinciden (' . count((array) ($d['discrepancias'] ?? [])) . ' casilla(s) con diferencias entre digitado, lectura de IA y E-14 oficial).' . $pie,
        };
    }
}
