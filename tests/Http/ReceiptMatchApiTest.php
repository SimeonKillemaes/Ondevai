<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/**
 * Integration step 5 through the real app: 3.2 PUT /api/v1/requests/{code}/receipt-match.
 * Own test server (port 8016) with a key generated per run; never calls the real Distill.
 *
 * Each test makes its own accepted requests (helper, stores and items as needed) with SQL, and gives
 * every body its own receiptReference, sendId and lineIds, so the tests do not depend on each other.
 * The example bodies of docs/contract-examples are used with the item ids of those requests.
 */
final class ReceiptMatchApiTest extends HttpTestCase
{
    use CallsApi;

    private const PORT_RECEIPT_API = 8016;
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';
    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/D';
    /** Accepted 2026-12-12 17:05 UTC (= Lisbon in winter); the examples bought at 18:42. */
    private const ACCEPTED_AT = '2026-12-12 17:05:30+00';

    /** Items like the contract's 3.1 example: no brand, only this brand, a brand with other brands ok */
    private const MEMBER_ITEMS = [
        ['Leite meio-gordo', null, 'other_brand_ok'],
        ['Café', 'Delta', 'only_this_brand'],
        ['Ovos', 'Continente', 'other_brand_ok'],
    ];

    private const FOZ = 7;
    private const ANTAS = 5;
    private const MATOSINHOS = 1;

    private static string $apiUrl;
    private static string $key;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass(); // fresh schema and demo data on the test branch

        self::$key = 'test-' . bin2hex(random_bytes(16));
        self::$apiUrl = TestServer::start(self::PORT_RECEIPT_API, [
            'DATABASE_URL' => self::testDatabaseUrl(),
            'APP_ENV' => 'test',
            'GEOCODER' => 'fake',
            'ONDEVAI_INBOUND_KEY' => self::$key,
        ]);
    }

    protected function setUp(): void
    {
        // Pedro, Inês and Joana have connected Distill; Carlos and Miguel have not
        foreach (['pedro@example.com', 'ines@example.com', 'joana@example.com'] as $email) {
            $this->value(
                "INSERT INTO distill_connections (connection_id, user_id)
                 SELECT 'con_test_' || id, id FROM users WHERE email = :email
                 ON CONFLICT (user_id) DO NOTHING RETURNING id",
                ['email' => $email]
            );
        }
    }

    // --- the example bodies ---

    public function testEveryExampleBodyIsAcceptedAndAnsweredInTheShapeOfTheExampleResponse(): void
    {
        $response = $this->example('receipt-match-response.json');
        $cases = [
            ['receipt-match-member.json', 'pedro@example.com', [self::FOZ], self::MEMBER_ITEMS],
            ['receipt-match-two-lines.json', 'pedro@example.com', [self::FOZ], self::MEMBER_ITEMS],
            ['receipt-match-weighed.json', 'pedro@example.com', [self::FOZ, self::ANTAS], [['Bananas', null, 'other_brand_ok'], ['Pão de forma', 'Bimbo', 'other_brand_ok']]],
            // guest (use case 2): Miguel has no Distill connection, and needs none
            ['receipt-match-guest.json', 'miguel@example.com', [self::MATOSINHOS], [['Arroz agulha', 'Caçarola', 'other_brand_ok']]],
        ];

        foreach ($cases as [$file, $helper, $stores, $items]) {
            [$code, $itemIds] = $this->acceptedRequest($helper, $stores, $items);
            $body = $this->body($file, $itemIds);

            $answer = $this->send($code, $body, $helper);

            $this->assertSame(200, $answer->status, "$file: $answer->body");
            $json = $this->json($answer);
            $this->assertSame(array_keys($response), array_keys($json), $file);
            $this->assertSame(array_map('gettype', $response), array_map('gettype', $json), $file);
            $this->assertSame([$code, 'bought', $body['totalCents'], true], [$json['code'], $json['status'], $json['amountCents'], $json['amountVerified']]);
            $this->assertMatchesRegularExpression(self::TIMESTAMP, $json['receivedAt']);

            // stored: bought, the amount verified by the receipt, the lines, each item's outcome and price
            $this->assertSame('bought', $this->value("SELECT status FROM requests WHERE request_code = '$code'"));
            $this->assertSame([$body['totalCents'], 'distill_receipt'], [
                (int) round(100 * (float) $this->value("SELECT a.amount FROM assignments a JOIN requests r ON r.id = a.request_id WHERE r.request_code = '$code'")),
                $this->value("SELECT a.verified_by FROM assignments a JOIN requests r ON r.id = a.request_id WHERE r.request_code = '$code'"),
            ]);
            $lineCount = array_sum(array_map(fn (array $item): int => count($item['lines']), $body['items']));
            $this->assertSame($lineCount, (int) $this->value("SELECT count(*) FROM receipt_match_lines l JOIN receipt_matches m ON m.id = l.receipt_match_id JOIN requests r ON r.id = m.request_id WHERE r.request_code = '$code'"));
            foreach ($body['items'] as $item) {
                $this->assertSame($item['outcome'], $this->value('SELECT outcome FROM request_items WHERE id = ' . $item['itemId']));
            }
        }
    }

    // --- every error code, in the contract's shape ---

    public function testEveryErrorAnswersWithItsExampleFile(): void
    {
        [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $good = $this->body('receipt-match-member.json', $itemIds);

        $cases = [
            'request_not_found' => fn () => $this->send('ZZZZ9999', $good, 'pedro@example.com'),
            'not_the_helper' => fn () => $this->send($code, $good, 'joana@example.com'),
            'not_connected' => fn () => $this->send($code, $good, 'carlos@example.com'),
            'items_incomplete' => fn () => $this->send($code, self::withItems($good, [$good['items'][0], $good['items'][2]]), 'pedro@example.com'),
            'nothing_bought' => fn () => $this->send($code, self::allSkipped($good), 'pedro@example.com'),
            'brand_rule_broken' => fn () => $this->send($code, self::outcome($good, 1, 'alternative', self::fresh($good['items'][0]['lines'])), 'pedro@example.com'),
            'purchase_time_missing' => fn () => $this->send($code, ['purchaseTime' => null] + $good, 'pedro@example.com'),
            'purchased_before_acceptance' => fn () => $this->send($code, ['purchaseTime' => '17:04'] + $good, 'pedro@example.com'),
            'invalid_key' => fn () => $this->api('PUT', self::path($code), key: null, actingUser: 'pedro@example.com', body: json_encode($good)),
        ];

        foreach ($cases as $error => $call) {
            $answer = $call();
            $this->assertSame($this->example("error-$error.json"), $this->json($answer), $error);
            $this->assertSame($this->statusOfExample($error), $answer->status, $error);
        }

        // invalid_body has a message that says what is wrong
        foreach ([
            'no X-Acting-User' => $this->api('PUT', self::path($code), body: json_encode($good)),
            'not JSON' => $this->api('PUT', self::path($code), actingUser: 'pedro@example.com', body: '{"items": '),
            'sum is wrong' => $this->send($code, ['totalCents' => 1] + $good, 'pedro@example.com'),
            'only the old storeName (draft 0.4)' => $this->send($code, ['storeName' => 'CONTINENTE BOM DIA FOZ'] + self::without($good, 'storeNameAsPrinted'), 'pedro@example.com'),
            'storeNameAsPrinted a number' => $this->send($code, ['storeNameAsPrinted' => 7] + $good, 'pedro@example.com'),
        ] as $case => $answer) {
            $this->assertSame(400, $answer->status, $case);
            $this->assertSame('invalid_body', $this->json($answer)['error']['code'], $case);
        }

        // nothing above was saved: the request is still accepted and can take the good body
        $this->assertSame(200, $this->send($code, $good, 'pedro@example.com')->status);
    }

    public function testStatusRulesRequestNotAcceptedAndAlreadyMatched(): void
    {
        // delivered (seed FRN8D3LV, Inês) → request_not_accepted
        $delivered = $this->send('FRN8D3LV', $this->body('receipt-match-member.json', [1, 2, 3]), 'ines@example.com');
        $this->assertSame($this->example('error-request_not_accepted.json'), $this->json($delivered));

        // bought without a receipt (payment reported with the simulated till) → already_matched
        [$tillCode, $tillItems] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $this->sql("UPDATE requests SET status = 'bought' WHERE request_code = '$tillCode'");
        $this->assertSame($this->example('error-already_matched.json'), $this->json($this->send($tillCode, $this->body('receipt-match-member.json', $tillItems), 'pedro@example.com')));

        // bought with another receipt → already_matched
        [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $this->assertSame(200, $this->send($code, $this->body('receipt-match-member.json', $itemIds), 'pedro@example.com')->status);
        $other = $this->send($code, $this->body('receipt-match-member.json', $itemIds), 'pedro@example.com');
        $this->assertSame(409, $other->status);
        $this->assertSame('already_matched', $this->json($other)['error']['code']);
    }

    // --- order of the checks ---

    public function testTheChecksRunInTheOrderOfTheErrorTable(): void
    {
        [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $good = $this->body('receipt-match-member.json', $itemIds);

        $cases = [
            'unknown code with a broken body' => ['invalid_body', fn () => $this->send('ZZZZ9999', ['totalCents' => 1] + $good, 'pedro@example.com')],
            'not connected and unknown code' => ['not_connected', fn () => $this->send('ZZZZ9999', $good, 'carlos@example.com')],
            'a guest needs no connection: unknown code' => ['request_not_found', fn () => $this->send('ZZZZ9999', ['source' => 'distill_guest'] + $good, 'carlos@example.com')],
            'not the helper of a delivered request' => ['not_the_helper', fn () => $this->send('FRN8D3LV', $good, 'pedro@example.com')],
            'too early on a request that is not accepted' => ['request_not_accepted', fn () => $this->send('FRN8D3LV', ['purchaseTime' => '08:00'] + $good, 'ines@example.com')],
            'an item missing and too early' => ['items_incomplete', fn () => $this->send($code, ['purchaseTime' => '08:00'] + self::withItems($good, [$good['items'][2]]), 'pedro@example.com')],
            'brand rule broken and too early' => ['brand_rule_broken', fn () => $this->send($code, ['purchaseTime' => '08:00'] + self::outcome($good, 1, 'alternative', self::fresh($good['items'][0]['lines'])), 'pedro@example.com')],
            'no date and no store' => ['purchase_time_missing', fn () => $this->send($code, ['purchaseDate' => null, 'storeNameAsPrinted' => null] + $good, 'pedro@example.com')],
            'unknown store and too early: only the time counts' => ['purchased_before_acceptance', fn () => $this->send($code, ['storeNameAsPrinted' => 'NOWHERE', 'purchaseTime' => '08:00'] + $good, 'pedro@example.com')],
        ];

        foreach ($cases as $case => [$expected, $call]) {
            $this->assertSame($expected, $this->json($call())['error']['code'], $case);
        }
    }

    // --- the store on the receipt (contract 0.5) ---

    public function testTheStoreOnTheReceiptIsSavedAsPrintedAndNeverChecked(): void
    {
        foreach ([
            'a store the requester did not choose' => 'CONTINENTE ANTAS',
            'a name OndeVai does not know' => 'CBD CAMPO 24 AGOSTO',
            'no store printed' => null,
        ] as $case => $printed) {
            [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
            $answer = $this->send($code, ['storeNameAsPrinted' => $printed] + $this->body('receipt-match-member.json', $itemIds), 'pedro@example.com');

            $this->assertSame(200, $answer->status, $case);
            $this->assertSame($printed, $this->fetchValue(
                'SELECT m.store_name_printed FROM receipt_matches m JOIN requests r ON r.id = m.request_id WHERE r.request_code = :code',
                ['code' => $code]
            ), $case);
        }
    }

    // --- repeats ---

    public function testRetriesWhileAcceptedAndWhileBought(): void
    {
        [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $body = $this->body('receipt-match-member.json', $itemIds);

        // first send refused (time unreadable), then the same send corrected: handled as the first send
        $this->assertSame(422, $this->send($code, ['purchaseTime' => null] + $body, 'pedro@example.com')->status);
        $this->assertSame(200, $this->send($code, $body, 'pedro@example.com')->status);

        // while bought: the same receiptReference and sendId replaces the match (new lines, new amount)
        $corrected = $body;
        $corrected['items'][0]['lines'][0] = ['lineId' => $body['items'][0]['lines'][0]['lineId'] . '-fix', 'priceCents' => 200, 'unitPriceCents' => 100] + $body['items'][0]['lines'][0];
        $corrected['totalCents'] = 529;
        $replaced = $this->send($code, $corrected, 'pedro@example.com');
        $this->assertSame(200, $replaced->status, $replaced->body);
        $this->assertSame(529, $this->json($replaced)['amountCents']);
        $this->assertSame(
            [$corrected['items'][0]['lines'][0]['lineId'], $corrected['items'][2]['lines'][0]['lineId']],
            $this->lineIds($code),
            'the old line is gone'
        );
        $this->assertSame('5.29', $this->value("SELECT a.amount::text FROM assignments a JOIN requests r ON r.id = a.request_id WHERE r.request_code = '$code'"));

        // the same receipt with a different sendId: receipt_already_used
        $again = $this->send($code, ['sendId' => $body['sendId'] . '-new'] + $corrected, 'pedro@example.com');
        $this->assertSame($this->example('error-receipt_already_used.json'), $this->json($again));
    }

    public function testOneReceiptCoversTwoRequestsButALineGoesToOneRequestOnly(): void
    {
        [$first, $firstItems] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        [$second, $secondItems] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $bodyFirst = $this->body('receipt-match-member.json', $firstItems);
        $bodySecond = $this->body('receipt-match-member.json', $secondItems);
        // the same receipt and send, other lines
        $bodySecond['receiptReference'] = $bodyFirst['receiptReference'];
        $bodySecond['sendId'] = $bodyFirst['sendId'];

        $this->assertSame(200, $this->send($first, $bodyFirst, 'pedro@example.com')->status);
        $this->assertSame(200, $this->send($second, $bodySecond, 'pedro@example.com')->status);

        // a line of the first request sent again for a third request: line_already_used
        [$third, $thirdItems] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $bodyThird = $this->body('receipt-match-member.json', $thirdItems);
        $bodyThird['items'][0]['lines'][0]['lineId'] = $bodyFirst['items'][0]['lines'][0]['lineId'];
        $used = $this->send($third, $bodyThird, 'pedro@example.com');
        $this->assertSame($this->example('error-line_already_used.json'), $this->json($used));
    }

    // --- brand rule (contract 0.4) ---

    public function testAlternativeOnlyOnABrandedOtherBrandOkItem(): void
    {
        [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $body = $this->body('receipt-match-member.json', $itemIds);
        $line = $body['items'][2]['lines'];

        $noBrand = self::outcome(self::outcome($body, 2, 'skipped', []), 0, 'alternative', $body['items'][0]['lines']);
        $noBrand['totalCents'] = 178;
        $this->assertSame('brand_rule_broken', $this->json($this->send($code, $noBrand, 'pedro@example.com'))['error']['code'], 'item without a brand');

        $onlyThis = self::outcome(self::outcome($body, 2, 'skipped', []), 1, 'alternative', $line);
        $this->assertSame('brand_rule_broken', $this->json($this->send($code, $onlyThis, 'pedro@example.com'))['error']['code'], 'only this brand');

        $this->assertSame(200, $this->send($code, $body, 'pedro@example.com')->status, 'Ovos (Continente, other brand ok) as Solo');
    }

    // --- a failed send changes nothing ---

    public function testARefusedSendLeavesTheDatabaseUnchanged(): void
    {
        [$code, $itemIds] = $this->acceptedRequest('pedro@example.com', [self::FOZ], self::MEMBER_ITEMS);
        $good = $this->body('receipt-match-member.json', $itemIds);
        // a refusal about the receipt is remembered for the helper (US-37); that table is checked below
        $before = $this->fingerprint(['request_receipt_checks']);

        foreach ([
            ['purchaseDate' => null] + $good,
            ['purchaseTime' => '17:04'] + $good,
            self::allSkipped($good),
            ['totalCents' => 1] + $good,
        ] as $refused) {
            $this->assertGreaterThanOrEqual(400, $this->send($code, $refused, 'pedro@example.com')->status);
        }

        $this->assertSame($before, $this->fingerprint(['request_receipt_checks']));
        // the last refusal about the receipt (nothing_bought); the invalid body after it is not saved
        $this->assertSame('nothing_bought', $this->fetchValue(
            'SELECT c.refusal_code FROM request_receipt_checks c JOIN requests r ON r.id = c.request_id WHERE r.request_code = :code',
            ['code' => $code]
        ));
    }

    // --- helpers ---

    /**
     * A new accepted request of Joana's (requester 11) for this helper, accepted at ACCEPTED_AT.
     *
     * @param list<int> $storeIds
     * @param list<array{0: string, 1: ?string, 2: string}> $items product, brand, rule
     * @return array{0: string, 1: list<int>} the code and the item ids in position order
     */
    private function acceptedRequest(string $helperEmail, array $storeIds, array $items): array
    {
        $code = 'T' . strtoupper(substr(bin2hex(random_bytes(4)), 0, 7));
        $requestId = (int) $this->value(
            "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
             VALUES (11, 'accepted', true, now() + interval '1 day', :code) RETURNING id",
            ['code' => $code]
        );
        foreach ($storeIds as $storeId) {
            $this->value('INSERT INTO request_stores (request_id, store_id) VALUES (:r, :s) RETURNING store_id', ['r' => $requestId, 's' => $storeId]);
        }
        $itemIds = [];
        foreach ($items as $position => [$product, $brand, $rule]) {
            $itemIds[] = (int) $this->value(
                'INSERT INTO request_items (request_id, position, product, brand, quantity, rule)
                 VALUES (:r, :p, :product, :brand, 1, :rule) RETURNING id',
                ['r' => $requestId, 'p' => $position + 1, 'product' => $product, 'brand' => $brand, 'rule' => $rule]
            );
        }
        $this->value(
            'INSERT INTO assignments (request_id, helper_id, accepted_at)
             SELECT :r, id, :accepted_at FROM users WHERE email = :email RETURNING id',
            ['r' => $requestId, 'accepted_at' => self::ACCEPTED_AT, 'email' => $helperEmail]
        );

        return [$code, $itemIds];
    }

    /**
     * An example body with real item ids (in the order of the example) and its own receiptReference,
     * sendId and lineIds, so no two tests share them.
     *
     * @param list<int> $itemIds
     * @return array<string, mixed>
     */
    private function body(string $file, array $itemIds): array
    {
        $body = $this->example($file);
        $unique = bin2hex(random_bytes(4));
        $body['receiptReference'] .= "-$unique";
        $body['sendId'] .= "-$unique";
        foreach ($body['items'] as $i => $item) {
            $body['items'][$i]['itemId'] = $itemIds[$i];
            foreach ($item['lines'] as $l => $line) {
                $body['items'][$i]['lines'][$l]['lineId'] = $line['lineId'] . "-$unique";
            }
        }

        return $body;
    }

    private function send(string $code, array $body, string $actingUser): HttpResponse
    {
        return $this->api('PUT', self::path($code), actingUser: $actingUser, body: json_encode($body, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION));
    }

    private static function path(string $code): string
    {
        return "/api/v1/requests/$code/receipt-match";
    }

    /** Every item skipped, total 0 (a valid body that fails with nothing_bought). */
    private static function allSkipped(array $body): array
    {
        foreach ($body['items'] as $i => $item) {
            $body['items'][$i] = ['outcome' => 'skipped', 'lines' => []] + $item;
        }
        $body['totalCents'] = 0;

        return $body;
    }

    /** Item $index gets this outcome and these lines; totalCents follows the lines. */
    private static function outcome(array $body, int $index, string $outcome, array $lines): array
    {
        $body['items'][$index] = ['outcome' => $outcome, 'lines' => $lines] + $body['items'][$index];
        $body['totalCents'] = 0;
        foreach ($body['items'] as $item) {
            foreach ($item['lines'] as $line) {
                $body['totalCents'] += $line['priceCents'];
            }
        }

        return $body;
    }

    /** The same lines with other lineIds (a line may appear only once in a body). */
    private static function fresh(array $lines): array
    {
        return array_map(fn (array $line): array => ['lineId' => $line['lineId'] . '-b'] + $line, $lines);
    }

    private static function without(array $body, string $field): array
    {
        unset($body[$field]);

        return $body;
    }

    private static function withItems(array $body, array $items): array
    {
        $body['items'] = $items;

        return self::outcome($body, 0, $items[0]['outcome'], $items[0]['lines']);
    }

    /** The HTTP status listed for this error code in docs/contract-examples/README.md. */
    private function statusOfExample(string $error): int
    {
        $readme = (string) file_get_contents(self::EXAMPLES . '/README.md');
        preg_match('/\| `error-' . preg_quote($error, '/') . '\.json` \| (\d{3}) \|/', $readme, $match);

        return (int) ($match[1] ?? 0);
    }

    private function value(string $sql, array $params = []): mixed
    {
        return $this->fetchValue($sql, $params);
    }

    private function sql(string $sql): void
    {
        $this->fetchValue($sql . ' RETURNING 1');
    }

    /** @return list<string> the line ids of a request's match, largest first */
    private function lineIds(string $code): array
    {
        $list = (string) $this->fetchValue(
            "SELECT string_agg(l.line_id, ',' ORDER BY l.line_id DESC)
               FROM receipt_match_lines l JOIN receipt_matches m ON m.id = l.receipt_match_id JOIN requests r ON r.id = m.request_id
              WHERE r.request_code = :code",
            ['code' => $code]
        );

        return explode(',', $list);
    }

    /** @return array<string, mixed> */
    private function example(string $file): array
    {
        return json_decode((string) file_get_contents(self::EXAMPLES . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
    }
}
