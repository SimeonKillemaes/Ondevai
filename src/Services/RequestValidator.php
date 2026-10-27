<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;
use DateTimeZone;
use OndeVai\Core\SystemClock;

/**
 * Rules for a new request (US-02/03, US-04, US-05). Pure: no database and no
 * real clock, so every rule can be unit tested, including the failing cases.
 *
 * Error keys: "items", "items.<row>.<field>", "stores", "deadline",
 * "estimated_total", "visibility".
 */
final class RequestValidator
{
    public const MAX_ITEMS = 30;
    public const PRODUCT_MAX = 100;
    public const BRAND_MAX = 60;
    public const QUANTITY_MAX = 99;
    public const ESTIMATE_MAX = 1000;
    public const MAX_DAYS_AHEAD = 7;

    public const RULE_OTHER_BRAND_OK = 'other_brand_ok';
    public const RULE_ONLY_THIS_BRAND = 'only_this_brand';

    /** Format of <input type="datetime-local">, e.g. 2026-10-28T18:00 */
    public const DEADLINE_FORMAT = 'Y-m-d\TH:i';

    /**
     * @param array{
     *     items: list<array{product: string, brand: string, quantity: string, rule: string}>,
     *     stores: list<string>,
     *     deadline: string,
     *     estimated_total: string,
     *     everyone: bool,
     *     groups: list<string>
     * } $input
     * @param list<int> $storeIds stores that exist
     * @param list<int> $memberGroupIds groups the requester is a member of
     * @return array{errors: array<string, string>, draft: ?RequestDraft}
     */
    public function validate(array $input, array $storeIds, array $memberGroupIds, DateTimeImmutable $now): array
    {
        $errors = [];

        $items = $this->checkItems($input['items'], $errors);
        $stores = $this->checkIds($input['stores'], $storeIds);
        if ($stores === null) {
            $errors['stores'] = 'Choose stores from the list.';
        } elseif ($stores === []) {
            $errors['stores'] = 'Choose at least one store.';
        }

        [$deadline, $deadlineError] = $this->checkDeadline($input['deadline'], $now);
        if ($deadlineError !== null) {
            $errors['deadline'] = $deadlineError;
        }

        [$estimate, $estimateError] = $this->checkEstimate($input['estimated_total']);
        if ($estimateError !== null) {
            $errors['estimated_total'] = $estimateError;
        }

        $groups = $this->checkIds($input['groups'], $memberGroupIds);
        if ($groups === null) {
            $errors['visibility'] = 'You can only share a request with groups you are a member of.';
        } elseif (!$input['everyone'] && $groups === []) {
            $errors['visibility'] = 'Choose who can see this request: everyone, or at least one of your groups.';
        }

        if ($errors !== []) {
            return ['errors' => $errors, 'draft' => null];
        }

        return [
            'errors' => [],
            'draft' => new RequestDraft($items, $stores, $deadline, $estimate, $input['everyone'], $groups),
        ];
    }

    /**
     * Rows without product and brand are ignored (an unused row in the form).
     *
     * @param list<array{product: string, brand: string, quantity: string, rule: string}> $rows
     * @param array<string, string> $errors
     * @return list<array{product: string, brand: ?string, quantity: int, rule: string}>
     */
    private function checkItems(array $rows, array &$errors): array
    {
        $items = [];

        foreach ($rows as $index => $row) {
            if ($row['product'] === '' && $row['brand'] === '') {
                continue;
            }
            $key = "items.$index";

            if ($row['product'] === '') {
                $errors["$key.product"] = 'Enter the product.';
            } elseif (mb_strlen($row['product']) > self::PRODUCT_MAX) {
                $errors["$key.product"] = 'Use at most ' . self::PRODUCT_MAX . ' characters.';
            }

            if (mb_strlen($row['brand']) > self::BRAND_MAX) {
                $errors["$key.brand"] = 'Use at most ' . self::BRAND_MAX . ' characters.';
            }

            $quantity = ctype_digit($row['quantity']) ? (int) $row['quantity'] : 0;
            if ($quantity < 1 || $quantity > self::QUANTITY_MAX) {
                $errors["$key.quantity"] = 'Enter a whole number from 1 to ' . self::QUANTITY_MAX . '.';
            }

            // Without a brand any brand is fine, so the rule only counts when a brand is given.
            $rule = self::RULE_OTHER_BRAND_OK;
            if ($row['brand'] !== '') {
                if (!in_array($row['rule'], [self::RULE_OTHER_BRAND_OK, self::RULE_ONLY_THIS_BRAND], true)) {
                    $errors["$key.rule"] = 'Choose what to do if this brand is not available.';
                } else {
                    $rule = $row['rule'];
                }
            }

            $items[] = [
                'product' => $row['product'],
                'brand' => $row['brand'] === '' ? null : $row['brand'],
                'quantity' => $quantity,
                'rule' => $rule,
            ];
        }

        if ($items === []) {
            $errors['items'] = 'Add at least one item.';
        } elseif (count($items) > self::MAX_ITEMS) {
            $errors['items'] = 'A request can have at most ' . self::MAX_ITEMS . ' items.';
        }

        return $items;
    }

    /**
     * Checkbox values that must all be in the allowed list.
     *
     * @param list<string> $values
     * @param list<int> $allowed
     * @return list<int>|null null when a value is not allowed
     */
    private function checkIds(array $values, array $allowed): ?array
    {
        $ids = [];
        foreach ($values as $value) {
            if (!ctype_digit($value) || !in_array((int) $value, $allowed, true)) {
                return null;
            }
            $ids[] = (int) $value;
        }

        return array_values(array_unique($ids));
    }

    /** @return array{0: ?DateTimeImmutable, 1: ?string} the deadline and an error */
    public function checkDeadline(string $value, DateTimeImmutable $now): array
    {
        // "!" resets the seconds to 0; the time is read as Lisbon time
        $deadline = DateTimeImmutable::createFromFormat(
            '!' . self::DEADLINE_FORMAT,
            $value,
            new DateTimeZone(SystemClock::TIMEZONE)
        );

        // createFromFormat accepts e.g. 31 February as 3 March; formatting back catches that
        if ($deadline === false || $deadline->format(self::DEADLINE_FORMAT) !== $value) {
            return [null, 'Choose a date and time.'];
        }
        if ($deadline <= $now) {
            return [null, 'The deadline must be in the future.'];
        }
        if ($deadline > $now->modify('+' . self::MAX_DAYS_AHEAD . ' days')) {
            return [null, 'The deadline can be at most ' . self::MAX_DAYS_AHEAD . ' days from now.'];
        }

        return [$deadline, null];
    }

    /** @return array{0: ?string, 1: ?string} the amount as "12.50" (or null when empty) and an error */
    public function checkEstimate(string $value): array
    {
        if ($value === '') {
            return [null, null];
        }

        $normalised = str_replace(',', '.', $value);
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $normalised)) {
            return [null, 'Enter an amount in euros, for example 25 or 25,50.'];
        }

        $amount = (float) $normalised;
        if ($amount <= 0) {
            return [null, 'The estimated total must be more than €0.'];
        }
        if ($amount > self::ESTIMATE_MAX) {
            return [null, 'The estimated total can be at most €' . number_format(self::ESTIMATE_MAX) . '.'];
        }

        return [number_format($amount, 2, '.', ''), null];
    }
}
