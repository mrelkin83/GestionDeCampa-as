<?php

declare(strict_types=1);

namespace App\Services\Logistica;

use App\Core\Dates;
use DateTimeImmutable;

/**
 * Utilidades comunes de la logistica: normalizacion de placas y avisos de vencimiento
 * (SOAT, tecnicomecanica, licencia). Los avisos NO bloquean: el sistema avisa y la
 * direccion decide, salvo la advertencia fuerte al asignar un documento vencido el dia de la ruta.
 */
final class LogisticaSupport
{
    /** Dias de antelacion con los que se avisa que algo esta por vencer. */
    public const DIAS_AVISO = 30;

    /** Placa en mayusculas, sin espacios, guiones ni puntos. */
    public static function normalizarPlaca(string $placa): string
    {
        return strtoupper((string) preg_replace('/[\s\-\.]+/u', '', trim($placa)));
    }

    /**
     * 'vencido' si la fecha ya paso respecto de la referencia, 'por_vencer' si vence dentro de
     * DIAS_AVISO dias, null en otro caso (o si no hay fecha).
     */
    public static function estadoVencimiento(?string $fecha, ?string $referencia = null): ?string
    {
        if ($fecha === null || $fecha === '') {
            return null;
        }

        $ref = $referencia ?? Dates::today();

        if ($fecha < $ref) {
            return 'vencido';
        }

        $limite = (new DateTimeImmutable($ref))->modify('+' . self::DIAS_AVISO . ' days')->format('Y-m-d');

        return $fecha <= $limite ? 'por_vencer' : null;
    }

    /**
     * Avisos de documentos de un vehiculo o conductor.
     *
     * @param array<string, string|null> $documentos etiqueta => fecha de vencimiento
     * @return list<array{documento: string, estado: string, fecha: string, texto: string}>
     */
    public static function avisos(array $documentos, ?string $referencia = null): array
    {
        $avisos = [];

        foreach ($documentos as $etiqueta => $fecha) {
            $estado = self::estadoVencimiento($fecha, $referencia);

            if ($estado === null || $fecha === null) {
                continue;
            }

            $avisos[] = [
                'documento' => $etiqueta,
                'estado' => $estado,
                'fecha' => $fecha,
                'texto' => $estado === 'vencido'
                    ? "{$etiqueta} vencido el {$fecha}"
                    : "{$etiqueta} vence el {$fecha}",
            ];
        }

        return $avisos;
    }

    /** Normaliza '' a null y recorta textos. */
    public static function limpiar(mixed $valor): mixed
    {
        if (is_string($valor)) {
            $valor = trim($valor);

            return $valor === '' ? null : $valor;
        }

        return $valor;
    }

    /** Reglas para fechas Y-m-d y horas HH:MM[:SS] (el validador general acepta formatos laxos). */
    public const REGLA_FECHA = 'regex:/^\d{4}-\d{2}-\d{2}$/';

    public const REGLA_HORA = 'regex:/^\d{2}:\d{2}(:\d{2})?$/';

    /** HH:MM -> HH:MM:SS para comparar horas como texto. */
    public static function hora(string $hora): string
    {
        return strlen($hora) === 5 ? $hora . ':00' : $hora;
    }
}
