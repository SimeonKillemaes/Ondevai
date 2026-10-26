<?php

declare(strict_types=1);

namespace OndeVai\Core;

/**
 * Maps an HTTP method + path to a handler.
 * dispatch() returns the HTTP status: 200 when a handler ran, 404 for an
 * unknown path, 405 when the path exists but not for that method.
 */
final class Router
{
    /** @var array<string, array<string, callable>> path => [method => handler] */
    private array $routes = [];

    public function get(string $path, callable $handler): void
    {
        $this->add('GET', $path, $handler);
    }

    public function post(string $path, callable $handler): void
    {
        $this->add('POST', $path, $handler);
    }

    public function dispatch(string $method, string $uri): int
    {
        $path = self::normalise(parse_url($uri, PHP_URL_PATH) ?: '/');
        $method = strtoupper($method);

        if (!isset($this->routes[$path])) {
            return 404;
        }

        // A HEAD request is answered like GET (web servers and health checks use it).
        $handler = $this->routes[$path][$method]
            ?? ($method === 'HEAD' ? ($this->routes[$path]['GET'] ?? null) : null);

        if ($handler === null) {
            return 405;
        }

        $handler();

        return 200;
    }

    /** @return list<string> methods allowed for a path (for the Allow header on 405) */
    public function allowedMethods(string $uri): array
    {
        $path = self::normalise(parse_url($uri, PHP_URL_PATH) ?: '/');

        return array_keys($this->routes[$path] ?? []);
    }

    private function add(string $method, string $path, callable $handler): void
    {
        $this->routes[self::normalise($path)][$method] = $handler;
    }

    /** "/health/" and "/health" are the same route. */
    private static function normalise(string $path): string
    {
        return '/' . trim($path, '/');
    }
}
