<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit\Api;

use OndeVai\Api\ApiError;
use OndeVai\Api\ApiResponse;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Every error code of the contract can be produced in exactly the shape of the example files
 * docs/contract-examples/error-*.json, with the status listed in docs/contract-examples/README.md.
 */
final class ApiErrorContractTest extends TestCase
{
    private const EXAMPLES = __DIR__ . '/../../../docs/contract-examples';

    /** @return array<string, array{string}> */
    public static function errorFiles(): array
    {
        $files = [];
        foreach (glob(self::EXAMPLES . '/error-*.json') ?: [] as $path) {
            $files[basename($path)] = [$path];
        }

        return $files;
    }

    #[DataProvider('errorFiles')]
    public function testTheErrorHelperProducesExactlyTheExampleFile(string $path): void
    {
        $example = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        $error = ApiError::tryFrom($example['error']['code'] ?? '');
        $this->assertNotNull($error, basename($path) . ': this code is missing in ApiError');

        $response = ApiResponse::error($error);

        $this->assertSame($example, $response->data);
        $this->assertSame($example, json_decode($response->body(), true, 512, JSON_THROW_ON_ERROR));
        $this->assertSame(self::statusesFromReadme()[basename($path)], $response->status, basename($path) . ': wrong HTTP status');
    }

    public function testEveryCodeInApiErrorHasAnExampleFile(): void
    {
        $files = array_keys(self::errorFiles());
        $this->assertNotEmpty($files);

        foreach (ApiError::cases() as $error) {
            $this->assertContains("error-{$error->value}.json", $files, "No example file for {$error->value}");
        }
        $this->assertCount(count(ApiError::cases()), $files);
    }

    /** @return array<string, int> file name => status, from the table "| `error-….json` | 400 | … |" */
    private static function statusesFromReadme(): array
    {
        preg_match_all('/^\| `(error-[a-z_]+\.json)` \| (\d{3}) \|/m', (string) file_get_contents(self::EXAMPLES . '/README.md'), $matches, PREG_SET_ORDER);

        $statuses = [];
        foreach ($matches as [, $file, $status]) {
            $statuses[$file] = (int) $status;
        }

        return $statuses;
    }
}
