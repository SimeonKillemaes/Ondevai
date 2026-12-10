<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use RuntimeException;

/**
 * API calls for the HTTP tests, like Distill's server makes them. The class using this sets
 * self::$apiUrl (its own test server) and self::$key (a key generated per run, never a real one).
 */
trait CallsApi
{
    /**
     * $key defaults to the valid test key; null sends no Authorization header.
     * $body is sent as is (so a test can also send broken JSON).
     */
    private function api(
        string $method,
        string $path,
        ?string $key = '',
        ?string $actingUser = null,
        ?string $body = null,
        string $contentType = 'application/json',
    ): HttpResponse {
        $key = $key === '' ? self::$key : $key;
        $headers = ['Accept: application/json'];
        if ($key !== null) {
            $headers[] = "Authorization: Bearer $key";
        }
        if ($actingUser !== null) {
            $headers[] = "X-Acting-User: $actingUser";
        }
        if ($body !== null) {
            $headers[] = "Content-Type: $contentType";
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'timeout' => 60,
        ]]);
        $answer = @file_get_contents(self::$apiUrl . $path, false, $context);
        if ($answer === false) {
            throw new RuntimeException("No answer from the API test server for $method $path.");
        }

        return HttpResponse::fromRaw($http_response_header, $answer);
    }

    /** @return array<string, mixed> */
    private function json(HttpResponse $response): array
    {
        return json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
    }
}
