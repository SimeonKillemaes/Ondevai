<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Core\SystemClock;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Services\GroupService;
use PDOException;

/**
 * US-27: leaving a group is all or nothing.
 * A temporary trigger makes the LAST step fail (handing over the admin role, or deleting the group).
 * By then the earlier steps already ran: request unlinked and cancelled, membership removed.
 * The test proves that all of those are undone. The trigger only exists inside this test's
 * transaction, which is rolled back afterwards.
 *
 * Seed: group 1 "My building": Fernanda (1) admin, Inês (2) member; Fernanda's request 1 is open
 * and shared with group 1 only, so leaving would cancel it.
 */
final class LeaveGroupAtomicTest extends DatabaseTestCase
{
    private const RAISE_EXCEPTION = 'P0001';

    private GroupService $groups;

    protected function setUp(): void
    {
        parent::setUp();
        $this->groups = new GroupService($this->db, new GroupRepository($this->db), new RequestRepository($this->db), new SystemClock());
        $this->db->exec(
            "CREATE FUNCTION ondevai_test_fail_on_purpose() RETURNS trigger LANGUAGE plpgsql AS
             \$\$ BEGIN RAISE EXCEPTION 'failure on purpose'; END \$\$"
        );
    }

    private function assertLeaveFails(int $userId, int $groupId): void
    {
        try {
            $this->groups->leave($userId, $groupId);
        } catch (PDOException $exception) {
            $this->assertSame(self::RAISE_EXCEPTION, $exception->getCode(), 'failed for another reason: ' . $exception->getMessage());
            return;
        }

        $this->fail('Leaving should have failed in the last step.');
    }

    public function testFailingAdminHandOverUndoesEverything(): void
    {
        $this->db->exec('CREATE TRIGGER fail_admin_update BEFORE UPDATE ON group_members FOR EACH ROW EXECUTE FUNCTION ondevai_test_fail_on_purpose()');

        $this->assertLeaveFails(1, 1);

        // nothing happened: still a member, still admin, request 1 still open and shared with the group
        $this->assertSame('admin', $this->fetchValue('SELECT role FROM group_members WHERE group_id = 1 AND user_id = 1'));
        $this->assertSame('member', $this->fetchValue('SELECT role FROM group_members WHERE group_id = 1 AND user_id = 2'));
        $this->assertSame('open', $this->fetchValue('SELECT status FROM requests WHERE id = 1'));
        $this->assertNull($this->fetchValue('SELECT cancel_reason FROM requests WHERE id = 1'));
        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM request_groups WHERE request_id = 1 AND group_id = 1'));
    }

    public function testFailingGroupDeleteUndoesEverything(): void
    {
        // Inês leaves first (that works), so Fernanda is the last member
        $this->groups->leave(2, 1);
        $this->db->exec('CREATE TRIGGER fail_group_delete BEFORE DELETE ON user_groups FOR EACH ROW EXECUTE FUNCTION ondevai_test_fail_on_purpose()');

        $this->assertLeaveFails(1, 1);

        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM user_groups WHERE id = 1'));
        $this->assertSame('admin', $this->fetchValue('SELECT role FROM group_members WHERE group_id = 1 AND user_id = 1'));
        $this->assertSame('open', $this->fetchValue('SELECT status FROM requests WHERE id = 1'));
        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM request_groups WHERE request_id = 1 AND group_id = 1'));
    }
}
