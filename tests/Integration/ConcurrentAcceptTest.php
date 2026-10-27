<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use DateTimeImmutable;
use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Repositories\RequestRepository;
use PDO;

/**
 * US-09: "If two helpers accept at the same time, only the first succeeds."
 *
 * A real race, like two phones: Inês accepts in this process, but does not finish her
 * transaction yet. Meanwhile a second PHP process (Rui, with its own database connection)
 * tries to accept the same request and has to wait for Inês's row lock. When Inês commits,
 * Rui's UPDATE finds the request no longer open and he gets "taken".
 *
 * This test needs committed data (other connections cannot see uncommitted rows), so it
 * creates its own request and removes it again afterwards.
 */
final class ConcurrentAcceptTest extends DatabaseTestCase
{
    private const INES = 2;
    private const RUI = 3;

    private PDO $inesConnection;
    private ?int $requestId = null;

    protected function setUp(): void
    {
        parent::setUp();
        $this->inesConnection = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));

        // Marta's request for everyone at store 1, committed so the other process can see it
        $this->requestId = (int) $this->inesConnection->query(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (4, 'open', true, now() + interval '1 day', 'RACE2TST') RETURNING id"
        )->fetchColumn();
        $this->inesConnection->exec("INSERT INTO request_items (request_id, position, product, quantity) VALUES ($this->requestId, 1, 'Sal', 1)");
        $this->inesConnection->exec("INSERT INTO request_stores (request_id, store_id) VALUES ($this->requestId, 1)");
    }

    protected function tearDown(): void
    {
        if ($this->inesConnection->inTransaction()) {
            $this->inesConnection->rollBack();
        }
        if ($this->requestId !== null) {
            $this->inesConnection->exec("DELETE FROM assignments WHERE request_id = $this->requestId");
            $this->inesConnection->exec("DELETE FROM requests WHERE id = $this->requestId");
        }
        parent::tearDown();
    }

    public function testOfTwoHelpersAcceptingAtTheSameMomentExactlyOneSucceeds(): void
    {
        // 1. Inês accepts, but her transaction is still open: the request row is locked
        $this->inesConnection->beginTransaction();
        $accepted = (new RequestRepository($this->inesConnection))->accept($this->requestId, self::INES, new DateTimeImmutable());
        $this->assertTrue($accepted);

        // 2. Rui tries at the same moment, in a separate process with its own connection
        $rui = proc_open(
            [PHP_BINARY, __DIR__ . '/../Support/accept-worker.php', (string) $this->requestId, (string) self::RUI],
            [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
            $pipes
        );
        $this->assertIsResource($rui);

        // 3. Rui's process cannot finish: it waits for Inês's lock
        sleep(3);
        $this->assertTrue(proc_get_status($rui)['running'], 'Rui should be waiting for the lock');

        // 4. Inês commits; Rui's UPDATE now finds the request accepted and changes nothing
        $this->inesConnection->commit();
        $ruiOutcome = trim((string) stream_get_contents($pipes[1]));
        $ruiErrors = trim((string) stream_get_contents($pipes[2]));
        proc_close($rui);

        $this->assertSame('taken', $ruiOutcome, $ruiErrors);
        $assignments = $this->inesConnection
            ->query("SELECT helper_id FROM assignments WHERE request_id = $this->requestId")
            ->fetchAll(PDO::FETCH_COLUMN);
        $this->assertSame([self::INES], $assignments, 'exactly one assignment, for Inês');
    }
}
