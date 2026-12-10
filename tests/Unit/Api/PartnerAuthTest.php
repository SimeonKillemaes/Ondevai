<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit\Api;

use OndeVai\Api\ApiError;
use OndeVai\Api\ApiException;
use OndeVai\Api\PartnerAuth;
use PHPUnit\Framework\TestCase;

final class PartnerAuthTest extends TestCase
{
    // Made-up values for the test only; real keys live in environment variables
    private const NEW_KEY = 'test-key-new-7f3a9c';
    private const OLD_KEY = 'test-key-old-2b8d1e';

    public function testTheCurrentKeyIsAcceptedAndGivesItsLabel(): void
    {
        $auth = new PartnerAuth(self::NEW_KEY);

        $this->assertSame('distill', $auth->check('Bearer ' . self::NEW_KEY));
    }

    public function testNoAuthorizationHeaderIsInvalidKey(): void
    {
        $this->assertInvalidKey(new PartnerAuth(self::NEW_KEY), null);
    }

    public function testAWrongKeyIsInvalidKey(): void
    {
        $this->assertInvalidKey(new PartnerAuth(self::NEW_KEY), 'Bearer ' . self::NEW_KEY . 'x');
    }

    public function testTheKeyMustBeSentAsBearer(): void
    {
        $this->assertInvalidKey(new PartnerAuth(self::NEW_KEY), 'Basic ' . self::NEW_KEY);
        $this->assertInvalidKey(new PartnerAuth(self::NEW_KEY), self::NEW_KEY);
    }

    public function testDuringAnOverlapBothTheOldAndTheNewKeyWork(): void
    {
        $auth = new PartnerAuth(self::NEW_KEY, self::OLD_KEY);

        $this->assertSame('distill', $auth->check('Bearer ' . self::NEW_KEY));
        $this->assertSame('distill-previous', $auth->check('Bearer ' . self::OLD_KEY));
    }

    public function testAfterTheOverlapTheOldKeyIsRefused(): void
    {
        $this->assertInvalidKey(new PartnerAuth(self::NEW_KEY, null), 'Bearer ' . self::OLD_KEY);
        $this->assertInvalidKey(new PartnerAuth(self::NEW_KEY, ''), 'Bearer ' . self::OLD_KEY);
    }

    public function testWithoutAConfiguredKeyNothingIsAccepted(): void
    {
        $this->assertInvalidKey(new PartnerAuth(null), 'Bearer anything');
        $this->assertInvalidKey(new PartnerAuth(''), 'Bearer ');
        $this->assertInvalidKey(new PartnerAuth('  ', '  '), 'Bearer   ');
    }

    private function assertInvalidKey(PartnerAuth $auth, ?string $header): void
    {
        try {
            $auth->check($header);
            $this->fail('Expected invalid_key for header: ' . var_export($header, true));
        } catch (ApiException $exception) {
            $this->assertSame(ApiError::InvalidKey, $exception->error);
            $this->assertStringNotContainsString(self::NEW_KEY, $exception->getMessage());
        }
    }
}
