<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use DateTimeImmutable;
use OndeVai\Repositories\RequestRepository;

/**
 * requests.updated_at (API 3.3 updatedAt): every status change in RequestRepository sets it,
 * a refused change leaves it alone. Each request is first given an old updated_at (year 2000),
 * because inside one test transaction now() does not move.
 */
final class RequestUpdatedAtTest extends DatabaseTestCase
{
    private const OLD = '2000-01-01 00:00:00+00';

    public function testEveryStatusChangeSetsUpdatedAt(): void
    {
        $repository = new RequestRepository($this->db);
        $now = new DateTimeImmutable();

        $this->assertSetsUpdatedAt('RUI3T7KM', fn () => $repository->accept($this->id('RUI3T7KM'), 2, $now));            // open → accepted
        $this->assertSetsUpdatedAt('RUI9P5XC', fn () => $repository->markBought($this->id('RUI9P5XC')));                // accepted → bought
        $this->assertSetsUpdatedAt('RUI9P5XC', fn () => $repository->markDelivered($this->id('RUI9P5XC'), 2));          // bought → delivered

        $this->execute("UPDATE assignments SET requester_confirmed_at = now() WHERE request_id = :id", ['id' => $this->id('FRN8D3LV')]);
        $this->assertSetsUpdatedAt('FRN8D3LV', fn () => $repository->markClosed($this->id('FRN8D3LV'), 2));             // delivered → closed

        $this->execute("UPDATE request_items SET outcome = 'skipped' WHERE request_id = :id", ['id' => $this->id('JNA2P7EF')]);
        $this->assertSetsUpdatedAt('JNA2P7EF', fn () => $repository->cancelNothingAvailable($this->id('JNA2P7EF'), 7));  // nothing available

        $this->assertSetsUpdatedAt('MRT7H3ZB', fn () => $repository->cancelOpenByRequester($this->id('MRT7H3ZB'), 4));   // by requester

        $this->execute('DELETE FROM request_groups WHERE request_id = :id', ['id' => $this->id('RUN6Q8XB')]);
        $this->assertSetsUpdatedAt('RUN6Q8XB', fn () => $repository->cancelWithNoVisibilityLeft($this->id('RUN6Q8XB'))); // no group left

        $this->assertSetsUpdatedAt('FRN4K2QA', fn () => $repository->expireOpenBefore(new DateTimeImmutable('+10 days')) > 0); // expired
    }

    public function testARefusedStatusChangeLeavesUpdatedAtAlone(): void
    {
        $repository = new RequestRepository($this->db);
        $this->makeOld('FRN4K2QA');

        $this->assertFalse($repository->markBought($this->id('FRN4K2QA')), 'an open request cannot be bought');
        $this->assertSame(self::OLD, $this->updatedAt('FRN4K2QA'));
    }

    private function assertSetsUpdatedAt(string $code, callable $statusChange): void
    {
        $this->makeOld($code);

        $this->assertTrue($statusChange(), "status change of $code");
        $this->assertNotSame(self::OLD, $this->updatedAt($code), "updated_at of $code");
    }

    private function makeOld(string $code): void
    {
        $this->execute('UPDATE requests SET updated_at = :old WHERE request_code = :code', ['old' => self::OLD, 'code' => $code]);
    }

    private function updatedAt(string $code): string
    {
        return (string) $this->fetchValue(
            "SELECT to_char(updated_at AT TIME ZONE 'UTC', 'YYYY-MM-DD HH24:MI:SS') || '+00' FROM requests WHERE request_code = :code",
            ['code' => $code]
        );
    }

    private function id(string $code): int
    {
        return (int) $this->fetchValue('SELECT id FROM requests WHERE request_code = :code', ['code' => $code]);
    }
}
