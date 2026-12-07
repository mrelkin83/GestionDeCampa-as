<?php

declare(strict_types=1);

namespace App\Services\E14;

use Throwable;

/**
 * Pipeline de analisis de una lectura de E-14, sin base de datos:
 * normalizar -> comparar con lo digitado (con dudosas y autoconsistencia) ->
 * relectura opcional si la lectura no cuadra -> combinar -> comparar de nuevo.
 *
 * Lo usan LecturaActaService (produccion) y scripts/evaluar-e14.php, de modo
 * que la evaluacion mide exactamente el mismo codigo que corre en produccion.
 */
final class PipelineLecturaE14
{
    public function __construct(private readonly ComparadorE14 $comparador = new ComparadorE14())
    {
    }

    /**
     * Limpia la salida del modelo: deja solo los candidatos del cargo, el
     * encabezado como texto y la lista `dudosas` valida.
     *
     * @param array<string, mixed> $datos
     * @param array<string, mixed> $contexto
     * @return array<string, mixed>
     */
    public static function normalizar(array $datos, array $contexto): array
    {
        $permitidos = array_flip(array_map(static fn (array $c): int => (int) $c['candidate_id'], (array) ($contexto['candidatos'] ?? [])));
        $limpios = [];
        $descartados = 0;

        foreach ((array) ($datos['resultados'] ?? []) as $fila) {
            $id = (int) ($fila['candidate_id'] ?? 0);

            if (!isset($permitidos[$id])) {
                ++$descartados;

                continue;
            }

            $limpios[$id] ??= [
                'candidate_id' => $id,
                'votos' => isset($fila['votos']) ? (int) $fila['votos'] : null,
                'legible' => (bool) ($fila['legible'] ?? false),
            ];
        }

        $datos['resultados'] = array_values($limpios);

        // El encabezado solo admite texto: cualquier otra cosa cuenta como no leida.
        foreach (['departamento', 'municipio', 'zona', 'puesto', 'mesa'] as $campo) {
            if (isset($datos['encabezado'][$campo]) && !is_string($datos['encabezado'][$campo])) {
                $datos['encabezado'][$campo] = null;
            }
        }

        // Compatible con lecturas anteriores a D3 o de proveedores sin esquema.
        $datos['dudosas'] = ConsistenciaLecturaE14::dudosas($datos);

        if ($descartados > 0) {
            $datos['candidatos_ajenos_descartados'] = $descartados;
        }

        return $datos;
    }

    /**
     * @param array<string, mixed> $digitado lo digitado por el testigo (formato del comparador)
     * @param array<string, mixed> $datos lectura ya normalizada
     * @param array<string, mixed> $contexto mesa y candidatos
     * @param (callable(array<string, mixed>): ?LecturaE14)|null $releer hace la segunda lectura con el
     *        contexto recibido (esfuerzo alto y nota); devuelve null si no se puede (desactivada,
     *        sin presupuesto, error). null = sin relectura.
     * @return array{datos: array<string, mixed>, comparacion: array<string, mixed>, relectura: array<string, mixed>|null}
     */
    public function analizar(array $digitado, array $datos, array $contexto, ?callable $releer = null): array
    {
        $comparacion = $this->comparador->comparar($digitado, $datos, $contexto);
        $relectura = null;

        // Se relee cuando hay discrepancias y la lectura es sospechosa: no cuadra
        // (suma o cota) o alguna discrepancia salio DUDOSA.
        $tiposAlerta = array_column($comparacion['alertas'], 'tipo');
        $estadoAntes = (string) ($comparacion['consistencia']['estado'] ?? '');
        $necesitaRelectura = $releer !== null
            && $comparacion['diferencias'] !== []
            && ($estadoAntes === ConsistenciaLecturaE14::NO_CUADRA || in_array('DISCREPANCIA_IA_DUDOSA', $tiposAlerta, true));

        if ($necesitaRelectura) {
            $segunda = null;

            try {
                $segunda = $releer($contexto + [
                    'esfuerzo' => 'high',
                    'nota_relectura' => $this->nota($comparacion['diferencias']),
                ]);
            } catch (Throwable) {
                $segunda = null;
            }

            if ($segunda === null || $segunda->rechazada || $segunda->resultado === null) {
                $relectura = ['realizada' => false, 'motivo' => 'no disponible (desactivada, sin presupuesto o con error)'];
            } else {
                $combinada = ConsistenciaLecturaE14::combinar($datos, self::normalizar($segunda->resultado, $contexto));
                $datos = $combinada['lectura'] + $datos;
                $comparacion = $this->comparador->comparar($digitado, $datos, $contexto);
                $relectura = [
                    'realizada' => true,
                    'esfuerzo' => 'high',
                    'estado_antes' => $estadoAntes,
                    'estado_despues' => $comparacion['consistencia']['estado'],
                    'casillas_en_conflicto' => $combinada['conflictos'],
                    'tokens_entrada' => $segunda->tokensEntrada,
                    'tokens_salida' => $segunda->tokensSalida,
                    'costo_usd' => $segunda->costoUsd,
                ];
            }
        }

        $datos['consistencia'] = $comparacion['consistencia'];

        if ($relectura !== null) {
            $datos['relectura'] = $relectura;
        }

        return ['datos' => $datos, 'comparacion' => $comparacion, 'relectura' => $relectura];
    }

    /**
     * Nota para la segunda lectura: SOLO nombra las casillas a re-examinar. No
     * dice que valor digito el testigo ni que leyo la primera vez: las dos
     * lecturas deben seguir siendo independientes.
     *
     * @param list<array<string, mixed>> $diferencias
     */
    private function nota(array $diferencias): string
    {
        $casillas = [];

        foreach ($diferencias as $d) {
            $casillas[] = $d['campo'] === 'candidato'
                ? 'candidato ' . (int) $d['candidate_id'] . (($d['nombre'] ?? '') !== '' ? ' (' . $d['nombre'] . ')' : '')
                : (string) $d['campo'];
        }

        return 'Una lectura anterior de esta foto no cuadro aritmeticamente o dejo dudas. Re-examina con especial cuidado estas casillas: '
            . implode(', ', $casillas)
            . '. Revisa tambien suma_total y votos_urna. Transcribe lo que ves; no asumas ningun valor.';
    }
}
