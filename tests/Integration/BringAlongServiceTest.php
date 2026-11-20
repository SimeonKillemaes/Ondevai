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
use OndeVai\Services\RequestService;
use OndeVai\Tests\Support\FakeContinenteGateway;

/**
 * The helper's side against the test database (flow 3).
 * Seed: Fernanda (1) and Inês (2) are in groups 1 and 2 (Inês also in 3), Rui (3) in groups 2 and 3, Marta (4) in none.
 * Open requests at store 1 (Continente Matosinhos):
 *   1 Fernanda, group 1 only · 5 Rui, everyone · 6 Marta, everyone · 7 Rui, group 2 only · 15 Carlos, everyone.
 * Request 3 (Rui, stores 1 and 3) is accepted by Inês (card 2720004815162), checklist still empty.
 */
final class BringAlongServiceTest extends DatabaseTestCase
{
    private BringAlongService $help;
    private RequestService $requests;
    private FakeContinenteGateway $continente;

    protected function setUp(): void
    {
        parent::setUp();
        $this->continente = new FakeContinenteGateway(confirms: true);
        $this->help = $this->service($this->continente);
        $this->requests = new RequestService(new RequestRepository($this->db), new StoreRepository($this->db), new GroupRepository($this->db), new SystemClock());
    }

    private function service(FakeContinenteGateway $continente): BringAlongService
    {
        return new BringAlongService(
            $this->db,
            new RequestRepository($this->db),
            new AssignmentRepository($this->db),
            new TillTransactionRepository($this->db),
            new StoreRepository($this->db),
            new GroupRepository($this->db),
            new UserRepository($this->db),
            $continente,
            new SystemClock(),
        );
    }

    private function statusOf(int $requestId): string
    {
        return (string) $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $requestId]);
    }

    // --- feed ---

    public function testMyGroupsTabShowsGroupRequestsNearestFirst(): void
    {
        $feed = $this->help->feed(2, 1, 'groups');

        // Fernanda lives about 2.7 km from the store, Rui about 4 km
        $this->assertSame([1, 7], array_column($feed['requests'], 'id'));
        $this->assertLessThan($feed['requests'][1]['distance_km'], $feed['requests'][0]['distance_km']);
        $this->assertSame(['groups' => 2, 'all' => 3], $feed['counts']);
    }

    public function testAllTabShowsRequestsForEveryone(): void
    {
        // nearest first: Carlos (about 2.4 km), Marta, Rui
        $this->assertSame([15, 6, 5], array_column($this->help->feed(2, 1, 'all')['requests'], 'id'));
    }

    public function testFeedNeverShowsTheAddress(): void
    {
        $request = $this->help->feed(2, 1, 'groups')['requests'][0];

        $this->assertArrayNotHasKey('address', $request);
        $this->assertArrayNotHasKey('requester_address', $request);
    }

    public function testFeedShowsTheRequestersRating(): void
    {
        $fernanda = $this->help->feed(2, 1, 'groups')['requests'][0];

        $this->assertSame('5.0', $fernanda['requester_rating']);
        $this->assertSame(1, $fernanda['requester_rating_count']);
    }

    public function testMyGroupsCardsShowWhichOfMyGroupsTheRequestIsSharedWith(): void
    {
        $names = array_column($this->help->feed(2, 1, 'groups')['requests'], 'group_names', 'id');

        $this->assertSame(['My building, Rua Brito Capelo'], $names[1]);
        $this->assertSame(['Matosinhos Runners'], $names[7]);
    }

    public function testCardsOnlyShowGroupsTheHelperIsIn(): void
    {
        // Fernanda's request 1 is now shared with groups 1 and 2; Rui (3) is only in group 2 of those
        $this->execute('INSERT INTO request_groups (request_id, group_id) VALUES (1, 2)');

        $names = array_column($this->help->feed(3, 1, 'groups')['requests'], 'group_names', 'id');

        $this->assertSame(['Matosinhos Runners'], $names[1]);
    }

    public function testGroupOnlyRequestsAreHiddenFromNonMembers(): void
    {
        // Marta (no groups): only the public requests of others (Carlos 15, Rui 5); her own request 6 is not in her feed
        $this->assertSame([], $this->help->feed(4, 1, 'groups')['requests']);
        $this->assertSame([15, 5], array_column($this->help->feed(4, 1, 'all')['requests'], 'id'));
    }

    public function testOnlyRequestsThatAllowTheChosenStore(): void
    {
        // At Cufra (3): Marta's request 2, Rui's request 5 and Pedro's request 18 allow it
        $this->assertSame([2, 5, 18], $this->sorted(array_column($this->help->feed(2, 3, 'all')['requests'], 'id')));
    }

    public function testWithoutAStoreTheUsualContinenteIsUsed(): void
    {
        $this->assertSame(1, $this->help->feed(2, null, 'groups')['store']['id']);
        $this->assertSame(1, $this->help->feed(2, 999, 'groups')['store']['id'], 'unknown store falls back too');
    }

    public function testExpiredRequestsLeaveTheFeed(): void
    {
        $this->execute("UPDATE requests SET deadline = now() - interval '1 minute' WHERE id = 6");

        $this->assertSame([15, 5], array_column($this->help->feed(2, 1, 'all')['requests'], 'id'), 'request 6 of Marta is gone');
        $this->assertSame('expired', $this->statusOf(6));
    }

    public function testGroupOnlyRequestIsNotFoundViaDirectUrlForNonMembers(): void
    {
        $this->assertNull($this->help->requestForHelper(4, 1, 1));   // Marta, Fernanda's group-only request
        $this->assertNotNull($this->help->requestForHelper(2, 1, 1)); // Inês is a member
    }

    // --- accept ---

    public function testAcceptCreatesTheAssignment(): void
    {
        $this->assertSame(BringAlongService::ACCEPTED, $this->help->accept(2, 6));

        $this->assertSame('accepted', $this->statusOf(6));
        $this->assertSame(2, $this->fetchValue('SELECT helper_id FROM assignments WHERE request_id = 6'));
    }

    public function testSecondHelperGetsTaken(): void
    {
        $this->help->accept(2, 6);

        $this->assertSame(BringAlongService::TAKEN, $this->help->accept(3, 6));
        $this->assertSame(1, (int) $this->fetchValue('SELECT count(*) FROM assignments WHERE request_id = 6'));
    }

    public function testYouCannotAcceptYourOwnRequest(): void
    {
        $this->assertSame(BringAlongService::NOT_FOUND, $this->help->accept(4, 6));
        $this->assertSame('open', $this->statusOf(6));
    }

    public function testNonMemberCannotAcceptAGroupOnlyRequest(): void
    {
        $this->assertSame(BringAlongService::NOT_FOUND, $this->help->accept(4, 1));
        $this->assertSame('open', $this->statusOf(1));
    }

    // --- edit and cancel after an accept (same atomic WHERE status = 'open') ---

    public function testEditAfterAcceptIsRefused(): void
    {
        $this->help->accept(2, 1);
        $before = $this->fetchValue("SELECT string_agg(product, ',' ORDER BY position) FROM request_items WHERE request_id = 1");

        $result = $this->requests->update(1, 1, [
            'items' => [['product' => 'Sal', 'brand' => '', 'quantity' => '1', 'rule' => 'other_brand_ok']],
            'stores' => ['1'],
            'deadline_date' => (new SystemClock())->now()->modify('+1 day')->format('d/m/Y'),
            'deadline_time' => '18:00',
            'estimated_total' => '',
            'everyone' => true,
            'groups' => [],
        ]);

        $this->assertSame(RequestService::UPDATE_NOT_OPEN, $result['outcome']);
        $this->assertSame($before, $this->fetchValue("SELECT string_agg(product, ',' ORDER BY position) FROM request_items WHERE request_id = 1"));
    }

    public function testCancelAfterAcceptIsRefused(): void
    {
        $this->help->accept(2, 1);

        $this->assertFalse($this->requests->cancel(1, 1));
        $this->assertSame('accepted', $this->statusOf(1));
    }

    public function testRequesterSeesTheHelpersNameAfterAccept(): void
    {
        $this->help->accept(2, 1);

        $request = $this->requests->findForRequester(1, 1);
        $this->assertSame('Inês Almeida', $request['helper_name']);
        $this->assertSame('5.0', $request['helper_rating']);
    }

    // --- task, checklist, amount, delivered ---

    public function testOnlyTheAcceptedHelperGetsTheDeliveryWithTheAddress(): void
    {
        $task = $this->help->delivery(2, 3);

        $this->assertSame('Rua do Passeio Alegre 520, Porto', $task['requester_address']);
        $this->assertSame('RUI9P5XC', $task['request_code']);
        $this->assertNull($this->help->delivery(4, 3));
    }

    public function testChecklistRejectsOtherBrandForOnlyThisBrand(): void
    {
        // Request 3: Fairy (other brand ok), Dodot (only this brand), yoghurt (any brand)
        $errors = $this->help->saveChecklist(2, 3, ['alternative', 'alternative', '']);

        $this->assertSame(['items.1'], array_keys($errors));
        $this->assertSame(0, (int) $this->fetchValue("SELECT count(*) FROM request_items WHERE request_id = 3 AND outcome <> 'pending'"));
    }

    public function testChecklistIsSavedAndCanBeCompleted(): void
    {
        $this->assertSame([], $this->help->saveChecklist(2, 3, ['alternative', 'bought', '']));
        $this->assertFalse($this->help->delivery(2, 3)['checklist_complete']);

        $this->assertSame([], $this->help->saveChecklist(2, 3, ['alternative', 'bought', 'skipped']));
        $this->assertTrue($this->help->delivery(2, 3)['checklist_complete']);
    }

    public function testOtherUserCannotChangeTheChecklist(): void
    {
        $this->assertArrayHasKey('checklist', $this->help->saveChecklist(4, 3, ['bought', 'bought', 'bought']));
    }

    // --- reporting the payment (US-12, US-13) ---

    /** @return array{amount: ?string, amount_verified: bool} */
    private function amountOf(int $requestId): array
    {
        return $this->db->query("SELECT amount, amount_verified FROM assignments WHERE request_id = $requestId")->fetch();
    }

    private function tillRows(int $requestId): int
    {
        return (int) $this->fetchValue('SELECT count(*) FROM till_transactions WHERE request_id = :id', ['id' => $requestId]);
    }

    public function testScannedCardIsConfirmedByContinente(): void
    {
        // Inês (card 2720004815162) on request 3, paid at Continente Matosinhos
        $this->help->saveChecklist(2, 3, ['alternative', 'bought', 'skipped']);

        $result = $this->help->reportPayment(2, 3, ['store' => '1', 'amount' => '31,80', 'card_scanned' => 'yes']);

        $this->assertSame(['errors' => [], 'outcome' => BringAlongService::PAYMENT_CONFIRMED], $result);
        $this->assertSame([['card' => '2720004815162', 'store' => 1, 'amount' => '31.80']], $this->continente->calls, 'card from the profile');
        $this->assertSame('bought', $this->statusOf(3));
        $this->assertSame(['amount' => '31.80', 'amount_verified' => true], $this->amountOf(3));
        $this->assertSame(
            ['store_id' => 1, 'card_number' => '2720004815162', 'amount' => '31.80'],
            $this->db->query('SELECT store_id, card_number, amount FROM till_transactions WHERE request_id = 3')->fetch()
        );
    }

    public function testForgottenCardIsNotVerifiedAndContinenteIsNotAsked(): void
    {
        $this->help->saveChecklist(2, 3, ['bought', 'bought', 'bought']);

        $result = $this->help->reportPayment(2, 3, ['store' => '3', 'amount' => '31,80', 'card_scanned' => 'no']);

        $this->assertSame(BringAlongService::PAYMENT_UNVERIFIED, $result['outcome']);
        $this->assertSame([], $this->continente->calls);
        $this->assertSame('bought', $this->statusOf(3), 'the request continues');
        $this->assertSame(['amount' => '31.80', 'amount_verified' => false], $this->amountOf(3));
        $this->assertSame(0, $this->tillRows(3));
    }

    public function testPurchaseContinenteDoesNotConfirmIsSavedUnverified(): void
    {
        $this->help = $this->service(new FakeContinenteGateway(confirms: false));
        $this->help->saveChecklist(2, 3, ['bought', 'bought', 'bought']);

        $result = $this->help->reportPayment(2, 3, ['store' => '1', 'amount' => '31,80', 'card_scanned' => 'yes']);

        $this->assertSame(BringAlongService::PAYMENT_NOT_CONFIRMED, $result['outcome']);
        $this->assertSame('bought', $this->statusOf(3));
        $this->assertFalse($this->amountOf(3)['amount_verified']);
        $this->assertSame(0, $this->tillRows(3));
    }

    public function testHelperWithoutCardReportsUnverified(): void
    {
        // Marta (no card) accepts Rui's request 5 and buys everything; no "did you scan" question
        $this->help->accept(4, 5);
        $this->help->saveChecklist(4, 5, ['bought', 'bought', 'skipped']);

        $result = $this->help->reportPayment(4, 5, ['store' => '1', 'amount' => '12,30', 'card_scanned' => '']);

        $this->assertSame(BringAlongService::PAYMENT_UNVERIFIED, $result['outcome']);
        $this->assertSame([], $this->continente->calls);
        $this->assertSame(['amount' => '12.30', 'amount_verified' => false], $this->amountOf(5));
    }

    public function testPaymentNeedsACompleteChecklistAndSavesNothing(): void
    {
        $result = $this->help->reportPayment(2, 3, ['store' => '1', 'amount' => '31,80', 'card_scanned' => 'yes']);

        $this->assertSame('Handle every item on the checklist first.', $result['errors']['payment']);
        $this->assertSame('accepted', $this->statusOf(3));
        $this->assertNull($this->amountOf(3)['amount']);
    }

    public function testStoreNotAllowedByTheRequestIsRefused(): void
    {
        $this->help->saveChecklist(2, 3, ['bought', 'bought', 'bought']);

        $result = $this->help->reportPayment(2, 3, ['store' => '2', 'amount' => '31,80', 'card_scanned' => 'yes']);

        $this->assertArrayHasKey('store', $result['errors']);
        $this->assertSame([], $this->continente->calls);
        $this->assertSame('accepted', $this->statusOf(3));
    }

    public function testPaymentCanOnlyBeReportedOnce(): void
    {
        $this->help->saveChecklist(2, 3, ['bought', 'bought', 'bought']);
        $this->help->reportPayment(2, 3, ['store' => '1', 'amount' => '31,80', 'card_scanned' => 'yes']);

        $second = $this->help->reportPayment(2, 3, ['store' => '1', 'amount' => '5,00', 'card_scanned' => 'yes']);

        $this->assertSame('This payment has already been reported.', $second['errors']['payment']);
        $this->assertSame('31.80', $this->amountOf(3)['amount']);
        $this->assertSame(1, $this->tillRows(3));
    }

    public function testOtherUserCannotReportThePayment(): void
    {
        $this->help->saveChecklist(2, 3, ['bought', 'bought', 'bought']);

        $result = $this->help->reportPayment(4, 3, ['store' => '1', 'amount' => '31,80', 'card_scanned' => '']);

        $this->assertArrayHasKey('payment', $result['errors']);
        $this->assertSame('accepted', $this->statusOf(3));
    }

    public function testDeliveredOnlyAfterBoughtAndOnlyByTheHelper(): void
    {
        $this->help->accept(4, 5);
        $this->assertFalse($this->help->markDelivered(4, 5), 'not bought yet');

        $this->help->saveChecklist(4, 5, ['bought', 'bought', 'bought']);
        $this->help->reportPayment(4, 5, ['store' => '1', 'amount' => '9,99', 'card_scanned' => '']);
        $this->assertFalse($this->help->markDelivered(2, 5), 'Inês is not the helper');

        $this->assertTrue($this->help->markDelivered(4, 5));
        $this->assertSame('delivered', $this->statusOf(5));
        $this->assertNotNull($this->fetchValue('SELECT delivered_at FROM assignments WHERE request_id = 5'));
    }

    public function testMyDeliveriesListsActiveDeliveries(): void
    {
        $this->help->accept(2, 6);

        $tasks = $this->help->deliveries(2);

        $this->assertSame([3, 6, 8], $this->sorted(array_column($tasks['active'], 'id')));
        // request 4 and the six older deliveries 9–14 from the seed
        $this->assertSame([4, 9, 10, 11, 12, 13, 14], $this->sorted(array_column($tasks['past'], 'id')));
    }

    /** @param list<int> $ids */
    private function sorted(array $ids): array
    {
        sort($ids);

        return $ids;
    }

    // --- nothing available (US-10): request 3, accepted by Inês, three items ---

    public function testEverythingSkippedClosesTheRequestWithoutPayment(): void
    {
        $this->assertSame([], $this->help->saveChecklist(2, 3, ['skipped', 'skipped', 'skipped']));

        $this->assertNull($this->help->closeNothingAvailable(2, 3));

        $this->assertSame('cancelled', $this->statusOf(3));
        $this->assertSame('nothing_available', $this->fetchValue('SELECT cancel_reason FROM requests WHERE id = 3'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM till_transactions WHERE request_id = 3'));
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM points_ledger WHERE request_id = 3'));
    }

    public function testNotPossibleWhenOneItemWasBought(): void
    {
        $this->help->saveChecklist(2, 3, ['skipped', 'bought', 'skipped']);

        $this->assertSame('Only possible when every item is skipped.', $this->help->closeNothingAvailable(2, 3));
        $this->assertSame('accepted', $this->statusOf(3));
    }

    public function testNotPossibleBeforeTheChecklistIsDone(): void
    {
        $this->help->saveChecklist(2, 3, ['skipped', 'skipped', '']);

        $this->assertNotNull($this->help->closeNothingAvailable(2, 3));
        $this->assertSame('accepted', $this->statusOf(3));
    }

    public function testOnlyTheAcceptedHelperCanCloseIt(): void
    {
        $this->help->saveChecklist(2, 3, ['skipped', 'skipped', 'skipped']);

        $this->assertSame('This delivery does not exist.', $this->help->closeNothingAvailable(4, 3)); // Marta
        $this->assertSame('This delivery does not exist.', $this->help->closeNothingAvailable(3, 3)); // Rui, the requester
        $this->assertSame('accepted', $this->statusOf(3));
    }

    public function testClosingTwiceDoesNothingTheSecondTime(): void
    {
        $this->help->saveChecklist(2, 3, ['skipped', 'skipped', 'skipped']);
        $this->help->closeNothingAvailable(2, 3);

        $this->assertSame('This request can no longer be closed this way.', $this->help->closeNothingAvailable(2, 3));
    }

    public function testTheRepositoryChecksEverythingSkippedItself(): void
    {
        // even if the service were bypassed: one bought item, and the UPDATE changes nothing
        $this->help->saveChecklist(2, 3, ['skipped', 'bought', 'skipped']);

        $this->assertFalse((new RequestRepository($this->db))->cancelNothingAvailable(3, 2));
        $this->assertSame('accepted', $this->statusOf(3));
    }

    public function testNoPaymentCanBeReportedWhenEverythingIsSkipped(): void
    {
        $this->help->saveChecklist(2, 3, ['skipped', 'skipped', 'skipped']);

        $result = $this->help->reportPayment(2, 3, ['store' => '1', 'amount' => '5,00', 'card_scanned' => 'yes']);

        $this->assertArrayHasKey('payment', $result['errors']);
        $this->assertSame('accepted', $this->statusOf(3));
    }
}
