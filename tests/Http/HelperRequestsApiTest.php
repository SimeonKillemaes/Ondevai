<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/**
 * Integration step 4 through the real app: 3.1 GET /api/v1/helpers/me/requests?status=accepted,
 * 3.3 GET /api/v1/requests/{code} and the errors every endpoint shares (contract section 1).
 * Own test server (port 8015) with a key generated per run. Connections and statuses are set up
 * with SQL on the test database; the endpoints themselves only read.
 *
 * Demo data used (database/seed.sql):
 *   Inês (2)  helper of RUI9P5XC (accepted, Rui), FRN8D3LV (delivered), FRN2M8WD and others (closed)
 *   Pedro (7) helper of JNA2P7EF (accepted, Joana) and ANA3C8VP (closed)
 *   Joana (11) requester of JNA2P7EF · Fernanda (1) requester of FRN4K2QA (open, nobody accepted it)
 */
final class HelperRequestsApiTest extends HttpTestCase
{
    use CallsApi;

    private const PORT_HELPER_API = 8015;
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';
    private const ACCEPTED = '/api/v1/helpers/me/requests?status=accepted';
    private const TIMESTAMP = '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+00:00$/D';

    private static string $apiUrl;
    private static string $key;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass(); // fresh schema and demo data on the test branch

        self::$key = 'test-' . bin2hex(random_bytes(16));
        self::$apiUrl = TestServer::start(self::PORT_HELPER_API, [
            'DATABASE_URL' => self::testDatabaseUrl(),
            'APP_ENV' => 'test',
            'GEOCODER' => 'fake',
            'ONDEVAI_INBOUND_KEY' => self::$key,
        ]);
    }

    // --- 3.1 ---

    public function testAConnectedHelperGetsTheirAcceptedRequestsInTheShapeOfTheExample(): void
    {
        $this->connect('ines@example.com');
        // a second accepted request for Inês, accepted after RUI9P5XC (seed: 2 hours ago)
        $this->fetchValue("UPDATE requests SET status = 'accepted' WHERE request_code = 'RUI3T7KM' RETURNING id");
        $this->fetchValue("INSERT INTO assignments (request_id, helper_id, accepted_at)
                           SELECT id, 2, now() - interval '1 hour' FROM requests WHERE request_code = 'RUI3T7KM' RETURNING id");

        $response = $this->api('GET', self::ACCEPTED, actingUser: 'Ines@Example.com');

        $this->assertSame(200, $response->status);
        $body = $this->json($response);
        $example = $this->example('accepted-requests.json');
        $this->assertSame(array_keys($example), array_keys($body));

        // only the two accepted ones, oldest acceptance first: not delivered FRN8D3LV, not the closed ones,
        // not open requests, not Pedro's JNA2P7EF
        $this->assertSame(['RUI9P5XC', 'RUI3T7KM'], array_column($body['requests'], 'code'));

        foreach ($body['requests'] as $request) {
            $this->assertSameShape($example['requests'][0], $request);
            $this->assertSame(['accepted', 'Rui'], [$request['status'], $request['requesterFirstName']]);
            $this->assertMatchesRegularExpression(self::TIMESTAMP, $request['acceptedAt']);
            $this->assertMatchesRegularExpression(self::TIMESTAMP, $request['deadline']);
            $this->assertNotEmpty($request['allowedStores']);
            $this->assertNotEmpty($request['items']);
            foreach ($request['allowedStores'] as $store) {
                $this->assertSameShape($example['requests'][0]['allowedStores'][0], $store);
            }
            foreach ($request['items'] as $item) {
                $this->assertSame(array_keys($example['requests'][0]['items'][0]), array_keys($item));
                $this->assertIsInt($item['itemId']);
                $this->assertIsInt($item['quantity']);
                $this->assertContains($item['rule'], ['other_brand_ok', 'only_this_brand']);
                $this->assertTrue($item['brand'] === null || is_string($item['brand']));
            }
            $positions = array_column($request['items'], 'position');
            $this->assertSame(range(1, count($positions)), $positions, 'items in the order the requester typed them');
        }

        // the stores and items are the request's own (RUI9P5XC: stores 1 and 3)
        $this->assertEqualsCanonicalizing([1, 3], array_column($body['requests'][0]['allowedStores'], 'id'));
        $itemIds = array_map('intval', explode(',', (string) $this->fetchValue(
            "SELECT string_agg(i.id::text, ',' ORDER BY i.position) FROM request_items i JOIN requests r ON r.id = i.request_id WHERE r.request_code = 'RUI9P5XC'"
        )));
        $this->assertSame($itemIds, array_column($body['requests'][0]['items'], 'itemId'));
    }

    public function testAHelperWithoutAcceptedRequestsGetsAnEmptyList(): void
    {
        $this->connect('tiago@example.com'); // only a closed delivery

        $response = $this->api('GET', self::ACCEPTED, actingUser: 'tiago@example.com');

        $this->assertSame(200, $response->status);
        $this->assertSame('{"requests":[]}', $response->body);
    }

    public function testWithoutAConnectionTheAnswerIsNotConnected(): void
    {
        $this->connect('sofia@example.com');
        $this->fetchValue("DELETE FROM distill_connections WHERE user_id = 6 RETURNING id"); // Sofia disconnected

        foreach (['ana@example.com', 'nobody@example.com', 'sofia@example.com'] as $email) {
            $response = $this->api('GET', self::ACCEPTED, actingUser: $email);
            $this->assertSame(403, $response->status, $email);
            $this->assertSame($this->example('error-not_connected.json'), $this->json($response), $email);
        }
    }

    public function testStatusMustBeAcceptedAndTheHeadersAreNeeded(): void
    {
        $this->connect('carlos@example.com');

        foreach (['/api/v1/helpers/me/requests', '/api/v1/helpers/me/requests?status=bought', '/api/v1/helpers/me/requests?status=ACCEPTED'] as $path) {
            $response = $this->api('GET', $path, actingUser: 'carlos@example.com');
            $this->assertSame(400, $response->status, $path);
            $this->assertSame('invalid_body', $this->json($response)['error']['code'], $path);
        }

        // the status is checked before the connection: not connected and a wrong status → 400
        $this->assertSame(400, $this->api('GET', '/api/v1/helpers/me/requests?status=bought', actingUser: 'ana@example.com')->status);

        $noActingUser = $this->api('GET', self::ACCEPTED);
        $this->assertSame(400, $noActingUser->status);
        $this->assertSame('invalid_body', $this->json($noActingUser)['error']['code']);

        $noKey = $this->api('GET', self::ACCEPTED, key: null, actingUser: 'carlos@example.com');
        $this->assertSame($this->example('error-invalid_key.json'), $this->json($noKey));
    }

    // --- 3.3 ---

    public function testTheHelperSeesTheStatusInEveryStageAndTheAcceptedListFollows(): void
    {
        $this->connect('pedro@example.com');

        // accepted: listed in 3.1; 3.3 has no amount yet
        $this->assertSame(['JNA2P7EF'], array_column($this->json($this->api('GET', self::ACCEPTED, actingUser: 'pedro@example.com'))['requests'], 'code'));
        $accepted = $this->requestStatus('pedro@example.com');
        $example = $this->example('request-status.json');
        $this->assertSame(array_keys($example), array_keys($accepted));
        $this->assertSame(['JNA2P7EF', 'accepted', 'Joana', null, false], [
            $accepted['code'], $accepted['status'], $accepted['requesterFirstName'], $accepted['amountCents'], $accepted['repaid'],
        ]);
        $this->assertMatchesRegularExpression(self::TIMESTAMP, $accepted['updatedAt']);

        // bought for 5,07 EUR: exactly 507 cents (no float rounding); no longer in the accepted list
        $this->setStatus('bought', "amount = 5.07");
        $bought = $this->requestStatus('pedro@example.com');
        $this->assertSameShape($example, $bought);
        $this->assertSame(['bought', 507, false], [$bought['status'], $bought['amountCents'], $bought['repaid']]);
        $this->assertSame('{"requests":[]}', $this->api('GET', self::ACCEPTED, actingUser: 'pedro@example.com')->body);
        $this->assertNotSame($accepted['updatedAt'], $bought['updatedAt'], 'updatedAt follows the status change');

        // delivered, then the requester confirms the payment: repaid
        $this->setStatus('delivered', 'delivered_at = now(), requester_confirmed_at = now()');
        $this->assertSame(['delivered', 507, true], array_values(array_intersect_key($this->requestStatus('pedro@example.com'), array_flip(['status', 'amountCents', 'repaid']))));

        // closed: the helper still sees it
        $this->setStatus('closed', 'helper_confirmed_at = now()');
        $this->assertSame('closed', $this->requestStatus('pedro@example.com')['status']);
    }

    public function testTheRequesterAndOtherUsersGetNotTheHelper(): void
    {
        $this->connect('joana@example.com');    // requester of JNA2P7EF
        $this->connect('fernanda@example.com'); // FRN4K2QA is open: nobody is its helper

        foreach ([['joana@example.com', 'JNA2P7EF'], ['fernanda@example.com', 'JNA2P7EF'], ['fernanda@example.com', 'FRN4K2QA']] as [$email, $code]) {
            $response = $this->api('GET', "/api/v1/requests/$code", actingUser: $email);
            $this->assertSame(403, $response->status, "$email $code");
            $this->assertSame($this->example('error-not_the_helper.json'), $this->json($response));
        }
    }

    public function testAnUnknownCodeIsRequestNotFoundButOnlyForAConnectedUser(): void
    {
        $this->connect('miguel@example.com');

        $unknown = $this->api('GET', '/api/v1/requests/ZZZZ9999', actingUser: 'miguel@example.com');
        $this->assertSame(404, $unknown->status);
        $this->assertSame($this->example('error-request_not_found.json'), $this->json($unknown));

        // order of checks: not connected comes before "unknown request"
        $notConnected = $this->api('GET', '/api/v1/requests/ZZZZ9999', actingUser: 'ana@example.com');
        $this->assertSame($this->example('error-not_connected.json'), $this->json($notConnected));

        $this->assertSame(400, $this->api('GET', '/api/v1/requests/JNA2P7EF')->status, 'no X-Acting-User');
        $this->assertSame(401, $this->api('GET', '/api/v1/requests/JNA2P7EF', key: null, actingUser: 'miguel@example.com')->status);
    }

    // --- errors on every endpoint (section 1) ---

    public function testUnknownPathAndWrongMethod(): void
    {
        $unknown = $this->api('GET', '/api/v1/helpers/me/nothing-here', actingUser: 'pedro@example.com');
        $this->assertSame(404, $unknown->status);
        $this->assertSame($this->example('error-not_found.json'), $this->json($unknown));

        $post = $this->api('POST', self::ACCEPTED, actingUser: 'pedro@example.com', body: '{}');
        $this->assertSame(405, $post->status);
        $this->assertSame($this->example('error-method_not_allowed.json'), $this->json($post));
    }

    // --- helpers ---

    /** A Distill connection for this user, straight in the database (the connect flow has its own test). */
    private function connect(string $email): void
    {
        $this->fetchValue(
            "INSERT INTO distill_connections (connection_id, user_id)
             SELECT 'con_test_' || id, id FROM users WHERE email = :email
             ON CONFLICT (user_id) DO NOTHING RETURNING id",
            ['email' => $email]
        );
    }

    /** JNA2P7EF to the next status, as the app would do it (status and updated_at together). */
    private function setStatus(string $status, string $assignmentChange): void
    {
        $this->fetchValue("UPDATE requests SET status = :status, updated_at = now() WHERE request_code = 'JNA2P7EF' RETURNING id", ['status' => $status]);
        // $assignmentChange is fixed text from this test class, never input
        $this->fetchValue("UPDATE assignments SET $assignmentChange WHERE request_id = (SELECT id FROM requests WHERE request_code = 'JNA2P7EF') RETURNING id");
    }

    /** @return array<string, mixed> */
    private function requestStatus(string $email): array
    {
        $response = $this->api('GET', '/api/v1/requests/JNA2P7EF', actingUser: $email);
        $this->assertSame(200, $response->status, $response->body);

        return $this->json($response);
    }

    /** Same field names in the same order, and the same JSON types. */
    private function assertSameShape(array $expected, array $actual): void
    {
        $this->assertSame(array_keys($expected), array_keys($actual));
        $this->assertSame(array_map('gettype', $expected), array_map('gettype', $actual));
    }

    /** @return array<string, mixed> */
    private function example(string $file): array
    {
        return json_decode((string) file_get_contents(self::EXAMPLES . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
    }
}
