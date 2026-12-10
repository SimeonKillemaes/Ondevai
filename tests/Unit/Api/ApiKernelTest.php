<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit\Api;

use OndeVai\Api\ActingUser;
use OndeVai\Api\ApiCallLog;
use OndeVai\Api\ApiFormat;
use OndeVai\Api\ApiKernel;
use OndeVai\Api\ApiRequest;
use OndeVai\Api\ApiResponse;
use OndeVai\Api\PartnerAuth;
use PDOException;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The general errors of contract section 1 without a web server or database:
 * an unexpected exception is a neutral 500 internal_error (503 only when the database is down),
 * and the details go to the PHP error log, never into the answer.
 */
final class ApiKernelTest extends TestCase
{
    private const KEY = 'unit-test-key';
    private const LEAK = 'SQLSTATE[08006] host=secret-db.example password=hunter2 in C:\\app\\src\\Secret.php';

    private string $errorLog;
    private string|false $previousErrorLog;

    protected function setUp(): void
    {
        // error_log() writes to this temporary file during the test, not to the console
        $this->errorLog = (string) tempnam(sys_get_temp_dir(), 'apilog');
        $this->previousErrorLog = ini_set('error_log', $this->errorLog);
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->previousErrorLog);
        @unlink($this->errorLog);
    }

    public function testAnUnexpectedExceptionIsA500WithoutAnyDetail(): void
    {
        $response = $this->call(fn () => throw new RuntimeException(self::LEAK), databaseIsReachable: true);

        $this->assertSame(500, $response->status);
        $this->assertSame(
            ['error' => ['code' => 'internal_error', 'message' => 'Something went wrong on our side. Please try again.']],
            $response->data
        );
        foreach (['SQLSTATE', 'secret-db', 'hunter2', 'Secret.php', 'RuntimeException', 'ApiKernelTest'] as $detail) {
            $this->assertStringNotContainsString($detail, $response->body());
        }

        // the log gets the type and the place, but not the message (it may hold connection details)
        $log = (string) file_get_contents($this->errorLog);
        $this->assertStringContainsString('RuntimeException', $log);
        $this->assertStringContainsString('ApiKernelTest.php', $log);
        $this->assertStringNotContainsString('hunter2', $log);
    }

    public function testADatabaseErrorWhileTheDatabaseIsDownIs503(): void
    {
        $response = $this->call(fn () => throw new PDOException(self::LEAK), databaseIsReachable: false);

        $this->assertSame(503, $response->status);
        $this->assertSame('unavailable', $response->data['error']['code']);
        $this->assertStringNotContainsString('hunter2', $response->body());
    }

    public function testADatabaseErrorWhileTheDatabaseIsUpIs500(): void
    {
        $response = $this->call(fn () => throw new PDOException(self::LEAK), databaseIsReachable: true);

        $this->assertSame(500, $response->status);
        $this->assertSame('internal_error', $response->data['error']['code']);
    }

    public function testTimestampsAreUtcWithOffsetAndWholeSeconds(): void
    {
        $this->assertSame('2026-12-12T17:05:00+00:00', ApiFormat::timestamp('2026-12-12 17:05:00.734512+00'));
        $this->assertSame('2026-07-01T09:30:00+00:00', ApiFormat::timestamp('2026-07-01 10:30:00+01'));
    }

    private function call(\Closure $handler, bool $databaseIsReachable): ApiResponse
    {
        $kernel = new ApiKernel(
            new PartnerAuth(self::KEY),
            fn (?string $header): ActingUser => ActingUser::none(),
            new ApiCallLog(fn () => throw new RuntimeException('no call log in unit tests')),
            fn (): bool => $databaseIsReachable,
        );
        $kernel->get('/api/v1/boom', fn (ApiRequest $request) => $handler());

        return $kernel->handle('GET', '/api/v1/boom', ['authorization' => 'Bearer ' . self::KEY], fn () => '');
    }
}
