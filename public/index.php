<?php

declare(strict_types=1);

/*
 * Front controller: every request that is not a real file (css, js) ends up here.
 * It loads the configuration, registers the routes and dispatches the request.
 */

use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Core\Router;
use OndeVai\Core\View;

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');

$isLocal = Env::get('APP_ENV', 'production') === 'local';
ini_set('display_errors', $isLocal ? '1' : '0');
error_reporting(E_ALL);

function renderError(int $status, string $message): void
{
    http_response_code($status);
    echo View::render('error', ['title' => 'Error', 'status' => $status, 'message' => $message]);
}

$router = new Router();

$router->get('/', function (): void {
    echo View::render('home', [
        'title' => 'Home',
        'databaseOk' => Database::isReachable(),
    ]);
});

$router->get('/health', function (): void {
    $databaseOk = Database::isReachable();

    http_response_code($databaseOk ? 200 : 503);
    header('Content-Type: application/json');
    echo json_encode([
        'status' => $databaseOk ? 'ok' : 'error',
        'database' => $databaseOk ? 'ok' : 'error',
    ]);
});

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
$uri = $_SERVER['REQUEST_URI'] ?? '/';

try {
    $status = $router->dispatch($method, $uri);

    if ($status === 404) {
        renderError(404, 'This page does not exist.');
    } elseif ($status === 405) {
        header('Allow: ' . implode(', ', $router->allowedMethods($uri)));
        renderError(405, 'This action is not allowed on this page.');
    }
} catch (Throwable $exception) {
    // Log the type and place, never the message (it may contain connection details).
    error_log(sprintf('Unhandled %s in %s:%d', $exception::class, $exception->getFile(), $exception->getLine()));
    if ($isLocal) {
        throw $exception;
    }
    renderError(500, 'Sorry, something went wrong on our side. Please try again later.');
}
