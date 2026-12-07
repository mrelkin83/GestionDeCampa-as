<?php

declare(strict_types=1);

namespace App\Services\E14;

/**
 * Compara lo digitado por el testigo con lo que la IA leyo en la foto.
 *
 * Regla de fondo: solo se comparan las casillas que la IA leyo con
 * certeza. Un null de la IA (o una casilla que declaro dudosa) nunca genera
 * una diferencia (no hay nada con que discrepar), pero si sube la proporcion
 * de casillas sin leer. Si la lectura no cuadra aritmeticamente, sus
 * discrepancias salen como DISCREPANCIA_IA_DUDOSA (WARNING) y no como
 * DISCREPANCIA_IA (CRITICAL); ver ConsistenciaLecturaE14.
 *
 * Es una clase pura (sin base de datos) para poder probarla aislada.
 */
class ComparadorE14
{
    /** Proporcion de casillas en null a partir de la cual el acta se considera ilegible. */
    public const UMBRAL_NULL = 0.20;

    /** Totales del E-14 que tambien captura el testigo: campo de la IA => campo del acta. */
    public const TOTALES = [
        'sufragantes_e11' => 'total_sufragantes',
        'votos_nulos' => 'votos_nulos',
        'votos_no_marcados' => 'votos_no_marcados',
        'votos_blanco' => 'votos_blanco',
    ];

    /**
     * @param array<string, mixed> $digitado total_sufragantes, votos_nulos, votos_no_marcados, votos_blanco, blanco_reportado (opcional) y votos[candidate_id => int]
     * @param array<string, mixed> $lectura salida estructurada de la IA (resultados ya filtrados a candidatos del cargo)
     * @param array<string, mixed> $contexto mesa (numero, codigo del puesto, nombre del puesto) y candidatos esperados
     * @return array{
     *   coincide: bool,
     *   diferencias: list<array<string, mixed>>,
     *   alertas: list<array{tipo: string, severidad: string, mensaje: string}>,
     *   porcentaje_null: float,
     *   consistencia: array<string, mixed>,
     *   dudosa: bool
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

        $dudosas = array_flip(ConsistenciaLecturaE14::dudosas($lectura));

        foreach ($leidos as $id => $fila) {
            $votosIa = $fila['votos'] ?? null;

            // Una casilla que la IA declaro dudosa se trata como no leida.
            if ($votosIa === null || ($fila['legible'] ?? true) === false || isset($dudosas['candidato:' . $id])) {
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

            if ($valorIa === null || isset($dudosas[$campoIa])) {
                continue;
            }

            // Acta anterior al dato del blanco (el testigo no lo reporto): no hay con que discrepar.
            if ($campoIa === 'votos_blanco' && ($digitado['blanco_reportado'] ?? true) === false) {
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

        // Autoconsistencia: ¿la lectura de la IA cuadra consigo misma?
        $consistencia = ConsistenciaLecturaE14::evaluar($lectura, array_keys($candidatos));
        $dudosa = false;

        if ($diferencias !== []) {
            // Una lectura que no cuadra aritmeticamente es poco confiable: sus
            // discrepancias con lo digitado son solo "dudosas" (WARNING), salvo
            // que lo digitado tampoco cuadre contra el total leido: ahi alguien
            // si se equivoco y hay que mirarlo (CRITICAL).
            $dudosa = $consistencia['estado'] === ConsistenciaLecturaE14::NO_CUADRA
                && ConsistenciaLecturaE14::cuadraDigitado($digitado, $lectura, array_keys($candidatos)) !== false;

            $alertas[] = $dudosa
                ? [
                    'tipo' => 'DISCREPANCIA_IA_DUDOSA',
                    'severidad' => 'WARNING',
                    'mensaje' => 'La lectura de la IA difiere de lo digitado en ' . count($diferencias)
                        . ' casilla(s): ' . $this->resumen($diferencias)
                        . '. La lectura IA no cuadra aritmeticamente (' . ConsistenciaLecturaE14::describir($consistencia)
                        . '): se trata como lectura dudosa, no como error del testigo.',
                ]
                : [
                    'tipo' => 'DISCREPANCIA_IA',
                    'severidad' => 'CRITICAL',
                    'mensaje' => 'La lectura de la IA no coincide con lo digitado en ' . count($diferencias)
                        . ' casilla(s): ' . $this->resumen($diferencias),
                ];
        }

        // 3. El encabezado debe corresponder a la mesa del acta. Un numero de
        // mesa distinto es CRITICAL (foto de otra mesa); un puesto escrito de
        // otra forma con la misma mesa es solo WARNING (abreviaturas, erratas).
        $discrepancia = $this->encabezadoNoCoincide((array) ($lectura['encabezado'] ?? []), $contexto);

        if ($discrepancia !== null) {
            $alertas[] = [
                'tipo' => 'MESA_NO_COINCIDE_FOTO',
                'severidad' => $discrepancia['severidad'],
                'mensaje' => 'La foto no parece corresponder a la mesa del acta: ' . $discrepancia['motivo'],
            ];
        }

        $motivo = $discrepancia !== null && $discrepancia['severidad'] === 'CRITICAL' ? $discrepancia['motivo'] : null;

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
            'consistencia' => $consistencia,
            'dudosa' => $dudosa,
        ];
    }

    /**
     * Compara numero de mesa y puesto leidos con los de la mesa del acta.
     * Devuelve severidad y motivo, o null si coinciden o no se pudieron leer.
     * Los valores que no son texto se tratan como no leidos.
     *
     * @param array<string, mixed> $encabezado
     * @param array<string, mixed> $contexto
     * @return array{severidad: string, motivo: string}|null
     */
    private function encabezadoNoCoincide(array $encabezado, array $contexto): ?array
    {
        $mesaLeida = $this->numero($this->texto($encabezado['mesa'] ?? null));
        $mesaEsperada = $this->numero($this->texto($contexto['mesa'] ?? null));

        if ($mesaLeida !== null && $mesaEsperada !== null && $mesaLeida !== $mesaEsperada) {
            return [
                'severidad' => 'CRITICAL',
                'motivo' => "la foto dice mesa {$mesaLeida} y el acta es de la mesa {$mesaEsperada}",
            ];
        }

        $puestoTexto = $this->texto($encabezado['puesto'] ?? null);
        $puestoEsperadoTexto = $this->texto($contexto['puesto'] ?? null);

        if ($puestoTexto !== '' && $puestoEsperadoTexto !== '' && !$this->puestosSimilares($puestoTexto, $puestoEsperadoTexto)) {
            return [
                'severidad' => 'WARNING',
                'motivo' => 'la foto dice puesto "' . $puestoTexto . '" y el acta es del puesto "' . $puestoEsperadoTexto . '"',
            ];
        }

        return null;
    }

    /** Solo cuenta lo que es texto: un arreglo, un numero suelto o null se tratan como no leido. */
    private function texto(mixed $valor): string
    {
        return is_string($valor) ? trim($valor) : '';
    }

    /** ¿Dos nombres de puesto son el mismo, aunque uno vaya abreviado? */
    public function puestosSimilares(string $a, string $b): bool
    {
        $palabrasA = $this->palabras($a);
        $palabrasB = $this->palabras($b);

        if ($palabrasA === [] || $palabrasB === []) {
            // Solo palabras genericas ("Colegio", "Escuela"): se compara el texto completo.
            return $this->normalizar($a) === $this->normalizar($b);
        }

        $menor = count($palabrasA) <= count($palabrasB) ? $palabrasA : $palabrasB;
        $mayor = $menor === $palabrasA ? $palabrasB : $palabrasA;

        if (array_diff($menor, $mayor) === []) {
            return true;
        }

        similar_text(implode('', $palabrasA), implode('', $palabrasB), $porcentaje);

        return $porcentaje >= 70.0;
    }

    /** Palabras distintivas del nombre: sin tildes, abreviaturas expandidas y sin palabras genericas. */
    private function palabras(string $nombre): array
    {
        $genericas = [
            'de', 'del', 'la', 'el', 'los', 'las', 'y', 'e', 'no', 'nro', 'n',
            'institucion', 'educativa', 'educativo', 'colegio', 'escuela', 'centro', 'sede',
            'secundaria', 'primaria', 'distrital', 'municipal', 'departamental', 'publico', 'publica',
        ];

        $palabras = array_filter(
            explode(' ', $this->normalizar($nombre)),
            static fn (string $p): bool => $p !== '' && !in_array($p, $genericas, true)
        );

        return array_values(array_unique($palabras));
    }

    /**
     * Minusculas, sin tildes ni puntuacion y con las abreviaturas comunes
     * expandidas: I.E., I.E.D., INST EDUC, COL, ESC, SEC, CENTRO EDUC...
     */
    private function normalizar(string $valor): string
    {
        $valor = mb_strtolower(trim($valor));
        $valor = strtr($valor, ['á' => 'a', 'é' => 'e', 'í' => 'i', 'ó' => 'o', 'ú' => 'u', 'ü' => 'u', 'ñ' => 'n']);
        // "i.e." -> "ie"; el resto de la puntuacion pasa a espacio.
        $valor = (string) preg_replace('/(?<=\b[a-z])\.(?=[a-z]\b)/', '', $valor);
        $valor = (string) preg_replace('/[^a-z0-9]+/', ' ', $valor);
        $valor = ' ' . trim($valor) . ' ';

        $abreviaturas = [
            '/ i e [dm] /' => ' institucion educativa ',
            '/ ie[dm]? /' => ' institucion educativa ',
            '/ i e /' => ' institucion educativa ',
            '/ inst(?:itucion)? educ(?:ativa|ativo)? /' => ' institucion educativa ',
            '/ inst /' => ' institucion ',
            '/ centro educ(?:ativo)? /' => ' centro educativo ',
            '/ cent /' => ' centro ',
            '/ col(?:eg)? /' => ' colegio ',
            '/ esc /' => ' escuela ',
            '/ sec /' => ' secundaria ',
            '/ univ(?:ers)? /' => ' universidad ',
        ];

        // Se aplica varias veces: las coincidencias comparten el espacio de borde.
        for ($i = 0; $i < 2; ++$i) {
            foreach ($abreviaturas as $patron => $reemplazo) {
                $valor = (string) preg_replace($patron, $reemplazo, $valor);
            }
        }

        return trim((string) preg_replace('/\s+/', ' ', $valor));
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
        $dudosas = array_flip(ConsistenciaLecturaE14::dudosas($lectura));

        foreach ((array) ($lectura['resultados'] ?? []) as $fila) {
            if (($fila['votos'] ?? null) !== null && ($fila['legible'] ?? true) !== false && !isset($dudosas['candidato:' . (int) $fila['candidate_id']])) {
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
            if (($totales[$campo] ?? null) === null || isset($dudosas[$campo])) {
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
}
