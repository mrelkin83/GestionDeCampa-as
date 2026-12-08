<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

use App\Core\Database;
use App\Core\Dates;
use App\Services\E14\ConsistenciaLecturaE14;

/**
 * Conciliacion de fuentes por mesa y cargo (Fase K).
 *
 * Para cada mesa y cargo arma la matriz de fuentes (digitado vigente del
 * testigo, versiones de OTROS testigos, lectura de IA, E-14 oficial de la
 * Registraduria) y dice si coinciden. NO cambia el resultado del preconteo:
 * solo informa. Estados:
 *   conciliada  todas las fuentes con dato coinciden (al menos dos),
 *   una_fuente  solo hay una fuente con dato,
 *   discrepante alguna casilla difiere (se listan las casillas).
 *
 * Una casilla sin dato (la IA no la leyo, es dudosa, el testigo no reporto
 * blanco) no discrepa con nada. Las versiones anteriores del MISMO testigo son
 * correcciones suyas: se muestran en la matriz pero no cuentan como discrepancia.
 */
final class ConciliacionService
{
    public const CONCILIADA = 'conciliada';
    public const UNA_FUENTE = 'una_fuente';
    public const DISCREPANTE = 'discrepante';

    /** Totales del acta que se concilian: campo del acta => etiqueta. */
    public const TOTALES = [
        'total_sufragantes' => 'Sufragantes',
        'votos_blanco' => 'Votos en blanco',
        'votos_nulos' => 'Votos nulos',
        'votos_no_marcados' => 'No marcados',
    ];

    // -----------------------------------------------------------------
    // Parte pura: sin base de datos
    // -----------------------------------------------------------------

    /**
     * Compara las fuentes casilla a casilla.
     *
     * Cada fuente: clave, etiqueta, comparar (bool, por defecto true), votos[candidate_id => int|null]
     * y totales[total_sufragantes|votos_blanco|votos_nulos|votos_no_marcados => int|null].
     *
     * @param list<array<string, mixed>> $fuentes
     * @return array{estado: string, fuentes_comparadas: int, discrepancias: list<array<string, mixed>>}
     */
    public static function conciliar(array $fuentes): array
    {
        $comparadas = [];

        foreach ($fuentes as $f) {
            if (($f['comparar'] ?? true) && self::tieneDato($f)) {
                $comparadas[] = $f;
            }
        }

        if (count($comparadas) < 2) {
            return ['estado' => self::UNA_FUENTE, 'fuentes_comparadas' => count($comparadas), 'discrepancias' => []];
        }

        $discrepancias = [];
        $candidatos = [];

        foreach ($comparadas as $f) {
            foreach (array_keys((array) ($f['votos'] ?? [])) as $c) {
                $candidatos[(int) $c] = true;
            }
        }

        ksort($candidatos);

        foreach (array_keys($candidatos) as $candidato) {
            $valores = [];

            foreach ($comparadas as $f) {
                $v = ((array) ($f['votos'] ?? []))[$candidato] ?? null;

                if ($v !== null) {
                    $valores[(string) $f['clave']] = (int) $v;
                }
            }

            if (count(array_unique($valores)) > 1) {
                $discrepancias[] = ['campo' => 'candidato', 'candidate_id' => $candidato, 'valores' => $valores];
            }
        }

        foreach (array_keys(self::TOTALES) as $campo) {
            $valores = [];

            foreach ($comparadas as $f) {
                $v = ((array) ($f['totales'] ?? []))[$campo] ?? null;

                if ($v !== null) {
                    $valores[(string) $f['clave']] = (int) $v;
                }
            }

            if (count(array_unique($valores)) > 1) {
                $discrepancias[] = ['campo' => $campo, 'candidate_id' => null, 'valores' => $valores];
            }
        }

        return [
            'estado' => $discrepancias === [] ? self::CONCILIADA : self::DISCREPANTE,
            'fuentes_comparadas' => count($comparadas),
            'discrepancias' => $discrepancias,
        ];
    }

    /** @param array<string, mixed> $fuente */
    private static function tieneDato(array $fuente): bool
    {
        foreach ((array) ($fuente['votos'] ?? []) as $v) {
            if ($v !== null) {
                return true;
            }
        }

        foreach ((array) ($fuente['totales'] ?? []) as $v) {
            if ($v !== null) {
                return true;
            }
        }

        return false;
    }

    /**
     * Fuentes de una mesa a partir de su contexto cargado (ver ContextoActas).
     *
     * @param array<string, mixed> $ctx
     * @return list<array<string, mixed>>
     */
    public static function fuentesDe(array $ctx): array
    {
        $fuentes = [];
        $vigente = $ctx['vigente'] ?? null;

        if (!is_array($vigente)) {
            return [];
        }

        $fuentes[] = self::fuenteTestigo('testigo_vigente', 'Digitado vigente (v' . (int) $vigente['version'] . ')', $vigente, true);

        // Otras versiones: solo la mas reciente de cada OTRO testigo cuenta para comparar.
        $otras = (array) ($ctx['otras'] ?? []);
        usort($otras, static fn (array $a, array $b): int => (int) $b['version'] <=> (int) $a['version']);
        $yaComparado = [];

        foreach ($otras as $otra) {
            $usuario = $otra['usuario_id'] ?? null;
            $distinto = $usuario !== null && $vigente['usuario_id'] !== null && (int) $usuario !== (int) $vigente['usuario_id'];
            $comparar = $distinto && !isset($yaComparado[(int) $usuario]);

            if ($comparar) {
                $yaComparado[(int) $usuario] = true;
            }

            $fuentes[] = self::fuenteTestigo(
                'testigo_v' . (int) $otra['version'],
                'Digitado v' . (int) $otra['version'] . ($distinto ? ' (otro testigo)' : ' (anterior, mismo testigo)'),
                $otra,
                $comparar
            );
        }

        if (is_array($ctx['ia'] ?? null)) {
            $fuentes[] = self::fuenteLectura('lectura_ia', 'Lectura de IA de la foto', $ctx['ia']);
        }

        if (is_array($ctx['oficial'] ?? null)) {
            $fuentes[] = self::fuenteLectura('e14_oficial', 'E-14 oficial (Registraduría)', $ctx['oficial']);
        }

        return $fuentes;
    }

    /**
     * @param array<string, mixed> $acta
     * @return array<string, mixed>
     */
    private static function fuenteTestigo(string $clave, string $etiqueta, array $acta, bool $comparar): array
    {
        return [
            'clave' => $clave,
            'etiqueta' => $etiqueta,
            'tipo' => 'testigo',
            'comparar' => $comparar,
            'record_id' => (int) $acta['record_id'],
            'version' => (int) $acta['version'],
            'votos' => array_map('intval', (array) $acta['votos']),
            'totales' => [
                'total_sufragantes' => (int) $acta['sufragantes'],
                // Sin votos_blanco en la peticion el 0 no es una cifra del testigo.
                'votos_blanco' => !empty($acta['blanco_reportado']) ? (int) $acta['blanco'] : null,
                'votos_nulos' => (int) $acta['nulos'],
                'votos_no_marcados' => (int) $acta['no_marcados'],
            ],
        ];
    }

    /**
     * Lectura normalizada de la IA o del E-14 oficial: resultados[], totales (anidados en
     * `totales` o planos) y casillas dudosas, que cuentan como sin dato.
     *
     * @param array<string, mixed> $lectura
     * @return array<string, mixed>
     */
    private static function fuenteLectura(string $clave, string $etiqueta, array $lectura): array
    {
        $dudosas = array_flip(ConsistenciaLecturaE14::dudosas($lectura));
        $votos = [];

        foreach ((array) ($lectura['resultados'] ?? []) as $fila) {
            if (!is_array($fila)) {
                continue;
            }

            $id = (int) ($fila['candidate_id'] ?? 0);
            $v = $fila['votos'] ?? null;
            $votos[$id] = $v === null || !is_numeric($v) || ($fila['legible'] ?? true) === false || isset($dudosas['candidato:' . $id]) ? null : (int) $v;
        }

        $anidados = (array) ($lectura['totales'] ?? []);
        $total = static function (string $campo) use ($lectura, $anidados, $dudosas): ?int {
            $v = $anidados[$campo] ?? $lectura[$campo] ?? null;

            return $v === null || !is_numeric($v) || isset($dudosas[$campo]) ? null : (int) $v;
        };

        return [
            'clave' => $clave,
            'etiqueta' => $etiqueta,
            'tipo' => $clave === 'lectura_ia' ? 'ia' : 'oficial',
            'comparar' => true,
            'votos' => $votos,
            'totales' => [
                'total_sufragantes' => $total('sufragantes_e11'),
                'votos_blanco' => $total('votos_blanco'),
                'votos_nulos' => $total('votos_nulos'),
                'votos_no_marcados' => $total('votos_no_marcados'),
            ],
        ];
    }

    /**
     * Conciliacion completa de una mesa a partir de su contexto.
     *
     * @param array<string, mixed> $ctx
     * @return array{estado: string, fuentes: list<array<string, mixed>>, fuentes_comparadas: int, discrepancias: list<array<string, mixed>>}|null
     */
    public static function deContexto(array $ctx): ?array
    {
        $fuentes = self::fuentesDe($ctx);

        if ($fuentes === []) {
            return null;
        }

        return ['fuentes' => $fuentes] + self::conciliar($fuentes);
    }

    // -----------------------------------------------------------------
    // Persistencia
    // -----------------------------------------------------------------

    /**
     * Guarda (o actualiza) la conciliacion de varias mesas de un cargo.
     *
     * @param list<array{mesa_id: int, record_id: ?int, conciliacion: array<string, mixed>}> $filas
     */
    public function guardar(int $cargoId, array $filas): void
    {
        if ($filas === []) {
            return;
        }

        $db = Database::connection();
        $ahora = Dates::nowString();

        foreach (array_chunk($filas, 200) as $lote) {
            $valores = [];
            $bind = [];

            foreach ($lote as $f) {
                $c = $f['conciliacion'];
                $valores[] = '(?, ?, ?, ?, ?, ?, ?)';
                array_push(
                    $bind,
                    $f['mesa_id'],
                    $cargoId,
                    $f['record_id'],
                    $c['estado'],
                    json_encode($c['fuentes'], JSON_UNESCAPED_UNICODE),
                    json_encode($c['discrepancias'], JSON_UNESCAPED_UNICODE),
                    $ahora
                );
            }

            $db->affectingStatement(
                'INSERT INTO `conciliacion_mesas` (`mesa_id`, `election_position_id`, `precount_record_id`, `estado`, `fuentes`, `discrepancias`, `calculada_at`)'
                . ' VALUES ' . implode(', ', $valores)
                . ' ON DUPLICATE KEY UPDATE `precount_record_id` = VALUES(`precount_record_id`), `estado` = VALUES(`estado`),'
                . ' `fuentes` = VALUES(`fuentes`), `discrepancias` = VALUES(`discrepancias`), `calculada_at` = VALUES(`calculada_at`)',
                $bind
            );
        }
    }

    /**
     * Borra la conciliacion de mesas que ya no tienen acta (p. ej. del cargo
     * entero antes de recalcularlo).
     *
     * @param list<int> $mesaIds
     */
    public function olvidar(int $cargoId, array $mesaIds): void
    {
        if ($mesaIds === []) {
            return;
        }

        foreach (array_chunk($mesaIds, 500) as $lote) {
            Database::connection()->affectingStatement(
                'DELETE FROM `conciliacion_mesas` WHERE `election_position_id` = ? AND `mesa_id` IN (' . implode(',', array_fill(0, count($lote), '?')) . ')',
                [$cargoId, ...$lote]
            );
        }
    }
}
