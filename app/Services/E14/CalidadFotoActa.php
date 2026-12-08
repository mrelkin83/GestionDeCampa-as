<?php

declare(strict_types=1);

namespace App\Services\E14;

use App\Core\Config;
use App\Core\Logger;
use App\Support\ImagenSegura;
use Throwable;

/**
 * Control de calidad de la foto de un E-14 (Fase F1), independiente del cliente.
 *
 * Con GD sobre una version reducida (lado largo 800 px) y en escala de grises calcula:
 *   - resolucion  : lado corto de la imagen (px)
 *   - brillo      : media de la luminancia (0-255)
 *   - p95         : percentil 95 de la luminancia (lo "blanco" que sale el papel; no depende de cuanta mesa oscura haya en el encuadre)
 *   - pctOscuro   : % de pixeles casi negros (<= 25)
 *   - pctQuemado  : % de pixeles casi blancos (>= 250)
 *   - contraste   : desviacion estandar de la luminancia
 *   - nitidez     : varianza del Laplaciano (nucleo 4-vecinos)
 *   - aspecto     : ancho / alto (el E-14 es un documento vertical alto)
 *   - detalle_*   : resolucion efectiva en un recorte central de 512 px a escala nativa (metricasDetalle); detecta
 *                   fotos reescaladas (zoom digital, captura ampliada, reenviadas) y pixeladas, que la miniatura no ve
 * y devuelve {nivel: ok|aviso|mala, motivos: [...], metricas: {...}}.
 *
 * Los mismos criterios viven en assets/js/testigos-calidad-foto.js: si cambias un umbral
 * o una formula, cambialo en los dos sitios (hay pruebas que comprueban que coinciden).
 *
 * Esta clase NUNCA rechaza la recepcion: el servidor guarda y alerta. Quien rechaza es la
 * app, antes de enviar, y solo con 'mala'.
 *
 * Umbrales: ver UMBRALES. Estan pensados para marcar 'mala' solo en casos claros (0 % de
 * rechazo en el banco escaneado limpio). 'aviso' es un consejo que no impide continuar.
 */
final class CalidadFotoActa
{
    public const NIVEL_OK = 'ok';
    public const NIVEL_AVISO = 'aviso';
    public const NIVEL_MALA = 'mala';

    /** Lado largo de la version sobre la que se mide. */
    public const LADO_ANALISIS = 800;

    /** Luminancia (0-255) por debajo de la cual un pixel cuenta como "casi negro". */
    public const NEGRO_MAX = 25;

    /** Luminancia por encima de la cual un pixel cuenta como "quemado". */
    public const QUEMADO_MIN = 250;

    /** Lado (px) del recorte central en que se mide el detalle fino, a resolucion nativa. */
    public const LADO_RECORTE = 512;

    /** Salto de luminancia (0-255) entre pixeles vecinos desde el que cuenta como borde. */
    public const BORDE_FUERTE = 24;

    /** Lado largo al que la app reduce la foto antes de enviarla; el recorte se mide a esa escala. */
    public const LADO_NATIVO = 3200;

    /**
     * Umbrales por defecto. Se sobrescriben con config/calidad_foto.php y viajan a la PWA.
     * Ver docs en cada clave: "malo" = rechazo, "aviso" = consejo.
     */
    public const UMBRALES = [
        // Lado corto (px) de la foto original.
        'lado_corto_malo' => 600,
        'lado_corto_aviso' => 800,
        // Percentil 95 de la luminancia (0-255): oscura. Un papel blanco con luz normal da > 150;
        // se usa el percentil y no la media para que una mesa oscura en el encuadre no cuente como "foto oscura".
        'p95_malo' => 70,
        'p95_aviso' => 120,
        // Hoja casi toda quemada: brillo muy alto Y contraste casi nulo (el papel blanco
        // de un escaneo limpio tiene brillo alto pero el texto da contraste).
        'quemado_brillo_malo' => 245,
        'quemado_contraste_malo' => 18,
        'quemado_brillo_aviso' => 238,
        'quemado_contraste_aviso' => 35,
        // Contraste (desviacion estandar de la luminancia).
        'contraste_malo' => 14,
        'contraste_aviso' => 28,
        // Nitidez (varianza del Laplaciano a 800 px de lado largo).
        'nitidez_malo' => 90,
        'nitidez_aviso' => 300,
        // Aspecto ancho/alto: apaisada (de lado o acta incompleta).
        'aspecto_malo' => 1.6,
        'aspecto_aviso' => 1.1,
        // Detalle fino (foto reescalada/ampliada), medido en un recorte central a resolucion NATIVA (metricasDetalle).
        // Calibracion y tablas: tests/fixtures/e14-celular/README.md.
        //   e1  = energia de bordes del recorte; r2 = E2/E1 y r4 = E4/E1 (E_d = media del cuadrado de la diferencia
        //         entre pixeles a d de distancia); fino = fraccion de bordes separados <= 2 px de otro (trazo fino).
        //   - Interpolacion suave (zoom digital, captura ampliada, reenvio): el pixel mas fino no tiene detalle y
        //     E2 se dispara: r2 >= 2.6 (ampliada x2 ~2.8, x3 ~3.3; escaner nitido 1.9; el ruido de sensor lo baja
        //     hacia 2.0, nunca lo sube). Con r2 suave, r4 gradua la ampliacion (x2 ~5, x3 ~8, x4 ~9.7, x6+ > 11):
        //     'mala' desde 8.8 (~x4), 'aviso' por debajo.
        //   - Pixelado en bloques (vecino mas cercano, o GD imagecopyresampled): ya no hay NINGUN borde fino, solo
        //     escalones separados por el tamano del bloque. fino <= 0.06 (x4 o mas: 0.00-0.044) o <= 0.10 (x3: 0.02-0.08)
        //     con r4 >= 3.7 / 3.2 (un escaner o una foto nitida tiene fino >= 0.13 y r4 <= 2.9; el desenfoque con ruido
        //     tiene fino >= 0.45); ademas los bordes caen en la rejilla de los bloques (participacion del gradiente
        //     detalle_pr <= 0.4; un escaner o foto 0.45+). Exige e1 >= 50 y >= 200 bordes medidos (un flash o una hoja vacia no son base para juzgar).
        'detalle_e1_min' => 5,
        'detalle_suave_r2' => 2.6,
        'detalle_suave_r4_malo' => 8.8,
        'detalle_bloques_e1_min' => 50,
        'detalle_bloques_bordes_min' => 200,
        'detalle_bloques_fino_malo' => 0.06,
        'detalle_bloques_fino_aviso' => 0.1,
        'detalle_bloques_r4_malo' => 3.7,
        'detalle_bloques_r4_aviso' => 3.2,
        'detalle_bloques_pr_max' => 0.4,
        // Intermedio (imagecopyresampled al ampliar: bloques suavizados, r2 2.0-2.9): si r2 es suave pero ya no
        // queda ningun borde fino (fino <= 0.02; x3: >= 0.03, nitida o suave x2: >= 0.07) y r4 >= 5.0 = 'mala'.
        'detalle_mixto_fino_malo' => 0.02,
        'detalle_mixto_r4_malo' => 5.0,
        'detalle_mixto_pr_max' => 0.5,
    ];

    /** Umbrales vigentes: los por defecto con lo que diga config/calidad_foto.php. */
    public static function umbrales(): array
    {
        $umbrales = self::UMBRALES;

        try {
            $config = Config::get('calidad_foto', []);
        } catch (Throwable) {
            $config = [];
        }

        foreach ((array) $config as $clave => $valor) {
            if (isset($umbrales[$clave]) && is_numeric($valor)) {
                $umbrales[$clave] = $valor + 0;
            }
        }

        return $umbrales;
    }

    /**
     * Evalua el contenido crudo de una imagen. Nunca lanza: ante un error devuelve null
     * (y lo deja en el log) para que quien llama siga con el envio.
     *
     * @return array{nivel: string, motivos: list<string>, metricas: array<string, int|float>}|null
     */
    public function evaluar(string $crudo, ?array $umbrales = null): ?array
    {
        try {
            if (!function_exists('imagecreatefromstring')) {
                return null;
            }

            $imagen = ImagenSegura::crear($crudo);

            if ($imagen === false) {
                return null;
            }

            try {
                return $this->evaluarImagen($imagen, $umbrales);
            } finally {
                imagedestroy($imagen);
            }
        } catch (Throwable $e) {
            Logger::error('No se pudo analizar la calidad de la foto del acta', ['error' => $e->getMessage()]);

            return null;
        }
    }

    /** @return array{nivel: string, motivos: list<string>, metricas: array<string, int|float>} */
    public function evaluarImagen(\GdImage $imagen, ?array $umbrales = null): array
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $metricas = self::metricas($imagen);
        $metricas += self::metricasDetalle($imagen);
        $metricas['ancho'] = $ancho;
        $metricas['alto'] = $alto;
        $metricas['lado_corto'] = min($ancho, $alto);
        $metricas['aspecto'] = $alto > 0 ? round($ancho / $alto, 3) : 0.0;

        return self::clasificar($metricas, $umbrales ?? self::umbrales());
    }

    /**
     * Brillo, % oscuro, % quemado, contraste y nitidez sobre la miniatura en grises.
     *
     * @return array<string, int|float>
     */
    public static function metricas(\GdImage $imagen): array
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = self::LADO_ANALISIS / max($ancho, $alto);

        if ($escala < 1.0) {
            $pequena = imagescale(
                $imagen,
                max(3, (int) round($ancho * $escala)),
                max(3, (int) round($alto * $escala)),
                IMG_BILINEAR_FIXED
            );

            if ($pequena === false) {
                $pequena = $imagen;
            }
        } else {
            $pequena = $imagen;
        }

        $w = imagesx($pequena);
        $h = imagesy($pequena);
        $n = $w * $h;
        $gris = [];
        $suma = 0;
        $sumaCuadrados = 0;
        $oscuros = 0;
        $quemados = 0;
        $histograma = array_fill(0, 256, 0);

        for ($y = 0; $y < $h; ++$y) {
            $fila = [];

            for ($x = 0; $x < $w; ++$x) {
                $c = imagecolorat($pequena, $x, $y);
                $l = (int) (((($c >> 16) & 0xFF) * 299 + (($c >> 8) & 0xFF) * 587 + ($c & 0xFF) * 114) / 1000);
                $fila[] = $l;
                $suma += $l;
                $sumaCuadrados += $l * $l;
                ++$histograma[$l];

                if ($l <= self::NEGRO_MAX) {
                    ++$oscuros;
                } elseif ($l >= self::QUEMADO_MIN) {
                    ++$quemados;
                }
            }

            $gris[] = $fila;
        }

        if ($pequena !== $imagen) {
            imagedestroy($pequena);
        }

        $p95 = 255;
        $acumulado = 0;

        foreach ($histograma as $nivel => $cuenta) {
            $acumulado += $cuenta;

            if ($acumulado >= 0.95 * $n) {
                $p95 = $nivel;
                break;
            }
        }

        $brillo = $suma / $n;
        $contraste = sqrt(max(0.0, $sumaCuadrados / $n - $brillo * $brillo));

        // Varianza del Laplaciano (4 vecinos) en el interior.
        $sl = 0.0;
        $sl2 = 0.0;
        $m = 0;

        for ($y = 1; $y < $h - 1; ++$y) {
            $arriba = $gris[$y - 1];
            $fila = $gris[$y];
            $abajo = $gris[$y + 1];

            for ($x = 1; $x < $w - 1; ++$x) {
                $v = $arriba[$x] + $abajo[$x] + $fila[$x - 1] + $fila[$x + 1] - 4 * $fila[$x];
                $sl += $v;
                $sl2 += $v * $v;
                ++$m;
            }
        }

        $nitidez = $m > 0 ? max(0.0, $sl2 / $m - ($sl / $m) ** 2) : 0.0;

        return [
            'brillo' => round($brillo, 2),
            'p95' => $p95,
            'pct_oscuro' => round(100 * $oscuros / $n, 2),
            'pct_quemado' => round(100 * $quemados / $n, 2),
            'contraste' => round($contraste, 2),
            'nitidez' => round($nitidez, 2),
        ];
    }

    /**
     * Detalle fino a resolucion NATIVA: detecta fotos reescaladas o pixeladas (zoom digital, captura ampliada,
     * imagen reenviada y "inflada"), que la miniatura de 800 px no ve (al reducirla se pierde la diferencia).
     *
     * Mide un recorte central de LADO_RECORTE px, llevado a la escala en que la app envia la foto (lado largo
     * LADO_NATIVO: el servidor y el telefono ven lo mismo), sobre la luminancia:
     *   - detalle_e1  : E1 = media del cuadrado de la diferencia entre pixeles vecinos (horizontal y vertical juntas).
     *   - detalle_r2  : E2 / E1, con E2 la misma media a 2 pixeles de distancia.
     *   - detalle_r4  : E4 / E1 (a 4 pixeles).
     *   - detalle_fino: de los bordes (saltos de >= BORDE_FUERTE niveles entre vecinos; los saltos contiguos cuentan como
     *                   uno), fraccion que tiene otro borde a <= 2 px en la misma fila o columna.
     *   - detalle_bordes: cuantos intervalos entre bordes se midieron.
     *   - detalle_pr  : participacion del gradiente por columnas y por filas (el mayor de los dos): ~1 con bordes
     *                   repartidos por toda la imagen, bajo (< 0.4) si solo llegan a la rejilla de los bloques.
     * Si el recorte no tiene bordes (E1 = 0) devuelve solo detalle_e1: no hay base para juzgar.
     *
     * @return array<string, int|float>
     */
    public static function metricasDetalle(\GdImage $imagen): array
    {
        $ancho = imagesx($imagen);
        $alto = imagesy($imagen);
        $escala = min(1.0, self::LADO_NATIVO / max(1, max($ancho, $alto)));
        $cw = min(self::LADO_RECORTE, (int) round($ancho * $escala));
        $ch = min(self::LADO_RECORTE, (int) round($alto * $escala));

        if ($cw < 16 || $ch < 16) {
            return [];
        }

        $sw = min($ancho, (int) round($cw / $escala));
        $sh = min($alto, (int) round($ch / $escala));
        $sx = intdiv($ancho - $sw, 2);
        $sy = intdiv($alto - $sh, 2);

        // Siempre a color verdadero (un PNG de 1 bit es de paleta y imagecolorat devolveria el indice).
        $recorte = imagecreatetruecolor($cw, $ch);

        if ($recorte === false) {
            return [];
        }

        if ($sw === $cw && $sh === $ch) {
            imagecopy($recorte, $imagen, 0, 0, $sx, $sy, $cw, $ch);
        } else {
            imagecopyresampled($recorte, $imagen, 0, 0, $sx, $sy, $cw, $ch, $sw, $sh);
        }

        $g = [];

        for ($y = 0; $y < $ch; ++$y) {
            for ($x = 0; $x < $cw; ++$x) {
                $c = imagecolorat($recorte, $x, $y);
                $g[$y * $cw + $x] = (int) (((($c >> 16) & 0xFF) * 299 + (($c >> 8) & 0xFF) * 587 + ($c & 0xFF) * 114) / 1000);
            }
        }

        imagedestroy($recorte);

        $suma = [1 => 0, 2 => 0, 4 => 0];
        $cuenta = [];

        foreach ([1, 2, 4] as $d) {
            $s = 0;

            // Horizontal: dentro de cada fila.
            for ($y = 0; $y < $ch; ++$y) {
                $base = $y * $cw;

                for ($x = 0, $fin = $cw - $d; $x < $fin; ++$x) {
                    $v = $g[$base + $x + $d] - $g[$base + $x];
                    $s += $v * $v;
                }
            }

            // Vertical: entre filas a distancia d.
            $salto = $d * $cw;

            for ($i = 0, $fin = ($ch - $d) * $cw; $i < $fin; ++$i) {
                $v = $g[$i + $salto] - $g[$i];
                $s += $v * $v;
            }

            $suma[$d] = $s;
            $cuenta[$d] = ($cw - $d) * $ch + $cw * ($ch - $d);
        }

        $e1 = $suma[1] / $cuenta[1];
        $salida = ['detalle_e1' => round($e1, 2)];

        if ($e1 <= 0.0) {
            return $salida;
        }

        // Bordes y su separacion. Un borde es un tramo de saltos fuertes contiguos; el hueco se mide del final
        // del borde anterior al inicio del siguiente. Filas primero, luego columnas.
        $intervalos = 0;
        $finos = 0;
        $perfilX = array_fill(0, $cw - 1, 0);
        $perfilY = array_fill(0, $ch - 1, 0);

        for ($y = 0; $y < $ch; ++$y) {
            $base = $y * $cw;
            $enBorde = false;
            $finAnterior = -100;
            $inicio = 0;

            for ($x = 0, $fin = $cw - 1; $x < $fin; ++$x) {
                $v = $g[$base + $x + 1] - $g[$base + $x];
                $perfilX[$x] += $v < 0 ? -$v : $v;

                if ($v >= self::BORDE_FUERTE || -$v >= self::BORDE_FUERTE) {
                    if (!$enBorde) {
                        $enBorde = true;
                        $inicio = $x;

                        if ($finAnterior >= 0) {
                            ++$intervalos;

                            if ($inicio - $finAnterior <= 2) {
                                ++$finos;
                            }
                        }
                    }
                } elseif ($enBorde) {
                    $enBorde = false;
                    $finAnterior = $x - 1;
                }
            }
        }

        $enBordeV = array_fill(0, $cw, false);
        $finAnteriorV = array_fill(0, $cw, -100);

        for ($y = 0, $finY = $ch - 1; $y < $finY; ++$y) {
            $base = $y * $cw;

            for ($x = 0; $x < $cw; ++$x) {
                $v = $g[$base + $cw + $x] - $g[$base + $x];
                $perfilY[$y] += $v < 0 ? -$v : $v;

                if ($v >= self::BORDE_FUERTE || -$v >= self::BORDE_FUERTE) {
                    if (!$enBordeV[$x]) {
                        $enBordeV[$x] = true;

                        if ($finAnteriorV[$x] >= 0) {
                            ++$intervalos;

                            if ($y - $finAnteriorV[$x] <= 2) {
                                ++$finos;
                            }
                        }
                    }
                } elseif ($enBordeV[$x]) {
                    $enBordeV[$x] = false;
                    $finAnteriorV[$x] = $y - 1;
                }
            }
        }

        $salida['detalle_r2'] = round(($suma[2] / $cuenta[2]) / $e1, 3);
        $salida['detalle_r4'] = round(($suma[4] / $cuenta[4]) / $e1, 3);
        $salida['detalle_bordes'] = $intervalos;
        $salida['detalle_pr'] = round(max(self::participacion($perfilX), self::participacion($perfilY)), 3);

        if ($intervalos > 0) {
            $salida['detalle_fino'] = round($finos / $intervalos, 3);
        }

        return $salida;
    }

    /**
     * Razon de participacion (suma^2 / (n * suma de cuadrados)) de un perfil de gradiente: 1 si el gradiente se reparte
     * parejo por todas las columnas (o filas), ~1/k si solo llega a una de cada k (la rejilla de una imagen en bloques).
     *
     * @param list<int> $perfil
     */
    private static function participacion(array $perfil): float
    {
        $suma = 0;
        $cuadrados = 0;

        foreach ($perfil as $v) {
            $suma += $v;
            $cuadrados += $v * $v;
        }

        return $cuadrados > 0 ? ($suma * $suma) / (count($perfil) * $cuadrados) : 0.0;
    }

    /**
     * Decide el nivel a partir de las metricas. Funcion pura (la misma logica que el JS).
     *
     * @param array<string, int|float> $m
     * @param array<string, int|float> $u
     * @return array{nivel: string, motivos: list<string>, metricas: array<string, int|float>}
     */
    public static function clasificar(array $m, array $u): array
    {
        $malos = [];
        $avisos = [];

        $lado = (float) ($m['lado_corto'] ?? 0);

        if ($lado > 0 && $lado < $u['lado_corto_malo']) {
            $malos[] = 'resolucion_baja';
        } elseif ($lado > 0 && $lado < $u['lado_corto_aviso']) {
            $avisos[] = 'resolucion_baja';
        }

        $brillo = (float) ($m['brillo'] ?? 128);
        $contraste = (float) ($m['contraste'] ?? 100);

        $p95 = (float) ($m['p95'] ?? 255);

        if ($p95 < $u['p95_malo']) {
            $malos[] = 'oscura';
        } elseif ($p95 < $u['p95_aviso']) {
            $avisos[] = 'oscura';
        }

        if ($brillo > $u['quemado_brillo_malo'] && $contraste < $u['quemado_contraste_malo']) {
            $malos[] = 'sobreexpuesta';
        } elseif ($brillo > $u['quemado_brillo_aviso'] && $contraste < $u['quemado_contraste_aviso']) {
            $avisos[] = 'sobreexpuesta';
        }

        // El contraste bajo no se suma al de una foto ya clasificada como oscura o quemada.
        if (!in_array('oscura', $malos, true) && !in_array('sobreexpuesta', $malos, true)) {
            if ($contraste < $u['contraste_malo']) {
                $malos[] = 'poco_contraste';
            } elseif ($contraste < $u['contraste_aviso'] && !in_array('sobreexpuesta', $avisos, true)) {
                $avisos[] = 'poco_contraste';
            }
        }

        $nitidez = (float) ($m['nitidez'] ?? 1000);

        if ($nitidez < $u['nitidez_malo']) {
            $malos[] = 'borrosa';
        } elseif ($nitidez < $u['nitidez_aviso']) {
            $avisos[] = 'borrosa';
        }

        $aspecto = (float) ($m['aspecto'] ?? 0.5);

        if ($aspecto > $u['aspecto_malo']) {
            $malos[] = 'apaisada';
        } elseif ($aspecto > $u['aspecto_aviso']) {
            $avisos[] = 'apaisada';
        }

        // Detalle fino: foto reescalada (ver los umbrales detalle_*). Sin las metricas (cliente viejo o recorte sin bordes) no juzga.
        if (isset($m['detalle_e1'], $m['detalle_r2'], $m['detalle_r4'])) {
            $e1 = (float) $m['detalle_e1'];
            $r2 = (float) $m['detalle_r2'];
            $r4 = (float) $m['detalle_r4'];

            if ($e1 >= $u['detalle_e1_min'] && $r2 >= $u['detalle_suave_r2']) {
                // Interpolacion suave.
                if (
                    $r4 >= $u['detalle_suave_r4_malo']
                    || (
                        isset($m['detalle_fino'], $m['detalle_bordes'], $m['detalle_pr'])
                        && $e1 >= $u['detalle_bloques_e1_min']
                        && (float) $m['detalle_bordes'] >= $u['detalle_bloques_bordes_min']
                        && (float) $m['detalle_fino'] <= $u['detalle_mixto_fino_malo']
                        && (float) $m['detalle_pr'] <= $u['detalle_mixto_pr_max']
                        && $r4 >= $u['detalle_mixto_r4_malo']
                    )
                ) {
                    $malos[] = 'ampliada';
                } else {
                    $avisos[] = 'ampliada';
                }
            } elseif (
                isset($m['detalle_fino'], $m['detalle_bordes'], $m['detalle_pr'])
                && (float) $m['detalle_pr'] <= $u['detalle_bloques_pr_max']
                && $e1 >= $u['detalle_bloques_e1_min']
                && (float) $m['detalle_bordes'] >= $u['detalle_bloques_bordes_min']
            ) {
                // Pixelado en bloques: sin ningun borde fino.
                $fino = (float) $m['detalle_fino'];

                if ($fino <= $u['detalle_bloques_fino_malo'] && $r4 >= $u['detalle_bloques_r4_malo']) {
                    $malos[] = 'ampliada';
                } elseif ($fino <= $u['detalle_bloques_fino_aviso'] && $r4 >= $u['detalle_bloques_r4_aviso']) {
                    $avisos[] = 'ampliada';
                }
            }
        }

        $nivel = $malos !== [] ? self::NIVEL_MALA : ($avisos !== [] ? self::NIVEL_AVISO : self::NIVEL_OK);

        return [
            'nivel' => $nivel,
            'motivos' => array_values(array_unique([...$malos, ...$avisos])),
            'metricas' => $m,
        ];
    }

    /** Texto legible de un motivo (para la alerta que lee el coordinador). */
    public static function textoMotivo(string $motivo): string
    {
        return [
            'resolucion_baja' => 'resolución insuficiente',
            'oscura' => 'muy oscura',
            'sobreexpuesta' => 'sobreexpuesta (quemada)',
            'poco_contraste' => 'poco contraste',
            'borrosa' => 'borrosa',
            'apaisada' => 'apaisada o acta incompleta',
            'ampliada' => 'muy poca resolución (parece ampliada o reenviada)',
        ][$motivo] ?? $motivo;
    }
}
