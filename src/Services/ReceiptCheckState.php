<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateInterval;
use DateTimeImmutable;

/**
 * Whether a request shows "Waiting for the receipt from Distill" (US-35). Pure, so it is unit-tested.
 *
 * Waiting: the request is accepted, and
 * - the last lookup said a guest session is open (in_progress), or
 * - its newest guest session came back with "sent" (the receipt is on its way), or has no result yet
 *   and can still be running: link valid for 2 minutes, then 10 minutes to send once opened.
 * A lookup that said "expired" ends the wait.
 */
final class ReceiptCheckState
{
    /** @param array{last_result: ?string, link_expires_at: string, session_minutes: int|string}|null $latestSession */
    public static function isWaiting(string $requestStatus, ?array $latestSession, ?string $lookupStatus, DateTimeImmutable $now): bool
    {
        if ($requestStatus !== RequestStatus::ACCEPTED || $lookupStatus === 'expired') {
            return false;
        }
        if ($lookupStatus === 'in_progress') {
            return true;
        }
        if ($latestSession === null) {
            return false;
        }
        if ($latestSession['last_result'] === 'sent') {
            return true;
        }
        if ($latestSession['last_result'] !== null) {
            return false;                                   // expired, cancelled or not accepted
        }
        $latestEnd = (new DateTimeImmutable($latestSession['link_expires_at']))
            ->add(new DateInterval('PT' . (int) $latestSession['session_minutes'] . 'M'));

        return $now < $latestEnd;
    }
}
