<?php

namespace App\Support;

/**
 * Perhitungan jarak di permukaan bumi (PBI-38).
 */
final class Geo
{
    private const EARTH_RADIUS_M = 6_371_000;

    /** Jarak dua titik dalam meter (rumus haversine). */
    public static function distanceMeters(float $lat1, float $lng1, float $lat2, float $lng2): float
    {
        $dLat = deg2rad($lat2 - $lat1);
        $dLng = deg2rad($lng2 - $lng1);

        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($lat1)) * cos(deg2rad($lat2)) * sin($dLng / 2) ** 2;

        return 2 * self::EARTH_RADIUS_M * asin(min(1, sqrt($a)));
    }

    /** "350 m" atau "3,2 km". */
    public static function formatDistance(float $meters): string
    {
        $meters = round($meters);

        return $meters < 1000
            ? number_format($meters, 0, ',', '.').' m'
            : number_format($meters / 1000, 1, ',', '.').' km';
    }
}
