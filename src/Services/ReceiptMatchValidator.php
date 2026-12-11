<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * The body checks of contract 3.2 (US-32 step 2): fields, types and the sum. No database, so every
 * rule is unit-tested. Whether the items and time fit the request is checked later, in
 * ReceiptMatchService, in the order of the contract's error table.
 *
 * A null storeNameAsPrinted, purchaseDate or purchaseTime is valid here (the field must be present).
 * The store name is never checked (contract 0.5); a null date or time fails later with a 422. Fields the contract does not know are ignored (contract section 1).
 */
final class ReceiptMatchValidator
{
    public const SOURCES = ['distill_member', 'distill_guest'];
    public const OUTCOMES = ['bought', 'alternative', 'skipped'];
    public const UNITS = ['each', 'kg'];

    /** numeric(8,2) holds at most 999999.99 euros */
    private const MAX_CENTS = 99_999_999;
    /** numeric(8,3) holds at most 99999.999 */
    private const MAX_QUANTITY = 99_999.999;
    private const MAX_ID_LENGTH = 100;
    private const MAX_TEXT_LENGTH = 200;

    /**
     * The reason the body is refused, or null when it is valid.
     *
     * @param array<string, mixed> $body
     */
    public static function error(array $body): ?string
    {
        foreach (['receiptReference', 'sendId'] as $field) {
            if (!self::isId($body[$field] ?? null)) {
                return "$field must be a non-empty text of at most " . self::MAX_ID_LENGTH . ' characters.';
            }
        }
        if (!in_array($body['source'] ?? null, self::SOURCES, true)) {
            return 'source must be distill_member or distill_guest.';
        }
        foreach (['storeNameAsPrinted', 'purchaseDate', 'purchaseTime'] as $field) {
            if (!array_key_exists($field, $body)) {
                return "$field is missing (send null when it could not be read).";
            }
        }
        if ($body['storeNameAsPrinted'] !== null && !self::isText($body['storeNameAsPrinted'])) {
            return 'storeNameAsPrinted must be a text of at most ' . self::MAX_TEXT_LENGTH . ' characters, or null.';
        }
        if ($body['purchaseDate'] !== null && !self::isDate($body['purchaseDate'])) {
            return 'purchaseDate must be a real date as YYYY-MM-DD, or null.';
        }
        if ($body['purchaseTime'] !== null && !self::isTime($body['purchaseTime'])) {
            return 'purchaseTime must be HH:MM (00:00 to 23:59), or null.';
        }
        if (!self::isCents($body['receiptTotalCents'] ?? null)) {
            return 'receiptTotalCents must be a whole number of cents, at least 0.';
        }
        if (!self::isCents($body['totalCents'] ?? null)) {
            return 'totalCents must be a whole number of cents, at least 0.';
        }

        $items = $body['items'] ?? null;
        if (!is_array($items) || !array_is_list($items)) {
            return 'items must be a list.';
        }

        $sum = 0;
        $lineIds = [];
        foreach ($items as $i => $item) {
            $itemError = self::itemError($item, "items[$i]");
            if ($itemError !== null) {
                return $itemError;
            }
            foreach ($item['lines'] as $line) {
                if (isset($lineIds[$line['lineId']])) {
                    return "lineId {$line['lineId']} appears twice: a receipt line goes to one item only.";
                }
                $lineIds[$line['lineId']] = true;
                $sum += $line['priceCents'];
            }
        }

        if ($sum !== $body['totalCents']) {
            return "totalCents ({$body['totalCents']}) is not the sum of the lines' priceCents ($sum).";
        }

        return null;
    }

    private static function itemError(mixed $item, string $where): ?string
    {
        if (!is_array($item) || array_is_list($item) && $item !== []) {
            return "$where must be an object.";
        }
        if (!is_int($item['itemId'] ?? null) || $item['itemId'] < 1) {
            return "$where.itemId must be a whole number.";
        }
        $outcome = $item['outcome'] ?? null;
        if (!in_array($outcome, self::OUTCOMES, true)) {
            return "$where.outcome must be bought, alternative or skipped.";
        }
        $lines = $item['lines'] ?? null;
        if (!is_array($lines) || !array_is_list($lines)) {
            return "$where.lines must be a list.";
        }
        if ($outcome === 'skipped' && $lines !== []) {
            return "$where is skipped, so it has no lines.";
        }
        if ($outcome !== 'skipped' && $lines === []) {
            return "$where is $outcome, so it needs at least one line.";
        }
        foreach ($lines as $l => $line) {
            $lineError = self::lineError($line, "$where.lines[$l]");
            if ($lineError !== null) {
                return $lineError;
            }
        }

        return null;
    }

    private static function lineError(mixed $line, string $where): ?string
    {
        if (!is_array($line) || array_is_list($line)) {
            return "$where must be an object.";
        }

        return match (true) {
            !self::isId($line['lineId'] ?? null) => "$where.lineId must be a non-empty text of at most " . self::MAX_ID_LENGTH . ' characters.',
            !self::isText($line['name'] ?? null) => "$where.name must be a non-empty text.",
            !array_key_exists('brand', $line) || $line['brand'] !== null && !self::isText($line['brand']) => "$where.brand must be a text or null.",
            !self::isQuantity($line['quantity'] ?? null) => "$where.quantity must be a number above 0.",
            !in_array($line['unit'] ?? null, self::UNITS, true) => "$where.unit must be each or kg.",
            !self::isCents($line['unitPriceCents'] ?? null) => "$where.unitPriceCents must be a whole number of cents, at least 0.",
            !self::isCents($line['priceCents'] ?? null) => "$where.priceCents must be a whole number of cents, at least 0.",
            default => null,
        };
    }

    private static function isId(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= self::MAX_ID_LENGTH;
    }

    private static function isText(mixed $value): bool
    {
        return is_string($value) && trim($value) !== '' && mb_strlen($value) <= self::MAX_TEXT_LENGTH;
    }

    /** A JSON whole number (5, not 5.0 or "5") between 0 and the largest amount the database holds. */
    private static function isCents(mixed $value): bool
    {
        return is_int($value) && $value >= 0 && $value <= self::MAX_CENTS;
    }

    private static function isQuantity(mixed $value): bool
    {
        return (is_int($value) || is_float($value)) && $value > 0 && $value <= self::MAX_QUANTITY;
    }

    private static function isDate(mixed $value): bool
    {
        return is_string($value)
            && preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $value, $parts) === 1
            && checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
    }

    private static function isTime(mixed $value): bool
    {
        return is_string($value) && preg_match('/^([01]\d|2[0-3]):[0-5]\d$/D', $value) === 1;
    }
}
