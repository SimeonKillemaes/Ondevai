<?php

declare(strict_types=1);

namespace OndeVai\Core;

/**
 * Decides which database bin/db.php may write to, and refuses everything that could wipe the wrong one.
 *
 *   (no flag)      DATABASE_URL (dev), only with APP_ENV local or test
 *   --test         TEST_DATABASE_URL, only with APP_ENV local or test
 *   --production   PRODUCTION_DATABASE_URL (Neon main), only from the laptop (never with APP_ENV=production,
 *                  so never on the server), never when it is the same database as dev or test,
 *                  and bin/db.php still asks you to type "main" before it starts.
 *
 * Pure logic without side effects, so every rule has a unit test (tests/Unit/DatabaseTargetTest.php).
 */
final class DatabaseTarget
{
    public const CONFIRMATION_WORD = 'main';

    private function __construct(
        public readonly string $urlVariable,
        public readonly string $url,
        public readonly bool $isProduction,
    ) {
    }

    /**
     * @param list<string> $flags the command-line words after the command, e.g. ["--production"]
     * @param array<string, ?string> $env APP_ENV, DATABASE_URL, TEST_DATABASE_URL, PRODUCTION_DATABASE_URL
     * @return self|string the target, or the reason it is refused
     */
    public static function choose(array $flags, array $env): self|string
    {
        $test = in_array('--test', $flags, true);
        $production = in_array('--production', $flags, true);
        $appEnv = $env['APP_ENV'] ?? null;

        if ($test && $production) {
            return 'use either --test or --production, not both.';
        }

        if ($production) {
            if ($appEnv === 'production') {
                return 'refusing --production with APP_ENV=production: run it from your laptop, never on the server.';
            }
            $url = self::url($env, 'PRODUCTION_DATABASE_URL');
            if ($url === null) {
                return 'PRODUCTION_DATABASE_URL is not set in .env.';
            }
            foreach (['DATABASE_URL', 'TEST_DATABASE_URL'] as $other) {
                if ($url === self::url($env, $other)) {
                    return "PRODUCTION_DATABASE_URL is the same database as $other; refusing.";
                }
            }

            return new self('PRODUCTION_DATABASE_URL', $url, true);
        }

        if (!in_array($appEnv, ['local', 'test'], true)) {
            return 'refusing to run with APP_ENV=' . ($appEnv ?? '(not set)') . '. Set APP_ENV=local or test in .env.';
        }
        $variable = $test ? 'TEST_DATABASE_URL' : 'DATABASE_URL';
        $url = self::url($env, $variable);
        if ($url === null) {
            return "$variable is not set.";
        }

        return new self($variable, $url, false);
    }

    /** Only exactly "main" (spaces around it ignored) lets a production reset start. */
    public static function isConfirmed(?string $typed): bool
    {
        return $typed !== null && trim($typed) === self::CONFIRMATION_WORD;
    }

    /** "neondb at ep-xyz.neon.tech": where the command writes to, without user name or password. */
    public function describe(): string
    {
        $host = (string) parse_url($this->url, PHP_URL_HOST);
        $name = trim((string) parse_url($this->url, PHP_URL_PATH), '/');

        return "$name at $host";
    }

    private static function url(array $env, string $variable): ?string
    {
        $value = $env[$variable] ?? null;

        return $value === null || $value === '' ? null : $value;
    }
}
