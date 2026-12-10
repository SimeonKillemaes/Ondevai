<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Core\SystemClock;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Services\ClosingService;
use PDO;

/**
 * Closing is atomic (US-16, US-17): two "Payment received" confirmations at the same moment
 * (e.g. a double tap, or phone and laptop) close the request once and credit points once.
 *
 * Like ConcurrentAcceptTest: the first confirmation runs in this process and keeps its
 * transaction open; a second PHP process confirms at the same time and has to wait for the
 * row lock. When the first commits, the second finds the request already closed.
 * Needs committed data, so it creates its own request and removes it again afterwards.
 */
final class ConcurrentCloseTest extends DatabaseTestCase
{
    private const MARTA = 4;
    private const RUI = 3;

    private PDO $first;
    private ?int $requestId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->first = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));

        // Marta's request, delivered by Rui (who has a card), €12.00 confirmed by Continente,
        // and Marta already confirmed she paid: ready for Rui's "Payment received"
        $this->requestId = (int) $this->first->query(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (4, 'delivered', true, now() + interval '1 day', 'RACE3CLS') RETURNING id"
        )->fetchColumn();
        $this->first->exec(
            "INSERT INTO assignments (request_id, helper_id, amount, amount_verified, verified_by, delivered_at, requester_confirmed_at)
             VALUES ($this->requestId, 3, 12.00, true, 'continente_simulation', now(), now())"
        );
    }

    protected function tearDown(): void
    {
        if ($this->first->inTransaction()) {
            $this->first->rollBack();
        }
        if ($this->requestId !== null) {
            $this->first->exec("DELETE FROM points_ledger WHERE request_id = $this->requestId");
            $this->first->exec("DELETE FROM assignments WHERE request_id = $this->requestId");
            $this->first->exec("DELETE FROM requests WHERE id = $this->requestId");
        }
        parent::tearDown();
    }

    public function testTwoConfirmationsAtTheSameMomentCloseOnceWithOneLedgerRow(): void
    {
        $closing = new ClosingService(
            $this->first,
            new RequestRepository($this->first),
            new AssignmentRepository($this->first),
            new PointsRepository($this->first),
            new RatingRepository($this->first),
            new SystemClock(),
        );

        // 1. The first confirmation closes the request, but its transaction is still open
        $this->first->beginTransaction();
        $this->assertSame(['error' => null, 'pointsResult' => 'credited'], $closing->confirmPaymentReceived(self::RUI, $this->requestId));

        // 2. The second confirmation, at the same moment, from another process
        $second = proc_open(
            [PHP_BINARY, __DIR__ . '/../Support/close-worker.php', (string) $this->requestId, (string) self::RUI],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($second);

        sleep(3);
        $this->assertTrue(proc_get_status($second)['running'], 'The second confirmation should be waiting for the lock');

        // 3. The first commits; the second finds the request closed and changes nothing
        $this->first->commit();
        $output = trim((string) stream_get_contents($pipes[1]));
        $errors = trim((string) stream_get_contents($pipes[2]));
        proc_close($second);

        $this->assertSame('This request is already closed.', $output, $errors);
        $this->assertSame('closed', $this->first->query("SELECT status FROM requests WHERE id = $this->requestId")->fetchColumn());
        $this->assertSame(1, (int) $this->first->query("SELECT count(*) FROM points_ledger WHERE request_id = $this->requestId")->fetchColumn());
    }
}
