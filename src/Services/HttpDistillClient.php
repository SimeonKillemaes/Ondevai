<?php

declare(strict_types=1);

namespace OndeVai\Services;

use Closure;
use OndeVai\Api\ApiCallLog;

/**
 * The real Distill over HTTPS: DISTILL_BASE_URL with "Authorization: Bearer DISTILL_PARTNER_KEY"
 * and X-Acting-User on every call. Every call is written to the API call log (never the key).
 *
 * The network part is one closure ($transport), so the tests can check the parsing without a network.
 */
final class HttpDistillClient implements DistillClient
{
    public const GUEST_SESSION_TIMEOUT = 30;

    /** @var Closure(string, string, list<string>, ?string, int): ?array{status: int, body: string} */
    private readonly Closure $transport;

    /** @param (Closure(string, string, list<string>, ?string, int): ?array{status: int, body: string})|null $transport */
    public function __construct(
        private readonly string $baseUrl,
        private readonly string $partnerKey,
        private readonly ApiCallLog $log,
        ?Closure $transport = null,
    ) {
        $this->transport = $transport ?? self::streamTransport(...);
    }

    public function createGuestSession(string $helperEmail, string $returnUrl, array $requests): array
    {
        $body = json_encode(['returnUrl' => $returnUrl, 'requests' => $requests], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $data = $this->call('POST', '/guest-sessions', $helperEmail, $body, self::GUEST_SESSION_TIMEOUT, 201, null);

        if (!is_string($data['sessionId'] ?? null) || !is_string($data['url'] ?? null)
            || !is_string($data['linkExpiresAt'] ?? null) || !is_int($data['sessionMinutes'] ?? null)) {
            throw new DistillException(DistillException::BAD_RESPONSE, 201);
        }

        return $data;
    }

    public function fetchRequestLines(string $helperEmail, string $code, int $timeoutSeconds): array
    {
        $data = $this->call('GET', '/requests/' . rawurlencode($code) . '/lines', $helperEmail, null, $timeoutSeconds, 200, $code);

        if (!in_array($data['status'] ?? null, ['none', 'in_progress', 'expired', 'sent'], true)
            || ($data['status'] === 'sent' && !is_array($data['match'] ?? null))) {
            throw new DistillException(DistillException::BAD_RESPONSE, 200);
        }

        return $data;
    }

    /** @return array<string, mixed> the decoded answer when the status is the expected one */
    private function call(string $method, string $path, string $actingUser, ?string $body, int $timeout, int $expected, ?string $requestCode): array
    {
        $headers = [
            'Authorization: Bearer ' . $this->partnerKey,
            'X-Acting-User: ' . $actingUser,
            'Accept: application/json',
        ];
        if ($body !== null) {
            $headers[] = 'Content-Type: application/json';
        }

        $started = hrtime(true);
        $answer = ($this->transport)($method, rtrim($this->baseUrl, '/') . $path, $headers, $body, $timeout);
        $status = $answer['status'] ?? 0;

        $error = null;
        $data = null;
        if ($answer === null) {
            $error = DistillException::UNAVAILABLE;              // no answer (also: too slow)
        } else {
            $data = json_decode($answer['body'], true);
            if ($status !== $expected) {
                $error = self::errorCode($data, $status);
            } elseif (!is_array($data)) {
                $error = DistillException::BAD_RESPONSE;
            }
        }

        $this->log->record(
            ApiCallLog::OUTBOUND,
            'distill',
            mb_strtolower($actingUser),
            $method,
            $path,
            $status,
            $error,
            (int) round((hrtime(true) - $started) / 1_000_000),
            $requestCode,
        );

        if ($error !== null) {
            throw new DistillException($error, $status);
        }

        return $data;
    }

    /** The code from {"error":{"code":…}}; without one: unavailable for 5xx, otherwise bad_response. */
    private static function errorCode(mixed $data, int $status): string
    {
        $code = is_array($data) ? ($data['error']['code'] ?? null) : null;
        if (is_string($code) && preg_match('/^[a-z_]{1,50}$/D', $code)) {
            return $code;
        }

        return $status >= 500 ? DistillException::UNAVAILABLE : DistillException::BAD_RESPONSE;
    }

    /**
     * The network call with PHP's HTTP stream (no extra extension needed, like NominatimGeocoder).
     *
     * @param list<string> $headers
     * @return array{status: int, body: string}|null null when there was no answer in time
     */
    private static function streamTransport(string $method, string $url, array $headers, ?string $body, int $timeout): ?array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'timeout' => $timeout,
            'ignore_errors' => true,            // also read the body of 4xx/5xx answers
            'follow_location' => 0,
        ]]);
        $answer = @file_get_contents($url, false, $context);
        if ($answer === false || !isset($http_response_header[0])) {
            return null;
        }
        preg_match('#^HTTP/\S+\s+(\d{3})#', $http_response_header[0], $match);

        return ['status' => (int) ($match[1] ?? 0), 'body' => $answer];
    }
}
