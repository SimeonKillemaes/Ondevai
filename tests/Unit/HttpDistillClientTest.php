<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use Closure;
use OndeVai\Api\ApiCallLog;
use OndeVai\Services\DistillException;
use OndeVai\Services\HttpDistillClient;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The real Distill client without a network: the transport is a closure that records the call and
 * answers with the contract's example files. (The API call log is checked in the integration tests.)
 */
final class HttpDistillClientTest extends TestCase
{
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';
    private const KEY = 'test-partner-key-not-real';

    /** @var list<array{method: string, url: string, headers: list<string>, body: ?string, timeout: int}> */
    private array $calls = [];
    private string|false $errorLog = false;

    protected function setUp(): void
    {
        // the log has no database here and says so in the PHP error log: keep the test output clean
        $this->errorLog = ini_set('error_log', PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null');
    }

    protected function tearDown(): void
    {
        ini_set('error_log', (string) $this->errorLog);
    }

    public function testAGuestSessionIsAPostWithTheKeyTheHelperAndA30SecondTimeout(): void
    {
        $client = $this->client(201, $this->file('guest-session-response.json'));
        $request = json_decode($this->file('guest-session-request.json'), true);

        $session = $client->createGuestSession('rui@example.com', $request['returnUrl'], $request['requests']);

        $this->assertSame(json_decode($this->file('guest-session-response.json'), true), $session);
        $call = $this->calls[0];
        $this->assertSame(['POST', 'https://distill.test/api/v1/guest-sessions', 30], [$call['method'], $call['url'], $call['timeout']]);
        $this->assertContains('Authorization: Bearer ' . self::KEY, $call['headers']);
        $this->assertContains('X-Acting-User: rui@example.com', $call['headers']);
        $this->assertContains('Content-Type: application/json', $call['headers']);
        $this->assertSame($request, json_decode((string) $call['body'], true), 'the body is exactly returnUrl and requests');
    }

    public function testALookupIsAGetWithTheGivenTimeoutAndReadsBothExampleAnswers(): void
    {
        foreach (['request-lines-none.json', 'request-lines-sent.json'] as $file) {
            $this->calls = [];
            $answer = $this->client(200, $this->file($file))->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5);

            $this->assertSame(json_decode($this->file($file), true), $answer, $file);
            $this->assertSame(['GET', 'https://distill.test/api/v1/requests/FRN8D3LV/lines', 5, null], [
                $this->calls[0]['method'], $this->calls[0]['url'], $this->calls[0]['timeout'], $this->calls[0]['body'],
            ]);
            $this->assertContains('X-Acting-User: rui@example.com', $this->calls[0]['headers']);
        }
    }

    public function testEveryContractErrorIsThrownWithItsCodeAndStatus(): void
    {
        $cases = ['reading_limit_reached' => 429, 'partner_limit_reached' => 429, 'unavailable' => 503, 'invalid_body' => 400, 'invalid_key' => 401, 'not_the_helper' => 403];
        foreach ($cases as $code => $status) {
            $exception = $this->failure(fn () => $this->client($status, $this->file("error-$code.json"))->createGuestSession('rui@example.com', 'https://x/deliveries/1', []));

            $this->assertSame([$code, $status], [$exception->errorCode, $exception->status], $code);
        }
    }

    public function testNoAnswerOrAServerPageWithoutAnErrorBodyCountsAsUnavailable(): void
    {
        $noAnswer = $this->failure(fn () => (new HttpDistillClient('https://distill.test/api/v1', self::KEY, self::log(), fn () => null))
            ->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5));
        $this->assertSame([DistillException::UNAVAILABLE, 0], [$noAnswer->errorCode, $noAnswer->status]);

        $htmlPage = $this->failure(fn () => $this->client(502, '<html>Bad gateway</html>')->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5));
        $this->assertSame([DistillException::UNAVAILABLE, 502], [$htmlPage->errorCode, $htmlPage->status]);
    }

    public function testAnAnswerThatIsNotInTheContractsShapeIsABadResponse(): void
    {
        $cases = [
            [201, '{"sessionId":"gs_1"}', 'session'],                                      // fields missing
            [201, 'not json', 'session'],
            [200, '{"code":"FRN8D3LV","status":"done"}', 'lines'],                       // unknown status
            [200, '{"code":"FRN8D3LV","status":"sent","sessionId":null,"sentAt":null}', 'lines'],   // sent without match
            [404, '{"oops":true}', 'lines'],                                              // 4xx without an error code
        ];
        foreach ($cases as [$status, $body, $call]) {
            $client = $this->client($status, $body);
            $exception = $this->failure(fn () => $call === 'session'
                ? $client->createGuestSession('rui@example.com', 'https://x/deliveries/1', [])
                : $client->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5));

            $this->assertSame(DistillException::BAD_RESPONSE, $exception->errorCode, $body);
        }
    }

    public function testTheKeyIsNeverPartOfAnExceptionMessage(): void
    {
        $exception = $this->failure(fn () => $this->client(401, $this->file('error-invalid_key.json'))->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5));

        $this->assertStringNotContainsString(self::KEY, $exception->getMessage());
    }

    private function client(int $status, string $body): HttpDistillClient
    {
        $transport = function (string $method, string $url, array $headers, ?string $sent, int $timeout) use ($status, $body): array {
            $this->calls[] = ['method' => $method, 'url' => $url, 'headers' => $headers, 'body' => $sent, 'timeout' => $timeout];

            return ['status' => $status, 'body' => $body];
        };

        return new HttpDistillClient('https://distill.test/api/v1/', self::KEY, self::log(), $transport);
    }

    private static function log(): ApiCallLog
    {
        // In unit tests there is no database: the log swallows the failure, the client goes on
        return new ApiCallLog(fn () => throw new RuntimeException('no call log in unit tests'));
    }

    private function failure(Closure $call): DistillException
    {
        try {
            $call();
        } catch (DistillException $exception) {
            return $exception;
        }
        $this->fail('Expected a DistillException.');
    }

    private function file(string $name): string
    {
        return (string) file_get_contents(self::EXAMPLES . '/' . $name);
    }
}
