<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use InvalidArgumentException;
use OndeVai\Core\Database;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class DatabaseUrlTest extends TestCase
{
    public function testParsesNeonStyleUrl(): void
    {
        $config = Database::parseUrl(
            'postgresql://ondevai_owner:s3cr%40t@ep-cool-name-123.eu-central-1.aws.neon.tech/ondevai?sslmode=require'
        );

        $this->assertSame(
            'pgsql:host=ep-cool-name-123.eu-central-1.aws.neon.tech;port=5432;dbname=ondevai;sslmode=require',
            $config['dsn']
        );
        $this->assertSame('ondevai_owner', $config['user']);
        $this->assertSame('s3cr@t', $config['password'], 'URL-encoded password must be decoded');
    }

    public function testRequiresSslWhenUrlDoesNotSayOtherwise(): void
    {
        $config = Database::parseUrl('postgres://user:pw@localhost:5433/app');

        $this->assertSame('pgsql:host=localhost;port=5433;dbname=app;sslmode=require', $config['dsn']);
    }

    public function testKeepsSslModeFromUrl(): void
    {
        $config = Database::parseUrl('postgres://user:pw@localhost/app?sslmode=disable');

        $this->assertStringEndsWith('sslmode=disable', $config['dsn']);
    }

    #[DataProvider('invalidUrls')]
    public function testRejectsInvalidUrl(string $url): void
    {
        $this->expectException(InvalidArgumentException::class);

        Database::parseUrl($url);
    }

    /** @return array<string, array{string}> */
    public static function invalidUrls(): array
    {
        return [
            'empty' => [''],
            'wrong scheme' => ['mysql://user:pw@host/db'],
            'no host' => ['postgresql:///db'],
            'no user' => ['postgresql://host/db'],
            'no database name' => ['postgresql://user:pw@host/'],
            'not a url' => ['just some text'],
        ];
    }
}
