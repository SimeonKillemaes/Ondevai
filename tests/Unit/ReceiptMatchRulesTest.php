<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use DateTimeImmutable;
use OndeVai\Services\ReceiptMatchRules;
use OndeVai\Services\StoreNameMatcher;
use PHPUnit\Framework\TestCase;

/** Contract 3.2: the checks that compare a valid body with the request (no database). */
final class ReceiptMatchRulesTest extends TestCase
{
    // --- items_incomplete ---

    public function testEveryItemExactlyOnce(): void
    {
        $this->assertFalse(ReceiptMatchRules::itemsIncomplete(self::items(3, 1, 2), [1, 2, 3]), 'order does not matter');
        $this->assertTrue(ReceiptMatchRules::itemsIncomplete(self::items(1, 2), [1, 2, 3]), 'one missing');
        $this->assertTrue(ReceiptMatchRules::itemsIncomplete(self::items(1, 2, 2, 3), [1, 2, 3]), 'one twice');
        $this->assertTrue(ReceiptMatchRules::itemsIncomplete(self::items(1, 2, 3, 99), [1, 2, 3]), 'an unknown item');
        $this->assertTrue(ReceiptMatchRules::itemsIncomplete(self::items(1, 2, 99), [1, 2, 3]), 'an unknown item instead of one');
    }

    // --- nothing_bought ---

    public function testNothingBoughtWhenEverythingIsSkippedOrTheTotalIsZero(): void
    {
        $this->assertTrue(ReceiptMatchRules::nothingBought([['outcome' => 'skipped'], ['outcome' => 'skipped']], 0));
        $this->assertTrue(ReceiptMatchRules::nothingBought([['outcome' => 'bought'], ['outcome' => 'skipped']], 0), 'only free lines');
        $this->assertFalse(ReceiptMatchRules::nothingBought([['outcome' => 'skipped'], ['outcome' => 'alternative']], 329));
    }

    // --- brand_rule_broken (contract 0.4) ---

    public function testAlternativeOnlyOnAnOtherBrandOkItemWithABrand(): void
    {
        $listed = [
            1 => ['brand' => 'Delta', 'rule' => 'only_this_brand'],
            2 => ['brand' => null, 'rule' => 'other_brand_ok'],
            3 => ['brand' => 'Continente', 'rule' => 'other_brand_ok'],
        ];

        $this->assertTrue(ReceiptMatchRules::brandRuleBroken([['itemId' => 1, 'outcome' => 'alternative']], $listed), 'only this brand');
        $this->assertTrue(ReceiptMatchRules::brandRuleBroken([['itemId' => 2, 'outcome' => 'alternative']], $listed), 'no brand on the list');
        $this->assertFalse(ReceiptMatchRules::brandRuleBroken([['itemId' => 3, 'outcome' => 'alternative']], $listed), 'branded, other brand ok');
        $this->assertFalse(ReceiptMatchRules::brandRuleBroken([
            ['itemId' => 1, 'outcome' => 'bought'], ['itemId' => 2, 'outcome' => 'bought'], ['itemId' => 3, 'outcome' => 'skipped'],
        ], $listed), 'bought and skipped always fit');
    }

    // --- purchased_before_acceptance: to the minute, in Lisbon time ---

    public function testThePurchaseMayBeInTheSameMinuteAsTheAcceptance(): void
    {
        $accepted = new DateTimeImmutable('2026-12-12T17:05:42+00:00'); // winter: Lisbon = UTC

        $this->assertTrue(self::before('2026-12-12', '17:04', $accepted), 'a minute before');
        $this->assertFalse(self::before('2026-12-12', '17:05', $accepted), 'the same minute (receipts have no seconds)');
        $this->assertFalse(self::before('2026-12-12', '17:06', $accepted), 'after');
    }

    public function testSummerTimeIsLisbonLocalTime(): void
    {
        $accepted = new DateTimeImmutable('2026-07-01T09:30:00+00:00'); // 10:30 on a Lisbon clock

        $this->assertTrue(self::before('2026-07-01', '10:29', $accepted));
        $this->assertFalse(self::before('2026-07-01', '10:30', $accepted));
    }

    public function testAcrossTheChangeFromSummerToWinterTime(): void
    {
        // Sunday 25 October 2026, 02:00 summer time becomes 01:00 winter time in Lisbon.
        // Accepted on Saturday evening in summer time (22:50 Lisbon = 21:50 UTC) ...
        $accepted = new DateTimeImmutable('2026-10-24T21:50:00+00:00');
        // ... bought on Sunday morning in winter time: after acceptance
        $this->assertFalse(self::before('2026-10-25', '09:00', $accepted));
        // a receipt printed at 22:49 on Saturday (summer time) is a minute too early
        $this->assertTrue(self::before('2026-10-24', '22:49', $accepted));

        // Accepted after the change, at 03:10 winter time (= 03:10 UTC): 03:09 is too early, 03:10 is fine
        $afterChange = new DateTimeImmutable('2026-10-25T03:10:30+00:00');
        $this->assertTrue(self::before('2026-10-25', '03:09', $afterChange));
        $this->assertFalse(self::before('2026-10-25', '03:10', $afterChange));
    }

    // --- item prices ---

    public function testItemPriceIsTheSumOfItsLinesAndNullWhenSkipped(): void
    {
        $prices = ReceiptMatchRules::itemPrices([
            ['itemId' => 1, 'outcome' => 'bought', 'lines' => [['priceCents' => 89], ['priceCents' => 89]]],
            ['itemId' => 2, 'outcome' => 'skipped', 'lines' => []],
        ]);

        $this->assertSame([1 => 178, 2 => null], $prices);
    }

    // --- store names ---

    public function testEveryStoreMatchesItsUpperCaseAccentFreeNameWithoutBrackets(): void
    {
        $stores = self::seedStores();
        $this->assertCount(8, $stores);

        foreach ($stores as $store) {
            $printed = strtoupper(strtr((string) preg_replace('/\s*\([^)]*\)/u', '', $store['name']), [
                'á' => 'a', 'à' => 'a', 'â' => 'a', 'ã' => 'a', 'é' => 'e', 'ê' => 'e', 'í' => 'i',
                'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
            ]));
            $this->assertMatchesRegularExpression('/^[A-Z0-9 ]+$/', $printed, "test input for {$store['name']}");
            $this->assertSame($store['id'], StoreNameMatcher::find($printed, $stores), $printed);
            $this->assertSame($store['id'], StoreNameMatcher::find("  $printed  ", $stores), 'extra spaces');
        }
    }

    public function testStoreNamesWithAccentsSpacesAndBrackets(): void
    {
        $stores = self::seedStores();

        $this->assertSame(3, StoreNameMatcher::find('CONTINENTE BOM DIA CUFRA', $stores), 'the contract example');
        $this->assertSame(6, StoreNameMatcher::find('Continente  Gaia   Jardim (ARRÁBIDA)', $stores));
        $this->assertSame(4, StoreNameMatcher::find('CONTINENTE BOM DIA VIA RAPIDA', $stores), 'Rápida without accent');
        $this->assertNull(StoreNameMatcher::find('CONTINENTE V NV GAIA', $stores), 'a shortened name is unknown');
        $this->assertNull(StoreNameMatcher::find('CONTINENTE', $stores));
        $this->assertNull(StoreNameMatcher::find('   ', $stores));
        $this->assertNull(StoreNameMatcher::find(null, $stores));
    }

    // --- helpers ---

    /** @return list<array{itemId: int}> */
    private static function items(int ...$ids): array
    {
        return array_map(fn (int $id): array => ['itemId' => $id], $ids);
    }

    private static function before(string $date, string $time, DateTimeImmutable $accepted): bool
    {
        return ReceiptMatchRules::purchasedBeforeAcceptance(ReceiptMatchRules::purchasedAt($date, $time), $accepted);
    }

    /** The stores as in database/seed.sql, so this test follows the real store table. @return list<array{id: int, name: string}> */
    private static function seedStores(): array
    {
        $seed = (string) file_get_contents(__DIR__ . '/../../database/seed.sql');
        preg_match_all("/^\s*\((\d+), '(Continente[^']*)', '(?:hipermercado|bom_dia|modelo)'/mu", $seed, $matches, PREG_SET_ORDER);

        return array_map(fn (array $m): array => ['id' => (int) $m[1], 'name' => $m[2]], $matches);
    }
}
