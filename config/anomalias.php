<?php

declare(strict_types=1);

use App\Core\Env;

/**
 * Deteccion de anomalias y conciliacion de resultados (Fase K).
 *
 * Todo es determinista y explicable (sin IA): reglas aritmeticas y estadisticas
 * sobre el acta vigente de cada mesa. Cada anomalia es un INDICIO para revision
 * humana, nunca una prueba ni un cambio del resultado. Todos los umbrales se
 * ajustan con variables ANOMALIAS_* (ver .env.example).
 */
$numero = static fn (string $clave, float $defecto): float => (float) Env::get($clave, $defecto);

return [
    /** Umbral k del puntaje z modificado (Iglewicz-Hoaglin: 0,6745 * (x - mediana) / MAD). */
    'participacion_k' => $numero('ANOMALIAS_PARTICIPACION_K', 3.5),

    /** Mesas comparables (otras del mismo puesto con acta y habilitados) para juzgar la participacion. */
    'participacion_min_comparables' => (int) $numero('ANOMALIAS_PARTICIPACION_MIN_COMPARABLES', 4),

    /** Participacion (sufragantes / habilitados) a partir de la que se alerta sola. */
    'participacion_max' => $numero('ANOMALIAS_PARTICIPACION_MAX', 0.95),

    /** Diferencia absoluta minima con la mediana del puesto (evita alertar por 2 puntos cuando el MAD es 0). */
    'participacion_diferencia_minima' => $numero('ANOMALIAS_PARTICIPACION_DIFERENCIA_MINIMA', 0.10),

    /** Un candidato con esta proporcion de los votos validos de la mesa... */
    'concentracion_umbral' => $numero('ANOMALIAS_CONCENTRACION_UMBRAL', 0.90),

    /** ...en una mesa con al menos estos votos validos. */
    'concentracion_min_votos' => (int) $numero('ANOMALIAS_CONCENTRACION_MIN_VOTOS', 30),

    /** Un candidato con 0 votos cuya proporcion media en el resto del puesto es al menos esta. */
    'cero_participacion_min' => $numero('ANOMALIAS_CERO_PARTICIPACION_MIN', 0.15),

    /** Votos validos minimos de la mesa y del resto del puesto para juzgar un cero. */
    'cero_min_votos_mesa' => (int) $numero('ANOMALIAS_CERO_MIN_VOTOS_MESA', 30),
    'cero_min_votos_resto' => (int) $numero('ANOMALIAS_CERO_MIN_VOTOS_RESTO', 100),

    /** Total de votos desde el que dos vectores identicos se consideran indicio de copia. */
    'clonadas_min_total' => (int) $numero('ANOMALIAS_CLONADAS_MIN_TOTAL', 20),

    /** Proporcion de nulos y de no marcados sobre la urna a partir de la que se alerta. */
    'nulos_max' => $numero('ANOMALIAS_NULOS_MAX', 0.06),
    'no_marcados_max' => $numero('ANOMALIAS_NO_MARCADOS_MAX', 0.05),

    /** Votos en urna minimos para juzgar nulos y no marcados (en mesas diminutas un voto es un 10 %). */
    'nulos_min_urna' => (int) $numero('ANOMALIAS_NULOS_MIN_URNA', 30),

    /** Prueba del ultimo digito: p-valor de alerta, votos minimos por candidato y observaciones minimas. */
    'ultimo_digito_p' => $numero('ANOMALIAS_ULTIMO_DIGITO_P', 0.001),
    'ultimo_digito_min_votos' => (int) $numero('ANOMALIAS_ULTIMO_DIGITO_MIN_VOTOS', 10),
    'ultimo_digito_min_obs' => (int) $numero('ANOMALIAS_ULTIMO_DIGITO_MIN_OBS', 100),

    /**
     * Antirrebote de la cola: segundos que espera un trabajo antes de poder
     * ejecutarse. Si ya hay uno pendiente para el mismo ambito no se encola otro.
     */
    'espera_mesa_s' => (int) $numero('ANOMALIAS_ESPERA_MESA_S', 5),
    'espera_puesto_s' => (int) $numero('ANOMALIAS_ESPERA_PUESTO_S', 30),
];
