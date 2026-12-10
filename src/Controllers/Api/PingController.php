<?php

declare(strict_types=1);

namespace OndeVai\Controllers\Api;

use OndeVai\Api\ApiRequest;
use OndeVai\Api\ApiResponse;

/**
 * GET /api/v1/ping – OURS ONLY, NOT PART OF THE CONTRACT with Distill.
 * Lets both sides check the partner key and wake Render before the real endpoints exist.
 * Needs a valid key (checked before this runs); shows who the acting user resolved to.
 */
final class PingController
{
    public function ping(ApiRequest $request): ApiResponse
    {
        return ApiResponse::json([
            'status' => 'ok',
            'actingUser' => $request->actingUser->email, // null when the header is missing or the email is unknown
        ]);
    }
}
