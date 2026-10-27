<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use DateTimeImmutable;
use OndeVai\Core\SystemClock;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\RequestDraft;
use OndeVai\Services\RequestService;
use PDOException;

/**
 * Requests against the test database (flow 2).
 * Seed: Fernanda (1) is in groups 1 and 2, Rui (3) only in group 2, Marta (4) in none.
 * Request 1 = Fernanda open, 3 = Rui accepted, 4 = Fernanda closed.
 */
final class RequestServiceTest extends DatabaseTestCase
{
    private RequestService $service;
    private RequestRepository $requests;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requests = new RequestRepository($this->db);
        $this->service = new RequestService(
            $this->requests,
            new StoreRepository($this->db),
            new GroupRepository($this->db),
            new SystemClock(),
        );
    }

    private function input(array $overrides = []): array
    {
        return $overrides + [
            'items' => [
                ['product' => 'Leite meio-gordo 1 L', 'brand' => 'Mimosa', 'quantity' => '6', 'rule' => 'only_this_brand'],
                ['product' => 'Bananas', 'brand' => '', 'quantity' => '2', 'rule' => 'other_brand_ok'],
            ],
            'stores' => ['1', '3'],
            'deadline' => (new SystemClock())->now()->modify('+2 days')->format('Y-m-d\TH:i'),
            'estimated_total' => '12,50',
            'everyone' => false,
            'groups' => ['1'],
        ];
    }

    private function rowsIn(string $table): int
    {
        return (int) $this->fetchValue("SELECT count(*) FROM $table");
    }

    // --- create ---

    public function testCreateSavesRequestItemsStoresAndGroups(): void
    {
        $result = $this->service->create(1, $this->input());

        $this->assertSame([], $result['errors']);
        $id = $result['requestId'];

        $request = $this->db->query("SELECT * FROM requests WHERE id = $id")->fetch();
        $this->assertSame('open', $request['status']);
        $this->assertFalse($request['visible_to_all']);
        $this->assertSame('12.50', $request['estimated_total']);
        $this->assertMatchesRegularExpression('/^[A-HJ-NP-Z2-9]{8}$/', $request['request_code']);

        $items = $this->db->query("SELECT product, brand, quantity, rule FROM request_items WHERE request_id = $id ORDER BY position")->fetchAll();
        $this->assertSame([
            ['product' => 'Leite meio-gordo 1 L', 'brand' => 'Mimosa', 'quantity' => 6, 'rule' => 'only_this_brand'],
            ['product' => 'Bananas', 'brand' => null, 'quantity' => 2, 'rule' => 'other_brand_ok'],
        ], $items);

        $this->assertSame(2, (int) $this->fetchValue("SELECT count(*) FROM request_stores WHERE request_id = $id"));
        $this->assertSame(1, (int) $this->fetchValue("SELECT count(*) FROM request_groups WHERE request_id = $id AND group_id = 1"));
    }

    public function testRefusedRequestSavesNothing(): void
    {
        $before = [$this->rowsIn('requests'), $this->rowsIn('request_items'), $this->rowsIn('request_stores')];

        $result = $this->service->create(1, $this->input(['stores' => []]));

        $this->assertArrayHasKey('stores', $result['errors']);
        $this->assertNull($result['requestId']);
        $this->assertSame($before, [$this->rowsIn('requests'), $this->rowsIn('request_items'), $this->rowsIn('request_stores')]);
    }

    public function testSharingWithAGroupYouAreNotInIsRefused(): void
    {
        // Rui (3) is only in group 2, not in group 1
        $result = $this->service->create(3, $this->input(['groups' => ['1']]));

        $this->assertArrayHasKey('visibility', $result['errors']);
    }

    public function testDatabaseErrorHalfwayLeavesNothingBehind(): void
    {
        $before = [$this->rowsIn('requests'), $this->rowsIn('request_items'), $this->rowsIn('request_stores')];
        // Store 999 does not exist: the request and items are inserted first, then the store link fails
        $draft = new RequestDraft(
            [['product' => 'Sal', 'brand' => null, 'quantity' => 1, 'rule' => 'other_brand_ok']],
            [1, 999],
            new DateTimeImmutable('+1 day'),
            null,
            true,
            [],
        );

        try {
            $this->requests->create(1, $draft, 'TESTCODE');
            $this->fail('The store link should have failed.');
        } catch (PDOException $exception) {
            $this->assertSame('23503', $exception->getCode());
        }

        $this->assertSame($before, [$this->rowsIn('requests'), $this->rowsIn('request_items'), $this->rowsIn('request_stores')]);
        $this->assertFalse($this->requests->codeExists('TESTCODE'));
    }

    // --- expiry on read (US-06) ---

    public function testOverdueOpenRequestBecomesExpiredWhenRead(): void
    {
        $this->execute("UPDATE requests SET deadline = now() - interval '1 minute' WHERE id = 1");

        $lists = $this->service->listForRequester(1);

        $this->assertSame('expired', $this->fetchValue('SELECT status FROM requests WHERE id = 1'));
        $this->assertContains(1, array_column($lists['past'], 'id'));
    }

    public function testOverdueAcceptedRequestIsNotExpired(): void
    {
        $this->execute("UPDATE requests SET deadline = now() - interval '1 hour' WHERE id = 3");

        $this->service->expireOverdue();

        $this->assertSame('accepted', $this->fetchValue('SELECT status FROM requests WHERE id = 3'));
    }

    public function testOpenRequestBeforeItsDeadlineStaysOpen(): void
    {
        $this->service->expireOverdue();

        $this->assertSame('open', $this->fetchValue('SELECT status FROM requests WHERE id = 1'));
    }

    // --- my requests and detail ---

    public function testMyRequestsListsActiveBeforePast(): void
    {
        $lists = $this->service->listForRequester(1);

        $this->assertSame([1], array_column($lists['active'], 'id'));
        $this->assertSame([4], array_column($lists['past'], 'id'));
        $this->assertSame(4, $lists['active'][0]['item_count']);
    }

    public function testActiveRequestsAreSortedByNearestDeadline(): void
    {
        $later = $this->service->create(1, $this->input(['deadline' => (new SystemClock())->now()->modify('+5 days')->format('Y-m-d\TH:i')]));
        $sooner = $this->service->create(1, $this->input(['deadline' => (new SystemClock())->now()->modify('+1 hour')->format('Y-m-d\TH:i')]));

        $ids = array_column($this->service->listForRequester(1)['active'], 'id');

        $this->assertSame($sooner['requestId'], $ids[0]);
        $this->assertSame($later['requestId'], $ids[count($ids) - 1]);
    }

    public function testDetailContainsItemsStoresAndGroups(): void
    {
        $request = $this->service->findForRequester(1, 1);

        $this->assertCount(4, $request['items']);
        $this->assertSame(['Continente Bom Dia Matosinhos Retail Park', 'Continente Matosinhos'], $request['stores']);
        $this->assertSame(['My building, Rua Brito Capelo'], $request['groups']);
    }

    public function testDetailShowsTheVerifiedAmountOfAClosedRequest(): void
    {
        $request = $this->service->findForRequester(1, 4);

        $this->assertSame('23.47', $request['amount']);
        $this->assertTrue($request['amount_verified']);
    }

    public function testOtherUsersDoNotGetTheRequest(): void
    {
        // Request 1 belongs to Fernanda; Inês (2) is even in the same group, but is not the requester
        $this->assertNull($this->service->findForRequester(2, 1));
    }

    // --- cancel (US-22) ---

    public function testRequesterCanCancelAnOpenRequest(): void
    {
        $this->assertTrue($this->service->cancel(1, 1));

        $row = $this->db->query('SELECT status, cancel_reason FROM requests WHERE id = 1')->fetch();
        $this->assertSame(['status' => 'cancelled', 'cancel_reason' => 'by_requester'], $row);
    }

    public function testOtherUserCannotCancel(): void
    {
        $this->assertFalse($this->service->cancel(2, 1));
        $this->assertSame('open', $this->fetchValue('SELECT status FROM requests WHERE id = 1'));
    }

    public function testAcceptedRequestCannotBeCancelled(): void
    {
        // Request 3 is Rui's and already accepted by Inês
        $this->assertFalse($this->service->cancel(3, 3));
        $this->assertSame('accepted', $this->fetchValue('SELECT status FROM requests WHERE id = 3'));
    }

    public function testExpiredRequestCannotBeCancelled(): void
    {
        $this->execute("UPDATE requests SET deadline = now() - interval '1 minute' WHERE id = 1");

        $this->assertFalse($this->service->cancel(1, 1));
        $this->assertSame('expired', $this->fetchValue('SELECT status FROM requests WHERE id = 1'));
    }
}
