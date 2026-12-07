<?php

declare(strict_types=1);

namespace App\Services\E14;

/**
 * Autoconsistencia aritmetica de una lectura de E-14 (clase pura, sin BD).
 *
 * Los errores de la IA al leer digitos manuscritos casi siempre rompen la
 * aritmetica de la PROPIA lectura: suma(candidatos) + blanco + nulos + no
 * marcados debe ser la suma total del acta y, normalmente, los votos en la
 * urna. Una lectura que no cuadra consigo misma es poco confiable; una que
 * cuadra, muy confiable. Esta clase solo calcula; la decision (CRITICAL o
 * DUDOSA) la toma ComparadorE14.
 *
 * Casillas (claves): 'candidato:<candidate_id>' y los nombres de TOTALES.
 * Una casilla en null, ilegible o listada en `dudosas` se trata como null.
 */
final class ConsistenciaLecturaE14
{
    public const CUADRA = 'cuadra';
    public const NO_CUADRA = 'no_cuadra';
    public const INDETERMINADA = 'indeterminada';

    /** Totales del E-14 que lee la IA (incluida la suma total). */
    public const TOTALES = [
        'sufragantes_e11', 'votos_urna', 'votos_incinerados',
        'votos_blanco', 'votos_nulos', 'votos_no_marcados', 'suma_total',
    ];

    /** Totales que forman parte de la suma (ademas de los candidatos). */
    public const SUMANDOS = ['votos_blanco', 'votos_nulos', 'votos_no_marcados'];

    /**
     * Casillas que la IA declaro dudosas, normalizadas y sin repetir. Ignora
     * lo que no sea un nombre de casilla valido.
     *
     * @param array<string, mixed> $lectura
     * @return list<string>
     */
    public static function dudosas(array $lectura): array
    {
        $salida = [];

        foreach ((array) ($lectura['dudosas'] ?? []) as $casilla) {
            if (!is_string($casilla)) {
                continue;
            }

            $casilla = strtolower(trim($casilla));
            $casilla = (string) preg_replace('/^candidato[\s_:#-]+/', 'candidato:', $casilla);

            if (preg_match('/^candidato:\d+$/', $casilla) === 1 || in_array($casilla, self::TOTALES, true)) {
                $salida[$casilla] = true;
            }
        }

        return array_keys($salida);
    }

    /**
     * Valor de cada casilla leida con certeza; null si no se leyo, es
     * ilegible o esta en `dudosas`.
     *
     * @param array<string, mixed> $lectura
     * @return array<string, int|null>
     */
    public static function casillas(array $lectura): array
    {
        $dudosas = array_flip(self::dudosas($lectura));
        $casillas = [];

        foreach ((array) ($lectura['resultados'] ?? []) as $fila) {
            $clave = 'candidato:' . (int) ($fila['candidate_id'] ?? 0);
            $votos = $fila['votos'] ?? null;

            $casillas[$clave] = $votos === null || !is_numeric($votos) || ($fila['legible'] ?? true) === false || isset($dudosas[$clave])
                ? null
                : (int) $votos;
        }

        $totales = (array) ($lectura['totales'] ?? []);

        foreach (self::TOTALES as $campo) {
            $valor = $totales[$campo] ?? null;

            $casillas[$campo] = $valor === null || !is_numeric($valor) || isset($dudosas[$campo]) ? null : (int) $valor;
        }

        return $casillas;
    }

    /**
     * Cuadre aritmetico de la lectura.
     *
     * @param array<string, mixed> $lectura
     * @param list<int> $candidateIds candidatos esperados; vacio = los que trae la lectura
     * @return array{
     *   suma_ia: int|null, suma_total: int|null, votos_urna: int|null,
     *   cuadra_suma: bool|null, cuadra_urna: bool|null, estado: string,
     *   casillas_sin_leer: list<string>
     * }
     */
    public static function evaluar(array $lectura, array $candidateIds = []): array
    {
        $c = self::casillas($lectura);

        if ($candidateIds === []) {
            foreach (array_keys($c) as $clave) {
                if (str_starts_with($clave, 'candidato:')) {
                    $candidateIds[] = (int) substr($clave, 10);
                }
            }
        }

        $claves = array_merge(
            array_map(static fn (int $id): string => 'candidato:' . $id, $candidateIds),
            self::SUMANDOS
        );

        $suma = 0;
        $sinLeer = [];

        foreach ($claves as $clave) {
            $valor = $c[$clave] ?? null;

            if ($valor === null) {
                $sinLeer[] = $clave;
            } else {
                $suma += $valor;
            }
        }

        $sumaIa = $sinLeer === [] ? $suma : null;
        $total = $c['suma_total'] ?? null;
        $urna = $c['votos_urna'] ?? null;
        $incinerados = $c['votos_incinerados'] ?? 0;

        $cuadraSuma = $sumaIa !== null && $total !== null ? $sumaIa === $total : null;
        $cuadraUrna = $sumaIa !== null && $urna !== null
            ? ($sumaIa === $urna || ($incinerados > 0 && $sumaIa === $urna - $incinerados))
            : null;

        $comprobaciones = array_filter([$cuadraSuma, $cuadraUrna], static fn (?bool $v): bool => $v !== null);

        if ($sumaIa === null || $comprobaciones === []) {
            $estado = self::INDETERMINADA;
        } else {
            $estado = in_array(false, $comprobaciones, true) ? self::NO_CUADRA : self::CUADRA;
        }

        return [
            'suma_ia' => $sumaIa,
            'suma_total' => $total,
            'votos_urna' => $urna,
            'cuadra_suma' => $cuadraSuma,
            'cuadra_urna' => $cuadraUrna,
            'estado' => $estado,
            'casillas_sin_leer' => $sinLeer,
        ];
    }

    /**
     * ¿Lo digitado por el testigo cuadra contra el total que leyo la IA?
     * Referencia: suma_total leida; si no hay, votos en urna (o urna menos
     * incinerados). null si no se puede decidir (sin referencia, o acta sin
     * el dato del blanco).
     *
     * @param array<string, mixed> $digitado
     * @param array<string, mixed> $lectura
     * @param list<int> $candidateIds
     */
    public static function cuadraDigitado(array $digitado, array $lectura, array $candidateIds = []): ?bool
    {
        if (($digitado['blanco_reportado'] ?? true) === false) {
            return null;
        }

        $c = self::casillas($lectura);
        $referencias = [];

        if (($c['suma_total'] ?? null) !== null) {
            $referencias[] = $c['suma_total'];
        } elseif (($c['votos_urna'] ?? null) !== null) {
            $referencias[] = $c['votos_urna'];

            if (($c['votos_incinerados'] ?? 0) > 0) {
                $referencias[] = $c['votos_urna'] - (int) $c['votos_incinerados'];
            }
        }

        if ($referencias === []) {
            return null;
        }

        $votos = (array) ($digitado['votos'] ?? []);
        $suma = (int) ($digitado['votos_blanco'] ?? 0) + (int) ($digitado['votos_nulos'] ?? 0) + (int) ($digitado['votos_no_marcados'] ?? 0);

        foreach ($candidateIds === [] ? array_keys($votos) : $candidateIds as $id) {
            $suma += (int) ($votos[$id] ?? 0);
        }

        return in_array($suma, $referencias, true);
    }

    /**
     * Combina dos lecturas independientes de la misma foto: la casilla en la
     * que coinciden se mantiene; si difieren (o una es null) queda en null.
     * Lo que no es casilla (encabezado, enmendaduras, legibilidad...) viene de
     * la primera lectura.
     *
     * @param array<string, mixed> $primera
     * @param array<string, mixed> $segunda
     * @return array{lectura: array<string, mixed>, conflictos: list<array{casilla: string, primera: int|null, segunda: int|null}>}
     */
    public static function combinar(array $primera, array $segunda): array
    {
        $a = self::casillas($primera);
        $b = self::casillas($segunda);
        $conflictos = [];
        $unidas = [];

        foreach (array_unique(array_merge(array_keys($a), array_keys($b))) as $clave) {
            $va = $a[$clave] ?? null;
            $vb = $b[$clave] ?? null;
            $unidas[$clave] = $va !== null && $va === $vb ? $va : null;

            if ($va !== $vb) {
                $conflictos[] = ['casilla' => (string) $clave, 'primera' => $va, 'segunda' => $vb];
            }
        }

        $lectura = $primera;
        $resultados = [];

        foreach ($unidas as $clave => $valor) {
            if (str_starts_with((string) $clave, 'candidato:')) {
                $resultados[] = ['candidate_id' => (int) substr((string) $clave, 10), 'votos' => $valor, 'legible' => $valor !== null];
            }
        }

        $lectura['resultados'] = $resultados;

        foreach (self::TOTALES as $campo) {
            $lectura['totales'][$campo] = $unidas[$campo] ?? null;
        }

        $lectura['dudosas'] = array_values(array_unique(array_merge(self::dudosas($primera), self::dudosas($segunda))));

        return ['lectura' => $lectura, 'conflictos' => $conflictos];
    }

    /** Resumen legible de por que una lectura no cuadra. */
    public static function describir(array $consistencia): string
    {
        $partes = [];

        if ($consistencia['suma_ia'] !== null) {
            $partes[] = 'la suma de las casillas leidas es ' . $consistencia['suma_ia'];
        }

        if ($consistencia['cuadra_suma'] === false) {
            $partes[] = 'el total leido es ' . $consistencia['suma_total'];
        }

        if ($consistencia['cuadra_urna'] === false) {
            $partes[] = 'los votos en urna leidos son ' . $consistencia['votos_urna'];
        }

        return implode(', ', $partes);
    }
}
