<?php

declare(strict_types=1);

/*
 * All routes of the app in one place. public/index.php calls this with a fresh Router;
 * the HTTP tests load the same list to check that every route has a security test.
 * The handlers only build a controller when the route is actually requested.
 */

use OndeVai\Controllers\PageController;
use OndeVai\Core\Database;
use OndeVai\Core\Router;

return function (Router $router): void {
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
    $router->get('/profile/distill/disconnect', fn () => profileController()->confirmDisconnectDistill());
    $router->post('/profile/distill/disconnect', fn () => profileController()->disconnectDistill());

    // Connect page for Distill (US-29); a normal web page, not part of the API
    $router->get('/connect/distill', fn () => connectController()->show());
    $router->post('/connect/distill', fn () => connectController()->decide());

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
    $router->post('/requests/{id}/receipt-check', fn (string $id) => requestController()->receiptCheck($id));

    $router->get('/bring-along', fn () => bringAlongController()->index());
    $router->get('/bring-along/requests/{id}', fn (string $id) => bringAlongController()->show($id));
    $router->post('/bring-along/requests/{id}/accept', fn (string $id) => bringAlongController()->accept($id));

    $router->get('/deliveries', fn () => deliveryController()->index());
    $router->get('/deliveries/{id}', fn (string $id) => deliveryController()->show($id));
    $router->post('/deliveries/{id}/checklist', fn (string $id) => deliveryController()->checklist($id));
    $router->post('/deliveries/{id}/payment', fn (string $id) => deliveryController()->payment($id));
    $router->post('/deliveries/{id}/delivered', fn (string $id) => deliveryController()->delivered($id));
    $router->post('/deliveries/{id}/nothing-available', fn (string $id) => deliveryController()->nothingAvailable($id));
    $router->post('/deliveries/{id}/payment-received', fn (string $id) => deliveryController()->paymentReceived($id));
    $router->post('/deliveries/{id}/rating', fn (string $id) => deliveryController()->rate($id));
    $router->post('/deliveries/{id}/receipt-upload', fn (string $id) => deliveryController()->receiptUpload($id));
    $router->post('/deliveries/{id}/receipt-check', fn (string $id) => deliveryController()->receiptCheck($id));

    // Fake Distill guest page: only with DISTILL_CLIENT=fake, never in production (404 otherwise)
    $router->get('/dev/fake-distill/guest/{sessionId}', fn (string $sessionId) => fakeDistillController()->show($sessionId));
    $router->post('/dev/fake-distill/guest/{sessionId}', fn (string $sessionId) => fakeDistillController()->act($sessionId));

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
};
