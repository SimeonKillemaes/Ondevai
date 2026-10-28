<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * The order of the two confirmations (rest of US-16). Pure: no database.
 * First the requester ("I have paid and received my groceries"), then the helper
 * ("Payment received"), which closes the request.
 *
 * $state has: status, requester_confirmed_at, helper_confirmed_at (null when not given yet).
 */
final class ClosingRules
{
    /** Null when the requester may confirm now, otherwise the reason. */
    public static function requesterCannotConfirm(array $state): ?string
    {
        if ($state['requester_confirmed_at'] !== null) {
            return 'You have already confirmed.';
        }
        if ($state['status'] !== RequestStatus::DELIVERED) {
            return 'You can confirm once your helper has delivered the shopping.';
        }

        return null;
    }

    /** Null when the helper may confirm now (and so close the request), otherwise the reason. */
    public static function helperCannotConfirm(array $state): ?string
    {
        if ($state['helper_confirmed_at'] !== null || $state['status'] === RequestStatus::CLOSED) {
            return 'This request is already closed.';
        }
        if ($state['status'] !== RequestStatus::DELIVERED) {
            return 'You can confirm the payment after the delivery.';
        }
        if ($state['requester_confirmed_at'] === null) {
            return 'Wait until the requester has confirmed that they paid you.';
        }

        return null;
    }
}
