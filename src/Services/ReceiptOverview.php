<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * What a passed receipt check looks like on the request page and the task page (US-36, US-37), built
 * from the rows of ReceiptMatchRepository. Pure, so every case is unit-tested. Values are plain text;
 * the view escapes them like any other user input.
 */
final class ReceiptOverview
{
    public const OUTCOME_LABELS = [
        'bought' => 'Bought',
        'alternative' => 'Other brand',
        'skipped' => 'Not available',
    ];

    /**
     * @param array{store_name_printed: ?string, purchased_at: string, total: string} $match
     * @param list<array<string, mixed>> $items request items in list order (overviewItems)
     * @param list<array<string, mixed>> $lines matched receipt lines (overviewLines)
     * @return array{storeName: ?string, purchasedAt: string, total: string, items: list<array<string, mixed>>}
     */
    public static function build(array $match, array $items, array $lines): array
    {
        $linesByItem = [];
        foreach ($lines as $line) {
            $linesByItem[(int) $line['request_item_id']][] = [
                'name' => (string) $line['name'],
                'brand' => $line['brand'],
                'detail' => self::lineDetail((string) $line['quantity'], (string) $line['unit'], (string) $line['unit_price']),
                'price' => (string) $line['price'],
            ];
        }

        return [
            'storeName' => self::printedStore($match['store_name_printed']),   // as printed, not checked (contract 0.5)
            'purchasedAt' => (string) $match['purchased_at'],
            'total' => (string) $match['total'],
            'items' => array_map(fn (array $item): array => [
                'product' => (string) $item['product'],
                'brand' => $item['brand'],
                'quantity' => (int) $item['quantity'],
                'outcome' => (string) $item['outcome'],
                'label' => self::OUTCOME_LABELS[$item['outcome']] ?? 'Not available',
                'asked' => $item['brand'] === null ? (string) $item['product'] : $item['product'] . ' (' . $item['brand'] . ')',
                'price' => $item['receipt_price'],
                'lines' => $linesByItem[(int) $item['id']] ?? [],
            ], $items),
        ];
    }

    /** "2 × €1.45" for pieces, "0.452 kg × €1.99/kg" for a weighed line. */
    public static function lineDetail(string $quantity, string $unit, string $unitPrice): string
    {
        if ($unit === 'kg') {
            return number_format((float) $quantity, 3, '.', '') . ' kg × ' . euro($unitPrice) . '/kg';
        }

        return self::wholeOrDecimal($quantity) . ' × ' . euro($unitPrice);
    }

    /** The store as printed on the receipt, or null when none was printed (null or only spaces). */
    public static function printedStore(?string $printed): ?string
    {
        $printed = $printed === null ? '' : trim($printed);

        return $printed === '' ? null : $printed;
    }

    /** "2.000" → "2", "1.500" → "1.5" */
    private static function wholeOrDecimal(string $quantity): string
    {
        return rtrim(rtrim(number_format((float) $quantity, 3, '.', ''), '0'), '.');
    }
}
