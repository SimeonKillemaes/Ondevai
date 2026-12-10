<?php

declare(strict_types=1);

namespace OndeVai\Api;

use Closure;
use OndeVai\Repositories\ApiCallRepository;
use Throwable;

/**
 * Writes one row per API call, inbound (Distill → OndeVai) and later outbound (OndeVai → Distill).
 * Logged: direction, key label, acting user, method, path, status, error code, duration.
 * Never logged: the key, the Authorization header, bodies.
 *
 * If the row cannot be written (for example the database is down), the call's answer stays
 * the same; only a short line goes to the PHP error log.
 */
final class ApiCallLog
{
    public const INBOUND = 'inbound';
    public const OUTBOUND = 'outbound';

    /** @param Closure(): ApiCallRepository $repository created only when a row is written */
    public function __construct(private readonly Closure $repository)
    {
    }

    public function record(
        string $direction,
        string $keyLabel,
        ?string $actingUser,
        string $method,
        string $path,
        int $status,
        ?string $errorCode,
        int $durationMs,
        ?string $requestCode = null,
    ): void {
        try {
            ($this->repository)()->insert(
                $direction,
                $keyLabel,
                $actingUser,
                strtoupper($method),
                mb_substr($path, 0, 500),
                $status,
                $errorCode,
                $requestCode,
                $durationMs,
            );
        } catch (Throwable $exception) {
            error_log('API call log not written: ' . $exception::class);
        }
    }
}
