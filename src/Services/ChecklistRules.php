<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * The in-store checklist (US-10). Pure: no database.
 * An item is an array with brand (null = any brand), rule and outcome.
 */
final class ChecklistRules
{
    public const PENDING = 'pending';
    public const BOUGHT = 'bought';
    public const OTHER_BRAND = 'alternative'; // stored as "alternative", shown as "Other brand taken"
    public const SKIPPED = 'skipped';

    public const LABELS = [
        self::BOUGHT => 'Bought',
        self::OTHER_BRAND => 'Other brand taken',
        self::SKIPPED => 'Skipped',
        self::PENDING => 'Not handled yet',
    ];

    /**
     * "Other brand taken" only makes sense when a brand was asked for and other brands are fine.
     *
     * @return list<string>
     */
    public static function allowedOutcomes(array $item): array
    {
        $outcomes = [self::BOUGHT];
        if ($item['brand'] !== null && $item['rule'] === RequestValidator::RULE_OTHER_BRAND_OK) {
            $outcomes[] = self::OTHER_BRAND;
        }
        $outcomes[] = self::SKIPPED;

        return $outcomes;
    }

    /**
     * Checks the submitted outcomes (one per item, in list order; '' = not handled yet).
     * Returns the outcomes to save, or errors per item ("items.<index>").
     *
     * @param list<array<string, mixed>> $items
     * @param list<string> $submitted
     * @return array{errors: array<string, string>, outcomes: list<string>}
     */
    public static function check(array $items, array $submitted): array
    {
        $errors = [];
        $outcomes = [];

        foreach ($items as $index => $item) {
            $outcome = $submitted[$index] ?? '';
            if ($outcome === '' || $outcome === self::PENDING) {
                $outcomes[] = self::PENDING;
                continue;
            }
            if (!in_array($outcome, self::allowedOutcomes($item), true)) {
                $errors["items.$index"] = $outcome === self::OTHER_BRAND
                    ? 'Another brand is not allowed for this item.'
                    : 'Choose bought, other brand taken or skipped.';
                $outcomes[] = self::PENDING;
                continue;
            }
            $outcomes[] = $outcome;
        }

        return ['errors' => $errors, 'outcomes' => $outcomes];
    }

    /** Checkout (till or manual amount) is only possible when every item is handled. */
    public static function isComplete(array $items): bool
    {
        foreach ($items as $item) {
            if ($item['outcome'] === self::PENDING) {
                return false;
            }
        }

        return $items !== [];
    }

    /**
     * The store had none of the items: every item is skipped. Then there is nothing to pay or deliver,
     * and the helper closes the request as "nothing available" instead of reporting a payment.
     */
    public static function nothingAvailable(array $items): bool
    {
        foreach ($items as $item) {
            if ($item['outcome'] !== self::SKIPPED) {
                return false;
            }
        }

        return $items !== [];
    }

    public static function handledCount(array $items): int
    {
        return count(array_filter($items, fn (array $item): bool => $item['outcome'] !== self::PENDING));
    }
}
