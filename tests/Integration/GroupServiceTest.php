<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Core\SystemClock;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\BringAlongService;
use OndeVai\Services\GroupRules;
use OndeVai\Services\GroupService;
use OndeVai\Tests\Support\FakeContinenteGateway;

/**
 * Groups against the test database (flow 5).
 * Seed:
 *   group 1 "My building, Rua Brito Capelo", private, code bc7Kq2xRb9Lm: Fernanda admin, Inês member
 *   group 2 "Matosinhos Runners", public: Inês admin (28 days), Rui (20 days), Fernanda (15 days)
 *   group 3 "Leça da Palmeira Parents", public: Rui admin, Inês member
 *   groups 4–7 of the newer neighbours (users 5–12): Foz do Douro Neighbours, Rua do Heroísmo 220 (private),
 *   Gaia Families, Antas Football Friends; none of the first four users is in them
 *   Marta (4) is in no group.
 * Requests: 1 open, Fernanda, group 1 only · 3 accepted, Rui, everyone + group 2 ·
 *   7 open, Rui, group 2 only · 8 delivered, Fernanda, group 1.
 */
final class GroupServiceTest extends DatabaseTestCase
{
    private const FERNANDA = 1;
    private const INES = 2;
    private const RUI = 3;
    private const MARTA = 4;

    private const BUILDING = 1;
    private const RUNNERS = 2;
    private const BUILDING_CODE = 'bc7Kq2xRb9Lm';

    private GroupService $groups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->groups = new GroupService($this->db, new GroupRepository($this->db), new RequestRepository($this->db), new SystemClock());
    }

    private function roleOf(int $groupId, int $userId): ?string
    {
        $role = $this->fetchValue('SELECT role FROM group_members WHERE group_id = :g AND user_id = :u', ['g' => $groupId, 'u' => $userId]);

        return $role === false ? null : (string) $role;
    }

    private function memberCount(int $groupId): int
    {
        return (int) $this->fetchValue('SELECT count(*) FROM group_members WHERE group_id = :g', ['g' => $groupId]);
    }

    private function statusOf(int $requestId): string
    {
        return (string) $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $requestId]);
    }

    /** @return list<int> */
    private function groupsOfRequest(int $requestId): array
    {
        return array_map('intval', $this->db->query("SELECT group_id FROM request_groups WHERE request_id = $requestId ORDER BY group_id")->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** An open request of Fernanda at store 1, shared as given; returns its id. */
    private function openRequestOfFernanda(bool $everyone, array $groupIds, string $code): int
    {
        $id = (int) $this->fetchValue(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (1, 'open', :everyone, now() + interval '1 day', :code) RETURNING id",
            ['everyone' => $everyone ? 'true' : 'false', 'code' => $code]
        );
        $this->execute("INSERT INTO request_items (request_id, position, product, quantity) VALUES (:id, 1, 'Pão', 1)", ['id' => $id]);
        $this->execute('INSERT INTO request_stores (request_id, store_id) VALUES (:id, 1)', ['id' => $id]);
        foreach ($groupIds as $groupId) {
            $this->execute('INSERT INTO request_groups (request_id, group_id) VALUES (:id, :g)', ['id' => $id, 'g' => $groupId]);
        }

        return $id;
    }

    private function bringAlong(): BringAlongService
    {
        return new BringAlongService(
            $this->db,
            new RequestRepository($this->db),
            new AssignmentRepository($this->db),
            new TillTransactionRepository($this->db),
            new StoreRepository($this->db),
            new GroupRepository($this->db),
            new UserRepository($this->db),
            new FakeContinenteGateway(confirms: true),
            new SystemClock(),
        );
    }

    // --- US-18 create ---

    public function testCreatorBecomesAdminAndAPrivateGroupGetsAnInviteCode(): void
    {
        $result = $this->groups->create(self::MARTA, ['name' => '  Rua do Sol 12  ', 'type' => 'private']);

        $this->assertSame([], $result['errors']);
        $id = $result['groupId'];
        $row = $this->db->query("SELECT name, type, invite_code, created_by FROM user_groups WHERE id = $id")->fetch();
        $this->assertSame('Rua do Sol 12', $row['name'], 'name is trimmed');
        $this->assertSame('private', $row['type']);
        $this->assertTrue(GroupRules::isWellFormedInviteCode($row['invite_code']));
        $this->assertSame(self::MARTA, $row['created_by']);
        $this->assertSame('admin', $this->roleOf($id, self::MARTA));
        $this->assertSame(1, $this->memberCount($id));
    }

    public function testInvalidGroupIsNotSaved(): void
    {
        $before = (int) $this->fetchValue('SELECT count(*) FROM user_groups');

        $result = $this->groups->create(self::MARTA, ['name' => str_repeat('x', 61), 'type' => 'secret']);

        $this->assertSame(['name', 'type'], array_keys($result['errors']));
        $this->assertNull($result['groupId']);
        $this->assertSame($before, (int) $this->fetchValue('SELECT count(*) FROM user_groups'));
    }

    // --- My groups: requests to bring along ---

    /** @return array<string, int> group name => number of requests this user can bring along there */
    private function openCounts(int $userId): array
    {
        return array_map('intval', array_column($this->groups->myGroups($userId), 'open_count', 'name'));
    }

    public function testMyGroupsCountsTheOpenRequestsYouCanBringAlong(): void
    {
        // Inês: request 1 (Fernanda) in the building, request 7 (Rui) in the Runners;
        // request 8 (delivered, building) and 3 (accepted, Runners) do not count
        $this->assertSame([
            'Leça da Palmeira Parents' => 0,
            'Matosinhos Runners' => 1,
            'My building, Rua Brito Capelo' => 1,
        ], $this->openCounts(self::INES));
    }

    public function testYourOwnRequestsDoNotCount(): void
    {
        // Fernanda's own request 1 is the only open one in her building group
        $this->assertSame(0, $this->openCounts(self::FERNANDA)['My building, Rua Brito Capelo']);
        $this->assertSame(1, $this->openCounts(self::FERNANDA)['Matosinhos Runners']);
    }

    public function testRequestsPastTheirDeadlineDoNotCount(): void
    {
        $this->execute("UPDATE requests SET deadline = now() - interval '1 minute' WHERE id = 7");

        $this->assertSame(0, $this->openCounts(self::INES)['Matosinhos Runners']);
    }

    public function testMyGroupsShowsRoleAndMemberCount(): void
    {
        $groups = array_column($this->groups->myGroups(self::INES), null, 'name');

        $this->assertSame(['member', 2, 'private'], [$groups['My building, Rua Brito Capelo']['role'], $groups['My building, Rua Brito Capelo']['member_count'], $groups['My building, Rua Brito Capelo']['type']]);
        $this->assertSame(['admin', 3], [$groups['Matosinhos Runners']['role'], $groups['Matosinhos Runners']['member_count']]);
    }

    // --- US-19 join with an invite link ---

    public function testValidInviteLinkAddsTheUserAsMember(): void
    {
        $result = $this->groups->joinByInviteCode(self::MARTA, self::BUILDING_CODE);

        $this->assertSame(['outcome' => GroupService::JOINED, 'groupId' => self::BUILDING], $result);
        $this->assertSame('member', $this->roleOf(self::BUILDING, self::MARTA));
    }

    public function testJoiningTwiceHasNoEffect(): void
    {
        $this->groups->joinByInviteCode(self::MARTA, self::BUILDING_CODE);
        $second = $this->groups->joinByInviteCode(self::MARTA, self::BUILDING_CODE);

        $this->assertSame(GroupService::ALREADY_MEMBER, $second['outcome']);
        $this->assertSame(3, $this->memberCount(self::BUILDING));
    }

    public function testAdminUsingTheInviteLinkStaysAdmin(): void
    {
        $this->assertSame(GroupService::ALREADY_MEMBER, $this->groups->joinByInviteCode(self::FERNANDA, self::BUILDING_CODE)['outcome']);
        $this->assertSame('admin', $this->roleOf(self::BUILDING, self::FERNANDA));
    }

    public function testInvalidInviteCodesJoinNothing(): void
    {
        $before = (int) $this->fetchValue('SELECT count(*) FROM group_members');

        foreach (['zzzzzzzzzzzz', 'abc', '', 'bc7Kq2xRb9LM'] as $code) { // the last one: wrong capital
            $this->assertSame(['outcome' => GroupService::NOT_FOUND, 'groupId' => null], $this->groups->joinByInviteCode(self::MARTA, $code), "code '$code'");
        }
        $this->assertSame($before, (int) $this->fetchValue('SELECT count(*) FROM group_members'));
    }

    // --- US-23 search and join public groups ---

    /** @return list<string> names found by Marta */
    private function search(string $query, int $userId = self::MARTA): array
    {
        return array_column($this->groups->searchPublic($userId, $query), 'name');
    }

    public function testSearchFindsPublicGroupsByPartOfTheName(): void
    {
        $this->assertSame(['Matosinhos Runners'], $this->search('runners'));
        $this->assertSame(['Matosinhos Runners'], $this->search('RUNN'), 'capitals do not matter');
        $this->assertSame(['Matosinhos Runners'], $this->search('run matosinhos'), 'words in any order');
        $this->assertSame(['Leça da Palmeira Parents'], $this->search('leca'), 'accents do not matter');
        // every public group has an "s" in its name: all five, sorted by name; the private ones never
        $this->assertSame(
            ['Antas Football Friends', 'Foz do Douro Neighbours', 'Gaia Families', 'Leça da Palmeira Parents', 'Matosinhos Runners'],
            $this->search('s'),
            'sorted by name'
        );
    }

    public function testEveryWordMustMatch(): void
    {
        $this->assertSame([], $this->search('runners parents'));
    }

    public function testPrivateGroupsNeverAppearInSearchResults(): void
    {
        $this->assertSame([], $this->search('building'));
        $this->assertSame([], $this->search('Brito Capelo'));
        // also not for a member of the private group
        $this->assertSame([], $this->search('building', self::FERNANDA));
    }

    public function testEmptySearchShowsNothing(): void
    {
        $this->assertSame([], $this->search(''));
        $this->assertSame([], $this->search('   '));
    }

    public function testLikeWildcardsAreSearchedAsPlainCharacters(): void
    {
        $this->assertSame([], $this->search('%'));
        $this->assertSame([], $this->search('_'));
    }

    public function testSearchShowsWhetherYouAreAlreadyAMember(): void
    {
        // Rui is in the Runners and Leça da Palmeira Parents, not in the groups of the newer neighbours
        $this->assertSame([
            'Antas Football Friends' => false,
            'Gaia Families' => false,
            'Leça da Palmeira Parents' => true,
            'Matosinhos Runners' => true,
        ], array_column($this->groups->searchPublic(self::RUI, 'a'), 'is_member', 'name'));
        // Marta is in no group
        $this->assertNotContains(true, array_column($this->groups->searchPublic(self::MARTA, 'a'), 'is_member'));
    }

    public function testJoinAPublicGroupWithOneClick(): void
    {
        $this->assertSame(GroupService::JOINED, $this->groups->joinPublic(self::MARTA, self::RUNNERS));
        $this->assertSame('member', $this->roleOf(self::RUNNERS, self::MARTA));
        $this->assertSame(GroupService::ALREADY_MEMBER, $this->groups->joinPublic(self::MARTA, self::RUNNERS));
    }

    public function testAPrivateGroupCannotBeJoinedWithoutTheInviteLink(): void
    {
        $this->assertSame(GroupService::NOT_FOUND, $this->groups->joinPublic(self::MARTA, self::BUILDING));
        $this->assertNull($this->roleOf(self::BUILDING, self::MARTA));
        $this->assertSame(GroupService::NOT_FOUND, $this->groups->joinPublic(self::MARTA, 99999));
    }

    // --- group page ---

    public function testGroupPageIsOnlyForMembers(): void
    {
        $this->assertNull($this->groups->page(self::MARTA, self::BUILDING));
        $this->assertNull($this->groups->page(self::RUI, self::BUILDING));

        $page = $this->groups->page(self::INES, self::BUILDING);
        $this->assertSame('member', $page['group']['role']);
        $this->assertSame([[self::FERNANDA, 'admin'], [self::INES, 'member']],
            array_map(fn (array $m): array => [$m['user_id'], $m['role']], $page['members']));
        $this->assertSame([1], array_column($page['requests'], 'id'), 'only open requests of this group');
    }

    // --- US-27 leave ---

    public function testMemberLeavesAndNoLongerSeesTheGroupOrItsRequests(): void
    {
        $bringAlong = $this->bringAlong();
        $this->assertNotNull($bringAlong->requestForHelper(self::INES, 1, null), 'before: Inês sees request 1');

        $result = $this->groups->leave(self::INES, self::BUILDING);

        $this->assertSame(['outcome' => GroupService::LEFT, 'cancelled' => 0], $result);
        $this->assertNull($this->roleOf(self::BUILDING, self::INES));
        $this->assertNull($this->groups->page(self::INES, self::BUILDING));
        $this->assertNull($bringAlong->requestForHelper(self::INES, 1, null), 'after: not even via a direct URL');
        $this->assertSame('admin', $this->roleOf(self::BUILDING, self::FERNANDA));
        $this->assertSame('open', $this->statusOf(1), "another member's request stays");
    }

    public function testWhenTheAdminLeavesTheLongestStandingMemberBecomesAdmin(): void
    {
        // Runners: Inês admin; Rui joined 20 days ago, Fernanda 15 days ago
        $this->groups->leave(self::INES, self::RUNNERS);

        $this->assertSame('admin', $this->roleOf(self::RUNNERS, self::RUI));
        $this->assertSame('member', $this->roleOf(self::RUNNERS, self::FERNANDA));
    }

    public function testWhenAMemberLeavesTheAdminStaysAdmin(): void
    {
        $this->groups->leave(self::RUI, self::RUNNERS);

        $this->assertSame('admin', $this->roleOf(self::RUNNERS, self::INES));
        $this->assertSame('member', $this->roleOf(self::RUNNERS, self::FERNANDA));
    }

    public function testWhenTheLastMemberLeavesTheGroupIsDeleted(): void
    {
        $groupId = $this->groups->create(self::MARTA, ['name' => 'Only me', 'type' => 'public'])['groupId'];

        $this->assertSame(['outcome' => GroupService::GROUP_DELETED, 'cancelled' => 0], $this->groups->leave(self::MARTA, $groupId));
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM user_groups WHERE id = :id', ['id' => $groupId]));
    }

    public function testOnlyRequestsWithNoVisibilityLeftAreCancelled(): void
    {
        $alsoEveryone = $this->openRequestOfFernanda(true, [self::BUILDING], 'GRPTEST1');
        $alsoRunners = $this->openRequestOfFernanda(false, [self::BUILDING, self::RUNNERS], 'GRPTEST2');

        $result = $this->groups->leave(self::FERNANDA, self::BUILDING);

        $this->assertSame(1, $result['cancelled']);
        // request 1: only this group → cancelled, with the reason the requester sees
        $this->assertSame('cancelled', $this->statusOf(1));
        $this->assertSame('no_visibility_left', $this->fetchValue('SELECT cancel_reason FROM requests WHERE id = 1'));
        $this->assertSame([], $this->groupsOfRequest(1));
        // also shared with everyone / with another group → stays open, no longer shared with this group
        $this->assertSame('open', $this->statusOf($alsoEveryone));
        $this->assertSame([], $this->groupsOfRequest($alsoEveryone));
        $this->assertSame('open', $this->statusOf($alsoRunners));
        $this->assertSame([self::RUNNERS], $this->groupsOfRequest($alsoRunners));
    }

    public function testRequestsAlreadyAcceptedOrFurtherAreNotAffected(): void
    {
        // Fernanda's request 8 (delivered) and 4 (closed) are shared with her building group
        $this->groups->leave(self::FERNANDA, self::BUILDING);

        $this->assertSame('delivered', $this->statusOf(8));
        $this->assertSame([self::BUILDING], $this->groupsOfRequest(8));
        $this->assertSame('closed', $this->statusOf(4));

        // Rui's request 3 is accepted (by Inês) and shared with the Runners
        $this->groups->leave(self::RUI, self::RUNNERS);
        $this->assertSame('accepted', $this->statusOf(3));
        $this->assertSame([self::RUNNERS], $this->groupsOfRequest(3));
    }

    public function testRequestsOfOtherMembersStayShared(): void
    {
        // Rui's request 7 is for the Runners only; Inês (admin) leaves
        $this->groups->leave(self::INES, self::RUNNERS);

        $this->assertSame('open', $this->statusOf(7));
        $this->assertSame([self::RUNNERS], $this->groupsOfRequest(7));
    }

    public function testTheAdminLeavingTheirOwnGroupAlsoCancelsAndHandsOver(): void
    {
        $result = $this->groups->leave(self::FERNANDA, self::BUILDING);

        $this->assertSame(['outcome' => GroupService::LEFT, 'cancelled' => 1], $result);
        $this->assertSame('admin', $this->roleOf(self::BUILDING, self::INES));
    }

    public function testLeavingAGroupYouAreNotInChangesNothing(): void
    {
        $this->assertSame(['outcome' => GroupService::NOT_MEMBER, 'cancelled' => 0], $this->groups->leave(self::MARTA, self::BUILDING));
        $this->assertSame(['outcome' => GroupService::NOT_MEMBER, 'cancelled' => 0], $this->groups->leave(self::MARTA, 99999));
        $this->assertSame(2, $this->memberCount(self::BUILDING));
    }

    public function testLeavePreviewListsTheRequestsThatWillBeCancelled(): void
    {
        $this->openRequestOfFernanda(true, [self::BUILDING], 'GRPTEST3'); // stays, so not listed

        $preview = $this->groups->leavePreview(self::FERNANDA, self::BUILDING);

        $this->assertSame(['FRN4K2QA'], array_column($preview['toCancel'], 'request_code'));
        $this->assertFalse($preview['isLastMember']);
        $this->assertNull($this->groups->leavePreview(self::MARTA, self::BUILDING), 'not a member');
    }
}
