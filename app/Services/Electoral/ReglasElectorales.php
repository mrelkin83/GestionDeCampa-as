<?php

declare(strict_types=1);

namespace App\Services\Electoral;

use InvalidArgumentException;

/**
 * CAPA 1 del motor electoral: interpretacion normativa VERSIONADA.
 *
 * Un conjunto de reglas ('CO-2026.12') guarda, por clave, el valor que usa el calculo, su estado
 * juridico y su fundamento. El calculo (capa 2) no contiene interpretacion: lee operadores, porcentajes
 * y bases de aqui. Para cambiar una interpretacion se crea OTRA version con conCambios() o se agrega
 * una nueva version en vigente(); el calculo no se toca.
 *
 * Estados: 'confirmada' (texto claro), 'operativa' (criterio de la Registraduria aplicado en la
 * practica), 'literal_pendiente_juridica' (se aplica el literal y falta concepto juridico) y 'supuesto'.
 */
final class ReglasElectorales
{
    public const ESTADOS = ['confirmada', 'operativa', 'literal_pendiente_juridica', 'supuesto'];
    public const COMPARACIONES = ['>=', '>'];

    /**
     * @param array<string, array{valor: mixed, estado: string, fundamento: string}> $reglas
     */
    public function __construct(
        private readonly string $version,
        private readonly string $fechaVigencia,
        private readonly array $reglas,
    ) {
        foreach ($reglas as $clave => $r) {
            if (!in_array($r['estado'] ?? null, self::ESTADOS, true) || !array_key_exists('valor', $r) || !is_string($r['fundamento'] ?? null)) {
                throw new InvalidArgumentException("Regla mal formada: {$clave}.");
            }
        }
        foreach (['umbral_general', 'umbral_dos_curules'] as $k) {
            self::exigirComparacion($reglas[$k]['valor']['comparacion'] ?? null, $k);
            if (!is_int($reglas[$k]['valor']['pct'] ?? null)) {
                throw new InvalidArgumentException("{$k}.pct debe ser entero.");
            }
        }
        self::exigirComparacion($reglas['blanco_repeticion']['valor']['comparacion'] ?? null, 'blanco_repeticion');
        self::exigirComparacion($reglas['bogota']['valor']['comparacion_pct'] ?? null, 'bogota.comparacion_pct');
        self::exigirComparacion($reglas['bogota']['valor']['comparacion_ventaja'] ?? null, 'bogota.comparacion_ventaja');
        if (!in_array($reglas['curul_segundo_base']['valor'] ?? null, ['restantes', 'total'], true)) {
            throw new InvalidArgumentException("curul_segundo_base debe ser 'restantes' o 'total'.");
        }
    }

    /** Version vigente de las reglas (hoy 'CO-2026.12'). */
    public static function vigente(): self
    {
        return new self('CO-2026.12', '2026-12-08', [
            'votos_validos' => [
                'valor' => 'listas+blanco', 'estado' => 'confirmada',
                'fundamento' => 'Votos validos = votos de listas + voto en blanco; nulos y no marcados excluidos. Codigo Electoral (Decreto 2241/1986) art. 137; Instructivo de escrutinios Registraduria 2023, pp. 14-15.',
            ],
            'umbral_general' => [
                'valor' => ['pct' => 50, 'comparacion' => '>='], 'estado' => 'operativa',
                'fundamento' => 'Mas de 2 curules: 50 % del cociente. CUE (Circular Unica Electoral, seccion umbral, ~p. 248): "las listas que obtengan o superen ... el umbral" => >=. La Constitucion art. 263 dice "superen" (diferencia textual, ver docs).',
            ],
            'umbral_dos_curules' => [
                'valor' => ['pct' => 30, 'comparacion' => '>'], 'estado' => 'literal_pendiente_juridica',
                'fundamento' => 'Dos curules: 30 % del cociente. Constitucion art. 263 inc. 3: "entre las listas que superen en votos el 30% de dicho cuociente"; la CUE lo transcribe igual. No hay texto operativo "obtengan o superen" para este caso: se aplica el literal (>) y no se traslada el >= del umbral general.',
            ],
            'precision' => [
                'valor' => 'exacta', 'estado' => 'confirmada',
                'fundamento' => 'Criterio tecnico: aritmetica entera/fraccionaria exacta sin redondeo intermedio; el redondeo es solo para mostrar (sin fundamento normativo de redondeo).',
            ],
            'dos_curules' => [
                'valor' => ['metodo' => 'cociente_electoral', 'una_lista_habilitada_se_lleva_todas' => true], 'estado' => 'confirmada',
                'fundamento' => 'Procedimiento independiente de cociente electoral (no variante de cifra repartidora): cociente = V/2, enteros y mayores residuos; si solo una lista esta habilitada se lleva las 2. Constitucion art. 263; Consejo de Estado, Seccion Quinta (2015) y auto 2026-00316.',
            ],
            'ninguna_supera_umbral' => [
                'valor' => 'todas_participan', 'estado' => 'confirmada',
                'fundamento' => 'Si ninguna lista supera el umbral se reparte entre todas las inscritas con la regla que corresponda. Constitucion art. 263 inc. 4.',
            ],
            'cifra_repartidora' => [
                'valor' => 'dhondt', 'estado' => 'confirmada',
                'fundamento' => 'Mas de 2 curules: cifra repartidora (cocientes votos/1..N, la cifra es el N-esimo mayor). Constitucion art. 263; Codigo Electoral art. 7.',
            ],
            'curul_segundo_base' => [
                'valor' => 'restantes', 'estado' => 'supuesto',
                'fundamento' => 'Curul del segundo (Constitucion art. 112; Ley 1909/2018 art. 25): se reparten N-1. Base del cociente y del umbral: "restantes" (N-1, por defecto) o "total" (N). Duda abierta; distinto del caso de 2 curules.',
            ],
            'doble_marca_misma_lista' => [
                'valor' => 'votos_a_logo', 'estado' => 'confirmada',
                'fundamento' => 'Dos o mas candidatos de una misma lista sin marcar el logo: el voto no va a ningun candidato pero si al partido (CUE 24.1.1, p. 164). Llega dentro de votos_logo del E-14: el motor no hace calculo extra.',
            ],
            'orden_electos' => [
                'valor' => ['preferente' => 'votos_candidato', 'cerrada' => 'orden_inscripcion'], 'estado' => 'confirmada',
                'fundamento' => 'Lista con voto preferente: por votos del candidato (el voto por el logo no reordena); lista cerrada: orden de inscripcion. Constitucion art. 263; Ley 1475 de 2011.',
            ],
            'empates' => [
                'valor' => 'sorteo_reportado', 'estado' => 'confirmada',
                'fundamento' => 'Los empates se deciden por sorteo (Codigo Electoral art. 183). El motor no sortea: reporta.',
            ],
            'blanco_repeticion' => [
                'valor' => ['pct' => 50, 'comparacion' => '>'], 'estado' => 'confirmada',
                'fundamento' => 'Voto en blanco mayoritario (mas de la mitad de los votos validos) => se repite la eleccion por una sola vez. Constitucion art. 258 par. 1.',
            ],
            'bogota' => [
                'valor' => ['pct_minimo' => 40, 'comparacion_pct' => '>=', 'ventaja_puntos' => 10, 'comparacion_ventaja' => '>=', 'base' => 'validos'],
                'estado' => 'supuesto',
                'fundamento' => 'Alcalde Mayor de Bogota (Constitucion art. 323, AL 03/2019): 40 % y 10 puntos sobre el segundo. Comparacion (>= o >) y base (votos validos) son supuestos pendientes de revision del texto.',
            ],
        ]);
    }

    /**
     * Nueva version con valores cambiados (merge para reglas de tipo arreglo). Las reglas cambiadas pasan a 'supuesto'.
     *
     * @param array<string, mixed> $cambios clave => valor (o arreglo parcial)
     */
    public function conCambios(string $version, array $cambios, ?string $fechaVigencia = null): self
    {
        $reglas = $this->reglas;
        foreach ($cambios as $clave => $nuevo) {
            if (!isset($reglas[$clave])) {
                throw new InvalidArgumentException("Regla desconocida: {$clave}.");
            }
            $actual = $reglas[$clave]['valor'];
            $reglas[$clave]['valor'] = is_array($actual) && is_array($nuevo) ? array_replace($actual, $nuevo) : $nuevo;
            $reglas[$clave]['estado'] = 'supuesto';
            $reglas[$clave]['fundamento'] = "Modificada en {$version} respecto de {$this->version}. " . $reglas[$clave]['fundamento'];
        }

        return new self($version, $fechaVigencia ?? $this->fechaVigencia, $reglas);
    }

    public function version(): string
    {
        return $this->version;
    }

    public function fechaVigencia(): string
    {
        return $this->fechaVigencia;
    }

    public function valor(string $clave): mixed
    {
        if (!isset($this->reglas[$clave])) {
            throw new InvalidArgumentException("Regla desconocida: {$clave}.");
        }

        return $this->reglas[$clave]['valor'];
    }

    public function estado(string $clave): string
    {
        $this->valor($clave);

        return $this->reglas[$clave]['estado'];
    }

    /**
     * Descripcion corta en lenguaje claro (para personas no tecnicas) de una regla, segun su valor vigente.
     * No sustituye al fundamento juridico ni entra en la traza ni en los hashes de auditoria: solo se muestra.
     */
    public function descripcionPublica(string $clave): string
    {
        $v = $this->valor($clave);

        return match ($clave) {
            'umbral_general' => $v['comparacion'] === '>='
                ? "Umbral: se da por alcanzado con igual o más votos que el umbral ({$v['pct']} % del cociente; criterio de la Registraduría, aunque la Constitución dice «superen»)."
                : "Umbral: una lista solo lo alcanza si supera el umbral ({$v['pct']} % del cociente), como dice la Constitución.",
            'umbral_dos_curules' => $v['comparacion'] === '>'
                ? "Umbral con 2 curules: la lista debe superar el {$v['pct']} % del cociente (se aplica el texto literal de la Constitución, art. 263; falta concepto jurídico)."
                : "Umbral con 2 curules: basta con alcanzar el {$v['pct']} % del cociente (falta concepto jurídico).",
            'curul_segundo_base' => $v === 'restantes'
                ? 'Curul del segundo (art. 112): solo si se activa la simulación; el cociente se calcula sobre las curules restantes.'
                : 'Curul del segundo (art. 112): solo si se activa la simulación; el cociente se calcula sobre el total de curules.',
            'bogota' => "Bogotá (art. 323): gana en primera vuelta quien tenga al menos {$v['pct_minimo']} % de los votos válidos y {$v['ventaja_puntos']} puntos de ventaja sobre el segundo; si no, hay segunda vuelta. Las comparaciones exactas están por confirmar.",
            'votos_validos' => 'Votos válidos: votos de listas más voto en blanco; nulos y no marcados no cuentan.',
            'dos_curules' => 'Con 2 curules se usa cociente electoral y mayores residuos.',
            'ninguna_supera_umbral' => 'Si ninguna lista supera el umbral, se reparte entre todas.',
            'cifra_repartidora' => "Con más de 2 curules se usa la cifra repartidora (D'Hondt).",
            'doble_marca_misma_lista' => 'Doble marca en una misma lista: el voto cuenta para el partido, no para un candidato.',
            'orden_electos' => 'Electos: por votos del candidato (preferente) o por orden de inscripción (lista cerrada).',
            'empates' => 'Los empates se resuelven por sorteo; el tablero solo lo reporta.',
            'blanco_repeticion' => 'Si el voto en blanco supera la mitad de los votos válidos, se repite la elección.',
            'precision' => 'Los cálculos son exactos; el redondeo es solo para mostrar.',
            default => $this->reglas[$clave]['fundamento'],
        };
    }

    /** @return array<string, array{valor: mixed, estado: string, fundamento: string}> */
    public function todas(): array
    {
        return $this->reglas;
    }

    /**
     * @param list<string> $claves
     *
     * @return array<string, array{valor: mixed, estado: string, fundamento: string}>
     */
    public function aplicadas(array $claves): array
    {
        $r = [];
        foreach ($claves as $c) {
            $this->valor($c);
            $r[$c] = $this->reglas[$c];
        }

        return $r;
    }

    /** Compara dos enteros con el operador de la regla: '>=' o '>'. */
    public static function cumple(int $izquierda, string $comparacion, int $derecha): bool
    {
        return $comparacion === '>=' ? $izquierda >= $derecha : $izquierda > $derecha;
    }

    private static function exigirComparacion(mixed $op, string $donde): void
    {
        if (!in_array($op, self::COMPARACIONES, true)) {
            throw new InvalidArgumentException("Comparacion invalida en {$donde}: debe ser '>=' o '>'.");
        }
    }
}
