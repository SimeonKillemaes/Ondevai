<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * The business checks of contract 3.2 that compare a (valid) body with the request.
 * Pure functions: no database, so each rule is unit-tested on its own.
 */
final class ReceiptMatchRules
{
    private const LISBON = 'Europe/Lisbon';

    /**
     * 400 items_incomplete: every item of the request exactly once, and no other item.
     *
     * @param list<array{itemId: int}> $sentItems
     * @param list<int> $requestItemIds
     */
    public static function itemsIncomplete(array $sentItems, array $requestItemIds): bool
    {
        $sent = array_map(fn (array $item): int => $item['itemId'], $sentItems);
        sort($sent);
        sort($requestItemIds);

        return $sent !== $requestItemIds;
    }

    /**
     * 422 nothing_bought: every item is skipped, or the total is 0.
     *
     * @param list<array{outcome: string}> $sentItems
     */
    public static function nothingBought(array $sentItems, int $totalCents): bool
    {
        foreach ($sentItems as $item) {
            if ($item['outcome'] !== 'skipped') {
                return $totalCents === 0;
            }
        }

        return true;
    }

    /**
     * 422 brand_rule_broken (contract 0.4): "alternative" is only allowed on an other_brand_ok item
     * that names a brand. OndeVai never compares the brand printed on a line with the list's brand.
     *
     * @param list<array{itemId: int, outcome: string}> $sentItems
     * @param array<int, array{brand: ?string, rule: string}> $requestItems by item id
     */
    public static function brandRuleBroken(array $sentItems, array $requestItems): bool
    {
        foreach ($sentItems as $item) {
            if ($item['outcome'] !== 'alternative') {
                continue;
            }
            $listed = $requestItems[$item['itemId']];
            $hasBrand = $listed['brand'] !== null && trim($listed['brand']) !== '';
            if ($listed['rule'] === 'only_this_brand' || !$hasBrand) {
                return true;
            }
        }

        return false;
    }

    /** purchaseDate + purchaseTime as printed, read as Portugal local time: "2026-12-12", "18:42". */
    public static function purchasedAt(string $date, string $time): DateTimeImmutable
    {
        return DateTimeImmutable::createFromFormat('!Y-m-d H:i', "$date $time", new DateTimeZone(self::LISBON));
    }

    /**
     * 422 purchased_before_acceptance: a receipt has no seconds, so the comparison is to the minute
     * (in Lisbon time): a purchase in the same minute as the acceptance is allowed.
     */
    public static function purchasedBeforeAcceptance(DateTimeImmutable $purchasedAt, DateTimeInterface $acceptedAt): bool
    {
        // Start of the acceptance minute. Lisbon's offset is always whole hours (+00:00 or +01:00),
        // so rounding the timestamp down to 60 seconds gives the same minute as on a Lisbon clock,
        // also on the night the clocks change.
        $accepted = $acceptedAt->getTimestamp();
        $acceptedMinuteStart = $accepted - (($accepted % 60) + 60) % 60;

        return $purchasedAt->getTimestamp() < $acceptedMinuteStart;
    }

    /**
     * Each item's receipt price in cents (sum of its lines); null for a skipped item.
     *
     * @param list<array{itemId: int, outcome: string, lines: list<array{priceCents: int}>}> $sentItems
     * @return array<int, ?int> item id => cents
     */
    public static function itemPrices(array $sentItems): array
    {
        $prices = [];
        foreach ($sentItems as $item) {
            $prices[$item['itemId']] = $item['outcome'] === 'skipped'
                ? null
                : array_sum(array_column($item['lines'], 'priceCents'));
        }

        return $prices;
    }
}
