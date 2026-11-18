<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Core\Request;
use PHPUnit\Framework\TestCase;

/**
 * Request::baseUrl() behind Render's proxy: the visitor uses HTTPS, Apache only sees HTTP,
 * and the proxy tells the app in the X-Forwarded-Proto header. Used for the full invite link.
 */
final class RequestBaseUrlTest extends TestCase
{
    private array $server;

    protected function setUp(): void
    {
        $this->server = $_SERVER;
        unset($_SERVER['HTTPS'], $_SERVER['HTTP_X_FORWARDED_PROTO']);
        $_SERVER['HTTP_HOST'] = 'ondevai.onrender.com';
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->server;
    }

    public function testBehindRendersProxyTheLinkUsesHttps(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';

        $this->assertSame('https://ondevai.onrender.com', Request::baseUrl());
    }

    public function testDirectHttpsAlsoGivesHttps(): void
    {
        $_SERVER['HTTPS'] = 'on';

        $this->assertSame('https://ondevai.onrender.com', Request::baseUrl());
    }

    public function testPlainHttpStaysHttp(): void
    {
        $_SERVER['HTTP_HOST'] = 'localhost:8000';

        $this->assertSame('http://localhost:8000', Request::baseUrl());
    }

    public function testOtherForwardedValuesAreNotTrustedAsHttps(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'http';

        $this->assertSame('http://ondevai.onrender.com', Request::baseUrl());
    }
}
