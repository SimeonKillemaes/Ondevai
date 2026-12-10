<?php

declare(strict_types=1);

/*
 * All API routes (for Distill, docs/API_CONTRACT.md). Separate from the web routes in
 * src/routes.php: these never use sessions, cookies, CSRF or HTML, and always answer JSON.
 */

use OndeVai\Api\ApiKernel;
use OndeVai\Api\ApiRequest;
use OndeVai\Controllers\Api\ConnectionController;
use OndeVai\Controllers\Api\PingController;

return function (ApiKernel $api): void {
    // Ours only, not part of the contract (see PingController)
    $api->get('/api/v1/ping', fn (ApiRequest $request) => (new PingController())->ping($request));

    // Connecting accounts (contract section 2)
    $api->post('/api/v1/connections/exchange', fn (ApiRequest $request) => (new ConnectionController(connectionService()))->exchange($request));
    $api->delete('/api/v1/connections/{connectionId}', fn (ApiRequest $request, string $connectionId) => (new ConnectionController(connectionService()))->delete($request, $connectionId));

    // Use case 1: the helper's accepted requests and one request's status (contract 3.1 and 3.3)
    $api->get('/api/v1/helpers/me/requests', fn (ApiRequest $request) => helperRequestsController()->accepted($request));
    $api->get('/api/v1/requests/{code}', fn (ApiRequest $request, string $code) => helperRequestsController()->status($request, $code));

    // Use cases 1 and 2: Distill sends the receipt lines matched to a request (contract 3.2)
    $api->put('/api/v1/requests/{code}/receipt-match', fn (ApiRequest $request, string $code) => receiptMatchController()->put($request, $code));
};
