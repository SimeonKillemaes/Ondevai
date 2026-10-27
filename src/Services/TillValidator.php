<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Rules of the simulated Continente till (US-12). Pure: no database.
 *
 * $request is null when no request has the typed code; otherwise it has: status,
 * store_ids (list of ints), helper_card (the accepted helper's card number or null)
 * and items (for the checklist).
 */
final class TillValidator
{
    public const AMOUNT_MAX = 1000;

    /** "ab 12cd" → "AB12CD" */
    public static function normaliseCode(string $code): string
    {
        return strtoupper(preg_replace('/\s+/', '', $code) ?? '');
    }

    /** "23,47" or "23.47" → "23.47"; null when it is not an amount */
    public static function parseAmount(string $amount): ?string
    {
        $normalised = str_replace(',', '.', trim($amount));
        if (!preg_match('/^\d{1,4}(\.\d{1,2})?$/', $normalised)) {
            return null;
        }

        return number_format((float) $normalised, 2, '.', '');
    }

    /**
     * @param array{store: string, code: string, card_number: string, amount: string} $input
     * @param list<int> $storeIds stores that exist
     * @return array{errors: array<string, string>, amount: ?string, card_number: string}
     */
    public function validate(array $input, ?array $request, array $storeIds): array
    {
        $errors = [];

        // The card: 13 digits, and it must be the card of the helper who accepted the request
        $card = UserValidator::normaliseCard($input['card_number']);
        if (!preg_match('/^\d{13}$/', $card)) {
            $errors['card_number'] = 'A Cartão Continente number has 13 digits.';
        }

        $amount = self::parseAmount($input['amount']);
        if ($amount === null) {
            $errors['amount'] = 'Enter the amount in euros, for example 23,47.';
        } elseif ((float) $amount <= 0) {
            $errors['amount'] = 'The amount must be more than €0.';
        } elseif ((float) $amount > self::AMOUNT_MAX) {
            $errors['amount'] = 'The amount can be at most €' . number_format(self::AMOUNT_MAX) . '.';
        }

        $storeId = ctype_digit($input['store']) ? (int) $input['store'] : 0;
        if (!in_array($storeId, $storeIds, true)) {
            $errors['store'] = 'Choose the store you are paying at.';
        }

        if ($input['code'] === '') {
            $errors['code'] = 'Enter the request code.';
        } elseif ($request === null) {
            $errors['code'] = 'There is no request with this code.';
        } elseif ($request['status'] === RequestStatus::OPEN) {
            $errors['code'] = 'This request has not been accepted by a helper yet.';
        } elseif ($request['status'] !== RequestStatus::ACCEPTED) {
            $errors['code'] = in_array($request['status'], [RequestStatus::BOUGHT, RequestStatus::DELIVERED, RequestStatus::CLOSED], true)
                ? 'This request has already been paid.'
                : 'This request can no longer be paid.';
        } else {
            if (!ChecklistRules::isComplete($request['items'])) {
                $errors['code'] = 'The checklist of this request is not complete yet: handle every item first.';
            }
            if (!isset($errors['store']) && !in_array($storeId, $request['store_ids'], true)) {
                $errors['store'] = 'This request cannot be bought at this store.';
            }
            if (!isset($errors['card_number'])) {
                if ($request['helper_card'] === null) {
                    $errors['card_number'] = 'The helper of this request has no card linked; enter the amount on the task page instead.';
                } elseif ($request['helper_card'] !== $card) {
                    $errors['card_number'] = 'This card does not belong to the helper of this request.';
                }
            }
        }

        return ['errors' => $errors, 'amount' => $errors === [] ? $amount : null, 'card_number' => $card];
    }
}
