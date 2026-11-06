<?php

declare(strict_types=1);

namespace OndeVai\Tests\External;

use OndeVai\Services\NominatimGeocoder;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\TestCase;

/**
 * Calls the REAL Nominatim service (OpenStreetMap) over the internet, so it is not part of the
 * normal run: it needs a network connection and Nominatim allows at most one request per second.
 * Run it by hand: vendor/bin/phpunit --group external
 */
#[Group('external')]
final class NominatimLiveTest extends TestCase
{
    // Continente Bom Dia Cufra, Avenida da Boavista 2528 (coordinates as in the seed's store list)
    private const EXPECTED_LATITUDE = 41.162302;
    private const EXPECTED_LONGITUDE = -8.653316;

    /** About 1 km: 0.01° latitude ≈ 1.1 km, 0.01° longitude ≈ 0.8 km in Porto. */
    private const TOLERANCE_DEGREES = 0.01;

    public function testAKnownPortoAddressIsFoundAtRoughlyTheRightPlace(): void
    {
        $coordinates = (new NominatimGeocoder())->locate('Avenida da Boavista 2528', '4100-119');

        $this->assertNotNull($coordinates, 'Nominatim found nothing (no internet, or the service is down?)');
        $this->assertEqualsWithDelta(self::EXPECTED_LATITUDE, $coordinates->latitude, self::TOLERANCE_DEGREES);
        $this->assertEqualsWithDelta(self::EXPECTED_LONGITUDE, $coordinates->longitude, self::TOLERANCE_DEGREES);
    }
}
