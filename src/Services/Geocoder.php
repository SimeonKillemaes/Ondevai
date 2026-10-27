<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Turns an address into coordinates. NominatimGeocoder is used in the app,
 * FakeGeocoder in tests (no network calls).
 */
interface Geocoder
{
    /** Null when the address is not found or the service is not available. */
    public function locate(string $street, string $postcode): ?Coordinates;
}
