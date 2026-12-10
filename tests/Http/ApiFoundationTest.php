<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use RuntimeException;

/**
 * The API part of the real app (integration step 2): partner key, acting user, JSON errors,
 * no session, and the call log. Runs its own test server (port 8013) with a made-up key.
 */
final class ApiFoundationTest extends HttpTestCase
{
    private const API_PORT = 8013;

    private static string $apiUrl;

    /** Generated per run, so no key is ever written in a test file. */
    private static string $key;

    public static function setUpBeforeClass(): void
    {
        parent::setUpBeforeClass(); // fresh schema and demo data on the test branch

        self::$key = 'test-' . bin2hex(random_bytes(16));
        self::$apiUrl = TestServer::start(self::API_PORT, [
            'DATABASE_URL' => self::testDatabaseUrl(),
            'APP_ENV' => 'test',
            'ONDEVAI_INBOUND_KEY' => self::$key,
            'ONDEVAI_INBOUND_KEY_PREVIOUS' => '',
        ]);
    }

    public function testWithoutAKeyTheAnswerIs401InTheContractShape(): void
    {
        $response = $this->api('GET', '/api/v1/ping', key: null);

        $this->assertSame(401, $response->status);
        $this->assertSame(
            ['error' => ['code' => 'invalid_key', 'message' => 'The partner key is missing or wrong.']],
            $this->json($response)
        );
    }

    public function testAnUnknownApiPathIs404NotFound(): void
    {
        $response = $this->api('GET', '/api/v1/does-not-exist');

        $this->assertSame(404, $response->status);
        $this->assertSame('not_found', $this->json($response)['error']['code']);
    }

    public function testAKnownActingUserIsFoundWhateverTheLetterCase(): void
    {
        $response = $this->api('GET', '/api/v1/ping', actingUser: '  Ines@Example.COM ');

        $this->assertSame(200, $response->status);
        $this->assertSame(['status' => 'ok', 'actingUser' => 'ines@example.com'], $this->json($response));
    }

    public function testAnUnknownActingUserGivesNull(): void
    {
        $response = $this->api('GET', '/api/v1/ping', actingUser: 'nobody@example.com');

        $this->assertSame(200, $response->status);
        $this->assertSame(['status' => 'ok', 'actingUser' => null], $this->json($response));
    }

    public function testApiAnswersAreJsonWithoutSessionCookie(): void
    {
        foreach ([$this->api('GET', '/api/v1/ping'), $this->api('GET', '/api/v1/nope'), $this->api('GET', '/api/v1/ping', key: null)] as $response) {
            $this->assertSame('application/json; charset=utf-8', $response->header('Content-Type'));
            $this->assertSame([], $response->setCookieLines());
        }
    }

    public function testEveryCallIsLoggedAndTheKeyIsNeverStored(): void
    {
        $wrongKey = 'wrong-' . bin2hex(random_bytes(8));
        $this->api('GET', '/api/v1/ping?probe=1', actingUser: 'Ines@example.com');
        $this->api('GET', '/api/v1/ping?probe=2', key: $wrongKey, actingUser: 'rui@example.com');

        $ok = $this->logRow('/api/v1/ping?probe=1');
        $this->assertSame(['inbound', 'distill', 'ines@example.com', 'GET', '200', null], [
            $ok['direction'], $ok['key_label'], $ok['acting_user'], $ok['method'], (string) $ok['status'], $ok['error_code'],
        ]);
        $this->assertNotNull($ok['duration_ms']);

        $refused = $this->logRow('/api/v1/ping?probe=2');
        $this->assertSame(['invalid', 'rui@example.com', '401', 'invalid_key'], [
            $refused['key_label'], $refused['acting_user'], (string) $refused['status'], $refused['error_code'],
        ]);

        // Neither key appears anywhere in the log table
        $rowsWithAKey = $this->fetchValue(
            "SELECT count(*) FROM api_calls t WHERE t::text LIKE '%' || :good || '%' OR t::text LIKE '%' || :wrong || '%'",
            ['good' => self::$key, 'wrong' => $wrongKey]
        );
        $this->assertSame(0, (int) $rowsWithAKey);
    }

    /** @return array<string, mixed> */
    private function logRow(string $path): array
    {
        $row = $this->fetchValue('SELECT row_to_json(t)::text FROM api_calls t WHERE path = :path ORDER BY id DESC LIMIT 1', ['path' => $path]);
        $this->assertIsString($row, "No log row for $path");

        return json_decode($row, true, 512, JSON_THROW_ON_ERROR);
    }

    /** @return array<string, mixed> */
    private function json(HttpResponse $response): array
    {
        return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
    }

    /** One API call; $key defaults to the valid test key, null sends no Authorization header. */
    private function api(string $method, string $path, ?string $key = '', ?string $actingUser = null): HttpResponse
    {
        $key = $key === '' ? self::$key : $key;
        $headers = ['Accept: application/json'];
        if ($key !== null) {
            $headers[] = "Authorization: Bearer $key";
        }
        if ($actingUser !== null) {
            $headers[] = "X-Acting-User: $actingUser";
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'ignore_errors' => true,
            'timeout' => 60,
        ]]);
        $body = @file_get_contents(self::$apiUrl . $path, false, $context);
        if ($body === false) {
            throw new RuntimeException("No answer from the API test server for $method $path.");
        }

        return HttpResponse::fromRaw($http_response_header, $body);
    }
}
