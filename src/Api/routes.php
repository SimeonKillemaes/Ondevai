<?php

declare(strict_types=1);

/*
 * All API routes (for Distill, docs/API_CONTRACT.md). Separate from the web routes in
 * src/routes.php: these never use sessions, cookies, CSRF or HTML, and always answer JSON.
 */

use OndeVai\Api\ApiKernel;
use OndeVai\Api\ApiRequest;
use OndeVai\Controllers\Api\PingController;

return function (ApiKernel $api): void {
    // Ours only, not part of the contract (see PingController)
    $api->get('/api/v1/ping', fn (ApiRequest $request) => (new PingController())->ping($request));
};
