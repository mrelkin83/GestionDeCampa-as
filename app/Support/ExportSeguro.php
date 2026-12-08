<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Neutraliza la inyeccion de formulas (CSV injection) en exportaciones.
 *
 * Excel y LibreOffice ejecutan como formula una celda de texto que empiece por
 * = + - @ (o tabulador / retorno de carro). Un dato escrito por un tercero
 * (nombre de votante, observacion de un testigo) podria exfiltrar datos o
 * lanzar comandos al abrir el archivo. Se antepone un apostrofo, que la hoja
 * de calculo oculta y que impide la evaluacion. Las cifras puras
 * ("-5", "+573001234567", "1.234,5") no se tocan.
 */
final class ExportSeguro
{
    public static function texto(mixed $valor): string
    {
        $texto = is_scalar($valor) ? (string) $valor : '';

        if ($texto === '' || !self::empiezaComoFormula($texto)) {
            return $texto;
        }

        if (preg_match('/^[+-]?\d+(?:[.,]\d+)*$/', $texto) === 1) {
            return $texto;
        }

        return "'" . $texto;
    }

    public static function empiezaComoFormula(string $texto): bool
    {
        return $texto !== '' && in_array($texto[0], ['=', '+', '-', '@', "\t", "\r"], true);
    }

    /**
     * @param array<int|string, mixed> $fila
     * @return list<string>
     */
    public static function fila(array $fila): array
    {
        return array_map(static fn (mixed $v): string => self::texto($v), array_values($fila));
    }
}
