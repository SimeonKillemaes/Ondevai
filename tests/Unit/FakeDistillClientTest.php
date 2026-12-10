<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\DistillException;
use OndeVai\Services\FakeDistillClient;
use PHPUnit\Framework\TestCase;

/** The pretend Distill used by the automated tests: answers like the contract's examples, errors on demand. */
final class FakeDistillClientTest extends TestCase
{
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples';

    private string $directory;

    protected function setUp(): void
    {
        $this->directory = sys_get_temp_dir() . '/ondevai-fake-test-' . bin2hex(random_bytes(4));
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $file) {
            unlink($file);
        }
        @rmdir($this->directory);
    }

    public function testAGuestSessionHasTheExampleShapeAndLinksToTheFakePage(): void
    {
        $session = $this->client()->createGuestSession('rui@example.com', 'http://localhost:8000/deliveries/8', []);
        $example = json_decode((string) file_get_contents(self::EXAMPLES . '/guest-session-response.json'), true);

        $this->assertSame(array_keys($example), array_keys($session));
        $this->assertSame(array_map('gettype', $example), array_map('gettype', $session));
        $this->assertStringStartsWith('http://localhost:8000/dev/fake-distill/guest/gs_fake_', $session['url']);
        $this->assertStringEndsWith($session['sessionId'], $session['url']);
        $this->assertGreaterThan(time(), strtotime($session['linkExpiresAt']));
    }

    public function testEachContractErrorCanBeChosenAndGetsItsStatus(): void
    {
        foreach (['reading_limit_reached' => 429, 'partner_limit_reached' => 429, 'unavailable' => 503, 'invalid_key' => 401] as $code => $status) {
            $this->scenario(['guestSession' => $code, 'lines' => ['FRN8D3LV' => $code]]);

            foreach (['session', 'lines'] as $call) {
                try {
                    $call === 'session'
                        ? $this->client()->createGuestSession('rui@example.com', 'http://localhost:8000/deliveries/8', [])
                        : $this->client()->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5);
                    $this->fail("$code: no exception for $call");
                } catch (DistillException $exception) {
                    $this->assertSame([$code, $status], [$exception->errorCode, $exception->status], "$code $call");
                }
            }
        }
    }

    public function testLookupsAnswerNoneByDefaultAndTheChosenStatusOtherwise(): void
    {
        $this->assertSame(['code' => 'FRN8D3LV', 'status' => 'none', 'sessionId' => null, 'sentAt' => null], $this->client()->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5));

        $this->scenario(['lines' => ['FRN8D3LV' => 'sent', 'SFA3N6WT' => 'in_progress']]);
        $sent = $this->client()->fetchRequestLines('rui@example.com', 'FRN8D3LV', 5);
        $example = json_decode((string) file_get_contents(self::EXAMPLES . '/request-lines-sent.json'), true);
        $this->assertSame($example, $sent);
        $this->assertSame('in_progress', $this->client()->fetchRequestLines('rui@example.com', 'SFA3N6WT', 5)['status']);
    }

    public function testEveryCallIsWrittenDownWithTheActingUser(): void
    {
        $this->client()->createGuestSession('rui@example.com', 'http://localhost:8000/deliveries/8', [['code' => 'FRN8D3LV']]);
        $this->client()->fetchRequestLines('rui@example.com', 'FRN8D3LV', 30);

        $calls = array_map(fn (string $line): array => json_decode($line, true), file($this->directory . '/calls.jsonl', FILE_IGNORE_NEW_LINES));
        $this->assertSame(['createGuestSession', 'fetchRequestLines'], array_column($calls, 'call'));
        $this->assertSame(['rui@example.com', 'rui@example.com'], array_column($calls, 'actingUser'));
        $this->assertSame('http://localhost:8000/deliveries/8', $calls[0]['body']['returnUrl']);
        $this->assertSame(30, $calls[1]['timeout']);
    }

    public function testARelativeFolderNeverEndsUpInsidePublic(): void
    {
        $project = dirname(__DIR__, 2);

        $this->assertSame($project . DIRECTORY_SEPARATOR . 'test-results/fake', FakeDistillClient::defaultDirectory('test-results/fake'));
        $this->assertSame('C:\\temp\\fake', FakeDistillClient::defaultDirectory('C:\\temp\\fake'));
        $this->assertSame('/tmp/fake', FakeDistillClient::defaultDirectory('/tmp/fake'));
        $this->assertStringStartsWith(sys_get_temp_dir(), FakeDistillClient::defaultDirectory(''));
    }

    private function client(): FakeDistillClient
    {
        return new FakeDistillClient($this->directory, 'http://localhost:8000');
    }

    /** @param array<string, mixed> $scenario */
    private function scenario(array $scenario): void
    {
        @mkdir($this->directory, 0777, true);
        file_put_contents($this->directory . '/scenario.json', json_encode($scenario));
    }
}
