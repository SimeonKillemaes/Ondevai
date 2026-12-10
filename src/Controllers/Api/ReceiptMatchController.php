<?php

declare(strict_types=1);

namespace OndeVai\Controllers\Api;

use OndeVai\Api\ApiError;
use OndeVai\Api\ApiException;
use OndeVai\Api\ApiRequest;
use OndeVai\Api\ApiResponse;
use OndeVai\Services\ReceiptMatchService;
use OndeVai\Services\ReceiptMatchValidator;

/**
 * 3.2 PUT /api/v1/requests/{code}/receipt-match. The partner key was already checked (401).
 * Here: 400 invalid_body (header and body); everything after that is in ReceiptMatchService.
 */
final class ReceiptMatchController
{
    public function __construct(private readonly ReceiptMatchService $service)
    {
    }

    public function put(ApiRequest $request, string $code): ApiResponse
    {
        $actingUser = $request->requireActingUserHeader();                  // 400 invalid_body
        $body = $request->body();                                           // 400 invalid_body: not a JSON object

        $error = ReceiptMatchValidator::error($body);
        if ($error !== null) {
            throw new ApiException(ApiError::InvalidBody, $error);          // 400 invalid_body: fields and sum
        }

        return ApiResponse::json($this->service->match($actingUser, $code, $body));
    }
}
