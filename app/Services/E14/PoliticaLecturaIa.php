<?php

declare(strict_types=1);

namespace App\Services\E14;

use App\Core\Config;
use App\Core\Database;
use App\Core\Logger;
use App\Models\PrecountRecord;
use App\Models\PrecountValidation;
use App\Services\ProveedorIaService;
use Throwable;

/**
 * Politica de lectura de E-14 con IA: decide, de forma determinista y
 * auditable, si un acta se lee con IA o no (la IA cuesta por acta; leer las
 * ~120.000 mesas del pais con el modelo mas caro es muy costoso).
 *
 *   - 'todas'   : se lee siempre (comportamiento por defecto).
 *   - 'alertas' : solo si el acta tiene alguna senal de riesgo disponible SIN IA.
 *   - 'muestra' : senal de riesgo O pertenecer a una muestra estable del N %.
 *
 * Un supervisor siempre puede forzar la lectura de un acta: eso se resuelve
 * fuera de esta clase (LecturaActaService::procesar con $forzar) e ignora la politica.
 *
 * Senales deterministas de riesgo (todas existen hoy en el codigo; ninguna usa IA):
 *   1. 'suma_no_cuadra'    La aritmetica del testigo no cuadra: candidatos + blanco + nulos +
 *                          no marcados != total de sufragantes, o los votos por candidatos
 *                          superan a los sufragantes (se recalcula del acta y ademas cuenta la
 *                          alerta SUMA_INVALIDA / VOTOS_SUPERAN_SUFRAGANTES de precount_validations).
 *   2. 'versiones_difieren' Otra version (copia) de la misma mesa y cargo trae cifras distintas
 *                          (precount_records + precount_votes de la mesa y el cargo).
 *   3. 'autenticidad'      Alerta de autenticidad del E-14 (QR, huellas, foto, cotejo con la
 *                          Registraduria) en precount_validations, severidad WARNING o CRITICAL
 *                          (PrecountValidation::TIPOS_AUTENTICIDAD).
 *   4. 'anomalia'          Anomalia abierta o confirmada de la mesa y el cargo (tabla anomalias,
 *                          Fase K) o alerta de anomalia en precount_validations.
 *   5. 'reclamada'         Reclamacion ante jurados no cerrada sobre la mesa (reclamaciones_mesa,
 *                          de ese cargo o de cualquiera) o incidencia abierta de irregularidad de
 *                          conteo en la mesa (incidencias_mesa).
 *   6. 'observada'         El acta ya esta OBSERVADA por una alerta critica automatica.
 *   7. 'foto_mala'         La foto del acta es de baja calidad (alerta FOTO_BAJA_CALIDAD) o la app del testigo
 *                          la rechazo y se envio por excepcion (FOTO_RECHAZADA_FORZADA): la cifra del testigo
 *                          no se puede cotejar a simple vista y conviene la segunda lectura.
 *
 * La muestra usa HMAC-SHA256("mesa_id|cargo_id") con APP_KEY como sal: es estable (la misma
 * mesa siempre cae igual) y un tercero sin la sal no puede predecir que mesas se leen.
 * Rotar APP_KEY reordena la muestra (otras mesas pasan a caer dentro del N %). Con APP_KEY vacio
 * la muestra no es confiable (la sal seria publica): fail-safe, la politica 'muestra' se trata
 * como 'todas' (se lee) y se deja un warning en el log (una vez por proceso).
 */
final class PoliticaLecturaIa
{
    public const TODAS = 'todas';
    public const ALERTAS = 'alertas';
    public const MUESTRA = 'muestra';
    public const POLITICAS = [self::TODAS, self::ALERTAS, self::MUESTRA];

    public const AJUSTE_POLITICA = 'ia.politica_lectura';
    public const AJUSTE_PORCENTAJE = 'ia.muestra_porcentaje';
    public const PORCENTAJE_DEFECTO = 10;

    /** Alertas de precount_validations de la aritmetica del testigo. */
    private const TIPOS_ARITMETICA = ['SUMA_INVALIDA', 'VOTOS_SUPERAN_SUFRAGANTES'];

    public function __construct(private readonly ?ProveedorIaService $ajustes = null)
    {
    }

    /**
     * Politica vigente (BD). Cualquier valor ausente o invalido cae al defecto
     * ('todas', 10 %): nunca se deja de leer por un ajuste corrupto.
     *
     * @return array{politica: string, muestra_porcentaje: int}
     */
    public function configuracion(): array
    {
        $politica = self::TODAS;
        $porcentaje = self::PORCENTAJE_DEFECTO;

        try {
            $mapa = ($this->ajustes ?? new ProveedorIaService())->ajustes();
            $valor = (string) ($mapa[self::AJUSTE_POLITICA] ?? self::TODAS);
            $politica = in_array($valor, self::POLITICAS, true) ? $valor : self::TODAS;
            $pct = (int) ($mapa[self::AJUSTE_PORCENTAJE] ?? self::PORCENTAJE_DEFECTO);
            $porcentaje = $pct >= 1 && $pct <= 100 ? $pct : self::PORCENTAJE_DEFECTO;
        } catch (Throwable $e) {
            Logger::warning('No se pudo leer la politica de lectura de IA; se usa "todas"', ['error' => $e->getMessage()]);
        }

        return ['politica' => $politica, 'muestra_porcentaje' => $porcentaje];
    }

    /** Guarda la politica y el porcentaje (null = no tocar). */
    public function guardar(?string $politica, ?int $porcentaje, ?int $usuarioId = null): void
    {
        $servicio = $this->ajustes ?? new ProveedorIaService();

        if ($politica !== null && in_array($politica, self::POLITICAS, true)) {
            $servicio->guardarAjuste(self::AJUSTE_POLITICA, $politica, $usuarioId);
        }

        if ($porcentaje !== null) {
            $servicio->guardarAjuste(self::AJUSTE_PORCENTAJE, (string) max(1, min(100, $porcentaje)), $usuarioId);
        }
    }

    /**
     * Decide si el acta se lee. Es determinista: mismos datos, misma decision.
     *
     * @param array{politica: string, muestra_porcentaje: int}|null $config por omision la guardada
     * @return array{leer: bool, politica: string, porcentaje: int, senales: list<string>, en_muestra: bool, bucket: int, motivo: string}
     */
    public function decidir(PrecountRecord $record, ?array $config = null): array
    {
        $config ??= $this->configuracion();
        $politica = $config['politica'];
        $porcentaje = $config['muestra_porcentaje'];
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');
        $bucket = self::bucket($mesaId, $cargoId);
        $base = ['politica' => $politica, 'porcentaje' => $porcentaje, 'senales' => [], 'en_muestra' => false, 'bucket' => $bucket];

        if ($politica === self::TODAS) {
            return $base + ['leer' => true, 'motivo' => 'politica todas: se lee siempre'];
        }

        $senales = $this->senalesDeRiesgo($record);
        $enMuestra = $politica === self::MUESTRA && $bucket < $porcentaje;
        $sinSal = $politica === self::MUESTRA && (string) Config::get('app.key', '') === '';

        if ($sinSal) {
            self::avisarSinAppKey();
            $enMuestra = true;
        }
        $base['senales'] = $senales;
        $base['en_muestra'] = $enMuestra;

        if ($senales !== []) {
            return $base + ['leer' => true, 'motivo' => 'senal de riesgo: ' . implode(', ', $senales)];
        }

        if ($sinSal) {
            return $base + ['leer' => true, 'motivo' => 'APP_KEY vacio: la muestra no es confiable; se lee (como politica todas)'];
        }

        if ($enMuestra) {
            return $base + ['leer' => true, 'motivo' => 'dentro de la muestra del ' . $porcentaje . ' %'];
        }

        $motivo = $politica === self::MUESTRA
            ? 'politica: muestra del ' . $porcentaje . ' %; fuera de la muestra y sin senales de riesgo'
            : 'politica: alertas; sin senales de riesgo';

        return $base + ['leer' => false, 'motivo' => $motivo];
    }

    private static bool $avisadoSinAppKey = false;

    private static function avisarSinAppKey(): void
    {
        if (self::$avisadoSinAppKey) {
            return;
        }

        self::$avisadoSinAppKey = true;
        Logger::warning('APP_KEY vacio: la politica de lectura "muestra" se trata como "todas" (se leen todas las actas)');
    }

    /**
     * Posicion 0-99 de una mesa y cargo para la muestra. Estable y no predecible sin la sal.
     */
    public static function bucket(int $mesaId, int $cargoId): int
    {
        $sal = (string) Config::get('app.key', '');
        $sal = $sal !== '' ? $sal : 'sin-app-key';
        $hash = hash_hmac('sha256', $mesaId . '|' . $cargoId, $sal);

        return (int) (hexdec(substr($hash, 0, 8)) % 100);
    }

    /**
     * Senales deterministas de riesgo del acta (ver la lista en la descripcion de la clase).
     *
     * @return list<string>
     */
    public function senalesDeRiesgo(PrecountRecord $record): array
    {
        $db = Database::connection();
        $recordId = (int) $record->getKey();
        $mesaId = (int) $record->getAttribute('polling_table_id');
        $cargoId = (int) $record->getAttribute('election_position_id');
        $senales = [];

        // 1. Aritmetica del testigo (recalculada del acta; no depende de que exista la alerta).
        $sufragantes = (int) $record->getAttribute('total_sufragantes');
        $candidatos = $this->votosPorCandidato($recordId);
        $total = array_sum($candidatos)
            + (int) $record->getAttribute('votos_blanco')
            + (int) $record->getAttribute('votos_nulos')
            + (int) $record->getAttribute('votos_no_marcados');

        if ($total !== $sufragantes || array_sum($candidatos) > $sufragantes || $this->hayAlerta($recordId, self::TIPOS_ARITMETICA)) {
            $senales[] = 'suma_no_cuadra';
        }

        // 2. Otras versiones (copias) de la misma mesa y cargo con cifras distintas.
        $miHuella = $this->huellaDeCifras($record, $candidatos);
        $otras = $db->select(
            'SELECT `id`, `total_sufragantes`, `votos_nulos`, `votos_no_marcados`, `votos_blanco` FROM `precount_records`'
            . ' WHERE `polling_table_id` = ? AND `election_position_id` = ? AND `id` <> ?',
            [$mesaId, $cargoId, $recordId]
        );

        foreach ($otras as $fila) {
            $otra = $this->huellaDeFila($fila, $this->votosPorCandidato((int) $fila['id']));

            if ($otra !== $miHuella) {
                $senales[] = 'versiones_difieren';

                break;
            }
        }

        // 3. Autenticidad del E-14 (WARNING o CRITICAL).
        if ($this->hayAlerta($recordId, PrecountValidation::TIPOS_AUTENTICIDAD, true)) {
            $senales[] = 'autenticidad';
        }

        // 4. Anomalias de la mesa y el cargo (Fase K).
        $anomalia = $db->selectOne(
            'SELECT 1 AS ok FROM `anomalias` WHERE `mesa_id` = ? AND `election_position_id` = ?'
            . " AND `estado` IN ('abierta', 'confirmada') LIMIT 1",
            [$mesaId, $cargoId]
        );

        if ($anomalia !== null || $this->hayAlerta($recordId, PrecountValidation::TIPOS_ANOMALIA)) {
            $senales[] = 'anomalia';
        }

        // 5. Reclamada ante jurados o con incidencia de conteo abierta.
        $reclamada = $db->selectOne(
            "SELECT 1 AS ok FROM `reclamaciones_mesa` WHERE `mesa_id` = ? AND `estado` <> 'cerrada'"
            . ' AND (`election_position_id` IS NULL OR `election_position_id` = ?) LIMIT 1',
            [$mesaId, $cargoId]
        );
        $incidencia = $reclamada !== null ? null : $db->selectOne(
            "SELECT 1 AS ok FROM `incidencias_mesa` WHERE `mesa_id` = ? AND `tipo` = 'irregularidad_conteo'"
            . " AND `estado` IN ('abierta', 'en_revision', 'escalada') LIMIT 1",
            [$mesaId]
        );

        if ($reclamada !== null || $incidencia !== null) {
            $senales[] = 'reclamada';
        }

        // 6. Ya observada por una alerta critica automatica.
        if ($record->getAttribute('estado') === PrecountRecord::ESTADO_OBSERVADA) {
            $senales[] = 'observada';
        }

        // 7. Foto de baja calidad (Fase F1).
        if ($this->hayAlerta($recordId, ['FOTO_BAJA_CALIDAD', 'FOTO_RECHAZADA_FORZADA'])) {
            $senales[] = 'foto_mala';
        }

        return $senales;
    }

    /**
     * Estimacion de actas a leer segun la politica, con datos reales: actas de la eleccion
     * activa (mesas que cubre cada cargo) y costo promedio de las lecturas ya hechas.
     * Cada dato que no se puede obtener queda en null (nada se inventa).
     *
     * @param array{politica: string, muestra_porcentaje: int}|null $config
     * @return array{actas: int|null, fraccion: float|null, actas_a_leer: int|null, costo_promedio_usd: float|null, costo_estimado_usd: float|null}
     */
    public function estimacion(?array $config = null): array
    {
        $config ??= $this->configuracion();
        $actas = $this->actasEleccionActiva();
        $fraccion = match ($config['politica']) {
            self::TODAS => 1.0,
            self::MUESTRA => $config['muestra_porcentaje'] / 100,
            default => null, // 'alertas': depende de cuantas actas traigan senales.
        };

        $fila = Database::connection()->selectOne(
            "SELECT AVG(`costo_usd`) AS promedio FROM `precount_lecturas_ia` WHERE `estado` = 'completada' AND `costo_usd` > 0"
        );
        $promedio = ($fila['promedio'] ?? null) === null ? null : round((float) $fila['promedio'], 5);
        $aLeer = $actas === null || $fraccion === null ? null : (int) ceil($actas * $fraccion);

        return [
            'actas' => $actas,
            'fraccion' => $fraccion,
            'actas_a_leer' => $aLeer,
            'costo_promedio_usd' => $promedio,
            'costo_estimado_usd' => $aLeer === null || $promedio === null ? null : round($aLeer * $promedio, 2),
        ];
    }

    /** Actas posibles de la eleccion activa: por cada cargo, las mesas de su alcance. */
    private function actasEleccionActiva(): ?int
    {
        $db = Database::connection();
        $cargos = $db->select(
            'SELECT p.`departamento_id`, p.`municipio_id` FROM `election_positions` p'
            . ' INNER JOIN `elections` e ON e.`id` = p.`election_id` WHERE e.`activa` = 1'
        );

        if ($cargos === []) {
            return null;
        }

        $total = 0;

        foreach ($cargos as $cargo) {
            $sql = 'SELECT COUNT(*) AS n FROM `mesas` m'
                . ' INNER JOIN `puestos_votacion` pv ON pv.`id` = m.`puesto_votacion_id`'
                . ' INNER JOIN `municipios` mu ON mu.`id` = pv.`municipio_id`';
            $params = [];

            if ($cargo['municipio_id'] !== null) {
                $sql .= ' WHERE mu.`id` = ?';
                $params[] = (int) $cargo['municipio_id'];
            } elseif ($cargo['departamento_id'] !== null) {
                $sql .= ' WHERE mu.`departamento_id` = ?';
                $params[] = (int) $cargo['departamento_id'];
            }

            $total += (int) ($db->selectOne($sql, $params)['n'] ?? 0);
        }

        return $total;
    }

    /**
     * @param list<string> $tipos
     */
    private function hayAlerta(int $recordId, array $tipos, bool $soloGraves = false): bool
    {
        $marcas = implode(', ', array_fill(0, count($tipos), '?'));
        $sql = 'SELECT 1 AS ok FROM `precount_validations` WHERE `precount_record_id` = ? AND `tipo` IN (' . $marcas . ')'
            . ($soloGraves ? " AND `severidad` IN ('WARNING', 'CRITICAL')" : '') . ' LIMIT 1';

        return Database::connection()->selectOne($sql, [$recordId, ...$tipos]) !== null;
    }

    /** @return array<int, int> candidate_id => votos */
    private function votosPorCandidato(int $recordId): array
    {
        $votos = [];

        foreach (Database::connection()->select('SELECT `candidate_id`, `votos` FROM `precount_votes` WHERE `precount_record_id` = ?', [$recordId]) as $fila) {
            $votos[(int) $fila['candidate_id']] = (int) $fila['votos'];
        }

        ksort($votos);

        return $votos;
    }

    /** @param array<int, int> $votos */
    private function huellaDeCifras(PrecountRecord $record, array $votos): string
    {
        return $this->huellaDeFila([
            'total_sufragantes' => $record->getAttribute('total_sufragantes'),
            'votos_nulos' => $record->getAttribute('votos_nulos'),
            'votos_no_marcados' => $record->getAttribute('votos_no_marcados'),
            'votos_blanco' => $record->getAttribute('votos_blanco'),
        ], $votos);
    }

    /**
     * @param array<string, mixed> $fila
     * @param array<int, int> $votos
     */
    private function huellaDeFila(array $fila, array $votos): string
    {
        return (int) $fila['total_sufragantes'] . '|' . (int) $fila['votos_nulos'] . '|' . (int) $fila['votos_no_marcados']
            . '|' . (int) $fila['votos_blanco'] . '|' . json_encode($votos);
    }
}
