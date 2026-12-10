<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Core\Router;
use PHPUnit\Framework\TestCase;

final class RouterTest extends TestCase
{
    private Router $router;

    /** @var list<string> which handlers ran, in order */
    private array $calls = [];

    protected function setUp(): void
    {
        $this->router = new Router();
        $this->router->get('/', function (): void { $this->calls[] = 'home'; });
        $this->router->get('/health', function (): void { $this->calls[] = 'health'; });
        $this->router->post('/health', function (): void { $this->calls[] = 'health-post'; });
        $this->router->get('/only-get', function (): void { $this->calls[] = 'only-get'; });
    }

    public function testRunsTheMatchingGetHandler(): void
    {
        $this->assertSame(200, $this->router->dispatch('GET', '/health'));
        $this->assertSame(['health'], $this->calls);
    }

    public function testChoosesTheHandlerByMethod(): void
    {
        $this->assertSame(200, $this->router->dispatch('POST', '/health'));
        $this->assertSame(['health-post'], $this->calls);
    }

    public function testRootPath(): void
    {
        $this->assertSame(200, $this->router->dispatch('GET', '/'));
        $this->assertSame(['home'], $this->calls);
    }

    public function testUnknownPathReturns404AndRunsNothing(): void
    {
        $this->assertSame(404, $this->router->dispatch('GET', '/does-not-exist'));
        $this->assertSame([], $this->calls);
    }

    public function testWrongMethodReturns405AndRunsNothing(): void
    {
        $this->assertSame(405, $this->router->dispatch('POST', '/only-get'));
        $this->assertSame([], $this->calls);
        $this->assertSame(['GET'], $this->router->allowedMethods('/only-get'));
    }

    public function testIgnoresQueryStringAndTrailingSlash(): void
    {
        $this->assertSame(200, $this->router->dispatch('GET', '/health/?debug=1'));
        $this->assertSame(['health'], $this->calls);
    }

    public function testMethodIsCaseInsensitive(): void
    {
        $this->assertSame(200, $this->router->dispatch('get', '/health'));
        $this->assertSame(['health'], $this->calls);
    }

    public function testHeadIsAnsweredByTheGetHandler(): void
    {
        $this->assertSame(200, $this->router->dispatch('HEAD', '/only-get'));
        $this->assertSame(['only-get'], $this->calls);
    }

    public function testPathMatchIsExactNotPrefix(): void
    {
        $this->assertSame(404, $this->router->dispatch('GET', '/health/extra'));
        $this->assertSame([], $this->calls);
    }

    // --- paths with {id} ---

    private function addRequestRoutes(): void
    {
        $this->router->get('/requests/new', function (): void { $this->calls[] = 'new'; });
        $this->router->get('/requests/{id}', function (string $id): void { $this->calls[] = "show $id"; });
        $this->router->post('/requests/{id}/cancel', function (string $id): void { $this->calls[] = "cancel $id"; });
    }

    public function testPathParameterIsPassedToTheHandler(): void
    {
        $this->addRequestRoutes();

        $this->assertSame(200, $this->router->dispatch('GET', '/requests/42'));
        $this->assertSame(['show 42'], $this->calls);
    }

    public function testParameterInTheMiddleOfAPath(): void
    {
        $this->addRequestRoutes();

        $this->assertSame(200, $this->router->dispatch('POST', '/requests/7/cancel'));
        $this->assertSame(['cancel 7'], $this->calls);
    }

    public function testExactPathWinsOverAPattern(): void
    {
        $this->addRequestRoutes();

        $this->assertSame(200, $this->router->dispatch('GET', '/requests/new'));
        $this->assertSame(['new'], $this->calls);
    }

    public function testParameterOnlyMatchesDigits(): void
    {
        $this->addRequestRoutes();

        $this->assertSame(404, $this->router->dispatch('GET', '/requests/abc'));
        $this->assertSame(404, $this->router->dispatch('GET', '/requests/1;DROP'));
        $this->assertSame([], $this->calls);
    }

    public function testWrongMethodOnAPatternReturns405(): void
    {
        $this->addRequestRoutes();

        $this->assertSame(405, $this->router->dispatch('GET', '/requests/7/cancel'));
        $this->assertSame(['POST'], $this->router->allowedMethods('/requests/7/cancel'));
        $this->assertSame([], $this->calls);
    }

    // --- paths with {code} (invite links) ---

    public function testCodeParameterMatchesLettersAndDigits(): void
    {
        $this->router->get('/join/{code}', function (string $code): void { $this->calls[] = "join $code"; });

        $this->assertSame(200, $this->router->dispatch('GET', '/join/bc7Kq2xRb9Lm'));
        $this->assertSame(['join bc7Kq2xRb9Lm'], $this->calls);
    }

    public function testCodeParameterRefusesOtherCharacters(): void
    {
        $this->router->get('/join/{code}', function (string $code): void { $this->calls[] = "join $code"; });

        $this->assertSame(404, $this->router->dispatch('GET', '/join/abc-def'));
        $this->assertSame(404, $this->router->dispatch('GET', '/join/abc%27OR'));
        $this->assertSame(404, $this->router->dispatch('GET', '/join/'));
        $this->assertSame([], $this->calls);
    }

    public function testIdStillOnlyMatchesDigitsNextToACodeRoute(): void
    {
        $this->router->get('/join/{code}', function (string $code): void { $this->calls[] = "join $code"; });
        $this->addRequestRoutes();

        $this->assertSame(404, $this->router->dispatch('GET', '/requests/abc'));
        $this->assertSame([], $this->calls);
    }

    public function testDeleteWithAConnectionIdPart(): void
    {
        $this->router->delete('/api/v1/connections/{connectionId}', function (string $id): void { $this->calls[] = "delete $id"; });

        $this->assertSame(200, $this->router->dispatch('DELETE', '/api/v1/connections/con_4e8a9c21'));
        $this->assertSame(405, $this->router->dispatch('GET', '/api/v1/connections/con_4e8a9c21'));
        $this->assertSame(404, $this->router->dispatch('DELETE', '/api/v1/connections/con/4e8a'));
        $this->assertSame(['delete con_4e8a9c21'], $this->calls);
    }

    public function testPutWithACodePart(): void
    {
        $this->router->put('/api/v1/requests/{code}/receipt-match', function (string $code): void { $this->calls[] = "put $code"; });

        $this->assertSame(200, $this->router->dispatch('PUT', '/api/v1/requests/JNA2P7EF/receipt-match'));
        $this->assertSame(405, $this->router->dispatch('POST', '/api/v1/requests/JNA2P7EF/receipt-match'));
        $this->assertSame(['PUT'], $this->router->allowedMethods('/api/v1/requests/JNA2P7EF/receipt-match'));
        $this->assertSame(['put JNA2P7EF'], $this->calls);
    }

    public function testListsEveryRouteWithItsMethod(): void
    {
        $this->addRequestRoutes();

        $this->assertSame(
            ['GET /', 'GET /health', 'POST /health', 'GET /only-get', 'GET /requests/new', 'GET /requests/{id}', 'POST /requests/{id}/cancel'],
            $this->router->routes()
        );
    }
}
