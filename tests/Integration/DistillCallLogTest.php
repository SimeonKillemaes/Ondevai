<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Api\ApiCallLog;
use OndeVai\Repositories\ApiCallRepository;
use OndeVai\Services\DistillException;
use OndeVai\Services\HttpDistillClient;

/** Every outbound call to Distill is logged in api_calls, and the partner key never is. */
final class DistillCallLogTest extends DatabaseTestCase
{
    private const KEY = 'test-partner-key-not-real-0123456789';

    public function testEveryOutboundCallIsLoggedWithoutTheKey(): void
    {
        $answers = [
            ['status' => 201, 'body' => (string) file_get_contents(__DIR__ . '/../../docs/contract-examples/guest-session-response.json')],
            ['status' => 429, 'body' => (string) file_get_contents(__DIR__ . '/../../docs/contract-examples/error-reading_limit_reached.json')],
            null,
        ];
        $client = new HttpDistillClient(
            'https://distill.test/api/v1',
            self::KEY,
            new ApiCallLog(fn () => new ApiCallRepository($this->db)),
            function () use (&$answers): ?array {
                return array_shift($answers);
            },
        );

        $client->createGuestSession('Rui@Example.com', 'http://localhost:8000/deliveries/1', []);
        foreach ([fn () => $client->createGuestSession('rui@example.com', 'http://localhost:8000/deliveries/1', []), fn () => $client->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5)] as $call) {
            try {
                $call();
            } catch (DistillException) {
            }
        }

        $rows = $this->db->query("SELECT * FROM api_calls WHERE direction = 'outbound' ORDER BY id")->fetchAll();
        $this->assertSame(
            [
                ['distill', 'rui@example.com', 'POST', '/guest-sessions', 201, null, null],
                ['distill', 'rui@example.com', 'POST', '/guest-sessions', 429, 'reading_limit_reached', null],
                ['distill', 'rui@example.com', 'GET', '/requests/FRN8D3LV/lines', 0, 'unavailable', 'FRN8D3LV'],
            ],
            array_map(fn (array $row): array => [
                $row['key_label'], $row['acting_user'], $row['method'], $row['path'], (int) $row['status'], $row['error_code'], $row['request_code'] === null ? null : trim($row['request_code']),
            ], $rows)
        );
        foreach ($rows as $row) {
            $this->assertStringNotContainsString(self::KEY, implode(' ', array_map('strval', $row)));
        }
    }
}
