<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use OndeVai\Core\Database;
use OndeVai\Core\Env;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * Base class for the HTTP tests: the real app on a test server (port 8010) against the Neon
 * test branch. The demo data is loaded fresh before each test class. Unlike the integration
 * tests, the server saves for real, so a test checks the database afterwards.
 */
abstract class HttpTestCase extends TestCase
{
    protected const PORT = 8010;

    /** Tables whose contents must not change when a request is refused. */
    private const WATCHED_TABLES = [
        'users', 'user_groups', 'group_members', 'requests', 'request_items', 'request_stores',
        'request_groups', 'assignments', 'till_transactions', 'points_ledger', 'ratings',
        'distill_connections', 'distill_connect_codes', 'receipt_matches', 'receipt_match_lines', 'guest_sessions', 'guest_session_requests', 'request_receipt_checks',
    ];

    private static ?PDO $pdo = null;

    protected static string $baseUrl;

    public static function setUpBeforeClass(): void
    {
        $url = self::testDatabaseUrl();
        self::$pdo ??= Database::fromUrl($url);
        self::$pdo->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
        self::$pdo->exec((string) file_get_contents(__DIR__ . '/../../database/seed.sql'));

        self::$baseUrl = TestServer::start(self::PORT, ['DATABASE_URL' => $url, 'APP_ENV' => 'test', 'GEOCODER' => 'fake']);
    }

    protected static function testDatabaseUrl(): string
    {
        $url = Env::get('TEST_DATABASE_URL');
        if ($url === null || $url === '') {
            self::fail('TEST_DATABASE_URL is not set. Add the Neon test branch URL to .env.');
        }
        if ($url === Env::get('DATABASE_URL')) {
            self::fail('TEST_DATABASE_URL must not be the same database as DATABASE_URL.');
        }

        return $url;
    }

    /** A new browser without cookies (logged out). */
    protected function guest(): HttpClient
    {
        return new HttpClient(self::$baseUrl);
    }

    protected function as(string $email): HttpClient
    {
        return (new HttpClient(self::$baseUrl))->logIn($email);
    }

    /** @param array<string, mixed> $params */
    protected function fetchValue(string $sql, array $params = []): mixed
    {
        $statement = self::$pdo->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }

    /**
     * One fingerprint of all watched tables: if any row in them changes, the fingerprint changes.
     * Each row is turned into text (t::text), sorted, joined and hashed.
     *
     * @param list<string> $except watched tables a test checks itself
     */
    protected function fingerprint(array $except = []): string
    {
        $parts = [];
        foreach (array_diff(self::WATCHED_TABLES, $except) as $table) {
            // table names are fixed in the code above, never user input
            $parts[] = (string) self::$pdo->query("SELECT md5(coalesce(string_agg(t::text, '|' ORDER BY t::text), '')) FROM $table t")->fetchColumn();
        }

        return md5(implode(',', $parts));
    }
}
