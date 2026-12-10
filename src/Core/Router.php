<?php

declare(strict_types=1);

namespace OndeVai\Core;

/**
 * Maps an HTTP method + path to a handler.
 * dispatch() returns the HTTP status: 200 when a handler ran, 404 for an
 * unknown path, 405 when the path exists but not for that method.
 *
 * A path may contain {name} parts, e.g. /requests/{id}. They are passed to the handler
 * as arguments: /requests/42 → $handler('42'). {code} matches letters and digits
 * (invite codes); {connectionId} also allows "_" and "-" (e.g. con_4e8a9c21);
 * every other {name} only matches digits.
 */
final class Router
{
    /** @var array<string, array<string, callable>> path pattern => [method => handler] */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function put(string $path, callable $handler): void
    {
        $this->add('PUT', $path, $handler);
    }

    public function delete(string $path, callable $handler): void
    {
        $this->add('DELETE', $path, $handler);
    }

    public function dispatch(string $method, string $uri): int
    {
        $match = $this->match($uri);
        if ($match === null) {
            return 404;
        }

        [$handlers, $parameters] = $match;
        $method = strtoupper($method);

        // A HEAD request is answered like GET (web servers and health checks use it).
        $handler = $handlers[$method] ?? ($method === 'HEAD' ? ($handlers['GET'] ?? null) : null);
        if ($handler === null) {
            return 405;
        }

        $handler(...$parameters);

        return 200;
    }

    /**
     * Every registered route as "METHOD /path", e.g. "POST /requests/{id}/cancel"
     * (used by the tests to check that every route has a security test).
     *
     * @return list<string>
     */
    public function routes(): array
    {
        $list = [];
        foreach ($this->routes as $path => $handlers) {
            foreach (array_keys($handlers) as $method) {
                $list[] = "$method $path";
            }
        }

        return $list;
    }

    /** @return list<string> methods allowed for a path (for the Allow header on 405) */
    public function allowedMethods(string $uri): array
    {
        return array_keys($this->match($uri)[0] ?? []);
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $this->routes[self::normalise($path)][$method] = $handler;
    }

    /**
     * Finds the handlers for a URI: an exact path first, then patterns with {name} parts.
     *
     * @return array{0: array<string, callable>, 1: list<string>}|null handlers and path parameters
     */
    private function match(string $uri): ?array
    {
        $path = self::normalise(parse_url($uri, PHP_URL_PATH) ?: '/');

        if (isset($this->routes[$path])) {
            return [$this->routes[$path], []];
        }

        foreach ($this->routes as $pattern => $handlers) {
            if (!str_contains($pattern, '{')) {
                continue;
            }
            if (preg_match(self::toRegex($pattern), $path, $matches)) {
                return [$handlers, array_slice($matches, 1)];
            }
        }

        return null;
    }

    /** "/requests/{id}/cancel" → "#^/requests/(\d+)/cancel$#", "/join/{code}" → "#^/join/([A-Za-z0-9]+)$#" */
    private static function toRegex(string $pattern): string
    {
        $regex = preg_replace_callback(
            '#\{[A-Za-z_]+\}|[^{]+#',
            fn (array $part): string => match (true) {
                $part[0] === '{code}' => '([A-Za-z0-9]+)',
                $part[0] === '{connectionId}', $part[0] === '{sessionId}' => '([A-Za-z0-9_-]+)',
                $part[0][0] === '{' => '(\d+)',
                default => preg_quote($part[0], '#'),
            },
            $pattern
        );

        return '#^' . $regex . '$#';
    }

    /** "/health/" and "/health" are the same route. */
    private static function normalise(string $path): string
    {
        return '/' . trim($path, '/');
    }
}
