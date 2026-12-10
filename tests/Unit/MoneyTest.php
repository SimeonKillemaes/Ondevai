<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use InvalidArgumentException;
use OndeVai\Services\Money;
use PHPUnit\Framework\TestCase;

final class MoneyTest extends TestCase
{
    public function testEurosFromTheDatabaseBecomeExactCents(): void
    {
        $this->assertSame(507, Money::toCents('5.07'));   // (int) (5.07 * 100) would give 506
        $this->assertSame(1999, Money::toCents('19.99'));
        $this->assertSame(2350, Money::toCents('23.5'));
        $this->assertSame(1200, Money::toCents('12'));
        $this->assertSame(1, Money::toCents('0.01'));
        $this->assertSame(999999, Money::toCents('9999.99'));
    }

    public function testCentsBecomeEurosForTheDatabase(): void
    {
        $this->assertSame('5.07', Money::fromCents(507));
        $this->assertSame('12.00', Money::fromCents(1200));
        $this->assertSame('0.09', Money::fromCents(9));
        $this->assertSame('0.00', Money::fromCents(0));
        foreach ([1, 99, 507, 1999, 99999999] as $cents) {
            $this->assertSame($cents, Money::toCents(Money::fromCents($cents)), 'there and back');
        }
        $this->expectException(InvalidArgumentException::class);
        Money::fromCents(-1);
    }

    public function testNoAmountStaysNull(): void
    {
        $this->assertNull(Money::toCentsOrNull(null));
        $this->assertSame(178, Money::toCentsOrNull('1.78'));
    }

    public function testAnythingElseIsRefused(): void
    {
        foreach (['', '1,78', '1.789', '-1.00', 'abc', "1.78\n"] as $value) {
            try {
                Money::toCents($value);
                $this->fail("Accepted '$value'");
            } catch (InvalidArgumentException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
