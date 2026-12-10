<?php

declare(strict_types=1);

namespace OndeVai\Api;

use Closure;
use OndeVai\Core\Router;
use PDOException;
use Throwable;

/**
 * Handles one API call from start to end. The front controller sends every path under /api/
 * here, before any session is started, so the API never uses sessions, cookies, CSRF or HTML.
 *
 * Order for every call:
 *   1. partner key            → 401 invalid_key
 *   2. acting user looked up   (no rule applied: each endpoint decides that itself)
 *   3. route                   → 404 not_found / 405 method_not_allowed
 *   4. the endpoint's handler  → its answer, or an ApiException with a contract error
 *   5. anything unexpected     → 503 unavailable (database unreachable) or 500 internal_error
 * Whatever happens, one row is written to the call log.
 */
final class ApiKernel
{
    private readonly Router $router;

    /** The call being handled, for the route closures below. */
    private ?ApiRequest $current = null;

    private ?ApiResponse $handlerResponse = null;

    /**
     * @param Closure(?string): ActingUser $resolveActingUser
     * @param Closure(): bool $databaseIsReachable
     */
    public function __construct(
        private readonly PartnerAuth $auth,
        private readonly Closure $resolveActingUser,
        private readonly ApiCallLog $log,
        private readonly Closure $databaseIsReachable,
    ) {
        $this->router = new Router();
    }

    /** @param Closure(ApiRequest, string...): ApiResponse $handler */
    public function get(string $path, Closure $handler): void
    {
        $this->router->get($path, $this->capture($handler));
    }

    /** @param Closure(ApiRequest, string...): ApiResponse $handler */
    public function post(string $path, Closure $handler): void
    {
        $this->router->post($path, $this->capture($handler));
    }

    /** @param Closure(ApiRequest, string...): ApiResponse $handler */
    public function put(string $path, Closure $handler): void
    {
        $this->router->put($path, $this->capture($handler));
    }

    /** @param Closure(ApiRequest, string...): ApiResponse $handler */
    public function delete(string $path, Closure $handler): void
    {
        $this->router->delete($path, $this->capture($handler));
    }

    /**
     * @param array<string, string> $headers header names in lower case
     * @param Closure(): string $readBody
     */
    public function handle(string $method, string $uri, array $headers, Closure $readBody): ApiResponse
    {
        $started = hrtime(true);
        $keyLabel = 'invalid';

        try {
            $keyLabel = $this->auth->check($headers['authorization'] ?? null);
            $response = $this->dispatch($method, $uri, $headers, $keyLabel, $readBody);
        } catch (ApiException $exception) {
            $response = ApiResponse::error($exception->error, $exception->getMessage());
        } catch (Throwable $exception) {
            $response = $this->unexpected($exception);
        }

        $this->log->record(
            ApiCallLog::INBOUND,
            $keyLabel,
            ActingUserResolver::normalise($headers['x-acting-user'] ?? null),
            $method,
            self::pathWithQuery($uri),
            $response->status,
            $response->error?->value,
            (int) round((hrtime(true) - $started) / 1_000_000),
        );

        return $response;
    }

    /**
     * Collects the request headers in lower case. Apache (Render) does not always put
     * Authorization in $_SERVER, so getallheaders() is used as well.
     *
     * @param array<string, mixed> $server
     * @param array<string, string> $allHeaders result of getallheaders()
     * @return array<string, string>
     */
    public static function headersFrom(array $server, array $allHeaders): array
    {
        $headers = [];
        foreach ($allHeaders as $name => $value) {
            $headers[strtolower((string) $name)] = (string) $value;
        }
        foreach ($server as $key => $value) {
            if (is_string($value) && str_starts_with((string) $key, 'HTTP_')) {
                $headers[strtolower(str_replace('_', '-', substr((string) $key, 5)))] ??= $value;
            }
        }
        if (isset($server['CONTENT_TYPE']) && is_string($server['CONTENT_TYPE'])) {
            $headers['content-type'] ??= $server['CONTENT_TYPE'];
        }
        if (isset($server['REDIRECT_HTTP_AUTHORIZATION']) && is_string($server['REDIRECT_HTTP_AUTHORIZATION'])) {
            $headers['authorization'] ??= $server['REDIRECT_HTTP_AUTHORIZATION'];
        }

        return $headers;
    }

    /**
     * @param array<string, string> $headers
     * @param Closure(): string $readBody
     */
    private function dispatch(string $method, string $uri, array $headers, string $keyLabel, Closure $readBody): ApiResponse
    {
        parse_str((string) parse_url($uri, PHP_URL_QUERY), $query);

        $this->current = new ApiRequest(
            strtoupper($method),
            (string) (parse_url($uri, PHP_URL_PATH) ?: '/'),
            array_filter($query, 'is_string'),
            $keyLabel,
            ($this->resolveActingUser)($headers['x-acting-user'] ?? null),
            $headers['content-type'] ?? null,
            $readBody,
        );
        $this->handlerResponse = null;

        $status = $this->router->dispatch($method, $uri);

        return match ($status) {
            404 => ApiResponse::error(ApiError::NotFound),
            405 => ApiResponse::error(ApiError::MethodNotAllowed),
            default => $this->handlerResponse ?? ApiResponse::error(ApiError::InternalError),
        };
    }

    /** Wraps a handler so the kernel can pick up the ApiResponse it returns (the Router ignores return values). */
    private function capture(Closure $handler): Closure
    {
        return function (string ...$parameters) use ($handler): void {
            $this->handlerResponse = $handler($this->current, ...$parameters);
        };
    }

    /** Neutral answer, never a stack trace; the type and place go to the PHP error log. */
    private function unexpected(Throwable $exception): ApiResponse
    {
        // Only the type and place: the message may contain connection details
        error_log(sprintf('API: unhandled %s in %s:%d', $exception::class, $exception->getFile(), $exception->getLine()));

        if ($exception instanceof PDOException && !($this->databaseIsReachable)()) {
            return ApiResponse::error(ApiError::Unavailable);
        }

        return ApiResponse::error(ApiError::InternalError);
    }

    private static function pathWithQuery(string $uri): string
    {
        $path = (string) (parse_url($uri, PHP_URL_PATH) ?: '/');
        $query = parse_url($uri, PHP_URL_QUERY);

        return is_string($query) && $query !== '' ? "$path?$query" : $path;
    }
}
