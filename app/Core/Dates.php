<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Utilidades de fecha y hora en la zona horaria de la aplicacion
 * (America/Bogota). Centralizar esto evita el error clasico de guardar en
 * UTC y mostrar en local -los reportes electorales se cortan por dia.
 */
final class Dates
{
    public static function timezone(): DateTimeZone
    {
        return new DateTimeZone((string) Config::get('app.timezone', 'America/Bogota'));
    }

    public static function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', self::timezone());
    }

    /** Fecha y hora actual en el formato que espera MySQL. */
    public static function nowString(): string
    {
        return self::now()->format('Y-m-d H:i:s');
    }

    public static function today(): string
    {
        return self::now()->format('Y-m-d');
    }

    public static function parse(string $value): ?DateTimeImmutable
    {
        if (trim($value) === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value, self::timezone());
        } catch (\Exception) {
            return null;
        }
    }

    public static function toSql(\DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    public static function addHours(int $hours): DateTimeImmutable
    {
        return self::now()->modify("+{$hours} hours");
    }

    public static function subDays(int $days): DateTimeImmutable
    {
        return self::now()->modify("-{$days} days");
    }

    /** Formato ISO 8601, el que consume el frontend. */
    public static function iso(?\DateTimeInterface $date): ?string
    {
        return $date?->format(DATE_ATOM);
    }
}
