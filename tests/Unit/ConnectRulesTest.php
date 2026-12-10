<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\ConnectRules;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class ConnectRulesTest extends TestCase
{
    private const ORIGIN = 'https://distill-ma7f.vercel.app';
    private const CALLBACK = 'https://distill-ma7f.vercel.app/connect/ondevai/callback';

    public function testDistillsCallbackWithAGoodStateIsValid(): void
    {
        $this->assertTrue(ConnectRules::isValid('s7Kq2xRb9Lm4', self::CALLBACK, self::ORIGIN));
        $this->assertTrue(ConnectRules::isValid('s7Kq2xRb9Lm4', self::CALLBACK, self::ORIGIN . '/'), 'origin with a trailing slash');
    }

    /** @return array<string, array{string}> */
    public static function refusedReturnUrls(): array
    {
        return [
            'another site' => ['https://evil.example.com/callback'],
            'lookalike host' => ['https://distill-ma7f.vercel.app.evil.com/callback'],
            'origin without a path' => ['https://distill-ma7f.vercel.app'],
            'http instead of https' => ['http://distill-ma7f.vercel.app/callback'],
            'protocol-relative' => ['//distill-ma7f.vercel.app/callback'],
            'a path on OndeVai' => ['/dashboard'],
            'backslash trick' => ['https://distill-ma7f.vercel.app\\@evil.com/'],
            'line break (header injection)' => ["https://distill-ma7f.vercel.app/cb\r\nSet-Cookie: x=1"],
            'space' => ['https://distill-ma7f.vercel.app/call back'],
            'empty' => [''],
            'too long' => ['https://distill-ma7f.vercel.app/' . str_repeat('a', 2000)],
        ];
    }

    #[DataProvider('refusedReturnUrls')]
    public function testAReturnUrlThatIsNotDistillsIsRefused(string $returnUrl): void
    {
        $this->assertFalse(ConnectRules::isValid('s7Kq2xRb9Lm4', $returnUrl, self::ORIGIN));
    }

    /** @return array<string, array{string}> */
    public static function refusedStates(): array
    {
        return [
            'missing' => [''],
            'too short' => ['abc1234'],
            'too long' => [str_repeat('a', 257)],
            'with a space' => ['abcd 1234'],
            'with a line break' => ["abcd1234\n"],
        ];
    }

    #[DataProvider('refusedStates')]
    public function testAMissingOrStrangeStateIsRefused(string $state): void
    {
        $this->assertFalse(ConnectRules::isValid($state, self::CALLBACK, self::ORIGIN));
    }

    public function testTheRedirectCarriesCodeAndTheSameStateUrlEncoded(): void
    {
        $state = 'a+b/c=d&e?f%g';
        $url = ConnectRules::redirectUrl(self::CALLBACK, ['code' => 'k7Qp2xVb9LmA', 'state' => $state]);

        $this->assertSame(self::CALLBACK . '?code=k7Qp2xVb9LmA&state=a%2Bb%2Fc%3Dd%26e%3Ff%25g', $url);

        parse_str((string) parse_url($url, PHP_URL_QUERY), $query);
        $this->assertSame($state, $query['state'], 'state comes back unchanged after decoding');
    }

    public function testCancelAndAReturnUrlThatAlreadyHasAQueryOrFragment(): void
    {
        $this->assertSame(
            self::CALLBACK . '?error=cancelled&state=s7Kq2xRb9Lm4',
            ConnectRules::redirectUrl(self::CALLBACK, ['error' => 'cancelled', 'state' => 's7Kq2xRb9Lm4'])
        );
        $this->assertSame(
            self::CALLBACK . '?lang=pt&error=cancelled&state=s7Kq2xRb9Lm4#top',
            ConnectRules::redirectUrl(self::CALLBACK . '?lang=pt#top', ['error' => 'cancelled', 'state' => 's7Kq2xRb9Lm4'])
        );
    }
}
