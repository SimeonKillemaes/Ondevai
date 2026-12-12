<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\GuestSessionService;
use PHPUnit\Framework\TestCase;

/** Contract 4.1 (draft 0.6): which accepted requests go into one guest session, at most 10. */
final class GuestSessionRequestsTest extends TestCase
{
    public function testFewerThanTenAreAllSentWithTheTaskPageFirst(): void
    {
        $accepted = [self::row(1, '09:00'), self::row(2, '10:00'), self::row(3, '11:00')];

        $this->assertSame([2, 3, 1], self::ids(GuestSessionService::forSession($accepted, 2)));
    }

    public function testWithTwelveTheTaskPageAndTheNineNewestAreSent(): void
    {
        $accepted = [];
        for ($id = 1; $id <= 12; $id++) {
            $accepted[] = self::row($id, sprintf('%02d:00', $id));     // request 12 was accepted last
        }

        $sent = self::ids(GuestSessionService::forSession($accepted, 1));   // the oldest is the task page

        $this->assertCount(GuestSessionService::MAX_REQUESTS, $sent);
        $this->assertSame([1, 12, 11, 10, 9, 8, 7, 6, 5, 4], $sent, 'requests 2 and 3 (oldest) are left out');
    }

    public function testExactlyTenAreAllSent(): void
    {
        $accepted = [];
        for ($id = 1; $id <= 10; $id++) {
            $accepted[] = self::row($id, '12:00');                         // same time: newest id first
        }

        $this->assertSame([5, 10, 9, 8, 7, 6, 4, 3, 2, 1], self::ids(GuestSessionService::forSession($accepted, 5)));
    }

    /** @return array{id: int, request: array<string, mixed>} */
    private static function row(int $id, string $time): array
    {
        return ['id' => $id, 'request' => ['code' => "CODE$id", 'acceptedAt' => "2026-12-12T$time:00+00:00"]];
    }

    /** @param list<array{id: int}> $rows @return list<int> */
    private static function ids(array $rows): array
    {
        return array_column($rows, 'id');
    }
}
