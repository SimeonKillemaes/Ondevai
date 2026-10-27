<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\Coordinates;
use OndeVai\Services\Distance;
use PHPUnit\Framework\TestCase;

final class DistanceTest extends TestCase
{
    public function testSamePointIsZero(): void
    {
        $point = new Coordinates(41.182454, -8.658003);

        $this->assertSame(0.0, Distance::km($point, $point));
    }

    public function testOneDegreeOfLatitudeIsAbout111Km(): void
    {
        $km = Distance::km(new Coordinates(41.0, -8.6), new Coordinates(42.0, -8.6));

        $this->assertEqualsWithDelta(111.19, $km, 0.05);
    }

    public function testContinenteMatosinhosToRuaBritoCapelo(): void
    {
        // Store and Fernanda's street in the seed data: about 2.7 km
        $km = Distance::km(new Coordinates(41.182454, -8.658003), new Coordinates(41.184100, -8.690300));

        $this->assertEqualsWithDelta(2.71, $km, 0.02);
    }

    public function testDistanceIsTheSameInBothDirections(): void
    {
        $a = new Coordinates(41.182454, -8.658003);
        $b = new Coordinates(41.149200, -8.674800);

        $this->assertEqualsWithDelta(Distance::km($a, $b), Distance::km($b, $a), 0.000001);
    }

    public function testLabelIsRoundedTo0Point1Km(): void
    {
        $this->assertSame('1.2 km', Distance::label(1.24));
        $this->assertSame('1.3 km', Distance::label(1.25));
        $this->assertSame('0.0 km', Distance::label(0.0));
    }
}
