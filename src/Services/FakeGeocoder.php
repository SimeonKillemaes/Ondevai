<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Geocoder for tests: no network. Every address is found at a fixed point in
 * Matosinhos, except a street containing "unknown", which is not found.
 */
final class FakeGeocoder implements Geocoder
{
    public const LATITUDE = 41.184100;
    public const LONGITUDE = -8.690300;

    /** Number of lookups, so tests can check when geocoding happens. */
    public int $calls = 0;

    public function locate(string $street, string $postcode): ?Coordinates
    {
        $this->calls++;

        if (stripos($street, 'unknown') !== false) {
            return null;
        }

        return new Coordinates(self::LATITUDE, self::LONGITUDE);
    }
}
