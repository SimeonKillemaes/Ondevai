<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use DateTimeImmutable;
use DateTimeZone;
use OndeVai\Api\ActingUserResolver;
use OndeVai\Api\ApiException;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\Response;
use OndeVai\Repositories\GuestSessionRepository;
use OndeVai\Services\AcceptedRequestList;
use OndeVai\Services\DistillConfig;
use OndeVai\Services\ReceiptMatchService;

/**
 * A pretend Distill guest page, for local work and the automated tests only: /dev/fake-distill/guest/{id}.
 * It exists only with DISTILL_CLIENT=fake and never in production (DistillConfig::isFakeMode()); otherwise
 * every address here is a 404.
 *
 * Like the real Distill, "Send" sends the receipt through the same service as PUT 3.2 (source
 * distill_guest), then sends the helper back to the returnUrl with ?sessionId=…&result=….
 */
final class FakeDistillController extends Controller
{
    public const ACTIONS = ['send' => 'sent', 'not_accepted' => 'not_accepted', 'expire' => 'expired', 'cancel' => 'cancelled'];
    private const FAKE_PRICE_CENTS = 199;

    public function __construct(
        private readonly GuestSessionRepository $sessions,
        private readonly AcceptedRequestList $acceptedRequests,
        private readonly ReceiptMatchService $receiptMatch,
        private readonly ActingUserResolver $actingUsers,
    ) {
    }

    /** GET /dev/fake-distill/guest/{sessionId} */
    public function show(string $sessionId): void
    {
        $session = $this->findSession($sessionId);

        $this->render('dev/fake-distill', [
            'title' => 'Fake Distill – development only',
            'session' => $session,
            'requests' => $this->requestsOf($session),
        ]);
    }

    /** POST /dev/fake-distill/guest/{sessionId} – one of the four buttons */
    public function act(string $sessionId): void
    {
        $session = $this->findSession($sessionId);
        $this->verifyCsrf();

        $action = Request::post('action');
        $result = self::ACTIONS[$action] ?? throw new HttpException(400, 'Unknown action.');

        // A pretend receipt only for the task page the helper came from (the real Distill lets them choose)
        $request = $this->taskPageRequest($session);
        if ($request !== null && ($action === 'send' || $action === 'not_accepted')) {
            try {
                $this->receiptMatch->match($this->actingUsers->resolve($session['helper_email']), $request['code'], self::receiptFor($request, $action === 'not_accepted'));
            } catch (ApiException) {
                $result = 'not_accepted';                // OndeVai saved the reason; the task page shows it
            }
        }

        Response::redirect($session['return_url'] . '?' . http_build_query(['sessionId' => $session['session_id'], 'result' => $result]));
    }

    /** @return array<string, mixed> */
    private function findSession(string $sessionId): array
    {
        if (!DistillConfig::isFakeMode()) {
            throw new HttpException(404, 'This page does not exist.');
        }

        return $this->sessions->find($sessionId) ?? throw new HttpException(404, 'This page does not exist.');
    }

    /**
     * The request of the returnUrl (/deliveries/{id}), if the session covers it and it is still accepted.
     *
     * @param array<string, mixed> $session
     * @return array<string, mixed>|null
     */
    private function taskPageRequest(array $session): ?array
    {
        $taskPageId = (int) basename((string) parse_url($session['return_url'], PHP_URL_PATH));
        foreach ($this->acceptedRequests->forHelperWithIds((int) $session['helper_id']) as $row) {
            if ($row['id'] === $taskPageId && in_array($taskPageId, $this->sessions->requestIdsOf((int) $session['id']), true)) {
                return $row['request'];
            }
        }

        return null;
    }

    /**
     * The session's requests that are still accepted by its helper, in the shape of 3.1.
     *
     * @param array<string, mixed> $session
     * @return list<array<string, mixed>>
     */
    private function requestsOf(array $session): array
    {
        $ids = $this->sessions->requestIdsOf((int) $session['id']);
        $requests = [];
        foreach ($this->acceptedRequests->forHelperWithIds((int) $session['helper_id']) as $row) {
            if (in_array($row['id'], $ids, true)) {
                $requests[] = $row['request'];
            }
        }

        return $requests;
    }

    /**
     * A pretend receipt in the shape of contract 3.2 that shows every case in one send:
     * item 1 bought (two receipt lines when 2 or more were asked), item 2 another brand when its rule
     * allows that (otherwise bought by weight), items 3 and later not available. Bought now, in the
     * first allowed store (printed in capitals, like a real receipt); with $beforeAcceptance a day before the
     * helper accepted the request, so OndeVai refuses it with purchased_before_acceptance.
     *
     * @param array<string, mixed> $request in the shape of 3.1
     * @return array<string, mixed>
     */
    private static function receiptFor(array $request, bool $beforeAcceptance): array
    {
        $lisbon = new DateTimeZone('Europe/Lisbon');
        $boughtAt = $beforeAcceptance
            ? (new DateTimeImmutable((string) $request['acceptedAt']))->setTimezone($lisbon)->modify('-1 day')
            : new DateTimeImmutable('now', $lisbon);
        $items = [];
        $total = 0;
        foreach (array_values($request['items']) as $index => $item) {
            [$outcome, $lines] = self::fakeLines($index, $item);
            foreach ($lines as $line) {
                $total += $line['priceCents'];
            }
            $items[] = ['itemId' => $item['itemId'], 'outcome' => $outcome, 'lines' => $lines];
        }

        return [
            'receiptReference' => 'rcp_fake_' . bin2hex(random_bytes(8)),
            'sendId' => 'snd_fake_' . bin2hex(random_bytes(6)),
            'source' => 'distill_guest',
            'storeNameAsPrinted' => mb_strtoupper($request['allowedStores'][0]['name'] ?? ''),
            'purchaseDate' => $boughtAt->format('Y-m-d'),
            'purchaseTime' => $boughtAt->format('H:i'),
            'receiptTotalCents' => $total + 500,                 // the helper also bought something for themself
            'items' => $items,
            'totalCents' => $total,
        ];
    }

    /**
     * @param array<string, mixed> $item
     * @return array{0: string, 1: list<array<string, mixed>>} outcome and receipt lines
     */
    private static function fakeLines(int $index, array $item): array
    {
        $name = mb_strtoupper($item['product']);
        if ($index === 0) {
            $count = $item['quantity'] >= 2 ? 2 : 1;             // two lines for one item, like two scans at the till
            $perLine = intdiv($item['quantity'], $count);
            $lines = [];
            for ($i = 0; $i < $count; $i++) {
                $lines[] = self::line($name, $item['brand'], $perLine, 'each', self::FAKE_PRICE_CENTS);
            }

            return ['bought', $lines];
        }
        if ($index === 1 && $item['brand'] !== null && $item['rule'] === 'other_brand_ok') {
            return ['alternative', [self::line($name . ' MARCA CONTINENTE', 'Continente', $item['quantity'], 'each', 149)]];
        }
        if ($index === 1) {
            return ['bought', [self::line($name . ' A GRANEL', null, 0.452, 'kg', self::FAKE_PRICE_CENTS)]];
        }

        return ['skipped', []];
    }

    /** @return array<string, mixed> one receipt line of 3.2 */
    private static function line(string $name, ?string $brand, int|float $quantity, string $unit, int $unitPriceCents): array
    {
        return [
            'lineId' => 'ln_fake_' . bin2hex(random_bytes(6)),
            'name' => $name,
            'brand' => $brand,
            'quantity' => $quantity,
            'unit' => $unit,
            'unitPriceCents' => $unitPriceCents,
            'priceCents' => (int) round($quantity * $unitPriceCents),
        ];
    }
}
