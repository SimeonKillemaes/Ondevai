<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use OndeVai\Services\ReceiptMatchValidator;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/** Contract 3.2, 400 invalid_body: the body checks without a database. */
final class ReceiptMatchValidatorTest extends TestCase
{
    private const EXAMPLES = __DIR__ . '/../../docs/contract-examples/';

    /** @return array<string, array{string}> */
    public static function exampleFiles(): array
    {
        return [
            'member' => ['receipt-match-member.json'],
            'guest' => ['receipt-match-guest.json'],
            'two lines' => ['receipt-match-two-lines.json'],
            'weighed (kg)' => ['receipt-match-weighed.json'],
        ];
    }

    #[DataProvider('exampleFiles')]
    public function testEveryContractExampleIsValid(string $file): void
    {
        $this->assertNull(ReceiptMatchValidator::error(self::example($file)));
    }

    public function testNullStoreDateAndTimeAreValidHere(): void
    {
        $body = self::example('receipt-match-member.json');
        $body['storeNameAsPrinted'] = $body['purchaseDate'] = $body['purchaseTime'] = null;

        $this->assertNull(ReceiptMatchValidator::error($body), 'they fail later with a 422');
    }

    public function testUnknownExtraFieldsAreIgnored(): void
    {
        $body = self::example('receipt-match-member.json');
        $body['somethingNew'] = 'ignored';

        $this->assertNull(ReceiptMatchValidator::error($body));
    }

    /** @return array<string, array{callable(array): array}> */
    public static function brokenBodies(): array
    {
        return [
            'receiptReference missing' => [fn (array $b) => self::without($b, 'receiptReference')],
            'sendId empty' => [fn (array $b) => ['sendId' => ' '] + $b],
            'unknown source' => [fn (array $b) => ['source' => 'distill_admin'] + $b],
            'storeNameAsPrinted key missing' => [fn (array $b) => self::without($b, 'storeNameAsPrinted')],
            'only the old storeName of draft 0.4' => [fn (array $b) => ['storeName' => $b['storeNameAsPrinted']] + self::without($b, 'storeNameAsPrinted')],
            'storeNameAsPrinted a number' => [fn (array $b) => ['storeNameAsPrinted' => 7] + $b],
            'storeNameAsPrinted too long' => [fn (array $b) => ['storeNameAsPrinted' => str_repeat('A', 201)] + $b],
            'purchaseDate not a real date' => [fn (array $b) => ['purchaseDate' => '2026-02-30'] + $b],
            'purchaseDate other format' => [fn (array $b) => ['purchaseDate' => '12/12/2026'] + $b],
            'purchaseTime with seconds' => [fn (array $b) => ['purchaseTime' => '18:42:10'] + $b],
            'purchaseTime 24:00' => [fn (array $b) => ['purchaseTime' => '24:00'] + $b],
            'receiptTotalCents negative' => [fn (array $b) => ['receiptTotalCents' => -1] + $b],
            'totalCents as text' => [fn (array $b) => ['totalCents' => '507'] + $b],
            'totalCents as decimal' => [fn (array $b) => ['totalCents' => 507.0] + $b],
            'totalCents not the sum' => [fn (array $b) => ['totalCents' => 506] + $b],
            'items not a list' => [fn (array $b) => ['items' => ['a' => 1]] + $b],
            'unknown outcome' => [fn (array $b) => self::item($b, 0, ['outcome' => 'found'])],
            'itemId as text' => [fn (array $b) => self::item($b, 0, ['itemId' => '101'])],
            'bought without lines' => [fn (array $b) => self::item($b, 0, ['lines' => []])],
            'skipped with a line' => [fn (array $b) => self::item($b, 1, ['lines' => $b['items'][0]['lines']])],
            'unknown unit' => [fn (array $b) => self::line($b, ['unit' => 'litre'])],
            'quantity 0' => [fn (array $b) => self::line($b, ['quantity' => 0])],
            'quantity negative' => [fn (array $b) => self::line($b, ['quantity' => -1.5])],
            'quantity as text' => [fn (array $b) => self::line($b, ['quantity' => '2'])],
            'priceCents negative' => [fn (array $b) => self::line($b, ['priceCents' => -178])],
            'unitPriceCents decimal' => [fn (array $b) => self::line($b, ['unitPriceCents' => 89.5])],
            'line name empty' => [fn (array $b) => self::line($b, ['name' => ''])],
            'line brand key missing' => [fn (array $b) => self::line($b, [], 'brand')],
            'the same lineId twice' => [fn (array $b) => self::item($b, 2, ['lines' => [['lineId' => 'ln_9c217d4e'] + $b['items'][2]['lines'][0]]])],
        ];
    }

    /** @param callable(array): array $break */
    #[DataProvider('brokenBodies')]
    public function testABrokenBodyIsRefused(callable $break): void
    {
        $this->assertNotNull(ReceiptMatchValidator::error($break(self::example('receipt-match-member.json'))));
    }

    public function testAWeighedQuantityMayBeADecimal(): void
    {
        $body = self::example('receipt-match-weighed.json');

        $this->assertIsFloat($body['items'][0]['lines'][0]['quantity']);
        $this->assertNull(ReceiptMatchValidator::error($body));
    }

    // --- helpers ---

    private static function example(string $file): array
    {
        return json_decode((string) file_get_contents(self::EXAMPLES . $file), true, 512, JSON_THROW_ON_ERROR);
    }

    private static function without(array $body, string $field): array
    {
        unset($body[$field]);

        return $body;
    }

    private static function item(array $body, int $index, array $change): array
    {
        $body['items'][$index] = $change + $body['items'][$index];

        return $body;
    }

    /** Changes the first line of the first item (and keeps totalCents the sum when only other fields change). */
    private static function line(array $body, array $change, ?string $remove = null): array
    {
        $body['items'][0]['lines'][0] = $change + $body['items'][0]['lines'][0];
        if ($remove !== null) {
            unset($body['items'][0]['lines'][0][$remove]);
        }

        return $body;
    }
}
