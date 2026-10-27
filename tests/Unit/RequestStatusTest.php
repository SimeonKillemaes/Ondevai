<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use DateTimeImmutable;
use OndeVai\Services\RequestStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestStatusTest extends TestCase
{
    // --- expiry (US-06) ---

    public function testOpenRequestPastItsDeadlineIsOverdue(): void
    {
        $this->assertTrue(RequestStatus::isOverdue(
            'open',
            new DateTimeImmutable('2026-10-27 11:59'),
            new DateTimeImmutable('2026-10-27 12:00')
        ));
    }

    public function testOpenRequestAtExactlyItsDeadlineIsNotYetOverdue(): void
    {
        $this->assertFalse(RequestStatus::isOverdue(
            'open',
            new DateTimeImmutable('2026-10-27 12:00'),
            new DateTimeImmutable('2026-10-27 12:00')
        ));
    }

    public function testOpenRequestBeforeItsDeadlineIsNotOverdue(): void
    {
        $this->assertFalse(RequestStatus::isOverdue(
            'open',
            new DateTimeImmutable('2026-10-28 12:00'),
            new DateTimeImmutable('2026-10-27 12:00')
        ));
    }

    #[DataProvider('notOpenStatuses')]
    public function testOnlyOpenRequestsExpire(string $status): void
    {
        $this->assertFalse(RequestStatus::isOverdue(
            $status,
            new DateTimeImmutable('2026-10-20 12:00'),
            new DateTimeImmutable('2026-10-27 12:00')
        ));
    }

    /** @return array<string, array{string}> */
    public static function notOpenStatuses(): array
    {
        return [
            'accepted' => ['accepted'],
            'bought' => ['bought'],
            'delivered' => ['delivered'],
            'closed' => ['closed'],
            'cancelled' => ['cancelled'],
            'already expired' => ['expired'],
        ];
    }

    // --- labels and groups ---

    public function testStatusLabelsAreWords(): void
    {
        $this->assertSame('Waiting for a helper', RequestStatus::label('open'));
        $this->assertSame('Accepted by a helper', RequestStatus::label('accepted'));
        $this->assertSame('Expired', RequestStatus::label('expired'));
        $this->assertSame('Cancelled', RequestStatus::label('cancelled'));
    }

    public function testActiveAndPastStatuses(): void
    {
        foreach (['open', 'accepted', 'bought', 'delivered'] as $status) {
            $this->assertTrue(RequestStatus::isActive($status), $status);
        }
        foreach (['closed', 'expired', 'cancelled'] as $status) {
            $this->assertFalse(RequestStatus::isActive($status), $status);
        }
    }

    // --- timeline (US-14) ---

    public function testTimelineOfABoughtRequest(): void
    {
        $this->assertSame([
            ['label' => 'Posted', 'state' => 'done'],
            ['label' => 'Accepted', 'state' => 'done'],
            ['label' => 'Bought', 'state' => 'current'],
            ['label' => 'Delivered', 'state' => 'upcoming'],
            ['label' => 'Closed', 'state' => 'upcoming'],
        ], RequestStatus::timeline('bought'));
    }

    public function testTimelineOfAnOpenRequestStartsAtPosted(): void
    {
        $timeline = RequestStatus::timeline('open');

        $this->assertSame(['label' => 'Posted', 'state' => 'current'], $timeline[0]);
        $this->assertSame('upcoming', $timeline[4]['state']);
    }

    public function testTimelineOfACancelledRequestStopsAfterPosted(): void
    {
        $this->assertSame([
            ['label' => 'Posted', 'state' => 'done'],
            ['label' => 'Cancelled', 'state' => 'current'],
        ], RequestStatus::timeline('cancelled'));
    }

    public function testTimelineOfAnExpiredRequestStopsAfterPosted(): void
    {
        $this->assertSame('Expired', RequestStatus::timeline('expired')[1]['label']);
    }
}
