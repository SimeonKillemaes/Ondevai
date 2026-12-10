<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/**
 * Connecting a Distill account through the real app (integration step 3, US-29 / US-30):
 * the connect page, POST /api/v1/connections/exchange, DELETE /api/v1/connections/{id}
 * and disconnecting from the profile. Own test server (port 8014) with a made-up key.
 */
final class ConnectFlowTest extends HttpTestCase
{
    use CallsApi;

    private const PORT_CONNECT = 8014;
    private const CALLBACK = 'https://distill-ma7f.vercel.app/connect/ondevai/callback';
    private const STATE = 'st-e2e-4f9a2c71';
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';

    private static string $apiUrl;
    private static string $key;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass(); // fresh schema and demo data on the test branch

        self::$key = 'test-' . bin2hex(random_bytes(16));
        self::$apiUrl = TestServer::start(self::PORT_CONNECT, [
            'DATABASE_URL' => self::testDatabaseUrl(),
            'APP_ENV' => 'test',
            'GEOCODER' => 'fake',
            'ONDEVAI_INBOUND_KEY' => self::$key,
            'DISTILL_ORIGIN' => '', // the contract's origin
        ]);
    }

    // --- the connect page ---

    public function testAReturnUrlOfAnotherSiteShowsAnErrorPageAndNeverRedirects(): void
    {
        foreach ([$this->browser(), $this->browser('ines@example.com')] as $client) {
            $response = $client->get(self::connectUrl(self::STATE, 'https://evil.example.com/callback'));

            $this->assertSame(400, $response->status);
            $this->assertNull($response->location());
            $this->assertStringContainsString('This link to connect Distill is not valid', $response->body);
        }
    }

    public function testAMissingStateShowsAnErrorPage(): void
    {
        $response = $this->browser('ines@example.com')->get('/connect/distill?returnUrl=' . rawurlencode(self::CALLBACK));

        $this->assertSame(400, $response->status);
        $this->assertNull($response->location());
    }

    public function testNotLoggedInGoesToLogInAndThenBackToTheSameConnectPage(): void
    {
        $client = $this->browser();
        $url = self::connectUrl(self::STATE, self::CALLBACK);

        $this->assertSame('/login', $client->get($url)->location());

        $afterLogIn = $client->post('/login', ['email' => 'marta@example.com', 'password' => 'ondevai']);
        $this->assertSame(303, $afterLogIn->status);
        $this->assertSame($url, $afterLogIn->location());

        $page = $client->get($url);
        $this->assertSame(200, $page->status);
        $this->assertStringContainsString('Connect your Distill account?', $page->body);
        $this->assertStringContainsString('marta@example.com', $page->body);
    }

    public function testConfirmSendsACodeThatWorksOnceAndTheSameState(): void
    {
        $client = $this->browser('pedro@example.com');
        $state = 'a+b/c=d&e?f%g-1234'; // characters that must be URL-encoded

        $redirect = $client->post('/connect/distill', ['state' => $state, 'returnUrl' => self::CALLBACK, 'decision' => 'confirm']);

        $this->assertSame(303, $redirect->status);
        $location = (string) $redirect->location();
        $this->assertStringStartsWith(self::CALLBACK . '?', $location);
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);
        $this->assertSame($state, $query['state']);
        $this->assertMatchesRegularExpression('/^[A-Za-z0-9]{16}$/', $query['code']);

        // Distill exchanges the code: 201 in the shape of the contract's example file
        $exchange = $this->exchange($query['code']);
        $this->assertSame(201, $exchange->status);
        $body = $this->json($exchange);
        $example = $this->example('connection-exchange-response.json');
        $this->assertSame(array_keys($example), array_keys($body));
        $this->assertSame(array_map('gettype', $example), array_map('gettype', $body));
        $this->assertSame(['pedro@example.com', 'Pedro'], [$body['ondevaiEmail'], $body['firstName']]);

        // the same code again: 422 code_invalid, exactly as in the example file
        $again = $this->exchange($query['code']);
        $this->assertSame(422, $again->status);
        $this->assertSame($this->example('error-code_invalid.json'), $this->json($again));
    }

    public function testCancelSendsErrorCancelledAndCreatesNoCode(): void
    {
        $codesBefore = (int) $this->fetchValue('SELECT count(*) FROM distill_connect_codes');

        $redirect = $this->browser('ines@example.com')
            ->post('/connect/distill', ['state' => self::STATE, 'returnUrl' => self::CALLBACK, 'decision' => 'cancel']);

        $this->assertSame(self::CALLBACK . '?error=cancelled&state=' . self::STATE, $redirect->location());
        $this->assertSame($codesBefore, (int) $this->fetchValue('SELECT count(*) FROM distill_connect_codes'));
    }

    public function testAReturnUrlChangedInTheFormIsRefusedToo(): void
    {
        $response = $this->browser('ines@example.com')
            ->post('/connect/distill', ['state' => self::STATE, 'returnUrl' => 'https://evil.example.com/', 'decision' => 'confirm']);

        $this->assertSame(400, $response->status);
        $this->assertNull($response->location());
    }

    // --- the API ---

    public function testExchangeNeedsTheKeyAndAValidBody(): void
    {
        $this->assertSame(401, $this->api('POST', '/api/v1/connections/exchange', key: null, body: '{"code":"abc"}')->status);

        $broken = $this->api('POST', '/api/v1/connections/exchange', body: '{"code": ');
        $this->assertSame(400, $broken->status);
        $this->assertSame('invalid_body', $this->json($broken)['error']['code']);

        $noCode = $this->api('POST', '/api/v1/connections/exchange', body: '{}');
        $this->assertSame($this->example('error-invalid_body.json'), $this->json($noCode));

        $unknown = $this->exchange('NeverMadeThisCode');
        $this->assertSame($this->example('error-code_invalid.json'), $this->json($unknown));
    }

    public function testConnectingAgainReplacesTheOldConnection(): void
    {
        $old = $this->connect('sofia@example.com');
        $new = $this->connect('sofia@example.com');

        $this->assertNotSame($old, $new);
        $this->assertSame($new, $this->fetchValue("SELECT connection_id FROM distill_connections c JOIN users u ON u.id = c.user_id WHERE u.email = 'sofia@example.com'"));
    }

    public function testDeleteEndsTheConnectionAndAlwaysAnswers204(): void
    {
        $connectionId = $this->connect('ana@example.com');

        $this->assertSame(401, $this->api('DELETE', "/api/v1/connections/$connectionId", key: null)->status);

        $deleted = $this->api('DELETE', "/api/v1/connections/$connectionId");
        $this->assertSame(204, $deleted->status);
        $this->assertSame('', $deleted->body);
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM distill_connections WHERE connection_id = :id', ['id' => $connectionId]));

        $this->assertSame(204, $this->api('DELETE', "/api/v1/connections/$connectionId")->status, 'again');
        $this->assertSame(204, $this->api('DELETE', '/api/v1/connections/con_unknown')->status, 'unknown');
    }

    // --- the profile ---

    public function testDisconnectFromTheProfile(): void
    {
        $this->connect('carlos@example.com');
        $client = $this->browser('carlos@example.com');

        $this->assertStringContainsString('Connected to Distill since', $client->get('/profile')->body);
        $this->assertStringContainsString('Disconnect Distill?', $client->get('/profile/distill/disconnect')->body);

        $this->assertSame('/profile', $client->post('/profile/distill/disconnect')->location());

        $this->assertSame(0, (int) $this->fetchValue("SELECT count(*) FROM distill_connections c JOIN users u ON u.id = c.user_id WHERE u.email = 'carlos@example.com'"));
        $this->assertStringContainsString('You connect from within Distill', $client->get('/profile')->body);
    }

    // --- helpers ---

    /** A browser on this test server, logged in when an email is given. */
    private function browser(?string $email = null): HttpClient
    {
        $client = new HttpClient(self::$apiUrl);

        return $email === null ? $client : $client->logIn($email);
    }

    /** The whole flow: confirm on the connect page, then exchange the code. Returns the connectionId. */
    private function connect(string $email): string
    {
        $location = (string) $this->browser($email)
            ->post('/connect/distill', ['state' => self::STATE, 'returnUrl' => self::CALLBACK, 'decision' => 'confirm'])
            ->location();
        parse_str((string) parse_url($location, PHP_URL_QUERY), $query);

        return $this->json($this->exchange($query['code']))['connectionId'];
    }

    private function exchange(string $code): HttpResponse
    {
        return $this->api('POST', '/api/v1/connections/exchange', body: json_encode(['code' => $code]));
    }

    private static function connectUrl(string $state, string $returnUrl): string
    {
        return '/connect/distill?' . http_build_query(['state' => $state, 'returnUrl' => $returnUrl], '', '&', PHP_QUERY_RFC3986);
    }

    /** @return array<string, mixed> */
    private function example(string $file): array
    {
        return json_decode((string) file_get_contents(self::EXAMPLES . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
    }
}
