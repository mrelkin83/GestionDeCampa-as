<?php

declare(strict_types=1);

namespace App\Services\E14;

/**
 * Compara lo digitado por el testigo con lo que la IA leyo en la foto.
 *
 * Regla de fondo: solo se comparan las casillas que la IA leyo con
 * certeza. Un null de la IA nunca genera una diferencia (no hay nada con
 * que discrepar), pero si sube la proporcion de casillas sin leer.
 *
 * Es una clase pura (sin base de datos) para poder probarla aislada.
 */
final class ComparadorE14
{
    /** Proporcion de casillas en null a partir de la cual el acta se considera ilegible. */
    public const UMBRAL_NULL = 0.20;

    /** Totales del E-14 que tambien captura el testigo: campo de la IA => campo del acta. */
    public const TOTALES = [
        'sufragantes_e11' => 'total_sufragantes',
        'votos_nulos' => 'votos_nulos',
        'votos_no_marcados' => 'votos_no_marcados',
    ];

    /**
     * @param array<string, mixed> $digitado total_sufragantes, votos_nulos, votos_no_marcados y votos[candidate_id => int]
     * @param array<string, mixed> $lectura salida estructurada de la IA (resultados ya filtrados a candidatos del cargo)
     * @param array<string, mixed> $contexto mesa (numero, codigo del puesto, nombre del puesto) y candidatos esperados
     * @return array{
     *   coincide: bool,
     *   diferencias: list<array<string, mixed>>,
     *   alertas: list<array{tipo: string, severidad: string, mensaje: string}>,
     *   porcentaje_null: float
     * }
     */
    public function comparar(array $digitado, array $lectura, array $contexto): array
    {
        $diferencias = [];
        $alertas = [];

        // 1. Votos por candidato, solo en casillas legibles.
        $candidatos = [];

        foreach ((array) ($contexto['candidatos'] ?? []) as $c) {
            $candidatos[(int) $c['candidate_id']] = (string) ($c['nombre'] ?? '');
        }

        $leidos = [];

        foreach ((array) ($lectura['resultados'] ?? []) as $fila) {
            $leidos[(int) $fila['candidate_id']] = $fila;
        }

        foreach ($leidos as $id => $fila) {
            $votosIa = $fila['votos'] ?? null;

            if ($votosIa === null || ($fila['legible'] ?? true) === false) {
                continue;
            }

            $votosDigitados = (int) (($digitado['votos'] ?? [])[$id] ?? 0);

            if ($votosDigitados !== (int) $votosIa) {
                $diferencias[] = [
                    'campo' => 'candidato',
                    'candidate_id' => $id,
                    'nombre' => $candidatos[$id] ?? null,
                    'digitado' => $votosDigitados,
                    'ia' => (int) $votosIa,
                ];
            }
        }

        // 2. Totales.
        $totales = (array) ($lectura['totales'] ?? []);

        foreach (self::TOTALES as $campoIa => $campoActa) {
            $valorIa = $totales[$campoIa] ?? null;

            if ($valorIa === null) {
                continue;
            }

            if ((int) ($digitado[$campoActa] ?? 0) !== (int) $valorIa) {
                $diferencias[] = [
                    'campo' => $campoIa,
                    'candidate_id' => null,
                    'digitado' => (int) ($digitado[$campoActa] ?? 0),
                    'ia' => (int) $valorIa,
                ];
            }
        }

        if ($diferencias !== []) {
            $alertas[] = [
                'tipo' => 'DISCREPANCIA_IA',
                'severidad' => 'CRITICAL',
                'mensaje' => 'La lectura de la IA no coincide con lo digitado en ' . count($diferencias)
                    . ' casilla(s): ' . $this->resumen($diferencias),
            ];
        }

        // 3. El encabezado debe corresponder a la mesa del acta.
        $motivo = $this->encabezadoNoCoincide((array) ($lectura['encabezado'] ?? []), $contexto);

        if ($motivo !== null) {
            $alertas[] = [
                'tipo' => 'MESA_NO_COINCIDE_FOTO',
                'severidad' => 'CRITICAL',
                'mensaje' => 'La foto no parece corresponder a la mesa del acta: ' . $motivo,
            ];
        }

        // 4. Legibilidad.
        $porcentajeNull = $this->porcentajeNull($lectura, $candidatos);
        $legibilidad = (string) ($lectura['legibilidad'] ?? '');

        if ($legibilidad === 'mala' || $porcentajeNull > self::UMBRAL_NULL) {
            $alertas[] = [
                'tipo' => 'ACTA_ILEGIBLE',
                'severidad' => 'WARNING',
                'mensaje' => $legibilidad === 'mala'
                    ? 'La IA califico la foto del acta como de mala legibilidad.'
                    : sprintf('La IA no pudo leer el %.0f%% de las casillas de la foto.', $porcentajeNull * 100),
            ];
        }

        // 5. Enmendaduras.
        $enmendaduras = (array) ($lectura['enmendaduras'] ?? []);

        if (($enmendaduras['presentes'] ?? false) === true) {
            $detalle = trim((string) ($enmendaduras['detalle'] ?? ''));
            $alertas[] = [
                'tipo' => 'ENMENDADURA_DETECTADA',
                'severidad' => 'WARNING',
                'mensaje' => 'Se detectaron enmendaduras o tachones en el E-14' . ($detalle === '' ? '.' : ': ' . $detalle),
            ];
        }

        return [
            'coincide' => $diferencias === [] && $motivo === null,
            'diferencias' => $diferencias,
            'alertas' => $alertas,
            'porcentaje_null' => round($porcentajeNull * 100, 2),
        ];
    }

    /**
     * Compara numero de mesa y puesto leidos con los de la mesa del acta.
     * Devuelve el motivo, o null si coinciden o no se pudieron leer.
     *
     * @param array<string, mixed> $encabezado
     * @param array<string, mixed> $contexto
     */
    private function encabezadoNoCoincide(array $encabezado, array $contexto): ?string
    {
        $mesaLeida = $this->numero((string) ($encabezado['mesa'] ?? ''));
        $mesaEsperada = $this->numero((string) ($contexto['mesa'] ?? ''));

        if ($mesaLeida !== null && $mesaEsperada !== null && $mesaLeida !== $mesaEsperada) {
            return "la foto dice mesa {$mesaLeida} y el acta es de la mesa {$mesaEsperada}";
        }

        $puestoLeido = $this->normalizar((string) ($encabezado['puesto'] ?? ''));
        $puestoEsperado = $this->normalizar((string) ($contexto['puesto'] ?? ''));

        if ($puestoLeido !== '' && $puestoEsperado !== '' && !$this->puestosSimilares($puestoLeido, $puestoEsperado)) {
            return 'la foto dice puesto "' . $encabezado['puesto'] . '" y el acta es del puesto "' . ($contexto['puesto'] ?? '') . '"';
        }

        return null;
    }

    private function puestosSimilares(string $a, string $b): bool
    {
        if (str_contains($a, $b) || str_contains($b, $a)) {
            return true;
        }

        similar_text($a, $b, $porcentaje);

        return $porcentaje >= 60.0;
    }

    /**
     * Proporcion de casillas sin leer: candidatos esperados que la IA no
     * devolvio o devolvio en null, mas los totales comparables en null.
     *
     * @param array<string, mixed> $lectura
     * @param array<int, string> $candidatos
     */
    private function porcentajeNull(array $lectura, array $candidatos): float
    {
        $leidos = [];

        foreach ((array) ($lectura['resultados'] ?? []) as $fila) {
            if (($fila['votos'] ?? null) !== null && ($fila['legible'] ?? true) !== false) {
                $leidos[(int) $fila['candidate_id']] = true;
            }
        }

        $esperados = array_keys($candidatos);

        if ($esperados === []) {
            $esperados = array_keys($leidos);
        }

        $casillas = count($esperados) + count(self::TOTALES);
        $sinLeer = count(array_filter($esperados, static fn (int $id): bool => !isset($leidos[$id])));
        $totales = (array) ($lectura['totales'] ?? []);

        foreach (array_keys(self::TOTALES) as $campo) {
            if (($totales[$campo] ?? null) === null) {
                ++$sinLeer;
            }
        }

        return $casillas === 0 ? 0.0 : $sinLeer / $casillas;
    }

    /** @param list<array<string, mixed>> $diferencias */
    private function resumen(array $diferencias): string
    {
        $partes = [];

        foreach (array_slice($diferencias, 0, 5) as $d) {
            $etiqueta = $d['campo'] === 'candidato' ? ($d['nombre'] ?: 'candidato ' . $d['candidate_id']) : $d['campo'];
            $partes[] = "{$etiqueta}: digitado {$d['digitado']}, IA {$d['ia']}";
        }

        return implode('; ', $partes) . (count($diferencias) > 5 ? '; ...' : '');
    }

    private function numero(string $valor): ?int
    {
        return preg_match('/\d+/', $valor, $m) === 1 ? (int) $m[0] : null;
    }

    private function normalizar(string $valor): string
    {
        $valor = mb_strtolower(trim($valor));
        $sinTildes = strtr($valor, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);

        return (string) preg_replace('/[^a-z0-9]+/', '', $sinTildes);
    }
}
