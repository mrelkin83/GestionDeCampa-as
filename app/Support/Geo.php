<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Utilidades geograficas.
 */
final class Geo
{
    /** Radio medio de la Tierra en metros (el mismo que usa la consulta SQL de puestos cercanos). */
    public const RADIO_TIERRA_M = 6371000;

    /**
     * Distancia en metros entre dos coordenadas, con la formula del
     * semiverseno (haversine). Es la misma que PuestoVotacionController
     * escribe en SQL para ordenar los puestos cercanos; aqui se calcula en
     * PHP para comparar la posicion de un testigo con la de su puesto.
     */
    public static function distanciaMetros(float $lat1, float $lng1, float $lat2, float $lng2): int
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return (int) round(self::RADIO_TIERRA_M * 2 * asin(min(1.0, sqrt($a))));
    }
}
