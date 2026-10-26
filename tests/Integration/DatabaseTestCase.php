<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Core\Database;
use OndeVai\Core\Env;
use PDO;
use PDOException;
use PHPUnit\Framework\TestCase;

/**
 * Base class for tests against the Neon test branch (TEST_DATABASE_URL).
 * The schema and seed are loaded once per test run; every test runs inside a
 * transaction that is rolled back afterwards, so tests never see each other's changes.
 */
abstract class DatabaseTestCase extends TestCase
{
    // PostgreSQL error codes (SQLSTATE)
    protected const UNIQUE_VIOLATION = '23505';
    protected const CHECK_VIOLATION = '23514';
    protected const FOREIGN_KEY_VIOLATION = '23503';

    private static ?PDO $pdo = null;

    protected PDO $db;

    public static function setUpBeforeClass(): void
    {
        if (self::$pdo !== null) {
            return;
        }

        $url = Env::get('TEST_DATABASE_URL');
        if ($url === null || $url === '') {
            self::fail('TEST_DATABASE_URL is not set. Add the Neon test branch URL to .env.');
        }
        if ($url === Env::get('DATABASE_URL')) {
            self::fail('TEST_DATABASE_URL must not be the same database as DATABASE_URL.');
        }

        $pdo = Database::fromUrl($url);
        $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/schema.sql'));
        $pdo->exec((string) file_get_contents(__DIR__ . '/../../database/seed.sql'));
        self::$pdo = $pdo;
    }

    protected function setUp(): void
    {
        $this->db = self::$pdo;
        $this->db->beginTransaction();
    }

    protected function tearDown(): void
    {
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }
    }

    /** @param array<string, mixed> $params */
    protected function execute(string $sql, array $params = []): void
    {
        $this->db->prepare($sql)->execute($params);
    }

    /** @param array<string, mixed> $params */
    protected function fetchValue(string $sql, array $params = []): mixed
    {
        $statement = $this->db->prepare($sql);
        $statement->execute($params);

        return $statement->fetchColumn();
    }

    /**
     * Asserts that the database refuses the statement with this specific error,
     * so a test cannot pass because of an unrelated error.
     *
     * @param array<string, mixed> $params
     */
    protected function assertRejected(string $expectedSqlState, string $sql, array $params = []): void
    {
        try {
            $this->execute($sql, $params);
        } catch (PDOException $exception) {
            $this->assertSame(
                $expectedSqlState,
                $exception->getCode(),
                'Rejected for another reason: ' . $exception->getMessage()
            );
            return;
        }

        $this->fail('The database accepted a statement it should have refused.');
    }
}
