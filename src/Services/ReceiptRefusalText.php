<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Why OndeVai refused a receipt, in plain language for the helper (US-37), per error code of 3.2.
 * Only the codes that say something about the receipt itself are saved and shown.
 */
final class ReceiptRefusalText
{
    /** The codes saved as "the last refusal" of a request (the others are not about the receipt). */
    public const RECORDED_CODES = [
        'receipt_already_used',
        'items_incomplete',
        'nothing_bought',
        'brand_rule_broken',
        'line_already_used',
        'purchase_time_missing',
        'store_unknown',
        'store_not_allowed',
        'purchased_before_acceptance',
    ];

    public const WHAT_TO_DO = 'Upload the receipt again in a new session, or report the payment instead.';

    public static function reason(string $code, string $requesterFirstName): string
    {
        $name = $requesterFirstName;

        return match ($code) {
            'receipt_already_used' => 'This receipt was already sent to OndeVai for another request.',
            'items_incomplete' => "Distill did not send every item of $name's list.",
            'nothing_bought' => "Nothing from $name's list is on the receipt. If nothing was available, close the request as nothing available.",
            'brand_rule_broken' => "An item was sent as another brand, but $name wants only this brand or named no brand.",
            'line_already_used' => 'A line of this receipt was already used for another request.',
            'purchase_time_missing' => 'Distill could not read the date or time of the purchase.',
            'store_unknown' => 'OndeVai does not know the store on the receipt.',
            'store_not_allowed' => "This store is not one of the stores $name chose.",
            'purchased_before_acceptance' => "The receipt is from before you accepted $name's request.",
            default => "The receipt did not pass OndeVai's check.",
        };
    }
}
