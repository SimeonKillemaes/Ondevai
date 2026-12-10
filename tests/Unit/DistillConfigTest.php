<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\DistillConfig;
use PHPUnit\Framework\TestCase;

/** Which Distill client is used, and OndeVai's own address for the returnUrl. */
final class DistillConfigTest extends TestCase
{
    private const VARIABLES = ['APP_ENV', 'DISTILL_CLIENT', 'DISTILL_BASE_URL', 'DISTILL_PARTNER_KEY', 'APP_BASE_URL'];

    /** @var array<string, string|false> */
    private array $saved = [];

    protected function setUp(): void
    {
        foreach (self::VARIABLES as $name) {
            $this->saved[$name] = getenv($name);
            putenv($name);
        }
    }

    protected function tearDown(): void
    {
        foreach ($this->saved as $name => $value) {
            putenv($value === false ? $name : "$name=$value");
        }
    }

    public function testTheFakeIsUsedOnlyWhenAskedAndNeverInProduction(): void
    {
        putenv('APP_ENV=local');
        $this->assertFalse(DistillConfig::isFakeMode());

        putenv('DISTILL_CLIENT=fake');
        $this->assertTrue(DistillConfig::isFakeMode());

        putenv('APP_ENV=production');
        $this->assertFalse(DistillConfig::isFakeMode(), 'never in production, whatever DISTILL_CLIENT says');
    }

    public function testTheRealClientNeedsAnAddressAndAKeyAndIsNeverUsedInTests(): void
    {
        putenv('APP_ENV=production');
        putenv('DISTILL_BASE_URL=https://distill.test/api/v1');
        $this->assertFalse(DistillConfig::hasRealClient(), 'no key');

        putenv('DISTILL_PARTNER_KEY=placeholder');
        $this->assertTrue(DistillConfig::hasRealClient());

        putenv('APP_ENV=test');
        $this->assertFalse(DistillConfig::hasRealClient(), 'the automated tests never call the real Distill');
    }

    public function testTheReturnAddressComesFromTheSettingsNeverFromTheVisitor(): void
    {
        putenv('APP_ENV=production');
        $this->assertSame('https://ondevai.onrender.com', DistillConfig::appBaseUrl());

        putenv('APP_ENV=local');
        $this->assertSame('http://localhost:8000', DistillConfig::appBaseUrl());

        putenv('APP_BASE_URL=https://ondevai.onrender.com/');
        $this->assertSame('https://ondevai.onrender.com', DistillConfig::appBaseUrl());
    }

    public function testInFakeModeTheLinkMayPointToOurOwnFakePage(): void
    {
        putenv('APP_ENV=local');
        $this->assertSame(DistillConfig::origin(), DistillConfig::guestOrigin());

        putenv('DISTILL_CLIENT=fake');
        $this->assertSame('http://localhost:8000', DistillConfig::guestOrigin());
    }
}
