<?php

declare(strict_types=1);

namespace OndeVai\Services;

use DateTimeImmutable;
use DateTimeZone;
use OndeVai\Core\SystemClock;

/**
 * Points for a closed request (US-17). Pure: no database. The counts of earlier rewarded
 * deliveries are looked up by the caller, inside the transaction that closes the request.
 *
 * Rules, checked in this order (the first that fails is the reason shown):
 *   1. the amount is verified by Continente
 *   2. the amount is at least €10.00
 *   3. this requester–helper pair has fewer than 5 rewarded deliveries this calendar month
 *   4. the helper has fewer than 5 rewarded deliveries this week (Monday–Sunday)
 * Months and weeks are counted in Europe/Lisbon time.
 */
final class PointsService
{
    public const POINTS_PER_DELIVERY = 100;
    public const POINTS_PER_EURO = 100;
    public const MINIMUM_CENTS = 1000;          // €10.00
    public const PAIR_MONTHLY_LIMIT = 5;
    public const HELPER_WEEKLY_LIMIT = 5;

    // Stored in assignments.points_result
    public const CREDITED = 'credited';
    public const NOT_VERIFIED = 'not_verified';
    public const UNDER_MINIMUM = 'under_minimum';
    public const PAIR_MONTHLY_LIMIT_REACHED = 'pair_monthly_limit';
    public const HELPER_WEEKLY_LIMIT_REACHED = 'helper_weekly_limit';

    /**
     * @param int $pairRewardedThisMonth rewarded deliveries of this helper for this requester this month, before this one
     * @param int $helperRewardedThisWeek rewarded deliveries of this helper this week, before this one
     * @return array{result: string, points: int}
     */
    public function decide(bool $amountVerified, string $amount, int $pairRewardedThisMonth, int $helperRewardedThisWeek): array
    {
        $result = match (true) {
            !$amountVerified => self::NOT_VERIFIED,
            self::toCents($amount) < self::MINIMUM_CENTS => self::UNDER_MINIMUM,
            $pairRewardedThisMonth >= self::PAIR_MONTHLY_LIMIT => self::PAIR_MONTHLY_LIMIT_REACHED,
            $helperRewardedThisWeek >= self::HELPER_WEEKLY_LIMIT => self::HELPER_WEEKLY_LIMIT_REACHED,
            default => self::CREDITED,
        };

        return ['result' => $result, 'points' => $result === self::CREDITED ? self::POINTS_PER_DELIVERY : 0];
    }

    /**
     * The calendar month around $at in Lisbon time: [first day 00:00, first day of next month 00:00).
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} start (included) and end (not included)
     */
    public static function monthRange(DateTimeImmutable $at): array
    {
        $start = self::inLisbon($at)->modify('first day of this month')->setTime(0, 0);

        return [$start, $start->modify('first day of next month')];
    }

    /**
     * The week around $at in Lisbon time: [Monday 00:00, next Monday 00:00).
     *
     * @return array{0: DateTimeImmutable, 1: DateTimeImmutable} start (included) and end (not included)
     */
    public static function weekRange(DateTimeImmutable $at): array
    {
        $local = self::inLisbon($at);
        $daysSinceMonday = (int) $local->format('N') - 1; // N: Monday = 1 … Sunday = 7
        $start = $local->setTime(0, 0)->modify("-$daysSinceMonday days");

        return [$start, $start->modify('+7 days')];
    }

    /** What the helper sees on the delivery page. */
    public static function message(string $result, string $requesterFirstName): string
    {
        return match ($result) {
            self::CREDITED => '+' . self::POINTS_PER_DELIVERY . ' points',
            self::NOT_VERIFIED => 'No points: the amount is not verified by Continente',
            self::UNDER_MINIMUM => 'No points: amount under €10',
            self::PAIR_MONTHLY_LIMIT_REACHED => 'No points: already ' . self::PAIR_MONTHLY_LIMIT . " rewarded deliveries for $requesterFirstName this month",
            self::HELPER_WEEKLY_LIMIT_REACHED => 'No points: already ' . self::HELPER_WEEKLY_LIMIT . ' rewarded deliveries this week',
            default => 'No points',
        };
    }

    /** 250 points → "€2.50" (100 points = €1). */
    public static function inEuros(int $points): string
    {
        return '€' . number_format($points / self::POINTS_PER_EURO, 2, '.', ',');
    }

    /** "9.99" → 999; whole cents, so €10.00 is never compared as 9.9999999 */
    private static function toCents(string $amount): int
    {
        return (int) round((float) $amount * 100);
    }

    private static function inLisbon(DateTimeImmutable $at): DateTimeImmutable
    {
        return $at->setTimezone(new DateTimeZone(SystemClock::TIMEZONE));
    }
}
