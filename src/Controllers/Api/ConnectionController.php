<?php

declare(strict_types=1);

namespace OndeVai\Controllers\Api;

use OndeVai\Api\ApiError;
use OndeVai\Api\ApiException;
use OndeVai\Api\ApiRequest;
use OndeVai\Api\ApiResponse;
use OndeVai\Services\ConnectionService;

/**
 * POST /api/v1/connections/exchange and DELETE /api/v1/connections/{connectionId}
 * (contract section 2). Only the partner key is needed (checked before this runs);
 * X-Acting-User is not used here.
 */
final class ConnectionController
{
    public function __construct(private readonly ConnectionService $connections)
    {
    }

    public function exchange(ApiRequest $request): ApiResponse
    {
        $code = $request->body()['code'] ?? null;
        if (!is_string($code) || trim($code) === '') {
            throw new ApiException(ApiError::InvalidBody);
        }

        $connection = $this->connections->exchange($code) ?? throw new ApiException(ApiError::CodeInvalid);

        return ApiResponse::json($connection, 201);
    }

    /** Always 204, also for an unknown or already removed connection, so Distill can safely repeat it. */
    public function delete(ApiRequest $request, string $connectionId): ApiResponse
    {
        $this->connections->disconnect($connectionId);

        return ApiResponse::noContent();
    }
}
