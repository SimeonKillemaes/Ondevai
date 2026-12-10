<?php

declare(strict_types=1);

namespace OndeVai\Services;

use InvalidArgumentException;

/**
 * Money in the API is whole cents (contract section 1: 178 = 1,78 EUR).
 * The database keeps euros as numeric(8,2), which PDO gives as text ("5.07").
 * The conversion works on the text, never with floats: 5.07 as a float is 5.0699999…,
 * which could round to 506 cents.
 */
final class Money
{
    /** "5.07" → 507, "23.5" → 2350, "12" → 1200 */
    public static function toCents(string $euros): int
    {
        if (!preg_match('/^(\d+)(?:\.(\d{1,2}))?$/D', $euros, $parts)) {
            throw new InvalidArgumentException('Not an amount in euros with at most two decimals.');
        }

        $cents = str_pad($parts[2] ?? '', 2, '0');

        return (int) $parts[1] * 100 + (int) $cents;
    }

    /** 507 → "5.07", 1200 → "12.00": for numeric(8,2) columns. */
    public static function fromCents(int $cents): string
    {
        if ($cents < 0) {
            throw new InvalidArgumentException('Cents cannot be negative.');
        }

        return intdiv($cents, 100) . '.' . str_pad((string) ($cents % 100), 2, '0', STR_PAD_LEFT);
    }

    /** null stays null (no amount yet, e.g. before the request is bought). */
    public static function toCentsOrNull(?string $euros): ?int
    {
        return $euros === null ? null : self::toCents($euros);
    }
}
