<?php

declare(strict_types=1);

/*
 * Front controller: every request that is not a real file (css, js) ends up here.
 * It loads the configuration, starts the session, registers the routes and dispatches the request.
 */

use OndeVai\Controllers\AuthController;
use OndeVai\Controllers\BringAlongController;
use OndeVai\Controllers\DashboardController;
use OndeVai\Controllers\DeliveryController;
use OndeVai\Controllers\GroupController;
use OndeVai\Controllers\PageController;
use OndeVai\Controllers\ProfileController;
use OndeVai\Controllers\RequestController;
use OndeVai\Controllers\RewardsController;
use OndeVai\Core\Database;
use OndeVai\Core\Env;
use OndeVai\Core\HttpException;
use OndeVai\Core\Router;
use OndeVai\Core\Session;
use OndeVai\Core\SystemClock;
use OndeVai\Core\View;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\AccountService;
use OndeVai\Services\BringAlongService;
use OndeVai\Services\ClosingService;
use OndeVai\Services\FakeGeocoder;
use OndeVai\Services\Geocoder;
use OndeVai\Services\GroupService;
use OndeVai\Services\NominatimGeocoder;
use OndeVai\Services\RequestService;
use OndeVai\Services\SimulatedContinenteGateway;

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

    return new ProfileController(accountService(), new UserRepository($db), new StoreRepository($db), new RatingRepository($db), new PointsRepository($db));
}

function closingService(): ClosingService
{
    $db = Database::connection();

    return new ClosingService($db, new RequestRepository($db), new AssignmentRepository($db), new PointsRepository($db), new RatingRepository($db), new SystemClock());
}

function dashboardController(): DashboardController
{
    $db = Database::connection();

    return new DashboardController(new PointsRepository($db), new RatingRepository($db));
}

function rewardsController(): RewardsController
{
    $db = Database::connection();

    return new RewardsController(new PointsRepository($db), new UserRepository($db));
}

function requestController(): RequestController
{
    $db = Database::connection();
    $service = new RequestService(new RequestRepository($db), new StoreRepository($db), new GroupRepository($db), new SystemClock());

    return new RequestController($service, new UserRepository($db), new StoreRepository($db), new GroupRepository($db), closingService());
}

function bringAlongService(): BringAlongService
{
    $db = Database::connection();

    return new BringAlongService(
        $db,
        new RequestRepository($db),
        new AssignmentRepository($db),
        new TillTransactionRepository($db),
        new StoreRepository($db),
        new GroupRepository($db),
        new UserRepository($db),
        new SimulatedContinenteGateway(), // OndeVai has no access to Continente's real systems
        new SystemClock(),
    );
}

function bringAlongController(): BringAlongController
{
    return new BringAlongController(bringAlongService(), new StoreRepository(Database::connection()));
}

function deliveryController(): DeliveryController
{
    return new DeliveryController(bringAlongService(), closingService());
}

function groupController(): GroupController
{
    $db = Database::connection();

    return new GroupController(new GroupService($db, new GroupRepository($db), new RequestRepository($db), new SystemClock()));
}

// --- Routes ---

$router = new Router();
$pages = new PageController();

$router->get('/', fn () => $pages->landing());
$router->get('/dashboard', fn () => dashboardController()->show());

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
$router->post('/requests/{id}/paid', fn (string $id) => requestController()->confirmPaid($id));
$router->post('/requests/{id}/rating', fn (string $id) => requestController()->rate($id));

$router->get('/bring-along', fn () => bringAlongController()->index());
$router->get('/bring-along/requests/{id}', fn (string $id) => bringAlongController()->show($id));
$router->post('/bring-along/requests/{id}/accept', fn (string $id) => bringAlongController()->accept($id));

$router->get('/deliveries', fn () => deliveryController()->index());
$router->get('/deliveries/{id}', fn (string $id) => deliveryController()->show($id));
$router->post('/deliveries/{id}/checklist', fn (string $id) => deliveryController()->checklist($id));
$router->post('/deliveries/{id}/payment', fn (string $id) => deliveryController()->payment($id));
$router->post('/deliveries/{id}/delivered', fn (string $id) => deliveryController()->delivered($id));
$router->post('/deliveries/{id}/payment-received', fn (string $id) => deliveryController()->paymentReceived($id));
$router->post('/deliveries/{id}/rating', fn (string $id) => deliveryController()->rate($id));

$router->get('/rewards', fn () => rewardsController()->index());

$router->get('/groups', fn () => groupController()->index());
$router->get('/groups/new', fn () => groupController()->create());
$router->post('/groups', fn () => groupController()->store());
$router->get('/groups/search', fn () => groupController()->search());
$router->get('/groups/{id}', fn (string $id) => groupController()->show($id));
$router->post('/groups/{id}/join', fn (string $id) => groupController()->joinPublic($id));
$router->get('/groups/{id}/leave', fn (string $id) => groupController()->confirmLeave($id));
$router->post('/groups/{id}/leave', fn (string $id) => groupController()->leave($id));
$router->get('/join/{code}', fn (string $code) => groupController()->showJoin($code));
$router->post('/join/{code}', fn (string $code) => groupController()->join($code));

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
