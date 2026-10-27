<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Core\Csrf;
use PHPUnit\Framework\TestCase;

final class CsrfTest extends TestCase
{
    protected function setUp(): void
    {
        $_SESSION = [];
    }

    public function testTokenFromTheSessionIsAccepted(): void
    {
        $token = Csrf::token();

        $this->assertTrue(Csrf::isValid($token));
    }

    public function testTokenStaysTheSameWithinASession(): void
    {
        $this->assertSame(Csrf::token(), Csrf::token());
    }

    public function testWrongTokenIsRejected(): void
    {
        Csrf::token();

        $this->assertFalse(Csrf::isValid('not-the-token'));
    }

    public function testMissingTokenIsRejected(): void
    {
        Csrf::token();

        $this->assertFalse(Csrf::isValid(''));
    }

    public function testNothingIsAcceptedBeforeATokenWasMade(): void
    {
        $this->assertFalse(Csrf::isValid(''));
    }

    public function testOldTokenIsRejectedAfterRegenerate(): void
    {
        $old = Csrf::token();
        Csrf::regenerate();

        $this->assertFalse(Csrf::isValid($old));
        $this->assertNotSame($old, Csrf::token());
    }

    public function testFieldContainsTheEscapedToken(): void
    {
        $this->assertStringContainsString('name="_csrf" value="' . Csrf::token() . '"', Csrf::field());
    }
}
