<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

use App\Core\Config;

/**
 * Reglas de anomalia por mesa (Fase K). Servicio PURO: no toca la base de datos.
 *
 * Recibe el acta vigente de una mesa y las de las otras mesas de su puesto y
 * devuelve hallazgos explicables (tipo, severidad y un detalle con los valores,
 * el umbral usado y los comparables). Son INDICIOS para revision humana: la IA
 * y estas reglas apoyan, nunca cambian el resultado del preconteo.
 *
 * Forma de una mesa:
 *   mesa_id, numero, habilitados (int; 0 o null = dato desconocido), sufragantes,
 *   nulos, blanco, no_marcados y votos[candidate_id => int].
 */
final class ReglasMesa
{
    public const PARTICIPACION_IMPOSIBLE = 'PARTICIPACION_IMPOSIBLE';
    public const PARTICIPACION_ATIPICA = 'PARTICIPACION_ATIPICA';
    public const CONCENTRACION_EXTREMA = 'CONCENTRACION_EXTREMA';
    public const VOTOS_CERO_ATIPICO = 'VOTOS_CERO_ATIPICO';
    public const RESULTADOS_CLONADOS = 'RESULTADOS_CLONADOS';
    public const NULOS_ALTOS = 'NULOS_ALTOS';
    public const NO_MARCADOS_ALTOS = 'NO_MARCADOS_ALTOS';

    /** Valores por defecto: los mismos de config/anomalias.php. */
    public const DEFECTO = [
        'participacion_k' => 3.5,
        'participacion_min_comparables' => 4,
        'participacion_max' => 0.95,
        'participacion_diferencia_minima' => 0.10,
        'concentracion_umbral' => 0.90,
        'concentracion_min_votos' => 30,
        'cero_participacion_min' => 0.15,
        'cero_min_votos_mesa' => 30,
        'cero_min_votos_resto' => 100,
        'clonadas_min_total' => 20,
        'nulos_max' => 0.06,
        'no_marcados_max' => 0.05,
        'nulos_min_urna' => 30,
    ];

    /** @var array<string, int|float> */
    private array $cfg;

    /** @param array<string, int|float> $config sobrescribe los valores por defecto */
    public function __construct(array $config = [])
    {
        $this->cfg = $config + self::DEFECTO;
    }

    /** Reglas con los umbrales de config/anomalias.php (variables ANOMALIAS_*). */
    public static function desdeConfig(): self
    {
        $config = Config::get('anomalias', []);

        return new self(is_array($config) ? $config : []);
    }

    /** @return array<string, int|float> */
    public function umbrales(): array
    {
        return $this->cfg;
    }

    // -----------------------------------------------------------------
    // Magnitudes de una mesa
    // -----------------------------------------------------------------

    /** @param array<string, mixed> $mesa */
    public static function votosCandidatos(array $mesa): int
    {
        return (int) array_sum(array_map('intval', (array) ($mesa['votos'] ?? [])));
    }

    /** Votos validos: candidatos + blanco. @param array<string, mixed> $mesa */
    public static function validos(array $mesa): int
    {
        return self::votosCandidatos($mesa) + (int) ($mesa['blanco'] ?? 0);
    }

    /** Votos en la urna: validos + nulos + no marcados. @param array<string, mixed> $mesa */
    public static function urna(array $mesa): int
    {
        return self::validos($mesa) + (int) ($mesa['nulos'] ?? 0) + (int) ($mesa['no_marcados'] ?? 0);
    }

    /**
     * Participacion = sufragantes / habilitados, o null si no hay habilitados.
     *
     * @param array<string, mixed> $mesa
     */
    public static function participacion(array $mesa): ?float
    {
        $habilitados = (int) ($mesa['habilitados'] ?? 0);

        return $habilitados > 0 ? (int) ($mesa['sufragantes'] ?? 0) / $habilitados : null;
    }

    // -----------------------------------------------------------------
    // Evaluacion
    // -----------------------------------------------------------------

    /**
     * Aplica las reglas 1 a 6 a una mesa.
     *
     * @param array<string, mixed> $mesa
     * @param list<array<string, mixed>> $otras las demas mesas del mismo puesto con acta
     * @param list<array<string, mixed>> $clonadas mesas del municipio con el mismo vector de votos ({mesa_id, numero, puesto_id}); vacio si no hay
     * @return list<array{tipo: string, severidad: string, detalle: array<string, mixed>}>
     */
    public function evaluar(array $mesa, array $otras, array $clonadas = []): array
    {
        $hallazgos = [];

        $imposible = $this->participacionImposible($mesa);

        if ($imposible !== null) {
            $hallazgos[] = ['tipo' => self::PARTICIPACION_IMPOSIBLE, 'severidad' => 'CRITICAL', 'detalle' => $imposible];
        } elseif (($atipica = $this->participacionAtipica($mesa, $otras)) !== null) {
            $hallazgos[] = ['tipo' => self::PARTICIPACION_ATIPICA, 'severidad' => 'WARNING', 'detalle' => $atipica];
        }

        $concentracion = $this->concentracionExtrema($mesa, $otras);

        if ($concentracion !== null) {
            $hallazgos[] = ['tipo' => self::CONCENTRACION_EXTREMA, 'severidad' => 'WARNING', 'detalle' => $concentracion];
        }

        $ceros = $this->votosCeroAtipico($mesa, $otras);

        if ($ceros !== null) {
            $hallazgos[] = ['tipo' => self::VOTOS_CERO_ATIPICO, 'severidad' => 'WARNING', 'detalle' => $ceros];
        }

        $clon = $this->resultadosClonados($mesa, $clonadas);

        if ($clon !== null) {
            $hallazgos[] = ['tipo' => self::RESULTADOS_CLONADOS, 'severidad' => 'CRITICAL', 'detalle' => $clon];
        }

        $nulos = $this->nulosAltos($mesa);

        if ($nulos !== null) {
            $hallazgos[] = ['tipo' => self::NULOS_ALTOS, 'severidad' => 'WARNING', 'detalle' => $nulos];
        }

        $noMarcados = $this->noMarcadosAltos($mesa);

        if ($noMarcados !== null) {
            $hallazgos[] = ['tipo' => self::NO_MARCADOS_ALTOS, 'severidad' => 'WARNING', 'detalle' => $noMarcados];
        }

        return $hallazgos;
    }

    /**
     * Regla 1 (CRITICAL): votos en urna o sufragantes mayores que los votantes
     * habilitados de la mesa. Sin habilitados no se evalua.
     *
     * @param array<string, mixed> $mesa
     * @return array<string, mixed>|null
     */
    public function participacionImposible(array $mesa): ?array
    {
        $habilitados = (int) ($mesa['habilitados'] ?? 0);

        if ($habilitados <= 0) {
            return null;
        }

        $sufragantes = (int) ($mesa['sufragantes'] ?? 0);
        $urna = self::urna($mesa);

        if ($sufragantes <= $habilitados && $urna <= $habilitados) {
            return null;
        }

        return [
            'habilitados' => $habilitados,
            'sufragantes' => $sufragantes,
            'votos_urna' => $urna,
            'exceso' => max($sufragantes, $urna) - $habilitados,
            'regla' => 'sufragantes o votos en urna > votantes habilitados',
        ];
    }

    /**
     * Regla 2 (WARNING): participacion fuera de rango robusto frente a las otras
     * mesas del puesto (puntaje z modificado con mediana y MAD) o por encima del
     * maximo. El rango exige al menos N mesas comparables y una diferencia minima
     * con la mediana (evita alertar por 2 puntos cuando todas las mesas son casi iguales).
     *
     * @param array<string, mixed> $mesa
     * @param list<array<string, mixed>> $otras
     * @return array<string, mixed>|null
     */
    public function participacionAtipica(array $mesa, array $otras): ?array
    {
        $propia = self::participacion($mesa);

        if ($propia === null) {
            return null;
        }

        $comparables = [];

        foreach ($otras as $otra) {
            $p = self::participacion($otra);

            if ($p !== null) {
                $comparables[] = $p;
            }
        }

        $maximo = (float) $this->cfg['participacion_max'];
        $detalle = [
            'participacion' => round($propia, 4),
            'habilitados' => (int) $mesa['habilitados'],
            'sufragantes' => (int) ($mesa['sufragantes'] ?? 0),
            'comparables' => count($comparables),
            'umbral_maximo' => $maximo,
        ];

        $motivos = [];

        if ($propia > $maximo) {
            $motivos[] = 'maximo';
        }

        if (count($comparables) >= (int) $this->cfg['participacion_min_comparables']) {
            $mediana = Estadistica::mediana($comparables);
            $mad = Estadistica::mad($comparables);
            $z = Estadistica::zModificado($propia, $mediana, $mad);
            $detalle += [
                'mediana_puesto' => round($mediana, 4),
                'mad_puesto' => round($mad, 4),
                'z_modificado' => round($z, 2),
                'umbral_k' => (float) $this->cfg['participacion_k'],
                'diferencia_minima' => (float) $this->cfg['participacion_diferencia_minima'],
            ];

            if (abs($z) > (float) $this->cfg['participacion_k']
                && abs($propia - $mediana) >= (float) $this->cfg['participacion_diferencia_minima']) {
                $motivos[] = 'rango';
            }
        }

        if ($motivos === []) {
            return null;
        }

        $detalle['motivos'] = $motivos;

        return $detalle;
    }

    /**
     * Regla 3 (WARNING): un candidato con >= umbral de los votos validos en una
     * mesa con votos suficientes, salvo que el resto del puesto muestre el mismo
     * patron con ese candidato (entonces es el voto del lugar, no de la mesa).
     *
     * @param array<string, mixed> $mesa
     * @param list<array<string, mixed>> $otras
     * @return array<string, mixed>|null
     */
    public function concentracionExtrema(array $mesa, array $otras): ?array
    {
        $validos = self::validos($mesa);

        if ($validos < (int) $this->cfg['concentracion_min_votos'] || $validos <= 0) {
            return null;
        }

        $umbral = (float) $this->cfg['concentracion_umbral'];

        foreach ((array) $mesa['votos'] as $candidato => $votos) {
            $proporcion = (int) $votos / $validos;

            if ($proporcion < $umbral) {
                continue;
            }

            $validosResto = 0;
            $votosResto = 0;

            foreach ($otras as $otra) {
                $validosResto += self::validos($otra);
                $votosResto += (int) (($otra['votos'] ?? [])[$candidato] ?? 0);
            }

            $proporcionResto = $validosResto > 0 ? $votosResto / $validosResto : null;

            // El puesto completo muestra el mismo patron: no es una anomalia de la mesa.
            if ($proporcionResto !== null && $proporcionResto >= $umbral) {
                return null;
            }

            return [
                'candidate_id' => (int) $candidato,
                'votos' => (int) $votos,
                'votos_validos' => $validos,
                'proporcion' => round($proporcion, 4),
                'umbral' => $umbral,
                'minimo_votos' => (int) $this->cfg['concentracion_min_votos'],
                'proporcion_resto_puesto' => $proporcionResto === null ? null : round($proporcionResto, 4),
                'mesas_comparables' => count($otras),
            ];
        }

        return null;
    }

    /**
     * Regla 4 (WARNING): candidatos con 0 votos en la mesa cuya proporcion media
     * en el resto del puesto es >= el minimo. Una sola anomalia por mesa que
     * lista todos los candidatos en esa situacion.
     *
     * @param array<string, mixed> $mesa
     * @param list<array<string, mixed>> $otras
     * @return array<string, mixed>|null
     */
    public function votosCeroAtipico(array $mesa, array $otras): ?array
    {
        $validos = self::validos($mesa);
        $validosResto = 0;
        $porCandidato = [];

        foreach ($otras as $otra) {
            $validosResto += self::validos($otra);

            foreach ((array) ($otra['votos'] ?? []) as $candidato => $votos) {
                $porCandidato[(int) $candidato] = ($porCandidato[(int) $candidato] ?? 0) + (int) $votos;
            }
        }

        if ($validos < (int) $this->cfg['cero_min_votos_mesa'] || $validosResto < (int) $this->cfg['cero_min_votos_resto']) {
            return null;
        }

        $minimo = (float) $this->cfg['cero_participacion_min'];
        $candidatos = [];

        foreach ($porCandidato as $candidato => $votosResto) {
            $proporcion = $votosResto / $validosResto;

            if ((int) (($mesa['votos'] ?? [])[$candidato] ?? 0) === 0 && $proporcion >= $minimo) {
                $candidatos[] = ['candidate_id' => $candidato, 'proporcion_resto_puesto' => round($proporcion, 4), 'votos_resto_puesto' => $votosResto];
            }
        }

        if ($candidatos === []) {
            return null;
        }

        return [
            'candidatos' => $candidatos,
            'votos_validos_mesa' => $validos,
            'votos_validos_resto_puesto' => $validosResto,
            'umbral_proporcion' => $minimo,
            'mesas_comparables' => count($otras),
        ];
    }

    /**
     * Regla 5 (CRITICAL): la mesa comparte con otras del municipio el mismo
     * vector de votos y el total llega al minimo.
     *
     * @param array<string, mixed> $mesa
     * @param list<array<string, mixed>> $clonadas las otras mesas con el mismo vector
     * @return array<string, mixed>|null
     */
    public function resultadosClonados(array $mesa, array $clonadas): ?array
    {
        if ($clonadas === [] || self::urna($mesa) < (int) $this->cfg['clonadas_min_total']) {
            return null;
        }

        return [
            'total_votos' => self::urna($mesa),
            'minimo_total' => (int) $this->cfg['clonadas_min_total'],
            'mesas_iguales' => array_map(static fn (array $c): array => [
                'mesa_id' => (int) $c['mesa_id'],
                'numero' => $c['numero'] ?? null,
                'puesto_id' => $c['puesto_id'] ?? null,
            ], array_values($clonadas)),
            'vector' => self::vector($mesa),
        ];
    }

    /**
     * Regla 6a (WARNING): nulos sobre el umbral de la urna.
     *
     * @param array<string, mixed> $mesa
     * @return array<string, mixed>|null
     */
    public function nulosAltos(array $mesa): ?array
    {
        return $this->proporcionAlta($mesa, (int) ($mesa['nulos'] ?? 0), (float) $this->cfg['nulos_max']);
    }

    /**
     * Regla 6b (WARNING): no marcados sobre el umbral de la urna.
     *
     * @param array<string, mixed> $mesa
     * @return array<string, mixed>|null
     */
    public function noMarcadosAltos(array $mesa): ?array
    {
        return $this->proporcionAlta($mesa, (int) ($mesa['no_marcados'] ?? 0), (float) $this->cfg['no_marcados_max']);
    }

    /**
     * @param array<string, mixed> $mesa
     * @return array<string, mixed>|null
     */
    private function proporcionAlta(array $mesa, int $cantidad, float $umbral): ?array
    {
        $urna = self::urna($mesa);

        if ($urna <= 0 || $urna < (int) $this->cfg['nulos_min_urna']) {
            return null;
        }

        $proporcion = $cantidad / $urna;

        if ($proporcion <= $umbral) {
            return null;
        }

        return ['cantidad' => $cantidad, 'votos_urna' => $urna, 'proporcion' => round($proporcion, 4), 'umbral' => $umbral, 'minimo_urna' => (int) $this->cfg['nulos_min_urna']];
    }

    // -----------------------------------------------------------------
    // Clonadas
    // -----------------------------------------------------------------

    /**
     * Vector de votos de una mesa: candidatos (por id), blanco, nulos y no marcados.
     *
     * @param array<string, mixed> $mesa
     * @return array<string, int>
     */
    public static function vector(array $mesa): array
    {
        $votos = [];

        foreach ((array) ($mesa['votos'] ?? []) as $candidato => $v) {
            $votos['c' . (int) $candidato] = (int) $v;
        }

        ksort($votos);

        return $votos + ['blanco' => (int) ($mesa['blanco'] ?? 0), 'nulos' => (int) ($mesa['nulos'] ?? 0), 'no_marcados' => (int) ($mesa['no_marcados'] ?? 0)];
    }

    /** Firma comparable del vector de una mesa. @param array<string, mixed> $mesa */
    public static function firma(array $mesa): string
    {
        return md5((string) json_encode(self::vector($mesa)));
    }

    /**
     * Grupos de mesas con vector identico (2 o mas) y total >= minimo.
     * Quien llama decide el ambito (municipio): aqui solo se agrupa.
     *
     * @param list<array<string, mixed>> $mesas
     * @return array<string, list<array<string, mixed>>> firma => mesas
     */
    public function agruparClonadas(array $mesas): array
    {
        $grupos = [];

        foreach ($mesas as $mesa) {
            if (self::urna($mesa) >= (int) $this->cfg['clonadas_min_total']) {
                $grupos[self::firma($mesa)][] = $mesa;
            }
        }

        return array_filter($grupos, static fn (array $g): bool => count($g) >= 2);
    }
}
