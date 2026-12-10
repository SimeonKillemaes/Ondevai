<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use OndeVai\Core\Router;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Log-in and CSRF checks for EVERY route of the app (src/routes.php).
 * The table below has one line per route; the first test fails when a route is added
 * without a line here, so no route can be forgotten.
 *
 * Kinds: public = anyone may open it; guest = log-in/register pages; login = needs a logged-in user;
 * invite = the invite link (valid link while logged out → log in first); any = log out;
 * dev = the fake Distill page, which only exists with DISTILL_CLIENT=fake (a 404 on this server).
 */
final class RouteSecurityTest extends HttpTestCase
{
    /** route => [example URL with seed ids, kind] */
    private const ROUTES = [
        'GET /' => ['/', 'public'],
        'GET /health' => ['/health', 'public'],
        'GET /register' => ['/register', 'guest'],
        'POST /register' => ['/register', 'guest'],
        'GET /login' => ['/login', 'guest'],
        'POST /login' => ['/login', 'guest'],
        'POST /logout' => ['/logout', 'any'],
        'GET /dashboard' => ['/dashboard', 'login'],
        'GET /profile' => ['/profile', 'login'],
        'POST /profile' => ['/profile', 'login'],
        'POST /profile/card' => ['/profile/card', 'login'],
        'POST /profile/card/remove' => ['/profile/card/remove', 'login'],
        'GET /profile/distill/disconnect' => ['/profile/distill/disconnect', 'login'],
        'POST /profile/distill/disconnect' => ['/profile/distill/disconnect', 'login'],
        'GET /connect/distill' => ['/connect/distill?state=st-route-test-1&returnUrl=https%3A%2F%2Fdistill-ma7f.vercel.app%2Fcb', 'login'],
        'POST /connect/distill' => ['/connect/distill', 'login'],
        'GET /requests' => ['/requests', 'login'],
        'GET /requests/new' => ['/requests/new', 'login'],
        'POST /requests' => ['/requests', 'login'],
        'GET /requests/{id}' => ['/requests/1', 'login'],
        'GET /requests/{id}/edit' => ['/requests/1/edit', 'login'],
        'POST /requests/{id}/edit' => ['/requests/1/edit', 'login'],
        'GET /requests/{id}/cancel' => ['/requests/1/cancel', 'login'],
        'POST /requests/{id}/cancel' => ['/requests/1/cancel', 'login'],
        'POST /requests/{id}/paid' => ['/requests/8/paid', 'login'],
        'POST /requests/{id}/rating' => ['/requests/9/rating', 'login'],
        'POST /requests/{id}/receipt-check' => ['/requests/3/receipt-check', 'login'],
        'GET /bring-along' => ['/bring-along', 'login'],
        'GET /bring-along/requests/{id}' => ['/bring-along/requests/5', 'login'],
        'POST /bring-along/requests/{id}/accept' => ['/bring-along/requests/5/accept', 'login'],
        'GET /deliveries' => ['/deliveries', 'login'],
        'GET /deliveries/{id}' => ['/deliveries/3', 'login'],
        'POST /deliveries/{id}/checklist' => ['/deliveries/3/checklist', 'login'],
        'POST /deliveries/{id}/payment' => ['/deliveries/3/payment', 'login'],
        'POST /deliveries/{id}/delivered' => ['/deliveries/3/delivered', 'login'],
        'POST /deliveries/{id}/nothing-available' => ['/deliveries/3/nothing-available', 'login'],
        'POST /deliveries/{id}/payment-received' => ['/deliveries/8/payment-received', 'login'],
        'POST /deliveries/{id}/rating' => ['/deliveries/9/rating', 'login'],
        'POST /deliveries/{id}/receipt-upload' => ['/deliveries/3/receipt-upload', 'login'],
        'POST /deliveries/{id}/receipt-check' => ['/deliveries/3/receipt-check', 'login'],
        'GET /dev/fake-distill/guest/{sessionId}' => ['/dev/fake-distill/guest/gs_route_test', 'dev'],
        'POST /dev/fake-distill/guest/{sessionId}' => ['/dev/fake-distill/guest/gs_route_test', 'dev'],
        'GET /rewards' => ['/rewards', 'login'],
        'GET /groups' => ['/groups', 'login'],
        'GET /groups/new' => ['/groups/new', 'login'],
        'POST /groups' => ['/groups', 'login'],
        'GET /groups/search' => ['/groups/search?q=run', 'login'],
        'GET /groups/{id}' => ['/groups/1', 'login'],
        'POST /groups/{id}/join' => ['/groups/2/join', 'login'],
        'GET /groups/{id}/leave' => ['/groups/1/leave', 'login'],
        'POST /groups/{id}/leave' => ['/groups/1/leave', 'login'],
        'GET /join/{code}' => ['/join/bc7Kq2xRb9Lm', 'invite'],
        'POST /join/{code}' => ['/join/bc7Kq2xRb9Lm', 'login'],
    ];

    /** @return list<array{string, string}> [route, example URL] for routes of this method and kind */
    private static function routes(string $method, string ...$kinds): array
    {
        $cases = [];
        foreach (self::ROUTES as $route => [$url, $kind]) {
            if (str_starts_with($route, "$method ") && in_array($kind, $kinds, true)) {
                $cases[$route] = [$route, $url];
            }
        }

        return $cases;
    }

    public static function loginPages(): array
    {
        return self::routes('GET', 'login');
    }

    public static function loginPosts(): array
    {
        return self::routes('POST', 'login');
    }

    public static function allPosts(): array
    {
        return self::routes('POST', 'login', 'guest', 'any');
    }

    public function testEveryRouteOfTheAppHasALineInThisTest(): void
    {
        $router = new Router();
        (require __DIR__ . '/../../src/routes.php')($router);

        $registered = $router->routes();
        sort($registered);
        $tested = array_keys(self::ROUTES);
        sort($tested);

        $this->assertSame($registered, $tested, 'Add the new route to ROUTES in this test.');
    }

    // --- logged out ---

    #[DataProvider('loginPages')]
    public function testPagesThatNeedLoginSendVisitorsToTheLogInPage(string $route, string $url): void
    {
        $response = $this->guest()->get($url);

        $this->assertSame(303, $response->status, $route);
        $this->assertSame('/login', $response->location(), $route);
    }

    #[DataProvider('loginPosts')]
    public function testActionsThatNeedLoginSendVisitorsToTheLogInPageAndChangeNothing(string $route, string $url): void
    {
        $before = $this->fingerprint();

        // with a valid token, so it is the log-in check that stops it (not the CSRF check)
        $response = $this->guest()->post($url, ['stars' => '5', 'name' => 'Test group', 'type' => 'public']);

        $this->assertSame(303, $response->status, $route);
        $this->assertSame('/login', $response->location(), $route);
        $this->assertSame($before, $this->fingerprint(), "$route changed data");
    }

    public function testPublicAndGuestPagesOpenWithoutLogIn(): void
    {
        foreach (['/', '/health', '/register', '/login'] as $url) {
            $this->assertSame(200, $this->guest()->get($url)->status, $url);
        }
    }

    public function testTheFakeDistillPageDoesNotExistWithoutTheFakeClient(): void
    {
        foreach (self::routes('GET', 'dev') + self::routes('POST', 'dev') as [$route, $url]) {
            $response = str_starts_with($route, 'GET ') ? $this->guest()->get($url) : $this->guest()->post($url, ['action' => 'send']);
            $this->assertSame(404, $response->status, $route);
        }
    }

    public function testAValidInviteLinkAsksToLogInFirstAndAnInvalidOneIsNotFound(): void
    {
        $valid = $this->guest()->get('/join/bc7Kq2xRb9Lm');
        $this->assertSame(303, $valid->status);
        $this->assertSame('/login', $valid->location());

        $this->assertSame(404, $this->guest()->get('/join/zzzzzzzzzzzz')->status);
    }

    public function testLogOutEndsTheSession(): void
    {
        $client = $this->as('fernanda@example.com');
        $this->assertSame(200, $client->get('/dashboard')->status);

        $this->assertSame('/', $client->post('/logout')->location());

        // the same browser (same cookie) is now logged out
        $this->assertSame('/login', $client->get('/dashboard')->location());
    }

    // --- CSRF ---

    #[DataProvider('allPosts')]
    public function testEveryPostWithoutAToken(string $route, string $url): void
    {
        $this->assertRefusedWithoutValidToken($route, $url, null);
    }

    #[DataProvider('allPosts')]
    public function testEveryPostWithAWrongToken(string $route, string $url): void
    {
        $this->assertRefusedWithoutValidToken($route, $url, str_repeat('a', 64));
    }

    public function testAValidTokenIsAccepted(): void
    {
        // proves that the 419s above come from the token, not from something else
        $response = $this->as('marta@example.com')->post('/groups/2/join');

        $this->assertSame(303, $response->status);
        $this->assertSame('/groups/2', $response->location());
    }

    private function assertRefusedWithoutValidToken(string $route, string $url, ?string $token): void
    {
        // log-in and register are for logged-out users; everything else is tried by a logged-in user
        $client = in_array($url, ['/login', '/register'], true) ? $this->guest() : $this->as('ines@example.com');
        $fields = [
            'email' => 'fernanda@example.com', 'password' => 'ondevai', 'name' => 'Test', 'type' => 'public',
            'stars' => '5', 'store' => '1', 'amount' => '12,30', 'card_scanned' => 'yes',
        ];
        if ($token !== null) {
            $fields['_csrf'] = $token;
        }
        $before = $this->fingerprint();

        $response = $client->post($url, $fields, withToken: false);

        $this->assertSame(419, $response->status, $route);
        $this->assertStringContainsString('This form has expired', $response->body, $route);
        $this->assertSame($before, $this->fingerprint(), "$route changed data");
    }
}
