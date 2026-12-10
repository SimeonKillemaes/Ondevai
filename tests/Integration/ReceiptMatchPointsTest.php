<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Api\ActingUser;
use OndeVai\Core\SystemClock;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\ReceiptMatchRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\ClosingService;
use OndeVai\Services\PointsService;
use OndeVai\Services\ReceiptMatchService;

/**
 * Points after a Distill receipt check (option A): the passed receipt-match counts as the verified amount,
 * the points rules themselves are unchanged. The €10 minimum is checked against totalCents.
 * Full path: receipt-match → delivered → requester confirms → helper confirms (the request closes).
 */
final class ReceiptMatchPointsTest extends DatabaseTestCase
{
    private const PEDRO = 7;
    private const JOANA = 11;
    private const FOZ = 7;

    public function testAReceiptCheckOfAtLeastTenEurosGivesPoints(): void
    {
        $requestId = $this->matchedRequest(1234);

        $this->assertSame([true, 'distill_receipt', '12.34'], $this->verification($requestId));
        $this->assertSame(PointsService::CREDITED, $this->close($requestId));
    }

    public function testAReceiptCheckBelowTenEurosPassesButGivesNoPoints(): void
    {
        $requestId = $this->matchedRequest(999);

        $this->assertSame([true, 'distill_receipt', '9.99'], $this->verification($requestId), 'the receipt check itself passed');
        $this->assertSame(PointsService::UNDER_MINIMUM, $this->close($requestId));
    }

    /** A new accepted request of Joana's for Pedro, matched by a receipt of $totalCents. */
    private function matchedRequest(int $totalCents): int
    {
        $code = 'PTS' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
        $requestId = (int) $this->fetchValue(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (:joana, 'accepted', true, now() + interval '1 day', :code) RETURNING id",
            ['joana' => self::JOANA, 'code' => $code]
        );
        $itemId = (int) $this->fetchValue("INSERT INTO request_items (request_id, position, product, quantity) VALUES (:r, 1, 'Azeite', 1) RETURNING id", ['r' => $requestId]);
        $this->execute('INSERT INTO request_stores (request_id, store_id) VALUES (:r, :s)', ['r' => $requestId, 's' => self::FOZ]);
        $this->execute("INSERT INTO assignments (request_id, helper_id, accepted_at) VALUES (:r, :h, '2026-12-12 17:05:00+00')", ['r' => $requestId, 'h' => self::PEDRO]);

        $service = new ReceiptMatchService($this->db, new ReceiptMatchRepository($this->db), new RequestRepository($this->db), new AssignmentRepository($this->db), new StoreRepository($this->db));
        $service->match(new ActingUser('pedro@example.com', self::PEDRO, 'pedro@example.com', true), $code, [
            'receiptReference' => "rcp_$code", 'sendId' => "snd_$code", 'source' => 'distill_member',
            'storeName' => 'CONTINENTE BOM DIA FOZ', 'purchaseDate' => '2026-12-12', 'purchaseTime' => '18:00',
            'receiptTotalCents' => $totalCents,
            'items' => [['itemId' => $itemId, 'outcome' => 'bought', 'lines' => [
                ['lineId' => "ln_$code", 'name' => 'AZEITE', 'brand' => null, 'quantity' => 1, 'unit' => 'each', 'unitPriceCents' => $totalCents, 'priceCents' => $totalCents],
            ]]],
            'totalCents' => $totalCents,
        ]);

        return $requestId;
    }

    /** @return array{0: bool, 1: ?string, 2: string} amount_verified, verified_by, amount */
    private function verification(int $requestId): array
    {
        $row = $this->db->query("SELECT amount_verified, verified_by, amount::text AS amount FROM assignments WHERE request_id = $requestId")->fetch();

        return [(bool) $row['amount_verified'], $row['verified_by'], $row['amount']];
    }

    /** Delivered, then both confirmations, as in the app. Returns the points result. */
    private function close(int $requestId): ?string
    {
        $requests = new RequestRepository($this->db);
        $this->assertTrue($requests->markDelivered($requestId, self::PEDRO));
        $closing = new ClosingService($this->db, $requests, new AssignmentRepository($this->db), new PointsRepository($this->db), new RatingRepository($this->db), new SystemClock());

        $this->assertNull($closing->confirmPaidByRequester(self::JOANA, $requestId));
        $result = $closing->confirmPaymentReceived(self::PEDRO, $requestId);
        $this->assertNull($result['error']);

        return $result['pointsResult'];
    }
}
