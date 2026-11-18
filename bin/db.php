<?php

declare(strict_types=1);

/*
 * Database commands.
 *
 *   php bin/db.php reset          drop and recreate all tables, then load the seed data
 *   php bin/db.php seed           delete all data and load the seed data again
 *   add --test         to use TEST_DATABASE_URL instead of DATABASE_URL
 *   add --production   to use PRODUCTION_DATABASE_URL (Neon main): from your laptop only,
 *                      and only after you type "main"
 *
 * Without --production it refuses to run unless APP_ENV is "local" or "test", so it can never wipe
 * production by accident. The rules are in src/Core/DatabaseTarget.php.
 */

use OndeVai\Core\Database;
use OndeVai\Core\DatabaseTarget;
use OndeVai\Core\Env;

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');

const SCHEMA_FILE = __DIR__ . '/../database/schema.sql';
const SEED_FILE = __DIR__ . '/../database/seed.sql';

function fail(string $message): never
{
    fwrite(STDERR, "Error: $message\n");
    exit(1);
}

$command = $argv[1] ?? '';
if (!in_array($command, ['reset', 'seed'], true)) {
    fail('usage: php bin/db.php reset|seed [--test | --production]');
}

$env = [];
foreach (['APP_ENV', 'DATABASE_URL', 'TEST_DATABASE_URL', 'PRODUCTION_DATABASE_URL'] as $variable) {
    $env[$variable] = Env::get($variable);
}

$target = DatabaseTarget::choose(array_slice($argv, 2), $env);
if (is_string($target)) {
    fail($target);
}

// Show where we are writing to, without the password.
echo "$command on {$target->describe()} ({$target->urlVariable})\n";

if ($target->isProduction) {
    echo "This is the PRODUCTION database (Neon main): all live data will be replaced by the demo data.\n";
    echo 'Type ' . DatabaseTarget::CONFIRMATION_WORD . ' to continue: ';
    $typed = fgets(STDIN);
    if (!DatabaseTarget::isConfirmed($typed === false ? null : $typed)) {
        fail('not confirmed, nothing was changed.');
    }
}

$files = $command === 'reset' ? [SCHEMA_FILE, SEED_FILE] : [SEED_FILE];

try {
    $pdo = Database::fromUrl($target->url);
    // One transaction: either everything is applied or nothing changes.
    $pdo->beginTransaction();
    foreach ($files as $file) {
        $pdo->exec((string) file_get_contents($file));
        echo '  applied ' . basename($file) . "\n";
    }
    $pdo->commit();
} catch (PDOException $exception) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    // the message names the problem, never the password (the URL is not part of PDO's message)
    fail('database error, nothing was changed: ' . $exception->getMessage());
}

echo "Done.\n";
