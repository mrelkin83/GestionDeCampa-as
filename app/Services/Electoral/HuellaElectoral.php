<?php

declare(strict_types=1);

namespace App\Services\Electoral;

/**
 * Auditabilidad: version del motor, canonizacion y hashes SHA-256. Misma entrada + misma version de
 * reglas => mismo hash de resultado.
 */
final class HuellaElectoral
{
    public const VERSION_MOTOR = 'MOTOR-ELECTORAL-1.1.0';

    /** JSON canonico: claves de objetos ordenadas recursivamente; el orden de las listas se conserva. */
    public static function canonizar(mixed $dato): string
    {
        return (string) json_encode(self::ordenar($dato), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    public static function hash(mixed $dato): string
    {
        return hash('sha256', self::canonizar($dato));
    }

    /**
     * @param array<string, mixed> $resultado resultado SIN el bloque auditoria
     * @param array<string, mixed> $entrada
     * @param list<string> $clavesReglas
     *
     * @return array<string, mixed>
     */
    public static function bloque(ReglasElectorales $reglas, array $entrada, array $resultado, array $clavesReglas): array
    {
        $aud = [
            'version_motor' => self::VERSION_MOTOR,
            'version_reglas' => $reglas->version(),
            'fecha_vigencia_reglas' => $reglas->fechaVigencia(),
            'reglas_aplicadas' => $reglas->aplicadas($clavesReglas),
            'hash_entrada' => self::hash($entrada),
        ];
        $resultado['auditoria'] = $aud;
        $aud['hash_resultado'] = self::hash($resultado);

        return $aud;
    }

    private static function ordenar(mixed $d): mixed
    {
        if (!is_array($d)) {
            return $d;
        }
        $d = array_map(self::ordenar(...), $d);
        if (!array_is_list($d)) {
            ksort($d, SORT_STRING);
        }

        return $d;
    }
}
