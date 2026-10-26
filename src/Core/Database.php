<?php

declare(strict_types=1);

namespace OndeVai\Core;

use InvalidArgumentException;
use PDO;
use PDOException;

/**
 * Creates the single PDO connection to PostgreSQL (Neon) from DATABASE_URL.
 */
final class Database
{
    private static ?PDO $pdo = null;

    public static function connection(): PDO
    {
        if (self::$pdo === null) {
            $url = Env::get('DATABASE_URL');
            if ($url === null || $url === '') {
                throw new InvalidArgumentException('DATABASE_URL is not set.');
            }

            self::$pdo = self::fromUrl($url);
        }

        return self::$pdo;
    }

    /** A new connection to any PostgreSQL URL (used by bin/db.php and the integration tests). */
    public static function fromUrl(string $url): PDO
    {
        $config = self::parseUrl($url);

        return new PDO($config['dsn'], $config['user'], $config['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            // Send SQL and values together in one step (still separately, so still safe
            // against SQL injection) instead of named server-side statements. Neon's
            // connection pooler cannot DEALLOCATE named statements, which silently
            // breaks the open transaction.
            PDO::PGSQL_ATTR_DISABLE_PREPARES => true,
        ]);
    }

    /** True when the database answers a simple query. Never throws. */
    public static function isReachable(): bool
    {
        try {
            return (int) self::connection()->query('SELECT 1')->fetchColumn() === 1;
        } catch (PDOException | InvalidArgumentException $exception) {
            error_log('Database not reachable: ' . $exception::class);
            return false;
        }
    }

    /**
     * Turns postgresql://user:pass@host:port/db?sslmode=require into PDO settings.
     * SSL is required unless the URL says otherwise (Neon only accepts SSL).
     *
     * @return array{dsn: string, user: string, password: string}
     */
    public static function parseUrl(string $url): array
    {
        $parts = parse_url($url);

        if ($parts === false
            || !in_array($parts['scheme'] ?? '', ['postgres', 'postgresql'], true)
            || empty($parts['host'])
            || empty($parts['user'])
            || trim($parts['path'] ?? '', '/') === ''
        ) {
            throw new InvalidArgumentException('DATABASE_URL is not a valid PostgreSQL URL.');
        }

        parse_str($parts['query'] ?? '', $query);
        $sslMode = is_string($query['sslmode'] ?? null) ? $query['sslmode'] : 'require';

        $dsn = sprintf(
            'pgsql:host=%s;port=%d;dbname=%s;sslmode=%s',
            $parts['host'],
            $parts['port'] ?? 5432,
            rawurldecode(trim($parts['path'], '/')),
            $sslMode
        );

        return [
            'dsn' => $dsn,
            'user' => rawurldecode($parts['user']),
            'password' => rawurldecode($parts['pass'] ?? ''),
        ];
    }
}
