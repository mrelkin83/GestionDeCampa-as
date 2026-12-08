<?php

declare(strict_types=1);

/**
 * Convierte un banco de E-14 escaneados en una version "tipo celular" SINTETICA.
 *
 *   php scripts/degradar-banco-e14.php [--origen=tests/fixtures/e14-ciego] [--salida=tests/fixtures/e14-celular-sintetico]
 *                                      [--semilla=14] [--condicion=mezcla|buena|sombra|luz_baja|inclinado|desenfoque|flash|muy_oscura|muy_borrosa]
 *                                      [--limite=N] [--ancho=1500] [--alto=2000]
 *                                      [--cada=N] [--factores=2,3,4,6,10]
 *
 * A cada PNG le aplica (con GD, determinista segun la semilla): fondo de mesa alrededor,
 * rotacion leve, perspectiva (trapecio), sombra en gradiente, desenfoque, ruido de sensor y
 * JPEG calidad 70, y copia su .esperado.json con el mismo nombre para que
 * scripts/evaluar-e14.php --directorio=<salida> funcione directamente.
 *
 * Es solo una APROXIMACION hasta tener fotos reales de celular (ver
 * tests/fixtures/e14-celular/README.md): sirve para calibrar CalidadFotoActa y para
 * una primera medida de cuanto cae la lectura con una foto peor que el escaneo.
 * Las imagenes generadas no se versionan (.gitignore).
 *
 * Condiciones (con "mezcla", la predeterminada, se reparten en ciclo):
 *   buena       luz pareja, inclinacion de ~2 grados, desenfoque minimo
 *   sombra      sombra en gradiente que cubre ~40 % de la hoja
 *   luz_baja    poca luz: queda ~65 % del brillo, mas ruido
 *   inclinado   ~15 grados de rotacion y perspectiva marcada
 *   desenfoque  movimiento/enfoque fallido: desenfoque fuerte
 *   flash       reflejo del flash: una mancha quemada sobre la hoja
 *   muy_oscura  casi sin luz: queda ~10 % del brillo y mucho ruido (deberia salir 'mala')
 *   muy_borrosa desenfoque extremo, digitos ilegibles (deberia salir 'mala')
 *
 * Condicion aparte, solo con --condicion=ampliada (no entra en "mezcla"): imagen REESCALADA, la que hace un zoom
 * digital, una captura ampliada o un reenvio por mensajeria. Cada acta se reduce a 1/k y se vuelve a ampliar a su
 * tamano original (sin marco ni sombra: aisla la perdida de detalle), y se recomprime en JPEG de calidad 60-85
 * (segun la semilla). Por cada factor k de --factores (por defecto 2,3,4,6,10) genera dos fotos:
 *   ampliada_bloques_xK  ampliacion por vecino mas cercano (pixeles cuadrados visibles)
 *   ampliada_suave_xK    ampliacion bilineal o bicubica (alterna segun la semilla; borrosa, sin escalones)
 * Esperado de CalidadFotoActa: x2-x3 'aviso', >= x4 'mala' (x2 en bloques no se distingue de un escaneo nitido).
 * --cada=N toma 1 de cada N actas del origen (para repartir entre corporaciones); --limite cuenta actas.
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

if (!function_exists('imagecreatetruecolor')) {
    fwrite(STDERR, "Hace falta la extension GD.\n");
    exit(1);
}

$base = dirname(__DIR__);
$o = getopt('', ['origen::', 'salida::', 'semilla::', 'condicion::', 'limite::', 'ancho::', 'alto::', 'cada::', 'factores::']);
$origen = rtrim((string) ($o['origen'] ?? $base . '/tests/fixtures/e14-ciego'), '/\\');
$salida = rtrim((string) ($o['salida'] ?? $base . '/tests/fixtures/e14-celular-sintetico'), '/\\');
$semilla = (int) ($o['semilla'] ?? 14);
$pedida = (string) ($o['condicion'] ?? 'mezcla');
$limite = isset($o['limite']) ? max(1, (int) $o['limite']) : PHP_INT_MAX;
$anchoSalida = max(600, (int) ($o['ancho'] ?? 1500));
$altoSalida = max(800, (int) ($o['alto'] ?? 2000));

const CONDICIONES = ['buena', 'sombra', 'luz_baja', 'inclinado', 'desenfoque', 'flash', 'muy_oscura', 'muy_borrosa'];

$cada = max(1, (int) ($o['cada'] ?? 1));
$factores = array_values(array_filter(array_map('floatval', explode(',', (string) ($o['factores'] ?? '2,3,4,6,10'))), static fn (float $f): bool => $f > 1.0));

if ($pedida !== 'mezcla' && $pedida !== 'ampliada' && !in_array($pedida, CONDICIONES, true)) {
    fwrite(STDERR, 'Condicion desconocida: ' . $pedida . ' (usa mezcla, ampliada o ' . implode(', ', CONDICIONES) . ").\n");
    exit(1);
}

if (!is_dir($origen)) {
    fwrite(STDERR, "No existe el directorio de origen: {$origen}\n");
    exit(1);
}

if (!is_dir($salida) && !mkdir($salida, 0775, true) && !is_dir($salida)) {
    fwrite(STDERR, "No se pudo crear {$salida}\n");
    exit(1);
}

/** Aleatorio determinista en [0, 1) a partir de la semilla de la foto. */
function azar(): float
{
    return mt_rand() / (mt_getrandmax() + 1);
}

/** Fondo de mesa: madera/formica con vetas suaves. */
function fondoMesa(int $w, int $h): GdImage
{
    $f = imagecreatetruecolor($w, $h);
    imagefill($f, 0, 0, imagecolorallocate($f, 128, 98, 70));

    for ($y = 0; $y < $h; $y += 3) {
        $v = (int) (14 * sin($y / 37.0) + 8 * sin($y / 9.0 + azar()));
        imageline($f, 0, $y, $w, $y, imagecolorallocate($f, 128 + $v, 98 + $v, 70 + (int) ($v * 0.7)));
    }

    return $f;
}

/** Pega $doc con perspectiva de trapecio (la parte de arriba mas estrecha en $keystone) en $lienzo. */
function pegarConPerspectiva(GdImage $lienzo, GdImage $doc, int $x0, int $y0, float $keystone): void
{
    $dw = imagesx($doc);
    $dh = imagesy($doc);

    for ($y = 0; $y < $dh; ++$y) {
        $t = $y / max(1, $dh - 1);
        $escala = 1.0 - $keystone * (1.0 - $t);
        $w = max(1, (int) round($dw * $escala));
        $x = $x0 + (int) round(($dw - $w) / 2);
        imagecopyresampled($lienzo, $doc, $x, $y0 + $y, 0, $y, $w, 1, $dw, 1);
    }
}

/** Gradiente de sombra: oscurece desde un borde con alfa creciente. */
function sombraGradiente(GdImage $img, float $cobertura, float $oscuridad, bool $vertical): void
{
    imagealphablending($img, true);
    $w = imagesx($img);
    $h = imagesy($img);
    $largo = $vertical ? $h : $w;
    $inicio = (int) ($largo * (1.0 - $cobertura));

    for ($p = $inicio; $p < $largo; ++$p) {
        $a = (int) round(127 - 127 * $oscuridad * (($p - $inicio) / max(1, $largo - $inicio)));
        $c = imagecolorallocatealpha($img, 0, 0, 0, max(0, min(127, $a)));

        if ($vertical) {
            imageline($img, 0, $p, $w - 1, $p, $c);
        } else {
            imageline($img, $p, 0, $p, $h - 1, $c);
        }
    }
}

function ruido(GdImage $img, int $amplitud): void
{
    $w = imagesx($img);
    $h = imagesy($img);

    for ($y = 0; $y < $h; ++$y) {
        for ($x = 0; $x < $w; ++$x) {
            $r = mt_rand(-$amplitud, $amplitud);
            $c = imagecolorat($img, $x, $y);
            $R = max(0, min(255, (($c >> 16) & 0xFF) + $r));
            $G = max(0, min(255, (($c >> 8) & 0xFF) + $r));
            $B = max(0, min(255, ($c & 0xFF) + $r));
            imagesetpixel($img, $x, $y, ($R << 16) | ($G << 8) | $B);
        }
    }
}

/**
 * Desenfoque gaussiano barato: se aplica a media resolucion ($pasadas pasadas, cada una equivale a
 * ~2 a resolucion completa) y se vuelve a ampliar. Con 1 pasada es el desenfoque minimo de una camara normal.
 */
function desenfocar(GdImage $img, int $pasadas): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    $mitad = imagescale($img, intdiv($w, 2), intdiv($h, 2), IMG_BILINEAR_FIXED);

    if ($mitad === false) {
        return;
    }

    for ($i = 0; $i < $pasadas; ++$i) {
        imagefilter($mitad, IMG_FILTER_GAUSSIAN_BLUR);
    }

    imagecopyresampled($img, $mitad, 0, 0, 0, 0, $w, $h, imagesx($mitad), imagesy($mitad));
    imagedestroy($mitad);
}
/** Oscurece: $factor es la fraccion de brillo que se pierde (0.35 = queda el 65 %). */
function oscurecer(GdImage $img, float $factor): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    imagealphablending($img, true);
    imagefilledrectangle($img, 0, 0, $w, $h, imagecolorallocatealpha($img, 0, 0, 0, (int) round(127 * (1.0 - $factor))));
}

function manchaFlash(GdImage $img): void
{
    $w = imagesx($img);
    $h = imagesy($img);
    imagealphablending($img, true);
    $cx = (int) ($w * (0.35 + 0.3 * azar()));
    $cy = (int) ($h * (0.3 + 0.3 * azar()));

    for ($r = (int) ($w * 0.45); $r > 10; $r -= 8) {
        $a = (int) (127 - 110 * (1 - $r / ($w * 0.45)) ** 1.5);
        imagefilledellipse($img, $cx, $cy, $r * 2, $r * 2, imagecolorallocatealpha($img, 255, 255, 255, max(0, min(127, $a))));
    }
}

/**
 * Reduce $escaneo a 1/$k y lo vuelve a ampliar a su tamano. $bloques = vecino mas cercano; si no, bilineal o bicubico.
 * Devuelve una imagen de color verdadero.
 */
function reescalar(GdImage $escaneo, float $k, bool $bloques, bool $bicubico): GdImage
{
    $w = imagesx($escaneo);
    $h = imagesy($escaneo);
    $pw = max(4, (int) round($w / $k));
    $ph = max(4, (int) round($h / $k));
    $pequena = imagecreatetruecolor($pw, $ph);
    imagecopyresampled($pequena, $escaneo, 0, 0, 0, 0, $pw, $ph, $w, $h);

    if ($bloques) {
        $grande = imagecreatetruecolor($w, $h);
        imagecopyresized($grande, $pequena, 0, 0, 0, 0, $w, $h, $pw, $ph);
    } else {
        $grande = imagescale($pequena, $w, $h, $bicubico ? IMG_BICUBIC : IMG_BILINEAR_FIXED);

        if ($grande === false) {
            $grande = imagecreatetruecolor($w, $h);
            imagecopyresampled($grande, $pequena, 0, 0, 0, 0, $w, $h, $pw, $ph);
        }
    }

    imagedestroy($pequena);

    return $grande;
}

$fotos = glob($origen . '/*.png') ?: [];
sort($fotos);
$hechas = 0;
$porCondicion = [];
$inicio = microtime(true);

foreach ($fotos as $indice => $ruta) {
    if ($hechas >= $limite) {
        break;
    }

    if ($indice % $cada !== 0) {
        continue;
    }

    $nombre = pathinfo($ruta, PATHINFO_FILENAME);

    if ($pedida === 'ampliada') {
        mt_srand($semilla * 100003 + crc32($nombre));
        $original = @imagecreatefrompng($ruta);

        if ($original === false) {
            fwrite(STDERR, "No se pudo leer {$nombre}.png
");
            continue;
        }

        $bicubico = azar() < 0.5;
        $esperado = $origen . '/' . $nombre . '.esperado.json';

        foreach ($factores as $k) {
            foreach ([true, false] as $bloques) {
                $calidadJpeg = mt_rand(60, 85);
                $imagen = reescalar($original, $k, $bloques, $bicubico);
                $etiqueta = 'ampliada_' . ($bloques ? 'bloques' : 'suave') . '_x' . rtrim(rtrim(number_format($k, 1, '.', ''), '0'), '.');
                imagejpeg($imagen, $salida . '/' . $nombre . '__sintetico__' . $etiqueta . '.jpg', $calidadJpeg);
                imagedestroy($imagen);

                if (is_file($esperado)) {
                    copy($esperado, $salida . '/' . $nombre . '__sintetico__' . $etiqueta . '.esperado.json');
                }

                $porCondicion[$etiqueta] = ($porCondicion[$etiqueta] ?? 0) + 1;
            }
        }

        imagedestroy($original);
        ++$hechas;
        continue;
    }

    $condicion = $pedida === 'mezcla' ? CONDICIONES[$indice % count(CONDICIONES)] : $pedida;
    mt_srand($semilla * 100003 + crc32($nombre));

    $escaneo = @imagecreatefrompng($ruta);

    if ($escaneo === false) {
        fwrite(STDERR, "No se pudo leer {$nombre}.png\n");
        continue;
    }

    // Parametros de la condicion.
    $grados = (azar() - 0.5) * 4.0;       // +-2
    $keystone = 0.03 + 0.03 * azar();
    $difuminado = 1; // pasadas de desenfoque a media resolucion (1 = minimo)
    $ruidoAmp = 5;
    $sombra = 0.0;
    $luz = 0.0;
    $flash = false;

    switch ($condicion) {
        case 'sombra':
            $sombra = 0.4;
            break;
        case 'luz_baja':
            $luz = 0.35;
            $ruidoAmp = 12;
            break;
        case 'inclinado':
            $grados = (azar() < 0.5 ? -1 : 1) * (13 + 4 * azar());
            $keystone = 0.10 + 0.04 * azar();
            break;
        case 'desenfoque':
            $difuminado = 6;
            break;
        case 'muy_borrosa':
            $difuminado = 30;
            break;
        case 'muy_oscura':
            $luz = 0.9;
            $ruidoAmp = 14;
            break;
        case 'flash':
            $flash = true;
            break;
    }

    // El documento ocupa ~92 % del alto del encuadre, centrado.
    $sw = imagesx($escaneo);
    $sh = imagesy($escaneo);
    $dh = (int) ($altoSalida * 0.92);
    $dw = (int) round($sw * ($dh / $sh));
    $doc = imagecreatetruecolor($dw, $dh);
    imagecopyresampled($doc, $escaneo, 0, 0, 0, 0, $dw, $dh, $sw, $sh);
    imagedestroy($escaneo);

    // Perspectiva sobre un lienzo del tamano del documento con fondo de mesa, luego rotacion.
    $papel = fondoMesa($dw + 120, $dh + 120);
    pegarConPerspectiva($papel, $doc, 60, 60, $keystone);
    imagedestroy($doc);

    $girada = imagerotate($papel, $grados, imagecolorallocate($papel, 118, 90, 64));
    imagedestroy($papel);

    // Encuadre final: la hoja girada centrada sobre mesa.
    $lienzo = fondoMesa($anchoSalida, $altoSalida);
    $gw = imagesx($girada);
    $gh = imagesy($girada);
    $escala = min($anchoSalida / $gw, $altoSalida / $gh) * 1.0;
    $nw = (int) round($gw * $escala);
    $nh = (int) round($gh * $escala);
    imagecopyresampled($lienzo, $girada, (int) (($anchoSalida - $nw) / 2), (int) (($altoSalida - $nh) / 2), 0, 0, $nw, $nh, $gw, $gh);
    imagedestroy($girada);

    if ($sombra > 0) {
        sombraGradiente($lienzo, $sombra + 0.25, 0.75, azar() < 0.5);
    }

    if ($luz > 0) {
        oscurecer($lienzo, $luz);
    }

    if ($flash) {
        manchaFlash($lienzo);
    }

    desenfocar($lienzo, $difuminado);
    ruido($lienzo, $ruidoAmp);

    $nombreSalida = $nombre . '__sintetico__' . $condicion;
    imagejpeg($lienzo, $salida . '/' . $nombreSalida . '.jpg', 70);
    imagedestroy($lienzo);

    $esperado = $origen . '/' . $nombre . '.esperado.json';

    if (is_file($esperado)) {
        copy($esperado, $salida . '/' . $nombreSalida . '.esperado.json');
    }

    $porCondicion[$condicion] = ($porCondicion[$condicion] ?? 0) + 1;
    ++$hechas;
}

fwrite(STDOUT, sprintf(
    "Generadas %d fotos sinteticas%s en %s (semilla %d, %.1f s).\n",
    $pedida === 'ampliada' ? array_sum($porCondicion) : $hechas,
    $pedida === 'ampliada' ? " de {$hechas} actas" : '',
    $salida,
    $semilla,
    microtime(true) - $inicio
));
ksort($porCondicion);

foreach ($porCondicion as $c => $n) {
    fwrite(STDOUT, sprintf("  %-11s %d\n", $c, $n));
}
