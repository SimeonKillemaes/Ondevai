<?php

declare(strict_types=1);

/*
 * Front controller: every request that is not a real file (css, js) ends up here.
 * It loads the configuration, starts the session, registers the routes and dispatches the request.
 */

use OndeVai\Api\ActingUser;
use OndeVai\Api\ActingUserResolver;
use OndeVai\Api\ApiCallLog;
use OndeVai\Api\ApiKernel;
use OndeVai\Api\JsonBody;
use OndeVai\Api\PartnerAuth;
use OndeVai\Controllers\Api\HelperRequestsController;
use OndeVai\Controllers\Api\ReceiptMatchController;
use OndeVai\Controllers\AuthController;
use OndeVai\Controllers\BringAlongController;
use OndeVai\Controllers\ConnectController;
use OndeVai\Controllers\DashboardController;
use OndeVai\Controllers\DeliveryController;
use OndeVai\Controllers\FakeDistillController;
use OndeVai\Controllers\GroupController;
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
use OndeVai\Repositories\ApiCallRepository;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\ConnectCodeRepository;
use OndeVai\Repositories\GroupRepository;
use OndeVai\Repositories\GuestSessionRepository;
use OndeVai\Repositories\HelperRequestRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\ConnectionRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\ReceiptCheckRepository;
use OndeVai\Repositories\ReceiptMatchRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Repositories\StoreRepository;
use OndeVai\Repositories\TillTransactionRepository;
use OndeVai\Repositories\UserRepository;
use OndeVai\Services\AcceptedRequestList;
use OndeVai\Services\AccountService;
use OndeVai\Services\BringAlongService;
use OndeVai\Services\ClosingService;
use OndeVai\Services\ConnectionService;
use OndeVai\Services\DistillClient;
use OndeVai\Services\DistillConfig;
use OndeVai\Services\FakeDistillClient;
use OndeVai\Services\FakeGeocoder;
use OndeVai\Services\Geocoder;
use OndeVai\Services\GroupService;
use OndeVai\Services\GuestSessionService;
use OndeVai\Services\HttpDistillClient;
use OndeVai\Services\NominatimGeocoder;
use OndeVai\Services\ReceiptLookupService;
use OndeVai\Services\ReceiptMatchService;
use OndeVai\Services\RequestService;
use OndeVai\Services\SimulatedContinenteGateway;

require __DIR__ . '/../vendor/autoload.php';

Env::load(__DIR__ . '/../.env');

$appEnv = Env::get('APP_ENV', 'production');
$isLocal = $appEnv === 'local';
ini_set('display_errors', $isLocal ? '1' : '0'); // visitors never see PHP errors, except on your own laptop
ini_set('log_errors', '1');                      // always logged instead (on Render: the Logs tab)
error_reporting(E_ALL);
date_default_timezone_set('Europe/Lisbon');      // PHP's own date functions use Portuguese time too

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

    return new ProfileController(accountService(), new UserRepository($db), new StoreRepository($db), new RatingRepository($db), new PointsRepository($db), connectionService());
}

function connectionService(): ConnectionService
{
    $db = Database::connection();

    return new ConnectionService($db, new ConnectCodeRepository($db), new ConnectionRepository($db), new UserRepository($db), new SystemClock());
}

function helperRequestsController(): HelperRequestsController
{
    $repository = new HelperRequestRepository(Database::connection());

    return new HelperRequestsController($repository, new AcceptedRequestList($repository));
}

function receiptMatchService(): ReceiptMatchService
{
    $db = Database::connection();

    return new ReceiptMatchService(
        $db,
        new ReceiptMatchRepository($db),
        new RequestRepository($db),
        new AssignmentRepository($db),
        new StoreRepository($db),
        new ReceiptCheckRepository($db),   // remembers why a receipt was refused (US-37)
    );
}

function receiptMatchController(): ReceiptMatchController
{
    return new ReceiptMatchController(receiptMatchService());
}

function apiCallLog(): ApiCallLog
{
    return new ApiCallLog(fn () => new ApiCallRepository(Database::connection()));
}

/**
 * The client for calls to Distill: the fake one with DISTILL_CLIENT=fake (never in production), the real
 * one when DISTILL_BASE_URL and DISTILL_PARTNER_KEY are set, otherwise none ("Upload receipt" is hidden).
 */
function distillClient(): ?DistillClient
{
    if (DistillConfig::isFakeMode()) {
        return new FakeDistillClient(FakeDistillClient::defaultDirectory(Env::get('DISTILL_FAKE_DIR')), DistillConfig::appBaseUrl());
    }
    if (DistillConfig::hasRealClient()) {
        return new HttpDistillClient((string) Env::get('DISTILL_BASE_URL'), (string) Env::get('DISTILL_PARTNER_KEY'), apiCallLog());
    }

    return null;
}

function actingUserResolver(): ActingUserResolver
{
    $db = Database::connection();

    return new ActingUserResolver(new UserRepository($db), new ConnectionRepository($db));
}

function receiptLookupService(?DistillClient $client): ReceiptLookupService
{
    $db = Database::connection();

    return new ReceiptLookupService(
        $client,
        new ReceiptCheckRepository($db),
        new GuestSessionRepository($db),
        new ReceiptMatchRepository($db),
        receiptMatchService(),
        actingUserResolver(),
        new SystemClock(),
    );
}

function guestSessionService(?DistillClient $client, ReceiptLookupService $lookups): ?GuestSessionService
{
    if ($client === null) {
        return null;
    }
    $db = Database::connection();

    return new GuestSessionService(
        $db,
        $client,
        new AcceptedRequestList(new HelperRequestRepository($db)),
        new GuestSessionRepository($db),
        new ReceiptCheckRepository($db),
        $lookups,
        DistillConfig::appBaseUrl(),
        DistillConfig::guestOrigin(),
    );
}

function fakeDistillController(): FakeDistillController
{
    $db = Database::connection();

    return new FakeDistillController(
        new GuestSessionRepository($db),
        new AcceptedRequestList(new HelperRequestRepository($db)),
        receiptMatchService(),
        actingUserResolver(),
    );
}

function connectController(): ConnectController
{
    return new ConnectController(connectionService(), new UserRepository(Database::connection()), DistillConfig::origin());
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

    return new RequestController($service, new UserRepository($db), new StoreRepository($db), new GroupRepository($db), closingService(), receiptLookupService(distillClient()));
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
    $client = distillClient();
    $lookups = receiptLookupService($client);

    return new DeliveryController(bringAlongService(), closingService(), $lookups, guestSessionService($client, $lookups));
}

function groupController(): GroupController
{
    $db = Database::connection();

    return new GroupController(new GroupService($db, new GroupRepository($db), new RequestRepository($db), new SystemClock()));
}

function apiKernel(): ApiKernel
{
    $kernel = new ApiKernel(
        PartnerAuth::fromEnvironment(),
        function (?string $header): ActingUser {
            $db = Database::connection();

            return (new ActingUserResolver(new UserRepository($db), new ConnectionRepository($db)))->resolve($header);
        },
        apiCallLog(),
        fn () => Database::isReachable(),
    );
    (require __DIR__ . '/../src/Api/routes.php')($kernel);

    return $kernel;
}

// --- API (src/Api/): every path under /api/ answers JSON, without session, cookies or CSRF ---

$requestPath = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
if ($requestPath === '/api' || str_starts_with($requestPath, '/api/')) {
    apiKernel()->handle(
        $_SERVER['REQUEST_METHOD'] ?? 'GET',
        $_SERVER['REQUEST_URI'] ?? '/',
        ApiKernel::headersFrom($_SERVER, function_exists('getallheaders') ? getallheaders() : []),
        fn () => JsonBody::readInput(),
    )->send();

    return;
}

// --- Web pages: session first, then the routes (src/routes.php) ---

Session::start(secureCookie: $appEnv === 'production');

$router = new Router();
(require __DIR__ . '/../src/routes.php')($router);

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
    if ($exception instanceof PDOException && !Database::isReachable()) {
        // e.g. Neon is waking up or down: say so, instead of a vague "something went wrong"
        header('Retry-After: 60');
        renderError(503, "OndeVai can't reach its database right now. Please try again in a minute.");
    } else {
        renderError(500, 'Sorry, something went wrong on our side. Please try again later.');
    }
}
