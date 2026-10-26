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
}
