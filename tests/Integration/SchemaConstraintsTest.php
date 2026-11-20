<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

/**
 * Proves that database/schema.sql enforces the rules in docs/data-model.md.
 * Uses the seed data: users 1–4, stores 1–4, group 1 (admin Fernanda),
 * request 2 (open, stores 3 and 4), request 3 (accepted), request 4 (closed, rated, credited).
 */
final class SchemaConstraintsTest extends DatabaseTestCase
{
    private const INSERT_USER = "INSERT INTO users (name, email, password_hash, address, postcode, home_store_id, card_number, phone)
        VALUES ('Test User', :email, 'hash', 'Rua de Teste 1', '4450-001', 1, :card, :phone)";

    private const INSERT_REQUEST = "INSERT INTO requests (requester_id, status, visible_to_all, deadline, estimated_total, request_code, cancel_reason)
        VALUES (1, :status, true, now() + interval '1 day', 10, 'TEST0001', :reason)";

    // --- users ---

    public function testValidUserWithCardAndPhoneIsAccepted(): void
    {
        $this->execute(self::INSERT_USER, ['email' => 'new@example.com', 'card' => '2720009999999', 'phone' => '911 000 000']);

        $this->assertSame(1, (int) $this->fetchValue("SELECT count(*) FROM users WHERE email = 'new@example.com'"));
    }

    public function testDuplicateEmailIsRejected(): void
    {
        $this->assertRejected(self::UNIQUE_VIOLATION, self::INSERT_USER,
            ['email' => 'fernanda@example.com', 'card' => null, 'phone' => null]);
    }

    public function testEmailWithCapitalsIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_USER,
            ['email' => 'New@Example.com', 'card' => null, 'phone' => null]);
    }

    public function testCardWithoutPhoneIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_USER,
            ['email' => 'new@example.com', 'card' => '2720009999999', 'phone' => null]);
    }

    public function testCardWithLettersIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_USER,
            ['email' => 'new@example.com', 'card' => '27200099999AB', 'phone' => '911 000 000']);
    }

    public function testCardAlreadyLinkedToAnotherAccountIsRejected(): void
    {
        $this->assertRejected(self::UNIQUE_VIOLATION, self::INSERT_USER,
            ['email' => 'new@example.com', 'card' => '2720004815162', 'phone' => '911 000 000']);
    }

    // --- groups ---

    public function testSecondAdminInGroupIsRejected(): void
    {
        // Fernanda (1) is already admin of group 1; Rui (3) joins as a second admin
        $this->assertRejected(self::UNIQUE_VIOLATION,
            "INSERT INTO group_members (group_id, user_id, role) VALUES (1, 3, 'admin')");
    }

    public function testGroupNameOf61CharactersIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO user_groups (name, type, invite_code, created_by) VALUES (:name, 'public', 'TESTCODE0001', 1)",
            ['name' => str_repeat('a', 61)]);
    }

    public function testEmptyGroupNameIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO user_groups (name, type, invite_code, created_by) VALUES ('', 'public', 'TESTCODE0001', 1)");
    }

    public function testDeletingGroupRemovesItsMembersAndRequestLinks(): void
    {
        $this->execute('DELETE FROM user_groups WHERE id = 1');

        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM group_members WHERE group_id = 1'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM request_groups WHERE group_id = 1'));
        // the requests themselves stay
        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM requests WHERE id = 1'));
    }

    // --- requests ---

    public function testUnknownStatusIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_REQUEST, ['status' => 'waiting', 'reason' => null]);
    }

    public function testCancelledRequestWithoutReasonIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_REQUEST, ['status' => 'cancelled', 'reason' => null]);
    }

    public function testCancelReasonOnOpenRequestIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_REQUEST, ['status' => 'open', 'reason' => 'by_requester']);
    }

    public function testCancelledBecauseNothingWasAvailableIsAccepted(): void
    {
        $this->execute(self::INSERT_REQUEST, ['status' => 'cancelled', 'reason' => 'nothing_available']);

        $this->assertSame('nothing_available', $this->fetchValue("SELECT cancel_reason FROM requests WHERE request_code = 'TEST0001'"));
    }

    public function testUnknownCancelReasonIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION, self::INSERT_REQUEST, ['status' => 'cancelled', 'reason' => 'store_closed']);
    }

    public function testCancelledRequestWithReasonIsAccepted(): void
    {
        $this->execute(self::INSERT_REQUEST, ['status' => 'cancelled', 'reason' => 'no_visibility_left']);

        $this->assertSame('cancelled', $this->fetchValue("SELECT status FROM requests WHERE request_code = 'TEST0001'"));
    }

    public function testItemWithQuantityZeroIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO request_items (request_id, position, product, quantity) VALUES (2, 9, 'Sal', 0)");
    }

    public function testOnlyThisBrandWithoutBrandIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO request_items (request_id, position, product, brand, quantity, rule) VALUES (2, 9, 'Sal', NULL, 1, 'only_this_brand')");
    }

    public function testItemWithoutBrandGetsOtherBrandOkByDefault(): void
    {
        $this->execute("INSERT INTO request_items (request_id, position, product, quantity) VALUES (2, 9, 'Sal', 1)");

        $this->assertSame('other_brand_ok', $this->fetchValue('SELECT rule FROM request_items WHERE request_id = 2 AND position = 9'));
    }

    public function testEstimatedTotalOfZeroIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, estimated_total, request_code)
             VALUES (1, 'open', true, now() + interval '1 day', 0, 'TEST0002')");
    }

    public function testRequestWithoutEstimatedTotalIsAccepted(): void
    {
        $this->execute("INSERT INTO requests (requester_id, status, visible_to_all, deadline, estimated_total, request_code)
             VALUES (1, 'open', true, now() + interval '1 day', NULL, 'TEST0003')");

        $this->assertSame(1, (int) $this->fetchValue("SELECT count(*) FROM requests WHERE request_code = 'TEST0003'"));
    }

    // --- helping ---

    public function testSecondAssignmentForSameRequestIsRejected(): void
    {
        // request 3 is already accepted by Inês (2); Marta (4) tries as well
        $this->assertRejected(self::UNIQUE_VIOLATION,
            'INSERT INTO assignments (request_id, helper_id) VALUES (3, 4)');
    }

    public function testTillTransactionForUnknownRequestIsRejected(): void
    {
        $this->assertRejected(self::FOREIGN_KEY_VIOLATION,
            "INSERT INTO till_transactions (request_id, store_id, card_number, amount) VALUES (99999, 1, '2720004815162', 12.30)");
    }

    public function testTillTransactionAtStoreNotAllowedByRequestIsRejected(): void
    {
        // request 2 may only be bought at stores 3 and 4
        $this->assertRejected(self::FOREIGN_KEY_VIOLATION,
            "INSERT INTO till_transactions (request_id, store_id, card_number, amount) VALUES (2, 1, '2720004815162', 12.30)");
    }

    public function testTillTransactionAtAllowedStoreIsAccepted(): void
    {
        $this->execute("INSERT INTO till_transactions (request_id, store_id, card_number, amount) VALUES (2, 3, '2720004815162', 12.30)");

        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM till_transactions WHERE request_id = 2'));
    }

    // --- closing ---

    public function testRatingWithSixStarsIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            'INSERT INTO ratings (request_id, from_user_id, to_user_id, stars) VALUES (3, 3, 2, 6)');
    }

    public function testRatingYourselfIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            'INSERT INTO ratings (request_id, from_user_id, to_user_id, stars) VALUES (3, 3, 3, 5)');
    }

    public function testSecondRatingBySamePersonForSameRequestIsRejected(): void
    {
        // Fernanda (1) already rated Inês for request 4
        $this->assertRejected(self::UNIQUE_VIOLATION,
            'INSERT INTO ratings (request_id, from_user_id, to_user_id, stars) VALUES (4, 1, 2, 3)');
    }

    public function testSecondPointsCreditForSameRequestIsRejected(): void
    {
        // request 4 was already credited to Inês
        $this->assertRejected(self::UNIQUE_VIOLATION,
            'INSERT INTO points_ledger (user_id, request_id, points) VALUES (2, 4, 100)');
    }

    // --- points used as discount (kind discount_used) ---

    public function testDiscountUsedWithNegativePointsAtAStoreIsAccepted(): void
    {
        $this->execute("INSERT INTO points_ledger (user_id, kind, store_id, points) VALUES (3, 'discount_used', 1, -100)");

        $this->assertSame(-100, $this->fetchValue("SELECT points FROM points_ledger WHERE user_id = 3 AND kind = 'discount_used'"));
    }

    public function testDiscountUsedWithPositivePointsIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO points_ledger (user_id, kind, store_id, points) VALUES (3, 'discount_used', 1, 100)");
    }

    public function testDiscountUsedWithoutStoreIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO points_ledger (user_id, kind, points) VALUES (3, 'discount_used', -100)");
    }

    public function testDiscountUsedLinkedToARequestIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO points_ledger (user_id, kind, request_id, store_id, points) VALUES (3, 'discount_used', 3, 1, -100)");
    }

    public function testDeliveryCreditWithoutRequestIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO points_ledger (user_id, kind, points) VALUES (2, 'delivery', 100)");
    }

    public function testDeliveryWithNegativePointsIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO points_ledger (user_id, kind, request_id, points) VALUES (2, 'delivery', 3, -100)");
    }

    public function testUnknownKindIsRejected(): void
    {
        $this->assertRejected(self::CHECK_VIOLATION,
            "INSERT INTO points_ledger (user_id, kind, store_id, points) VALUES (2, 'gift', 1, 100)");
    }
}
