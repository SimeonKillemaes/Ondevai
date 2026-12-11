<?php

declare(strict_types=1);

namespace OndeVai\Tests\Support;

use OndeVai\Api\ActingUserResolver;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\ConnectionRepository;
use OndeVai\Repositories\GuestSessionRepository;
use OndeVai\Repositories\HelperRequestRepository;
use OndeVai\Repositories\ReceiptCheckRepository;
use OndeVai\Repositories\ReceiptMatchRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\AcceptedRequestList;
use OndeVai\Services\DistillClient;
use OndeVai\Services\FakeDistillClient;
use OndeVai\Services\GuestSessionService;
use OndeVai\Services\ReceiptLookupService;
use OndeVai\Services\ReceiptMatchService;
use PDO;

/**
 * Shared set-up for the step 6 integration tests: accepted requests made with SQL, the fake Distill
 * in its own temp folder, and the services wired like public/index.php does.
 */
trait DistillFixtures
{
    private const BASE_URL = 'http://localhost:8000';
    private const PEDRO = 7;          // helper
    private const JOANA = 11;         // requester
    private const FOZ = 7;            // "Continente Bom Dia Foz"
    private const ACCEPTED_AT = '2026-12-12 17:05:00+00';

    private string $fakeDirectory = '';

    private function fakeClient(): FakeDistillClient
    {
        if ($this->fakeDirectory === '') {
            $this->fakeDirectory = sys_get_temp_dir() . '/ondevai-fake-it-' . bin2hex(random_bytes(4));
        }

        return new FakeDistillClient($this->fakeDirectory, self::BASE_URL);
    }

    /** @param array<string, mixed> $scenario */
    private function scenario(array $scenario): void
    {
        $this->fakeClient();
        @mkdir($this->fakeDirectory, 0777, true);
        file_put_contents($this->fakeDirectory . '/scenario.json', json_encode($scenario));
    }

    /** @return list<array<string, mixed>> the calls the fake Distill received */
    private function fakeCalls(): array
    {
        $file = $this->fakeDirectory . '/calls.jsonl';
        if ($this->fakeDirectory === '' || !is_file($file)) {
            return [];
        }

        return array_map(fn (string $line): array => json_decode($line, true), file($file, FILE_IGNORE_NEW_LINES));
    }

    private function removeFakeDirectory(): void
    {
        if ($this->fakeDirectory !== '') {
            foreach (glob($this->fakeDirectory . '/*') ?: [] as $file) {
                unlink($file);
            }
            @rmdir($this->fakeDirectory);
        }
    }

    /**
     * A new accepted request of Joana's for Pedro at Foz with one item ("Azeite", any brand).
     *
     * @return array{id: int, code: string, itemId: int}
     */
    private function acceptedRequest(int $helperId = self::PEDRO): array
    {
        $code = 'GS' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 6));
        $id = (int) $this->fetchValue(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (:joana, 'accepted', true, now() + interval '1 day', :code) RETURNING id",
            ['joana' => self::JOANA, 'code' => $code]
        );
        $itemId = (int) $this->fetchValue("INSERT INTO request_items (request_id, position, product, quantity) VALUES (:r, 1, 'Azeite', 2) RETURNING id", ['r' => $id]);
        $this->execute('INSERT INTO request_stores (request_id, store_id) VALUES (:r, :s)', ['r' => $id, 's' => self::FOZ]);
        $this->execute('INSERT INTO assignments (request_id, helper_id, accepted_at) VALUES (:r, :h, :at)', ['r' => $id, 'h' => $helperId, 'at' => self::ACCEPTED_AT]);

        return ['id' => $id, 'code' => $code, 'itemId' => $itemId];
    }

    /**
     * A match in the shape of 3.2 for that request, as Distill sends it after a guest session. Bought at
     * 18:31 Lisbon time, after ACCEPTED_AT; with $beforeAcceptance at 17:04, one minute before it.
     *
     * @param array{code: string, itemId: int} $request
     * @return array<string, mixed>
     */
    private function guestMatch(array $request, bool $beforeAcceptance = false): array
    {
        $suffix = bin2hex(random_bytes(4));

        return [
            'receiptReference' => "rcp_it_$suffix",
            'sendId' => "snd_it_$suffix",
            'source' => 'distill_guest',
            'storeNameAsPrinted' => 'CONTINENTE BOM DIA FOZ',
            'purchaseDate' => '2026-12-12',
            'purchaseTime' => $beforeAcceptance ? '17:04' : '18:31',
            'receiptTotalCents' => 2215,
            'items' => [[
                'itemId' => $request['itemId'],
                'outcome' => 'bought',
                'lines' => [[
                    'lineId' => "ln_it_$suffix",
                    'name' => 'AZEITE GALLO 75CL',
                    'brand' => 'Gallo',
                    'quantity' => 2,
                    'unit' => 'each',
                    'unitPriceCents' => 649,
                    'priceCents' => 1298,
                ]],
            ]],
            'totalCents' => 1298,
        ];
    }

    private function receiptMatchService(PDO $db): ReceiptMatchService
    {
        return new ReceiptMatchService(
            $db,
            new ReceiptMatchRepository($db),
            new RequestRepository($db),
            new AssignmentRepository($db),
            new ReceiptCheckRepository($db),
        );
    }

    private function lookupService(PDO $db, ?DistillClient $client, string $now = 'now'): ReceiptLookupService
    {
        return new ReceiptLookupService(
            $client,
            new ReceiptCheckRepository($db),
            new GuestSessionRepository($db),
            new ReceiptMatchRepository($db),
            $this->receiptMatchService($db),
            new ActingUserResolver(new UserRepository($db), new ConnectionRepository($db)),
            new FixedClock($now),
        );
    }

    private function guestSessionService(PDO $db, DistillClient $client, string $guestOrigin = self::BASE_URL): GuestSessionService
    {
        return new GuestSessionService(
            $db,
            $client,
            new AcceptedRequestList(new HelperRequestRepository($db)),
            new GuestSessionRepository($db),
            new ReceiptCheckRepository($db),
            $this->lookupService($db, $client),
            self::BASE_URL,
            $guestOrigin,
        );
    }

    private function requestStatus(int $requestId): string
    {
        return (string) $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $requestId]);
    }
}
