<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\NominatimGeocoder;
use PHPUnit\Framework\TestCase;

/** Only the reading of Nominatim's answer; no network calls in automated tests. */
final class NominatimGeocoderTest extends TestCase
{
    public function testReadsCoordinatesOfFirstResult(): void
    {
        $body = '[{"lat":"41.1824540","lon":"-8.6580030","display_name":"Continente"},{"lat":"1","lon":"2"}]';

        $coordinates = NominatimGeocoder::parseResponse($body);

        $this->assertNotNull($coordinates);
        $this->assertEqualsWithDelta(41.182454, $coordinates->latitude, 0.000001);
        $this->assertEqualsWithDelta(-8.658003, $coordinates->longitude, 0.000001);
    }

    public function testNoResultsMeansNotFound(): void
    {
        $this->assertNull(NominatimGeocoder::parseResponse('[]'));
    }

    public function testBrokenJsonMeansNotFound(): void
    {
        $this->assertNull(NominatimGeocoder::parseResponse('<html>Service unavailable</html>'));
    }

    public function testResultWithoutNumericCoordinatesMeansNotFound(): void
    {
        $this->assertNull(NominatimGeocoder::parseResponse('[{"lat":"abc","lon":null}]'));
    }
}
