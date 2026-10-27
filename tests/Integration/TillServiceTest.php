<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use OndeVai\Services\TillService;

/**
 * The simulated till against the test database (US-12).
 * Seed: request 3 (code RUI9P5XC, stores 1 and 3) is accepted by Inês (card 2720004815162).
 */
final class TillServiceTest extends DatabaseTestCase
{
    private TillService $till;

    protected function setUp(): void
    {
        parent::setUp();
        $this->till = new TillService(
            $this->db,
            new RequestRepository($this->db),
            new AssignmentRepository($this->db),
            new TillTransactionRepository($this->db),
            new StoreRepository($this->db),
        );
    }

    private function completeChecklist(): void
    {
        $this->execute("UPDATE request_items SET outcome = 'bought' WHERE request_id = 3");
    }

    private function input(array $overrides = []): array
    {
        return $overrides + ['store' => '1', 'code' => 'rui9p5xc', 'card_number' => '2720 0048 15162', 'amount' => '31,80'];
    }

    private function tillRows(): int
    {
        return (int) $this->fetchValue('SELECT count(*) FROM till_transactions WHERE request_id = 3');
    }

    public function testSuccessfulPaymentSavesEverything(): void
    {
        $this->completeChecklist();

        $result = $this->till->pay($this->input());

        $this->assertSame([], $result['errors']);
        $this->assertSame(3, $result['requestId']);
        $this->assertSame('bought', $this->fetchValue('SELECT status FROM requests WHERE id = 3'));
        $this->assertSame(
            ['amount' => '31.80', 'amount_verified' => true],
            $this->db->query('SELECT amount, amount_verified FROM assignments WHERE request_id = 3')->fetch()
        );
        $till = $this->db->query('SELECT store_id, card_number, amount FROM till_transactions WHERE request_id = 3')->fetch();
        $this->assertSame(['store_id' => 1, 'card_number' => '2720004815162', 'amount' => '31.80'], $till);

        $receipt = $this->till->receipt($result['transactionId']);
        $this->assertSame('Continente Matosinhos', $receipt['store_name']);
    }

    public function testIncompleteChecklistIsRefusedAndNothingIsSaved(): void
    {
        $result = $this->till->pay($this->input());

        $this->assertArrayHasKey('code', $result['errors']);
        $this->assertSame(0, $this->tillRows());
        $this->assertSame('accepted', $this->fetchValue('SELECT status FROM requests WHERE id = 3'));
    }

    public function testSomeoneElsesCardIsRefused(): void
    {
        $this->completeChecklist();

        $result = $this->till->pay($this->input(['card_number' => '2720002342108'])); // Rui's own card

        $this->assertArrayHasKey('card_number', $result['errors']);
        $this->assertSame(0, $this->tillRows());
    }

    public function testStoreNotAllowedByTheRequestIsRefused(): void
    {
        $this->completeChecklist();

        $result = $this->till->pay($this->input(['store' => '2']));

        $this->assertArrayHasKey('store', $result['errors']);
        $this->assertSame(0, $this->tillRows());
    }

    public function testUnknownCodeIsRefused(): void
    {
        $this->assertSame('There is no request with this code.', $this->till->pay($this->input(['code' => 'ZZZZZZZZ']))['errors']['code']);
    }

    public function testOpenRequestIsRefused(): void
    {
        $result = $this->till->pay($this->input(['code' => 'FRN4K2QA'])); // Fernanda's open request

        $this->assertSame('This request has not been accepted by a helper yet.', $result['errors']['code']);
    }

    public function testPayingTwiceIsRefused(): void
    {
        $this->completeChecklist();
        $this->till->pay($this->input());

        $second = $this->till->pay($this->input());

        $this->assertSame('This request has already been paid.', $second['errors']['code']);
        $this->assertSame(1, $this->tillRows());
    }
}
