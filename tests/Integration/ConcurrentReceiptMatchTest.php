<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Api\ActingUser;
use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\ReceiptMatchRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\ReceiptMatchService;
use PDO;

/**
 * Contract 3.2: two sends of different receipts for the same request at the same moment; only one is saved.
 *
 * A real race, like ConcurrentAcceptTest: the first send runs in this process but does not commit yet,
 * so the request row stays locked (SELECT … FOR UPDATE). A second PHP process sends another receipt and
 * has to wait. After the commit it finds the request bought with another receipt: 409 already_matched.
 * Needs committed data, so the test makes its own request and removes it afterwards.
 */
final class ConcurrentReceiptMatchTest extends DatabaseTestCase
{
    private const PEDRO = 7;
    private const JOANA = 11;
    private const FOZ = 7;

    private PDO $first;
    private ?int $requestId = null;
    private int $itemId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));

        $this->requestId = (int) $this->first->query(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (" . self::JOANA . ", 'accepted', true, now() + interval '1 day', 'RACE3RCP') RETURNING id"
        )->fetchColumn();
        $this->itemId = (int) $this->first->query(
            "INSERT INTO request_items (request_id, position, product, quantity) VALUES ($this->requestId, 1, 'Sal', 1) RETURNING id"
        )->fetchColumn();
        $this->first->exec("INSERT INTO request_stores (request_id, store_id) VALUES ($this->requestId, " . self::FOZ . ')');
        $this->first->exec("INSERT INTO assignments (request_id, helper_id, accepted_at) VALUES ($this->requestId, " . self::PEDRO . ", '2026-12-12 17:05:00+00')");
    }

    protected function tearDown(): void
    {
        if ($this->first->inTransaction()) {
            $this->first->rollBack();
        }
        if ($this->requestId !== null) {
            $this->first->exec("DELETE FROM receipt_matches WHERE request_id = $this->requestId"); // lines go with it (cascade)
            $this->first->exec("DELETE FROM assignments WHERE request_id = $this->requestId");
            $this->first->exec("DELETE FROM requests WHERE id = $this->requestId");               // items and stores cascade
        }
        parent::tearDown();
    }

    public function testOfTwoSendsAtTheSameMomentOnlyOneIsSaved(): void
    {
        // 1. the first send passes every check but is not committed yet: the request row stays locked
        $this->first->beginTransaction();
        $result = $this->service($this->first)->match(
            new ActingUser('pedro@example.com', self::PEDRO, 'pedro@example.com', true),
            'RACE3RCP',
            $this->body('rcp_race_first', 'ln_race_first')
        );
        $this->assertSame('bought', $result['status']);

        // 2. a second send, another receipt, in a separate process with its own connection
        $second = proc_open(
            [PHP_BINARY, __DIR__ . '/../Support/receipt-match-worker.php', 'RACE3RCP', (string) self::PEDRO,
                base64_encode(json_encode($this->body('rcp_race_second', 'ln_race_second'), JSON_THROW_ON_ERROR))],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($second);

        // 3. it has to wait for the lock
        sleep(3);
        $this->assertTrue(proc_get_status($second)['running'], 'the second send should wait for the lock');

        // 4. the first commits; the second now finds the request bought with another receipt
        $this->first->commit();
        $outcome = trim((string) stream_get_contents($pipes[1]));
        $errors = trim((string) stream_get_contents($pipes[2]));
        proc_close($second);

        $this->assertSame('already_matched', $outcome, $errors);
        $saved = $this->first->query("SELECT receipt_reference FROM receipt_matches WHERE request_id = $this->requestId")->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame(['rcp_race_first'], $saved, 'exactly one match, the first');
        $this->assertSame(['ln_race_first'], $this->first->query('SELECT line_id FROM receipt_match_lines WHERE line_id LIKE \'ln_race_%\'')->fetchAll(PDO::FETCH_COLUMN));
    }

    private function service(PDO $db): ReceiptMatchService
    {
        return new ReceiptMatchService($db, new ReceiptMatchRepository($db), new RequestRepository($db), new AssignmentRepository($db), new StoreRepository($db));
    }

    /** @return array<string, mixed> */
    private function body(string $receiptReference, string $lineId): array
    {
        return [
            'receiptReference' => $receiptReference,
            'sendId' => "snd_$receiptReference",
            'source' => 'distill_member',
            'storeName' => 'CONTINENTE BOM DIA FOZ',
            'purchaseDate' => '2026-12-12',
            'purchaseTime' => '18:00',
            'receiptTotalCents' => 1000,
            'items' => [[
                'itemId' => $this->itemId,
                'outcome' => 'bought',
                'lines' => [['lineId' => $lineId, 'name' => 'SAL FINO 1KG', 'brand' => null, 'quantity' => 1, 'unit' => 'each', 'unitPriceCents' => 45, 'priceCents' => 45]],
            ]],
            'totalCents' => 45,
        ];
    }
}
