<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use DateTimeImmutable;
use OndeVai\Services\ReceiptCheckState;
use PHPUnit\Framework\TestCase;

/** When "Waiting for the receipt from Distill" is shown (US-35). */
final class ReceiptCheckStateTest extends TestCase
{
    private const LINK_EXPIRES = '2026-12-12T18:32:00+00:00';   // + 10 minutes = 18:42

    public function testANewSessionWaitsUntilTheLinkAndTheTenMinutesCouldHaveRunOut(): void
    {
        $this->assertTrue($this->waiting('accepted', null, null, '2026-12-12T18:41:59+00:00'));
        $this->assertFalse($this->waiting('accepted', null, null, '2026-12-12T18:42:00+00:00'));
    }

    public function testSentWaitsUntilTheReceiptIsCheckedWhateverTheTime(): void
    {
        $this->assertTrue($this->waiting('accepted', 'sent', null, '2026-12-13T09:00:00+00:00'));
    }

    public function testExpiredCancelledAndNotAcceptedDoNotWait(): void
    {
        foreach (['expired', 'cancelled', 'not_accepted'] as $result) {
            $this->assertFalse($this->waiting('accepted', $result, null, '2026-12-12T18:35:00+00:00'), $result);
        }
    }

    public function testOnlyAnAcceptedRequestWaits(): void
    {
        foreach (['bought', 'delivered', 'closed', 'cancelled', 'expired'] as $status) {
            $this->assertFalse($this->waiting($status, 'sent', 'in_progress', '2026-12-12T18:35:00+00:00'), $status);
        }
    }

    public function testTheLastLookupDecidesWithoutOrAgainstASession(): void
    {
        $now = new DateTimeImmutable('2026-12-12T18:35:00+00:00');
        $this->assertTrue(ReceiptCheckState::isWaiting('accepted', null, 'in_progress', $now), 'a session Distill knows about');
        $this->assertFalse(ReceiptCheckState::isWaiting('accepted', null, 'none', $now));
        $this->assertFalse($this->waiting('accepted', 'sent', 'expired', '2026-12-12T18:35:00+00:00'), 'Distill says it ran out');
    }

    private function waiting(string $status, ?string $lastResult, ?string $lookupStatus, string $now): bool
    {
        $session = ['last_result' => $lastResult, 'link_expires_at' => self::LINK_EXPIRES, 'session_minutes' => 10];

        return ReceiptCheckState::isWaiting($status, $session, $lookupStatus, new DateTimeImmutable($now));
    }
}
