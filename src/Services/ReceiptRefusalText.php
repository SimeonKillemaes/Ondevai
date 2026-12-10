<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Why OndeVai refused a receipt, in plain language for the helper (US-37), and what to do next:
 * one map for every error code of contract 3.2, so no view has its own texts. {name} is the
 * requester's first name.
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

    private const UPLOAD_AGAIN = 'Upload the receipt again in a new session, or report the payment instead.';
    private const REPORT_INSTEAD = 'Report the payment instead.';

    /** code => [reason, what to do] */
    private const TEXTS = [
        'invalid_key' => ['Something went wrong between OndeVai and Distill.', self::REPORT_INSTEAD],
        'invalid_body' => ['Distill sent the receipt in a form OndeVai could not read.', self::UPLOAD_AGAIN],
        'not_connected' => ['Your Distill account is not connected to OndeVai any more.', 'Connect Distill again on your profile, or report the payment instead.'],
        'request_not_found' => ['OndeVai does not know this request.', 'Check the request code in Distill.'],
        'not_the_helper' => ['Only the helper who accepted this request can send its receipt.', 'Send it from the account that accepted the request.'],
        'request_not_accepted' => ['This request is no longer waiting for a receipt.', 'Nothing to do here.'],
        'already_matched' => ['This request already has a receipt, or its payment was reported.', 'Nothing to do here.'],
        'receipt_already_used' => ['This receipt was already sent to OndeVai for another request.', self::UPLOAD_AGAIN],
        'items_incomplete' => ["Distill did not send every item of {name}'s list.", self::UPLOAD_AGAIN],
        'nothing_bought' => ['Nothing for this request is on the receipt.', 'Close it as nothing available.'],
        'brand_rule_broken' => ["An item was sent as another brand, but {name} wants only this brand or named no brand.", self::UPLOAD_AGAIN],
        'line_already_used' => ['A line of this receipt was already used for another request.', self::UPLOAD_AGAIN],
        'purchase_time_missing' => ['Distill could not read the date or time of the purchase.', 'Upload the receipt again and correct the date and time, or report the payment instead.'],
        'store_unknown' => ['OndeVai does not know the store on the receipt.', 'Upload the receipt again and correct the store, or report the payment instead.'],
        'store_not_allowed' => ["This store isn't one {name} allowed.", 'Report the payment instead, or upload a receipt from an allowed store.'],
        'purchased_before_acceptance' => ['The receipt is from before you accepted the request.', 'Upload the receipt of this shopping trip, or report the payment instead.'],
        'unavailable' => ['OndeVai could not take the receipt just now.', 'Try again in a moment, or report the payment instead.'],
    ];

    /** @return list<string> every code that has a text (all codes of contract 3.2) */
    public static function codes(): array
    {
        return array_keys(self::TEXTS);
    }

    public static function reason(string $code, string $requesterFirstName): string
    {
        $reason = self::TEXTS[$code][0] ?? "The receipt did not pass OndeVai's check.";

        return str_replace('{name}', $requesterFirstName, $reason);
    }

    public static function whatToDo(string $code): string
    {
        return self::TEXTS[$code][1] ?? self::UPLOAD_AGAIN;
    }
}
