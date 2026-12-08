<?php

declare(strict_types=1);

namespace App\Services\Logistica;

/** Formatos de presentacion de las pantallas de costos y recursos (pesos colombianos, fechas, estados). */
final class Formato
{
    /** 1234567.5 -> "$ 1.234.568" (sin decimales: los pesos no se muestran con centavos). */
    public static function dinero(float|int|string|null $valor): string
    {
        return '$ ' . number_format((float) $valor, 0, ',', '.');
    }

    /** Numero con separador de miles y hasta 2 decimales: 12.5 -> "12,5". */
    public static function numero(float|int|string|null $valor, int $decimales = 2): string
    {
        $texto = number_format((float) $valor, $decimales, ',', '.');

        return $decimales > 0 && str_contains($texto, ',') ? rtrim(rtrim($texto, '0'), ',') : $texto;
    }

    /** Fecha corta: 2026-12-08 -> 08/12/2026. */
    public static function fecha(?string $fecha): string
    {
        if ($fecha === null || $fecha === '') {
            return '—';
        }

        $f = substr($fecha, 0, 10);

        return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $f, $m) === 1 ? "{$m[3]}/{$m[2]}/{$m[1]}" : $fecha;
    }

    /** Variante de insignia para el estado de un costo (registrada, aprobada, rechazada, reembolsada). */
    public static function varianteCosto(string $estado): string
    {
        return match ($estado) {
            'registrada' => 'aviso',
            'aprobada' => 'info',
            'reembolsada' => 'exito',
            'rechazada' => 'error',
            default => 'neutro',
        };
    }

    public static function etiquetaCosto(string $estado): string
    {
        return match ($estado) {
            'registrada' => 'Por aprobar',
            'aprobada' => 'Aprobada',
            'reembolsada' => 'Pagada',
            'rechazada' => 'Rechazada',
            default => ucfirst($estado),
        };
    }

    /** Variante de insignia para el estado de un recurso. */
    public static function varianteRecurso(string $estado): string
    {
        return match ($estado) {
            'disponible', 'devuelto' => 'exito',
            'prestado', 'asignado' => 'info',
            'no_devuelto', 'perdido' => 'error',
            'danado' => 'aviso',
            default => 'neutro',
        };
    }

    public static function etiquetaRecurso(string $estado): string
    {
        return match ($estado) {
            'no_devuelto' => 'No devuelto',
            'danado' => 'Danado',
            default => ucfirst($estado),
        };
    }

    /** Nombre legible de un valor de lista: "power_bank" -> "Power bank". */
    public static function legible(string $valor): string
    {
        return ucfirst(str_replace('_', ' ', $valor));
    }
}
