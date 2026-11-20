<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Rules for reporting a payment after shopping (US-12, US-13). Pure: no database.
 *
 * $task has: status, store_ids (list of ints), items (for the checklist) and
 * helper_card (the helper's linked card, or null).
 */
final class PaymentReportValidator
{
    public const AMOUNT_MAX = 1000;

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
     * @param array{store: string, amount: string, card_scanned: string} $input card_scanned is "yes", "no" or ""
     * @return array{errors: array<string, string>, storeId: ?int, amount: ?string, cardScanned: bool}
     */
    public function validate(array $input, array $task): array
    {
        $errors = [];

        if ($task['status'] !== RequestStatus::ACCEPTED) {
            $errors['payment'] = in_array($task['status'], [RequestStatus::BOUGHT, RequestStatus::DELIVERED, RequestStatus::CLOSED], true)
                ? 'This payment has already been reported.'
                : 'A payment can only be reported for an accepted request.';
        } elseif (!ChecklistRules::isComplete($task['items'])) {
            $errors['payment'] = 'Handle every item on the checklist first.';
        } elseif (ChecklistRules::nothingAvailable($task['items'])) {
            $errors['payment'] = 'Every item is skipped, so there is nothing to pay: close the request as "nothing available".';
        }

        $storeId = ctype_digit($input['store']) ? (int) $input['store'] : 0;
        if (!in_array($storeId, $task['store_ids'], true)) {
            $errors['store'] = 'Choose the store where you paid (one of the stores of this request).';
        }

        $amount = self::parseAmount($input['amount']);
        if ($amount === null) {
            $errors['amount'] = 'Enter the amount in euros, for example 23,47.';
        } elseif ((float) $amount <= 0) {
            $errors['amount'] = 'The amount must be more than €0.';
        } elseif ((float) $amount > self::AMOUNT_MAX) {
            $errors['amount'] = 'The amount can be at most €' . number_format(self::AMOUNT_MAX) . '.';
        }

        // Only asked when the helper has a card: without a card there is nothing to scan
        if ($task['helper_card'] !== null && !in_array($input['card_scanned'], ['yes', 'no'], true)) {
            $errors['card_scanned'] = 'Choose whether you scanned your Cartão Continente.';
        }

        $valid = $errors === [];

        return [
            'errors' => $errors,
            'storeId' => $valid ? $storeId : null,
            'amount' => $valid ? $amount : null,
            'cardScanned' => $valid && $task['helper_card'] !== null && $input['card_scanned'] === 'yes',
        ];
    }
}
