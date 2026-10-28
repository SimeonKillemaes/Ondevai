<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\ClosingRules;
use PHPUnit\Framework\TestCase;

/** The order of the two confirmations (rest of US-16): requester first, then helper. */
final class ClosingRulesTest extends TestCase
{
    private function state(array $overrides = []): array
    {
        return $overrides + ['status' => 'delivered', 'requester_confirmed_at' => null, 'helper_confirmed_at' => null];
    }

    // --- requester: "I have paid and received my groceries" ---

    public function testRequesterCanConfirmAfterDelivery(): void
    {
        $this->assertNull(ClosingRules::requesterCannotConfirm($this->state()));
    }

    public function testRequesterCannotConfirmBeforeDelivery(): void
    {
        foreach (['open', 'accepted', 'bought'] as $status) {
            $this->assertNotNull(ClosingRules::requesterCannotConfirm($this->state(['status' => $status])), $status);
        }
    }

    public function testRequesterCanConfirmOnlyOnce(): void
    {
        $this->assertSame('You have already confirmed.', ClosingRules::requesterCannotConfirm($this->state(['requester_confirmed_at' => '2026-10-28 10:00'])));
    }

    // --- helper: "Payment received" ---

    public function testHelperCanConfirmAfterTheRequester(): void
    {
        $this->assertNull(ClosingRules::helperCannotConfirm($this->state(['requester_confirmed_at' => '2026-10-28 10:00'])));
    }

    public function testHelperMustWaitForTheRequester(): void
    {
        $this->assertStringContainsString('Wait until the requester', ClosingRules::helperCannotConfirm($this->state()));
    }

    public function testHelperCannotConfirmBeforeDelivery(): void
    {
        $this->assertNotNull(ClosingRules::helperCannotConfirm($this->state(['status' => 'bought', 'requester_confirmed_at' => null])));
    }

    public function testHelperCanConfirmOnlyOnce(): void
    {
        $closed = $this->state(['status' => 'closed', 'requester_confirmed_at' => '2026-10-28 10:00', 'helper_confirmed_at' => '2026-10-28 11:00']);

        $this->assertSame('This request is already closed.', ClosingRules::helperCannotConfirm($closed));
    }
}
