<?php

declare(strict_types=1);

/*
 * Helper process for ConcurrentReceiptMatchTest: "a second send at the same moment". Sends one receipt
 * match through ReceiptMatchService with its own database connection and prints "ok" or the error code.
 *
 * Usage: php tests/Support/receipt-match-worker.php <requestCode> <helperId> <base64 JSON body>
 */

use OndeVai\Api\ActingUser;
use OndeVai\Api\ApiException;
use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\ReceiptMatchRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Services\ReceiptMatchService;

require __DIR__ . '/../../vendor/autoload.php';
Env::load(__DIR__ . '/../../.env');

$db = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));
$service = new ReceiptMatchService($db, new ReceiptMatchRepository($db), new RequestRepository($db), new AssignmentRepository($db), new StoreRepository($db));
$body = json_decode((string) base64_decode($argv[3], true), true, 512, JSON_THROW_ON_ERROR);

try {
    $service->match(new ActingUser('worker@example.com', (int) $argv[2], 'worker@example.com', true), $argv[1], $body);
    echo 'ok';
} catch (ApiException $exception) {
    echo $exception->error->value;
}
