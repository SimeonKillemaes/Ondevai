<?php

declare(strict_types=1);

/*
 * Helper process for ConcurrentCloseTest: "a second device". Confirms "Payment received"
 * as the helper, with its own database connection, and prints the points result or the error.
 *
 * Usage: php tests/Support/close-worker.php <requestId> <helperId>
 */

use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Core\SystemClock;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Services\ClosingService;

require __DIR__ . '/../../vendor/autoload.php';
Env::load(__DIR__ . '/../../.env');

$db = Database::fromUrl((string) Env::get('TEST_DATABASE_URL'));
$closing = new ClosingService(
    $db,
    new RequestRepository($db),
    new AssignmentRepository($db),
    new PointsRepository($db),
    new RatingRepository($db),
    new SystemClock(),
);

$result = $closing->confirmPaymentReceived((int) $argv[2], (int) $argv[1]);
echo $result['error'] ?? $result['pointsResult'];
