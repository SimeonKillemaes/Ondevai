<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Straight-line distance between two points on the earth (haversine formula).
 * Answers the helper's question "how far out of my way is this delivery?".
 */
final class Distance
{
    private const EARTH_RADIUS_KM = 6371.0;

    public static function km(Coordinates $from, Coordinates $to): float
    {
        $lat1 = deg2rad($from->latitude);
        $lat2 = deg2rad($to->latitude);
        $dLat = $lat2 - $lat1;
        $dLon = deg2rad($to->longitude - $from->longitude);

        $a = sin($dLat / 2) ** 2 + cos($lat1) * cos($lat2) * sin($dLon / 2) ** 2;

        return 2 * self::EARTH_RADIUS_KM * asin(min(1.0, sqrt($a)));
    }

    /** "1.2 km", rounded to 0.1 km as shown on the cards. */
    public static function label(float $km): string
    {
        return number_format(round($km, 1), 1, '.', '') . ' km';
    }
}
