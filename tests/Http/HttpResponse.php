<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

/** Status, headers and body of one answer from the test server. */
final class HttpResponse
{
    /** @param list<string> $headers raw header lines, e.g. "Location: /login" */
    private function __construct(
        public readonly int $status,
        public readonly array $headers,
        public readonly string $body,
    ) {
    }

    /** @param list<string> $rawHeaders the first line is the status line ("HTTP/1.1 404 Not Found") */
    public static function fromRaw(array $rawHeaders, string $body): self
    {
        preg_match('#^HTTP/\S+ (\d{3})#', $rawHeaders[0] ?? '', $match);

        return new self((int) ($match[1] ?? 0), array_slice($rawHeaders, 1), $body);
    }

    /** The first value of a header (name in any letter case), or null. */
    public function header(string $name): ?string
    {
        foreach ($this->headers as $line) {
            [$key, $value] = array_pad(explode(':', $line, 2), 2, '');
            if (strcasecmp(trim($key), $name) === 0) {
                return trim($value);
            }
        }

        return null;
    }

    public function location(): ?string
    {
        return $this->header('Location');
    }

    /** @return list<string> all Set-Cookie lines */
    public function setCookieLines(): array
    {
        $lines = [];
        foreach ($this->headers as $line) {
            if (stripos($line, 'Set-Cookie:') === 0) {
                $lines[] = trim(substr($line, strlen('Set-Cookie:')));
            }
        }

        return $lines;
    }

    /** @return array<string, string> cookie name => value */
    public function cookies(): array
    {
        $cookies = [];
        foreach ($this->setCookieLines() as $line) {
            [$pair] = explode(';', $line, 2);
            [$name, $value] = array_pad(explode('=', $pair, 2), 2, '');
            $cookies[trim($name)] = trim($value);
        }

        return $cookies;
    }
}
