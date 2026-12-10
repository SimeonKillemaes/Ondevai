<?php

declare(strict_types=1);

namespace OndeVai\Api;

/**
 * Every error code of the API contract with Distill (docs/API_CONTRACT.md, sections 1 to 4),
 * spelled exactly as in the contract. Each code knows its HTTP status and its default message;
 * the messages are the same as in docs/contract-examples/error-*.json (a test checks this).
 */
enum ApiError: string
{
    // Section 1: errors on every endpoint
    case NotFound = 'not_found';
    case MethodNotAllowed = 'method_not_allowed';
    case InternalError = 'internal_error';

    // Section 2: authentication and connecting accounts
    case InvalidBody = 'invalid_body';
    case InvalidKey = 'invalid_key';
    case CodeInvalid = 'code_invalid';
    case NotConnected = 'not_connected';

    // Section 3: OndeVai's endpoints
    case NotTheHelper = 'not_the_helper';
    case RequestNotFound = 'request_not_found';
    case RequestNotAccepted = 'request_not_accepted';
    case AlreadyMatched = 'already_matched';
    case ReceiptAlreadyUsed = 'receipt_already_used';
    case ItemsIncomplete = 'items_incomplete';
    case NothingBought = 'nothing_bought';
    case BrandRuleBroken = 'brand_rule_broken';
    case LineAlreadyUsed = 'line_already_used';
    case PurchaseTimeMissing = 'purchase_time_missing';
    case StoreUnknown = 'store_unknown';
    case StoreNotAllowed = 'store_not_allowed';
    case PurchasedBeforeAcceptance = 'purchased_before_acceptance';
    case Unavailable = 'unavailable';

    // Section 4: Distill's endpoints (OndeVai receives these when it calls Distill)
    case ReadingLimitReached = 'reading_limit_reached';
    case PartnerLimitReached = 'partner_limit_reached';

    public function status(): int
    {
        return match ($this) {
            self::InvalidBody, self::ItemsIncomplete => 400,
            self::InvalidKey => 401,
            self::NotConnected, self::NotTheHelper => 403,
            self::NotFound, self::RequestNotFound => 404,
            self::MethodNotAllowed => 405,
            self::RequestNotAccepted, self::AlreadyMatched, self::ReceiptAlreadyUsed, self::LineAlreadyUsed => 409,
            self::CodeInvalid, self::NothingBought, self::BrandRuleBroken, self::PurchaseTimeMissing,
            self::StoreUnknown, self::StoreNotAllowed, self::PurchasedBeforeAcceptance => 422,
            self::ReadingLimitReached, self::PartnerLimitReached => 429,
            self::InternalError => 500,
            self::Unavailable => 503,
        };
    }

    /** A sentence that may be shown to a user (contract, section 1). */
    public function message(): string
    {
        return match ($this) {
            self::NotFound => 'This address does not exist in the API.',
            self::MethodNotAllowed => 'This method is not allowed on this address.',
            self::InternalError => 'Something went wrong on our side. Please try again.',
            self::InvalidBody => 'The request is missing a field or has a wrong value.',
            self::InvalidKey => 'The partner key is missing or wrong.',
            self::CodeInvalid => 'This connect code is unknown, already used or expired. Please connect again.',
            self::NotConnected => 'This account is not connected to OndeVai. Please reconnect OndeVai.',
            self::NotTheHelper => 'Only the helper who accepted this request can do this.',
            self::RequestNotFound => 'There is no OndeVai request with this code.',
            self::RequestNotAccepted => 'This request is no longer waiting for a receipt.',
            self::AlreadyMatched => 'This request already has a different receipt.',
            self::ReceiptAlreadyUsed => 'This receipt was already sent to OndeVai.',
            self::ItemsIncomplete => 'Every item of the request must appear exactly once.',
            self::NothingBought => 'Nothing for this request is on the receipt. Close the request in OndeVai as nothing available.',
            self::BrandRuleBroken => 'This item cannot be sent as an alternative: either the requester wants only this brand, or the list names no brand.',
            self::LineAlreadyUsed => 'A receipt line is already assigned to another request.',
            self::PurchaseTimeMissing => 'The purchase date or time is missing. Check the receipt.',
            self::StoreUnknown => 'OndeVai does not know this store. Check the store name on the receipt.',
            self::StoreNotAllowed => 'This store is not one of the stores the requester chose.',
            self::PurchasedBeforeAcceptance => 'This purchase was made before the request was accepted.',
            self::Unavailable => "The service can't take this right now. Please try again in a minute.",
            self::ReadingLimitReached => "You have used today's 20 receipt readings. Please try again tomorrow.",
            self::PartnerLimitReached => 'Receipt reading through OndeVai is not available for the rest of today.',
        };
    }
}
