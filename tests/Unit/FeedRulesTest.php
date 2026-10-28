<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use DateTimeImmutable;
use OndeVai\Services\Coordinates;
use OndeVai\Services\FeedRules;
use PHPUnit\Framework\TestCase;

/** Feed and accept rules (US-07/08, US-05, US-09). */
final class FeedRulesTest extends TestCase
{
    private const HELPER = 2;
    private const HELPER_GROUPS = [1, 2];

    private DateTimeImmutable $now;

    protected function setUp(): void
    {
        $this->now = new DateTimeImmutable('2026-10-28 12:00:00+00:00');
    }

    /** An open request of user 1, shared with everyone, at store 1; tests change one part. */
    private function request(array $overrides = []): array
    {
        return $overrides + [
            'id' => 10,
            'status' => 'open',
            'requester_id' => 1,
            'deadline' => '2026-10-29 18:00:00+00',
            'visible_to_all' => true,
            'group_ids' => [],
            'store_ids' => [1],
            'requester_latitude' => '41.184100',
            'requester_longitude' => '-8.690300',
            'home_store_latitude' => '41.182454',
            'home_store_longitude' => '-8.658003',
        ];
    }

    private function canSee(array $request): bool
    {
        return FeedRules::canSee($request, self::HELPER, self::HELPER_GROUPS, $this->now);
    }

    // --- who sees what ---

    public function testOpenRequestSharedWithEveryoneIsVisible(): void
    {
        $this->assertTrue($this->canSee($this->request()));
    }

    public function testYourOwnRequestIsNotInTheFeed(): void
    {
        $this->assertFalse($this->canSee($this->request(['requester_id' => self::HELPER])));
    }

    public function testOnlyOpenRequestsAreVisible(): void
    {
        foreach (['accepted', 'bought', 'delivered', 'closed', 'expired', 'cancelled'] as $status) {
            $this->assertFalse($this->canSee($this->request(['status' => $status])), $status);
        }
    }

    public function testRequestPastItsDeadlineIsNotVisible(): void
    {
        $this->assertFalse($this->canSee($this->request(['deadline' => '2026-10-28 11:59:00+00'])));
        $this->assertFalse($this->canSee($this->request(['deadline' => '2026-10-28 12:00:00+00'])), 'exactly at the deadline');
    }

    public function testGroupOnlyRequestIsVisibleToAMember(): void
    {
        $this->assertTrue($this->canSee($this->request(['visible_to_all' => false, 'group_ids' => [2]])));
    }

    public function testGroupOnlyRequestIsNotVisibleToANonMember(): void
    {
        $this->assertFalse($this->canSee($this->request(['visible_to_all' => false, 'group_ids' => [5]])));
        $this->assertFalse(FeedRules::canSee(
            $this->request(['visible_to_all' => false, 'group_ids' => [1]]),
            4, [], $this->now // Marta is in no group
        ));
    }

    // --- accept (US-09) ---

    public function testYouCannotAcceptYourOwnRequest(): void
    {
        $this->assertFalse(FeedRules::canAccept($this->request(['requester_id' => self::HELPER]), self::HELPER, self::HELPER_GROUPS, $this->now));
    }

    public function testOnlyAnOpenRequestCanBeAccepted(): void
    {
        $this->assertTrue(FeedRules::canAccept($this->request(), self::HELPER, self::HELPER_GROUPS, $this->now));
        $this->assertFalse(FeedRules::canAccept($this->request(['status' => 'accepted']), self::HELPER, self::HELPER_GROUPS, $this->now));
    }

    // --- store and tabs ---

    public function testOnlyRequestsThatAllowTheChosenStore(): void
    {
        $request = $this->request(['store_ids' => [1, 3]]);

        $this->assertTrue(FeedRules::allowsStore($request, 3));
        $this->assertFalse(FeedRules::allowsStore($request, 2));
    }

    public function testMyGroupsTabShowsRequestsSharedWithMyGroups(): void
    {
        $this->assertTrue(FeedRules::isInTab($this->request(['visible_to_all' => false, 'group_ids' => [1]]), FeedRules::TAB_GROUPS, self::HELPER_GROUPS));
        $this->assertFalse(FeedRules::isInTab($this->request(['group_ids' => []]), FeedRules::TAB_GROUPS, self::HELPER_GROUPS));
    }

    public function testAllTabShowsRequestsSharedWithEveryone(): void
    {
        $this->assertTrue(FeedRules::isInTab($this->request(), FeedRules::TAB_ALL, self::HELPER_GROUPS));
        $this->assertFalse(FeedRules::isInTab($this->request(['visible_to_all' => false, 'group_ids' => [1]]), FeedRules::TAB_ALL, self::HELPER_GROUPS));
    }

    public function testARequestForEveryoneAndMyGroupIsInBothTabs(): void
    {
        $request = $this->request(['visible_to_all' => true, 'group_ids' => [2]]);

        $this->assertTrue(FeedRules::isInTab($request, FeedRules::TAB_GROUPS, self::HELPER_GROUPS));
        $this->assertTrue(FeedRules::isInTab($request, FeedRules::TAB_ALL, self::HELPER_GROUPS));
    }

    // --- distance ---

    public function testHomeIsTheRequestersCoordinates(): void
    {
        $home = FeedRules::homeOf($this->request());

        $this->assertSame([41.1841, -8.6903], [$home->latitude, $home->longitude]);
    }

    public function testHomeFallsBackToTheUsualStoreWhenTheAddressWasNotFound(): void
    {
        $home = FeedRules::homeOf($this->request(['requester_latitude' => null, 'requester_longitude' => null]));

        $this->assertSame([41.182454, -8.658003], [$home->latitude, $home->longitude]);
    }

    public function testRequestsAreSortedNearestFirst(): void
    {
        $store = new Coordinates(41.182454, -8.658003); // Continente Matosinhos
        $far = $this->request(['id' => 1, 'requester_latitude' => '41.149200', 'requester_longitude' => '-8.674800']);  // Foz
        $near = $this->request(['id' => 2, 'requester_latitude' => '41.183000', 'requester_longitude' => '-8.660000']); // next door
        $atStore = $this->request(['id' => 3, 'requester_latitude' => null, 'requester_longitude' => null]);          // fallback = the store

        $sorted = FeedRules::sortByDistance([$far, $near, $atStore], $store);

        $this->assertSame([3, 2, 1], array_column($sorted, 'id'));
        $this->assertEqualsWithDelta(0.0, $sorted[0]['distance_km'], 0.001);
        $this->assertGreaterThan(3.5, $sorted[2]['distance_km']);
    }

    // --- the groups shown on a card in "My groups" ---

    public function testCardShowsTheHelpersGroupsTheRequestIsSharedWithByName(): void
    {
        $request = $this->request(['visible_to_all' => false, 'group_ids' => [2, 1]]);

        $this->assertSame(
            ['Matosinhos Runners', 'My building, Rua Brito Capelo'],
            FeedRules::sharedGroupNames($request, [1 => 'My building, Rua Brito Capelo', 2 => 'Matosinhos Runners'])
        );
    }

    public function testGroupsTheHelperIsNotInAreNeverShown(): void
    {
        // shared with groups 1 and 3; the helper is only in 1 (and 2)
        $request = $this->request(['visible_to_all' => false, 'group_ids' => [1, 3]]);

        $this->assertSame(['My building, Rua Brito Capelo'], FeedRules::sharedGroupNames($request, [1 => 'My building, Rua Brito Capelo', 2 => 'Matosinhos Runners']));
    }

    public function testRequestForEveryoneOnlyHasNoGroupNames(): void
    {
        $this->assertSame([], FeedRules::sharedGroupNames($this->request(), [1 => 'My building, Rua Brito Capelo']));
    }
}
