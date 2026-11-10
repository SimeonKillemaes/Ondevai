<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

/** Checks that database/seed.sql gives every screen content (SPEC.md §5). */
final class SeedDataTest extends DatabaseTestCase
{
    public function testHasTheEightStores(): void
    {
        $this->assertSame(8, (int) $this->fetchValue('SELECT count(*) FROM stores'));
    }

    public function testHasOpenAcceptedAndClosedRequests(): void
    {
        foreach (['open', 'accepted', 'closed'] as $status) {
            $count = (int) $this->fetchValue('SELECT count(*) FROM requests WHERE status = :status', ['status' => $status]);
            $this->assertGreaterThanOrEqual(1, $count, "No $status request in the seed");
        }
    }

    public function testOpenRequestsAreNotExpired(): void
    {
        $this->assertSame(0, (int) $this->fetchValue("SELECT count(*) FROM requests WHERE status = 'open' AND deadline <= now()"));
    }

    public function testClosedRequestIsTillVerifiedAndCredited(): void
    {
        $row = $this->db->query(
            "SELECT a.amount_verified, t.amount AS till_amount, p.points
               FROM requests r
               JOIN assignments a ON a.request_id = r.id
               JOIN till_transactions t ON t.request_id = r.id
               JOIN points_ledger p ON p.request_id = r.id
              WHERE r.status = 'closed'
              LIMIT 1"
        )->fetch();

        $this->assertIsArray($row, 'Closed request needs an assignment, till transaction and points credit');
        $this->assertTrue($row['amount_verified']);
        $this->assertSame(100, $row['points']);
    }

    public function testDemoPasswordMatchesTheStoredHash(): void
    {
        $hash = (string) $this->fetchValue("SELECT password_hash FROM users WHERE email = 'fernanda@example.com'");

        $this->assertTrue(password_verify('ondevai', $hash));
    }

    public function testIdCountersContinueAfterTheSeedIds(): void
    {
        // without setval() in the seed this insert would collide with user 1
        $this->execute("INSERT INTO users (name, email, password_hash, address, postcode, home_store_id)
            VALUES ('New', 'new@example.com', 'hash', 'Rua 1', '4450-001', 1)");

        // ids are not rolled back between tests, so only "after the seed" is certain
        $this->assertGreaterThan(4, (int) $this->fetchValue("SELECT id FROM users WHERE email = 'new@example.com'"));
    }
}
