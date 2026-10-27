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

    /** How the deadline is typed: day first, e.g. 02/11/2026 at 18:00 (24-hour clock) */
    public const DATE_FORMAT = 'd/m/Y';
    public const TIME_FORMAT = 'H:i';

    /**
     * @param array{
     *     items: list<array{product: string, brand: string, quantity: string, rule: string}>,
     *     stores: list<string>,
     *     deadline_date: string,
     *     deadline_time: string,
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

        [$deadline, $deadlineErrors] = $this->checkDeadline($input['deadline_date'], $input['deadline_time'], $now);
        $errors += $deadlineErrors;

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

    /**
     * The date is always read day first (dd/mm/yyyy), the time on a 24-hour clock, in Lisbon time.
     * Format errors go to "deadline_date" / "deadline_time"; "in the past" and "too far ahead" to "deadline_date".
     *
     * @return array{0: ?DateTimeImmutable, 1: array<string, string>} the deadline and the errors
     */
    public function checkDeadline(string $date, string $time, DateTimeImmutable $now): array
    {
        $errors = [];

        if (!preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $date, $d)) {
            $errors['deadline_date'] = 'Enter the date as dd/mm/yyyy, for example 02/11/2026.';
        } elseif (!checkdate((int) $d[2], (int) $d[1], (int) $d[3])) {
            // e.g. 31/02/2026
            $errors['deadline_date'] = 'This date does not exist. Use dd/mm/yyyy, for example 02/11/2026.';
        }

        if (!preg_match('#^(\d{1,2}):(\d{2})$#', $time, $t) || (int) $t[1] > 23 || (int) $t[2] > 59) {
            $errors['deadline_time'] = 'Enter the time as hh:mm (24-hour clock), for example 18:00.';
        }

        if ($errors !== []) {
            return [null, $errors];
        }

        $deadline = (new DateTimeImmutable('now', new DateTimeZone(SystemClock::TIMEZONE)))
            ->setDate((int) $d[3], (int) $d[2], (int) $d[1])
            ->setTime((int) $t[1], (int) $t[2]);

        if ($deadline <= $now) {
            return [null, ['deadline_date' => 'The deadline must be in the future.']];
        }
        if ($deadline > $now->modify('+' . self::MAX_DAYS_AHEAD . ' days')) {
            return [null, ['deadline_date' => 'The deadline can be at most ' . self::MAX_DAYS_AHEAD . ' days from now.']];
        }

        return [$deadline, []];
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
