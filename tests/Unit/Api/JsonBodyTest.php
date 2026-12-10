<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit\Api;

use OndeVai\Api\ApiError;
use OndeVai\Api\ApiException;
use OndeVai\Api\JsonBody;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class JsonBodyTest extends TestCase
{
    public function testAJsonObjectIsParsed(): void
    {
        $body = JsonBody::parse('{"code": "k7Qp2xVb9LmA", "café": "ç"}', 'application/json; charset=utf-8');

        $this->assertSame(['code' => 'k7Qp2xVb9LmA', 'café' => 'ç'], $body);
    }

    /** @return array<string, array{string, ?string}> */
    public static function refusedBodies(): array
    {
        return [
            'invalid JSON' => ['{"code": ', 'application/json'],
            'empty body' => ['', 'application/json'],
            'a list, not an object' => ['[1, 2]', 'application/json'],
            'a string, not an object' => ['"code"', 'application/json'],
            'wrong content type' => ['{"code": "x"}', 'text/plain'],
            'form content type' => ['{"code": "x"}', 'application/x-www-form-urlencoded'],
            'no content type' => ['{"code": "x"}', null],
        ];
    }

    #[DataProvider('refusedBodies')]
    public function testBodiesThatAreNotAJsonObjectAreInvalidBody(string $raw, ?string $contentType): void
    {
        $this->assertInvalidBody(fn () => JsonBody::parse($raw, $contentType));
    }

    public function testABodyThatIsTooLargeIsInvalidBody(): void
    {
        $raw = '{"name": "' . str_repeat('a', 100) . '"}';

        $this->assertInvalidBody(fn () => JsonBody::parse($raw, 'application/json', maxBytes: 50));
        $this->assertSame(100, strlen(JsonBody::parse($raw, 'application/json', maxBytes: 200)['name']));
    }

    private function assertInvalidBody(callable $parse): void
    {
        try {
            $parse();
            $this->fail('Expected invalid_body.');
        } catch (ApiException $exception) {
            $this->assertSame(ApiError::InvalidBody, $exception->error);
        }
    }
}
