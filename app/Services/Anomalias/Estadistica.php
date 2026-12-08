<?php

declare(strict_types=1);

namespace App\Services\Anomalias;

/**
 * Estadistica minima sin librerias para las reglas de anomalias (Fase K).
 *
 * Funciones puras: mediana, MAD, puntaje z modificado y la distribucion
 * chi-cuadrado (CDF y p-valor) para la prueba del ultimo digito.
 */
final class Estadistica
{
    /**
     * @param list<float|int> $valores
     */
    public static function mediana(array $valores): float
    {
        if ($valores === []) {
            return 0.0;
        }

        sort($valores);
        $n = count($valores);
        $medio = intdiv($n, 2);

        return $n % 2 === 1 ? (float) $valores[$medio] : ((float) $valores[$medio - 1] + (float) $valores[$medio]) / 2;
    }

    /**
     * Desviacion absoluta mediana: mediana de |x - mediana(x)|. Robusta a valores extremos.
     *
     * @param list<float|int> $valores
     */
    public static function mad(array $valores): float
    {
        if ($valores === []) {
            return 0.0;
        }

        $m = self::mediana($valores);

        return self::mediana(array_map(static fn ($v): float => abs((float) $v - $m), $valores));
    }

    /**
     * Puntaje z modificado de Iglewicz y Hoaglin: 0,6745 * (x - mediana) / MAD.
     * Con un MAD de 0 se usa $pisoMad para no dividir por cero.
     */
    public static function zModificado(float $x, float $mediana, float $mad, float $pisoMad = 0.01): float
    {
        return 0.6745 * ($x - $mediana) / max($mad, $pisoMad, 1e-12);
    }

    /** ln Gamma(x) por la aproximacion de Lanczos (g = 7, n = 9). */
    public static function lnGamma(float $x): float
    {
        static $c = [
            0.99999999999980993, 676.5203681218851, -1259.1392167224028, 771.32342877765313,
            -176.61502916214059, 12.507343278686905, -0.13857109526572012,
            9.9843695780195716e-6, 1.5056327351493116e-7,
        ];

        if ($x < 0.5) {
            return log(M_PI / abs(sin(M_PI * $x))) - self::lnGamma(1.0 - $x);
        }

        $x -= 1.0;
        $a = $c[0];
        $t = $x + 7.5;

        for ($i = 1; $i < 9; ++$i) {
            $a += $c[$i] / ($x + $i);
        }

        return 0.5 * log(2 * M_PI) + ($x + 0.5) * log($t) - $t + log($a);
    }

    /** Funcion gamma incompleta regularizada inferior P(a, x). */
    public static function gammaP(float $a, float $x): float
    {
        if ($x <= 0.0) {
            return 0.0;
        }

        if ($x < $a + 1.0) {
            // Serie.
            $suma = 1.0 / $a;
            $termino = $suma;

            for ($n = 1; $n < 1000; ++$n) {
                $termino *= $x / ($a + $n);
                $suma += $termino;

                if (abs($termino) < abs($suma) * 1e-15) {
                    break;
                }
            }

            return min(1.0, $suma * exp(-$x + $a * log($x) - self::lnGamma($a)));
        }

        return 1.0 - self::gammaQFraccion($a, $x);
    }

    /** Q(a, x) por fraccion continua (Lentz modificado), valida para x >= a + 1. */
    private static function gammaQFraccion(float $a, float $x): float
    {
        $tiny = 1e-300;
        $b = $x + 1.0 - $a;
        $c = 1.0 / $tiny;
        $d = 1.0 / $b;
        $h = $d;

        for ($i = 1; $i < 1000; ++$i) {
            $an = -$i * ($i - $a);
            $b += 2.0;
            $d = $an * $d + $b;
            $d = abs($d) < $tiny ? $tiny : $d;
            $c = $b + $an / $c;
            $c = abs($c) < $tiny ? $tiny : $c;
            $d = 1.0 / $d;
            $delta = $d * $c;
            $h *= $delta;

            if (abs($delta - 1.0) < 1e-15) {
                break;
            }
        }

        return min(1.0, max(0.0, exp(-$x + $a * log($x) - self::lnGamma($a)) * $h));
    }

    /** Funcion de distribucion acumulada chi-cuadrado: P(X <= x) con $gl grados de libertad. */
    public static function chi2Cdf(float $x, int $gl): float
    {
        return self::gammaP($gl / 2.0, $x / 2.0);
    }

    /** p-valor de la cola derecha: P(X >= x). */
    public static function chi2PValor(float $x, int $gl): float
    {
        if ($x <= 0.0) {
            return 1.0;
        }

        $a = $gl / 2.0;
        $mitad = $x / 2.0;

        return $mitad < $a + 1.0 ? max(0.0, 1.0 - self::gammaP($a, $mitad)) : self::gammaQFraccion($a, $mitad);
    }

    /**
     * Prueba chi-cuadrado del ultimo digito. Bajo la hipotesis de que no hay
     * manipulacion, el digito de las unidades de los votos de cada candidato es
     * aproximadamente uniforme (cada uno 10 %). Solo cuentan los votos >= $minVotos
     * (en cifras pequenas el digito no es uniforme) y se exigen $minObs observaciones.
     *
     * Es un indicio DEBIL: una desviacion no prueba fraude (redondeos de los
     * testigos, preferencia por cifras redondas al digitar, pocas observaciones).
     *
     * @param list<int> $votos votos por candidato y mesa
     * @return array{aplica: bool, observaciones: int, conteos: list<int>, chi2: float, p: float, gl: int}
     */
    public static function ultimoDigito(array $votos, int $minVotos = 10, int $minObs = 100): array
    {
        $conteos = array_fill(0, 10, 0);
        $n = 0;

        foreach ($votos as $v) {
            if ($v >= $minVotos) {
                ++$conteos[$v % 10];
                ++$n;
            }
        }

        if ($n < max(1, $minObs)) {
            return ['aplica' => false, 'observaciones' => $n, 'conteos' => $conteos, 'chi2' => 0.0, 'p' => 1.0, 'gl' => 9];
        }

        $esperado = $n / 10;
        $chi2 = 0.0;

        foreach ($conteos as $o) {
            $chi2 += (($o - $esperado) ** 2) / $esperado;
        }

        return ['aplica' => true, 'observaciones' => $n, 'conteos' => $conteos, 'chi2' => $chi2, 'p' => self::chi2PValor($chi2, 9), 'gl' => 9];
    }
}
