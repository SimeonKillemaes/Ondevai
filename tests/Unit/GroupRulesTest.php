<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\GroupRules;
use PHPUnit\Framework\TestCase;

final class GroupRulesTest extends TestCase
{
    // --- US-18: name and type ---

    public function testValidPrivateAndPublicGroups(): void
    {
        $this->assertSame([], GroupRules::validate('My building, Rua Brito Capelo', 'private'));
        $this->assertSame([], GroupRules::validate('Matosinhos Runners', 'public'));
    }

    public function testNameIsRequired(): void
    {
        $this->assertArrayHasKey('name', GroupRules::validate('', 'private'));
        $this->assertArrayHasKey('name', GroupRules::validate('   ', 'private'), 'only spaces is no name');
    }

    public function testNameOf60CharactersIsAllowedAnd61IsNot(): void
    {
        $this->assertSame([], GroupRules::validate(str_repeat('a', 60), 'private'));
        $this->assertSame('The name can be at most 60 characters.', GroupRules::validate(str_repeat('a', 61), 'private')['name']);
    }

    public function testAccentsCountAsOneCharacter(): void
    {
        // 60 × "ç" is 120 bytes but 60 characters
        $this->assertSame([], GroupRules::validate(str_repeat('ç', 60), 'public'));
    }

    public function testTypeMustBePrivateOrPublic(): void
    {
        $this->assertSame(['type' => 'Choose private or public.'], GroupRules::validate('Neighbours', 'secret'));
        $this->assertArrayHasKey('type', GroupRules::validate('Neighbours', ''));
    }

    // --- US-27: the next admin ---

    public function testLongestStandingMemberBecomesAdmin(): void
    {
        $remaining = [
            ['user_id' => 2, 'joined_at' => '2026-10-20 10:00:00+00'],
            ['user_id' => 3, 'joined_at' => '2026-09-01 10:00:00+00'], // joined first
            ['user_id' => 4, 'joined_at' => '2026-10-27 10:00:00+00'],
        ];

        $this->assertSame(3, GroupRules::nextAdmin($remaining));
    }

    public function testOnATieTheLowestUserIdBecomesAdmin(): void
    {
        $remaining = [
            ['user_id' => 7, 'joined_at' => '2026-10-01 12:00:00+00'],
            ['user_id' => 5, 'joined_at' => '2026-10-01 12:00:00+00'],
        ];

        $this->assertSame(5, GroupRules::nextAdmin($remaining));
    }

    public function testTimeZonesAreComparedCorrectly(): void
    {
        // 12:30 in Lisbon summer time (+01) is 11:30 UTC: earlier than 12:00 UTC
        $remaining = [
            ['user_id' => 2, 'joined_at' => '2026-07-01 12:00:00+00'],
            ['user_id' => 3, 'joined_at' => '2026-07-01 12:30:00+01'],
        ];

        $this->assertSame(3, GroupRules::nextAdmin($remaining));
    }

    public function testNoNextAdminWhenNobodyRemainsSoTheGroupIsDeleted(): void
    {
        $this->assertNull(GroupRules::nextAdmin([]));
    }

    // --- US-27: which open requests are cancelled ---

    public function testRequestSharedOnlyWithTheLeftGroupIsCancelled(): void
    {
        $open = [['id' => 1, 'visible_to_all' => false, 'group_ids' => [5]]];

        $this->assertSame([1], GroupRules::requestsToCancel($open, 5));
    }

    public function testRequestAlsoSharedWithEveryoneStays(): void
    {
        $open = [['id' => 1, 'visible_to_all' => true, 'group_ids' => [5]]];

        $this->assertSame([], GroupRules::requestsToCancel($open, 5));
    }

    public function testRequestAlsoSharedWithAnotherGroupStays(): void
    {
        $open = [['id' => 1, 'visible_to_all' => false, 'group_ids' => [5, 2]]];

        $this->assertSame([], GroupRules::requestsToCancel($open, 5));
    }

    public function testOnlyTheRequestsWithNoVisibilityLeftAreChosen(): void
    {
        $open = [
            ['id' => 10, 'visible_to_all' => false, 'group_ids' => [5]],
            ['id' => 11, 'visible_to_all' => true, 'group_ids' => [5]],
            ['id' => 12, 'visible_to_all' => false, 'group_ids' => [5, 6]],
            ['id' => 13, 'visible_to_all' => false, 'group_ids' => [5]],
        ];

        $this->assertSame([10, 13], GroupRules::requestsToCancel($open, 5));
    }

    // --- US-19: invite codes ---

    public function testWellFormedInviteCode(): void
    {
        $this->assertTrue(GroupRules::isWellFormedInviteCode('bc7Kq2xRb9Lm'));
    }

    public function testMalformedInviteCodesAreInvalid(): void
    {
        $this->assertFalse(GroupRules::isWellFormedInviteCode(''));
        $this->assertFalse(GroupRules::isWellFormedInviteCode('bc7Kq2xRb9L'), 'too short');
        $this->assertFalse(GroupRules::isWellFormedInviteCode('bc7Kq2xRb9Lmn'), 'too long');
        $this->assertFalse(GroupRules::isWellFormedInviteCode('bc7Kq2xR-9Lm'), 'other character');
        $this->assertFalse(GroupRules::isWellFormedInviteCode("bc7Kq2xRb9L\n"), 'line break');
    }

    // --- US-23: search words ---

    public function testSearchIsSplitIntoWords(): void
    {
        $this->assertSame(['matosinhos', 'run'], GroupRules::searchWords('  matosinhos   run '));
    }

    public function testEmptySearchHasNoWords(): void
    {
        $this->assertSame([], GroupRules::searchWords(''));
        $this->assertSame([], GroupRules::searchWords('    '));
    }

    public function testAtMostFiveWordsAreUsed(): void
    {
        $this->assertCount(5, GroupRules::searchWords('a b c d e f g'));
    }
}
