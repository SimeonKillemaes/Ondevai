<?php

declare(strict_types=1);

/*
 * Front controller: every request that is not a real file (css, js) ends up here.
 * It loads the configuration, starts the session, registers the routes and dispatches the request.
 */

use OndeVai\Controllers\AuthController;
use OndeVai\Controllers\HelpController;
use OndeVai\Controllers\PageController;
use OndeVai\Controllers\ProfileController;
use OndeVai\Controllers\RequestController;
use OndeVai\Controllers\TaskController;
use OndeVai\Controllers\TillController;
use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Core\HttpException;
use OndeVai\Core\Router;
use OndeVai\Core\Session;
use OndeVai\Core\SystemClock;
use OndeVai\Core\View;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\AccountService;
use OndeVai\Services\FakeGeocoder;
use OndeVai\Services\Geocoder;
use OndeVai\Services\HelpService;
use OndeVai\Services\NominatimGeocoder;
use OndeVai\Services\RequestService;
use OndeVai\Services\TillService;

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');

$appEnv = Env::get('APP_ENV', 'production');
$isLocal = $appEnv === 'local';
ini_set('display_errors', $isLocal ? '1' : '0');
error_reporting(E_ALL);

Session::start(secureCookie: $appEnv === 'production');

function renderError(int $status, string $message): void
{
    http_response_code($status);
    echo View::render('error', ['title' => 'Error', 'status' => $status, 'message' => $message]);
}

// --- Wiring: objects are only created when a route needs them (pages without data never connect to the database) ---

function geocoder(): Geocoder
{
    // The end-to-end tests set GEOCODER=fake, so they never call Nominatim
    return Env::get('GEOCODER') === 'fake' ? new FakeGeocoder() : new NominatimGeocoder();
}

function accountService(): AccountService
{
    $db = Database::connection();

    return new AccountService(new UserRepository($db), new StoreRepository($db), geocoder());
}

function authController(): AuthController
{
    return new AuthController(accountService(), new StoreRepository(Database::connection()));
}

function profileController(): ProfileController
{
    $db = Database::connection();

    return new ProfileController(accountService(), new UserRepository($db), new StoreRepository($db));
}

function requestController(): RequestController
{
    $db = Database::connection();
    $service = new RequestService(new RequestRepository($db), new StoreRepository($db), new GroupRepository($db), new SystemClock());

    return new RequestController($service, new UserRepository($db), new StoreRepository($db), new GroupRepository($db));
}

function helpService(): HelpService
{
    $db = Database::connection();

    return new HelpService(
        $db,
        new RequestRepository($db),
        new AssignmentRepository($db),
        new StoreRepository($db),
        new GroupRepository($db),
        new UserRepository($db),
        new SystemClock(),
    );
}

function helpController(): HelpController
{
    return new HelpController(helpService(), new StoreRepository(Database::connection()));
}

function taskController(): TaskController
{
    return new TaskController(helpService());
}

function tillController(): TillController
{
    $db = Database::connection();
    $till = new TillService($db, new RequestRepository($db), new AssignmentRepository($db), new TillTransactionRepository($db), new StoreRepository($db));

    return new TillController($till, helpService(), new StoreRepository($db));
}

// --- Routes ---

$router = new Router();
$pages = new PageController();

$router->get('/', fn () => $pages->landing());
$router->get('/dashboard', fn () => $pages->dashboard());

$router->get('/register', fn () => authController()->showRegister());
$router->post('/register', fn () => authController()->register());
$router->get('/login', fn () => authController()->showLogin());
$router->post('/login', fn () => authController()->login());
$router->post('/logout', fn () => authController()->logout());

$router->get('/profile', fn () => profileController()->show());
$router->post('/profile', fn () => profileController()->update());
$router->post('/profile/card', fn () => profileController()->linkCard());
$router->post('/profile/card/remove', fn () => profileController()->removeCard());

$router->get('/requests', fn () => requestController()->index());
$router->get('/requests/new', fn () => requestController()->create());
$router->post('/requests', fn () => requestController()->store());
$router->get('/requests/{id}', fn (string $id) => requestController()->show($id));
$router->get('/requests/{id}/edit', fn (string $id) => requestController()->edit($id));
$router->post('/requests/{id}/edit', fn (string $id) => requestController()->update($id));
$router->get('/requests/{id}/cancel', fn (string $id) => requestController()->confirmCancel($id));
$router->post('/requests/{id}/cancel', fn (string $id) => requestController()->cancel($id));

$router->get('/help', fn () => helpController()->index());
$router->get('/help/requests/{id}', fn (string $id) => helpController()->show($id));
$router->post('/help/requests/{id}/accept', fn (string $id) => helpController()->accept($id));

$router->get('/tasks', fn () => taskController()->index());
$router->get('/tasks/{id}', fn (string $id) => taskController()->show($id));
$router->post('/tasks/{id}/checklist', fn (string $id) => taskController()->checklist($id));
$router->post('/tasks/{id}/amount', fn (string $id) => taskController()->amount($id));
$router->post('/tasks/{id}/delivered', fn (string $id) => taskController()->delivered($id));

$router->get('/till', fn () => tillController()->show());
$router->post('/till', fn () => tillController()->pay());
$router->get('/till/receipts/{id}', fn (string $id) => tillController()->receipt($id));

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
} catch (HttpException $exception) {
    renderError($exception->status, $exception->getMessage());
} catch (Throwable $exception) {
    // Log the type and place, never the message (it may contain connection details).
    error_log(sprintf('Unhandled %s in %s:%d', $exception::class, $exception->getFile(), $exception->getLine()));
    if ($isLocal) {
        throw $exception;
    }
    renderError(500, 'Sorry, something went wrong on our side. Please try again later.');
}
