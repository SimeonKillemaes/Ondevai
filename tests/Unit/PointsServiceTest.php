<?php

declare(strict_types=1);

namespace OndeVai\Tests\Unit;

use DateTimeImmutable;
use DateTimeZone;
use OndeVai\Services\PointsService;
use PHPUnit\Framework\TestCase;

/** Points for a closed request (US-17), with all boundaries. */
final class PointsServiceTest extends TestCase
{
    private PointsService $points;

    protected function setUp(): void
    {
        $this->points = new PointsService();
    }

    private function decide(bool $verified = true, string $amount = '23.47', int $pairThisMonth = 0, int $helperThisWeek = 0): array
    {
        return $this->points->decide($verified, $amount, $pairThisMonth, $helperThisWeek);
    }

    private static function lisbon(string $time): DateTimeImmutable
    {
        return new DateTimeImmutable($time, new DateTimeZone('Europe/Lisbon'));
    }

    // --- the four rules ---

    public function testAVerifiedDeliveryEarns100Points(): void
    {
        $this->assertSame(['result' => 'credited', 'points' => 100], $this->decide());
    }

    public function testExactly10EurosEarnsPoints(): void
    {
        $this->assertSame(100, $this->decide(amount: '10.00')['points']);
    }

    public function test9Euros99EarnsNoPoints(): void
    {
        $this->assertSame(['result' => 'under_minimum', 'points' => 0], $this->decide(amount: '9.99'));
    }

    public function testAnUnverifiedAmountEarnsNoPoints(): void
    {
        $this->assertSame(['result' => 'not_verified', 'points' => 0], $this->decide(verified: false, amount: '50.00'));
    }

    public function testThe5thRewardedDeliveryForAPairThisMonthStillEarnsPoints(): void
    {
        // 4 earlier rewarded deliveries for this requester this month: this is the 5th
        $this->assertSame(100, $this->decide(pairThisMonth: 4)['points']);
    }

    public function testThe6thRewardedDeliveryForAPairThisMonthEarnsNoPoints(): void
    {
        $this->assertSame(['result' => 'pair_monthly_limit', 'points' => 0], $this->decide(pairThisMonth: 5));
    }

    public function testThe5thRewardedDeliveryThisWeekStillEarnsPoints(): void
    {
        $this->assertSame(100, $this->decide(helperThisWeek: 4)['points']);
    }

    public function testThe6thRewardedDeliveryThisWeekEarnsNoPoints(): void
    {
        $this->assertSame(['result' => 'helper_weekly_limit', 'points' => 0], $this->decide(helperThisWeek: 5));
    }

    public function testWhenSeveralRulesFailTheFirstIsTheReason(): void
    {
        $this->assertSame('not_verified', $this->decide(verified: false, amount: '5.00', pairThisMonth: 9, helperThisWeek: 9)['result']);
        $this->assertSame('under_minimum', $this->decide(amount: '5.00', pairThisMonth: 9, helperThisWeek: 9)['result']);
        $this->assertSame('pair_monthly_limit', $this->decide(pairThisMonth: 5, helperThisWeek: 5)['result']);
    }

    // --- weeks and months in Lisbon time ---

    public function testSundayNightAndMondayMorningAreInDifferentWeeks(): void
    {
        [$sundayWeek] = PointsService::weekRange(self::lisbon('2026-11-01 23:59'));  // Sunday
        [$mondayWeek] = PointsService::weekRange(self::lisbon('2026-11-02 00:01'));  // Monday

        $this->assertSame('2026-10-26 00:00', $sundayWeek->format('Y-m-d H:i'));
        $this->assertSame('2026-11-02 00:00', $mondayWeek->format('Y-m-d H:i'));
    }

    public function testAWeekRunsFromMondayToMondayInLisbonTime(): void
    {
        [$start, $end] = PointsService::weekRange(self::lisbon('2026-10-28 15:00')); // Wednesday

        $this->assertSame('Mon 2026-10-26 00:00 Europe/Lisbon', $start->format('D Y-m-d H:i e'));
        $this->assertSame('Mon 2026-11-02 00:00', $end->format('D Y-m-d H:i'));
    }

    public function testTheWeekIsCountedInLisbonTimeNotUtc(): void
    {
        // Monday 31 August 00:30 in Lisbon (summer time) is still Sunday 23:30 in UTC
        $moment = new DateTimeImmutable('2026-08-30 23:30', new DateTimeZone('UTC'));

        [$start] = PointsService::weekRange($moment);

        $this->assertSame('2026-08-31 00:00', $start->format('Y-m-d H:i'));
    }

    public function testTheWeekOfTheClockChangeIsStillMondayToMonday(): void
    {
        // Summer time ends on Sunday 25 October 2026: that week is one hour longer
        [$start, $end] = PointsService::weekRange(self::lisbon('2026-10-22 12:00'));

        $this->assertSame('2026-10-19 00:00', $start->format('Y-m-d H:i'));
        $this->assertSame('2026-10-26 00:00', $end->format('Y-m-d H:i'));
        $this->assertSame(7 * 24 * 3600 + 3600, $end->getTimestamp() - $start->getTimestamp());
    }

    public function testTheLastAndFirstDayOfAMonthAreInDifferentMonths(): void
    {
        [$october, $octoberEnd] = PointsService::monthRange(self::lisbon('2026-10-31 23:59'));
        [$november] = PointsService::monthRange(self::lisbon('2026-11-01 00:01'));

        $this->assertSame('2026-10-01 00:00', $october->format('Y-m-d H:i'));
        $this->assertSame('2026-11-01 00:00', $octoberEnd->format('Y-m-d H:i'));
        $this->assertSame('2026-11-01 00:00', $november->format('Y-m-d H:i'));
    }

    public function testTheMonthIsCountedInLisbonTimeNotUtc(): void
    {
        // 1 October 00:30 in Lisbon (summer time) is still 30 September in UTC
        [$start] = PointsService::monthRange(new DateTimeImmutable('2026-09-30 23:30', new DateTimeZone('UTC')));

        $this->assertSame('2026-10-01', $start->format('Y-m-d'));
    }

    // --- texts ---

    public function testMessages(): void
    {
        $this->assertSame('+100 points', PointsService::message('credited', 'Fernanda'));
        $this->assertSame('No points: amount under €10', PointsService::message('under_minimum', 'Fernanda'));
        $this->assertSame('No points: already 5 rewarded deliveries for Fernanda this month', PointsService::message('pair_monthly_limit', 'Fernanda'));
        $this->assertSame('No points: already 5 rewarded deliveries this week', PointsService::message('helper_weekly_limit', 'Fernanda'));
    }

    public function testPointsInEuros(): void
    {
        $this->assertSame('€2.50', PointsService::inEuros(250));
        $this->assertSame('€0.00', PointsService::inEuros(0));
    }
}
