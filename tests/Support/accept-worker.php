<?php

declare(strict_types=1);

/*
 * Helper process for ConcurrentAcceptTest: "a second phone". Accepts a request as one helper,
 * with its own database connection, and prints the outcome (accepted / taken / not_found).
 *
 * Usage: php tests/Support/accept-worker.php <requestId> <helperId>
 */

use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Core\SystemClock;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\HelpService;

require __DIR__ . '/../../vendor/autoload.php';
Env::load(__DIR__ . '/../../.env');

$db = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));
$help = new HelpService(
    $db,
    new RequestRepository($db),
    new AssignmentRepository($db),
    new StoreRepository($db),
    new GroupRepository($db),
    new UserRepository($db),
    new SystemClock(),
);

echo $help->accept((int) $argv[2], (int) $argv[1]);
