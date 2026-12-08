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
        ][$motivo] ?? $motivo;
    }
}
