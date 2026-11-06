<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use RuntimeException;

/**
 * A tiny browser for the HTTP tests: keeps the session cookie, does not follow redirects
 * (so a test can see where it is sent), and can fill in the CSRF token like a real form does.
 */
final class HttpClient
{
    /** @var array<string, string> cookie name => value */
    private array $cookies = [];

    private bool $loggedIn = false;

    public function __construct(private readonly string $baseUrl)
    {
    }

    public function get(string $path): HttpResponse
    {
        return $this->send('GET', $path, null);
    }

    /**
     * A form POST. With $withToken, the CSRF token of this session is added the way the page's
     * hidden field would add it; without it, the request has no token at all.
     *
     * @param array<string, mixed> $fields
     */
    public function post(string $path, array $fields = [], bool $withToken = true): HttpResponse
    {
        if ($withToken && !isset($fields['_csrf'])) {
            $fields['_csrf'] = $this->csrfToken();
        }

        return $this->send('POST', $path, http_build_query($fields));
    }

    /** Logs in with the demo password; fails loudly when that does not work. */
    public function logIn(string $email): self
    {
        $response = $this->post('/login', ['email' => $email, 'password' => 'ondevai']);
        if ($response->status !== 303 || $response->location() !== '/dashboard') {
            throw new RuntimeException("Log in as $email failed (status {$response->status}).");
        }
        $this->loggedIn = true;

        return $this;
    }

    /** The token from a page of this session (every page with a form has it). */
    public function csrfToken(): string
    {
        $page = $this->get($this->loggedIn ? '/dashboard' : '/login');
        if (!preg_match('/name="_csrf" value="([^"]+)"/', $page->body, $match)) {
            throw new RuntimeException('No CSRF token found on the page.');
        }

        return html_entity_decode($match[1]);
    }

    private function send(string $method, string $path, ?string $body): HttpResponse
    {
        $headers = [];
        if ($this->cookies !== []) {
            $pairs = [];
            foreach ($this->cookies as $name => $value) {
                $pairs[] = "$name=$value";
            }
            $headers[] = 'Cookie: ' . implode('; ', $pairs);
        }
        if ($body !== null) {
            $headers[] = 'Content-Type: application/x-www-form-urlencoded';
        }

        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => implode("\r\n", $headers),
            'content' => $body ?? '',
            'follow_location' => 0,
            'ignore_errors' => true, // also read the body of 404, 419, 503…
            'timeout' => 60,
        ]]);

        $content = @file_get_contents($this->baseUrl . $path, false, $context);
        if ($content === false) {
            throw new RuntimeException("No answer from the test server for $method $path.");
        }

        $response = HttpResponse::fromRaw($http_response_header, $content);
        foreach ($response->cookies() as $name => $value) {
            $this->cookies[$name] = $value;
        }

        return $response;
    }
}
