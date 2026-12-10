<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;
use DateTimeZone;
use OndeVai\Api\ApiError;

/**
 * A pretend Distill for local work and the automated tests (DISTILL_CLIENT=fake, never in production).
 * It never goes on the network. Its answers are the contract's example files (docs/contract-examples).
 *
 * A test can choose the answers in DISTILL_FAKE_DIR/scenario.json:
 *   {"guestSession": "reading_limit_reached", "lines": {"FRN8D3LV": "in_progress", "SFA3N6WT": "unavailable"}}
 * - guestSession: an error code (answered with the contract's status), or left out for a normal 201.
 * - lines: per request code "none" | "in_progress" | "expired" | "sent" | an error code; "sent" answers
 *   request-lines-sent.json with the code and the given "match" from "matches" (or the example's).
 * Every call is added to DISTILL_FAKE_DIR/calls.jsonl, so a test can check what OndeVai sent.
 */
final class FakeDistillClient implements DistillClient
{
    public const FAKE_PAGE_PATH = '/dev/fake-distill/guest/';
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';
    private const LOOKUP_STATUSES = ['none', 'in_progress', 'expired', 'sent'];

    public function __construct(private readonly string $directory, private readonly string $appBaseUrl)
    {
    }

    /**
     * The folder from DISTILL_FAKE_DIR, or one in the system's temp folder. A relative folder counts from the
     * project folder, never from public/ (where php -S runs), so its files can never be served to visitors.
     */
    public static function defaultDirectory(?string $configured): string
    {
        $configured = trim((string) $configured);
        if ($configured === '') {
            return sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'ondevai-fake-distill';
        }
        $absolute = str_starts_with($configured, '/') || str_starts_with($configured, '\\') || preg_match('#^[A-Za-z]:[\\\\/]#', $configured) === 1;

        return $absolute ? $configured : dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . $configured;
    }

    public function createGuestSession(string $helperEmail, string $returnUrl, array $requests): array
    {
        $this->remember(['call' => 'createGuestSession', 'actingUser' => $helperEmail, 'body' => ['returnUrl' => $returnUrl, 'requests' => $requests]]);
        $this->throwIfError($this->scenario()['guestSession'] ?? null);

        $example = self::example('guest-session-response.json');
        $sessionId = 'gs_fake_' . bin2hex(random_bytes(6));
        $linkExpiresAt = (new DateTimeImmutable('+2 minutes', new DateTimeZone('UTC')))->format('Y-m-d\TH:i:s+00:00');

        return [
            'sessionId' => $sessionId,
            'url' => $this->appBaseUrl . self::FAKE_PAGE_PATH . $sessionId,   // our own fake guest page
            'linkExpiresAt' => $linkExpiresAt,
            'sessionMinutes' => (int) $example['sessionMinutes'],
        ];
    }

    public function fetchRequestLines(string $helperEmail, string $code, int $timeoutSeconds): array
    {
        $this->remember(['call' => 'fetchRequestLines', 'actingUser' => $helperEmail, 'code' => $code, 'timeout' => $timeoutSeconds]);
        $scenario = $this->scenario();
        $answer = $scenario['lines'][$code] ?? 'none';
        if (!in_array($answer, self::LOOKUP_STATUSES, true)) {
            $this->throwIfError($answer);
        }

        if ($answer === 'sent') {
            $sent = self::example('request-lines-sent.json');
            $sent['code'] = $code;
            $sent['match'] = $scenario['matches'][$code] ?? $sent['match'];

            return $sent;
        }

        $none = self::example('request-lines-none.json');

        return ['code' => $code, 'status' => $answer] + $none;
    }

    private function throwIfError(mixed $code): void
    {
        if (!is_string($code)) {
            return;
        }
        $error = ApiError::tryFrom($code);
        throw new DistillException($code, $error?->status() ?? 500);
    }

    /** @return array<string, mixed> */
    private function scenario(): array
    {
        $file = $this->directory . DIRECTORY_SEPARATOR . 'scenario.json';
        if (!is_file($file)) {
            return [];
        }
        $scenario = json_decode((string) file_get_contents($file), true);

        return is_array($scenario) ? $scenario : [];
    }

    /** @param array<string, mixed> $call */
    private function remember(array $call): void
    {
        if (!is_dir($this->directory)) {
            @mkdir($this->directory, 0777, true);
        }
        @file_put_contents(
            $this->directory . DIRECTORY_SEPARATOR . 'calls.jsonl',
            json_encode($call, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n",
            FILE_APPEND | LOCK_EX,
        );
    }

    /** @return array<string, mixed> */
    private static function example(string $file): array
    {
        return json_decode((string) file_get_contents(self::EXAMPLES . '/' . $file), true, 512, JSON_THROW_ON_ERROR);
    }
}
