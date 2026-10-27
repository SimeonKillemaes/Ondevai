<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;

/** The request life cycle (US-14): labels in words, the timeline and the expiry rule (US-06). */
final class RequestStatus
{
    public const OPEN = 'open';
    public const ACCEPTED = 'accepted';
    public const BOUGHT = 'bought';
    public const DELIVERED = 'delivered';
    public const CLOSED = 'closed';
    public const EXPIRED = 'expired';
    public const CANCELLED = 'cancelled';

    /** Normal order of the steps; expired and cancelled can only happen while open. */
    public const STEPS = [self::OPEN, self::ACCEPTED, self::BOUGHT, self::DELIVERED, self::CLOSED];

    private const LABELS = [
        self::OPEN => 'Waiting for a helper',
        self::ACCEPTED => 'Accepted by a helper',
        self::BOUGHT => 'Bought',
        self::DELIVERED => 'Delivered',
        self::CLOSED => 'Closed',
        self::EXPIRED => 'Expired',
        self::CANCELLED => 'Cancelled',
    ];

    private const STEP_LABELS = [
        self::OPEN => 'Posted',
        self::ACCEPTED => 'Accepted',
        self::BOUGHT => 'Bought',
        self::DELIVERED => 'Delivered',
        self::CLOSED => 'Closed',
    ];

    public static function label(string $status): string
    {
        return self::LABELS[$status] ?? ucfirst($status);
    }

    /** Still going on (shown under "Active" in My requests). */
    public static function isActive(string $status): bool
    {
        return in_array($status, [self::OPEN, self::ACCEPTED, self::BOUGHT, self::DELIVERED], true);
    }

    /** US-06: an open request whose deadline has passed becomes expired. */
    public static function isOverdue(string $status, DateTimeImmutable $deadline, DateTimeImmutable $now): bool
    {
        return $status === self::OPEN && $deadline < $now;
    }

    /**
     * The steps for the timeline on the detail page, each "done", "current" or "upcoming".
     * An expired or cancelled request shows "Posted" and then where it stopped.
     *
     * @return list<array{label: string, state: string}>
     */
    public static function timeline(string $status): array
    {
        if ($status === self::EXPIRED || $status === self::CANCELLED) {
            return [
                ['label' => self::STEP_LABELS[self::OPEN], 'state' => 'done'],
                ['label' => self::LABELS[$status], 'state' => 'current'],
            ];
        }

        $position = array_search($status, self::STEPS, true);
        $steps = [];
        foreach (self::STEPS as $index => $step) {
            $state = match (true) {
                $index < $position => 'done',
                $index === $position => 'current',
                default => 'upcoming',
            };
            $steps[] = ['label' => self::STEP_LABELS[$step], 'state' => $state];
        }

        return $steps;
    }
}
