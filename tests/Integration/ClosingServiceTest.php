<?php

declare(strict_types=1);

namespace OndeVai\Tests\Integration;

use OndeVai\Core\SystemClock;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\RequestRepository;
use OndeVai\Services\ClosingService;

/**
 * Closing against the test database (flow 4).
 * Seed: request 8 is delivered: Fernanda (1) asked, Inês (2) helped, €14.20 confirmed by Continente.
 */
final class ClosingServiceTest extends DatabaseTestCase
{
    private const FERNANDA = 1;
    private const INES = 2;
    private const RUI = 3;
    private const REQUEST = 8;

    private ClosingService $closing;

    protected function setUp(): void
    {
        parent::setUp();
        $this->closing = new ClosingService(
            $this->db,
            new RequestRepository($this->db),
            new AssignmentRepository($this->db),
            new PointsRepository($this->db),
            new RatingRepository($this->db),
            new SystemClock(),
        );
    }

    private function statusOf(int $requestId): string
    {
        return (string) $this->fetchValue('SELECT status FROM requests WHERE id = :id', ['id' => $requestId]);
    }

    private function ledgerRows(int $requestId): int
    {
        return (int) $this->fetchValue('SELECT count(*) FROM points_ledger WHERE request_id = :id', ['id' => $requestId]);
    }

    private function closeRequest8(): array
    {
        $this->closing->confirmPaidByRequester(self::FERNANDA, self::REQUEST);

        return $this->closing->confirmPaymentReceived(self::INES, self::REQUEST);
    }

    /** Earlier rewarded deliveries of Inês, now: closed requests with a ledger row each. */
    private function rewardedBefore(int $requesterId, int $count): void
    {
        for ($i = 0; $i < $count; $i++) {
            $id = (int) $this->fetchValue(
                "INSERT INTO requests (requester_id, status, visible_to_all, deadline, request_code)
                 VALUES (:requester, 'closed', true, now(), :code) RETURNING id",
                ['requester' => $requesterId, 'code' => sprintf('PAST%04d', $i + 10 * $requesterId)]
            );
            $this->execute('INSERT INTO points_ledger (user_id, request_id, points) VALUES (:helper, :request, 100)', ['helper' => self::INES, 'request' => $id]);
        }
    }

    // --- the order of the confirmations ---

    public function testRequesterConfirmsOnlyOnce(): void
    {
        $this->assertNull($this->closing->confirmPaidByRequester(self::FERNANDA, self::REQUEST));
        $this->assertNotNull($this->fetchValue('SELECT requester_confirmed_at FROM assignments WHERE request_id = 8'));

        $this->assertSame('You have already confirmed.', $this->closing->confirmPaidByRequester(self::FERNANDA, self::REQUEST));
    }

    public function testOnlyTheRequesterCanConfirmThePayment(): void
    {
        $this->assertNotNull($this->closing->confirmPaidByRequester(self::INES, self::REQUEST));
        $this->assertNull($this->fetchValue('SELECT requester_confirmed_at FROM assignments WHERE request_id = 8'));
    }

    public function testHelperCannotCloseBeforeTheRequesterConfirmed(): void
    {
        $result = $this->closing->confirmPaymentReceived(self::INES, self::REQUEST);

        $this->assertStringContainsString('Wait until the requester', (string) $result['error']);
        $this->assertSame('delivered', $this->statusOf(self::REQUEST));
    }

    public function testRequesterCannotConfirmBeforeDelivery(): void
    {
        // Request 3 is only accepted
        $this->assertNotNull($this->closing->confirmPaidByRequester(self::RUI, 3));
    }

    // --- closing with points ---

    public function testBothConfirmationsCloseTheRequestAndCreditPoints(): void
    {
        $result = $this->closeRequest8();

        $this->assertSame(['error' => null, 'pointsResult' => 'credited'], $result);
        $this->assertSame('closed', $this->statusOf(self::REQUEST));
        $this->assertSame(100, $this->fetchValue('SELECT points FROM points_ledger WHERE request_id = 8 AND user_id = 2'));
        $row = $this->db->query('SELECT helper_confirmed_at IS NOT NULL AS confirmed, points_result FROM assignments WHERE request_id = 8')->fetch();
        $this->assertSame(['confirmed' => true, 'points_result' => 'credited'], $row);
    }

    public function testClosingTwiceCreditsOnce(): void
    {
        $this->closeRequest8();

        $second = $this->closing->confirmPaymentReceived(self::INES, self::REQUEST);

        $this->assertSame('This request is already closed.', $second['error']);
        $this->assertSame(1, $this->ledgerRows(self::REQUEST));
    }

    public function testAmountUnder10EurosClosesWithoutPointsAndStoresTheReason(): void
    {
        $this->execute('UPDATE assignments SET amount = 9.99 WHERE request_id = 8');

        $this->assertSame('under_minimum', $this->closeRequest8()['pointsResult']);
        $this->assertSame('closed', $this->statusOf(self::REQUEST));
        $this->assertSame(0, $this->ledgerRows(self::REQUEST));
        $this->assertSame('under_minimum', $this->fetchValue('SELECT points_result FROM assignments WHERE request_id = 8'));
    }

    public function testUnverifiedAmountClosesWithoutPoints(): void
    {
        $this->execute('UPDATE assignments SET amount_verified = false, verified_by = NULL WHERE request_id = 8');

        $this->assertSame('not_verified', $this->closeRequest8()['pointsResult']);
        $this->assertSame(0, $this->ledgerRows(self::REQUEST));
    }

    public function testThe5thRewardedDeliveryForThePairThisMonthStillEarnsPoints(): void
    {
        $this->execute('DELETE FROM points_ledger'); // start counting from zero
        $this->rewardedBefore(self::FERNANDA, 4);

        $this->assertSame('credited', $this->closeRequest8()['pointsResult']);
    }

    public function testThe6thRewardedDeliveryForThePairThisMonthEarnsNoPoints(): void
    {
        $this->execute('DELETE FROM points_ledger');
        $this->rewardedBefore(self::FERNANDA, 5);

        $this->assertSame('pair_monthly_limit', $this->closeRequest8()['pointsResult']);
        $this->assertSame(0, $this->ledgerRows(self::REQUEST));
    }

    public function testThe6thRewardedDeliveryThisWeekEarnsNoPoints(): void
    {
        // 5 rewards this week for other requesters (Rui and Marta): the pair limit with Fernanda is not reached
        $this->execute('DELETE FROM points_ledger');
        $this->rewardedBefore(self::RUI, 3);
        $this->rewardedBefore(4, 2);

        $this->assertSame('helper_weekly_limit', $this->closeRequest8()['pointsResult']);
        $this->assertSame(0, $this->ledgerRows(self::REQUEST));
    }

    public function testRewardsOfLastWeekDoNotCountForThisWeek(): void
    {
        $this->execute('DELETE FROM points_ledger');
        $this->rewardedBefore(self::RUI, 5);
        $this->execute("UPDATE points_ledger SET created_at = now() - interval '8 days'");

        $this->assertSame('credited', $this->closeRequest8()['pointsResult']);
    }

    public function testDiscountsUsedDoNotCountTowardsTheLimits(): void
    {
        // 6 discounts used this week: they are not rewarded deliveries
        $this->execute('DELETE FROM points_ledger');
        for ($i = 0; $i < 6; $i++) {
            $this->execute("INSERT INTO points_ledger (user_id, kind, store_id, points) VALUES (2, 'discount_used', 1, -100)");
        }

        $this->assertSame('credited', $this->closeRequest8()['pointsResult']);
    }

    public function testBalanceIsEarnedMinusUsedAndTheHistoryShowsBoth(): void
    {
        $points = new PointsRepository($this->db);

        // Seed: 7 deliveries (+700) and one discount used (-500)
        $this->assertSame(200, $points->balanceOf(self::INES));

        $this->closeRequest8();

        $this->assertSame(300, $points->balanceOf(self::INES));
        $history = $points->historyOf(self::INES);
        $this->assertSame(['delivery', 100, 'Fernanda', 'Continente Matosinhos'], [
            $history[0]['kind'], $history[0]['points'], $history[0]['requester_first_name'], $history[0]['store_name'],
        ]);
        $used = array_values(array_filter($history, fn (array $row): bool => $row['kind'] === 'discount_used'));
        $this->assertSame([-500, 'Continente Matosinhos'], [$used[0]['points'], $used[0]['store_name']]);
    }

    // --- rating ---

    public function testRatingBeforeClosingIsRefused(): void
    {
        $errors = $this->closing->rate(self::FERNANDA, self::REQUEST, ['stars' => '5', 'comment' => '']);

        $this->assertSame('You can rate once the request is closed.', $errors['rating']);
    }

    public function testBothSidesRateEachOtherOnce(): void
    {
        $this->closeRequest8();

        $this->assertSame([], $this->closing->rate(self::FERNANDA, self::REQUEST, ['stars' => '4', 'comment' => 'Quick and friendly']));
        $this->assertSame([], $this->closing->rate(self::INES, self::REQUEST, ['stars' => '5', 'comment' => '']));
        $this->assertSame('You have already rated this request.', $this->closing->rate(self::FERNANDA, self::REQUEST, ['stars' => '1', 'comment' => ''])['rating']);

        $ratings = $this->closing->ratingsFor(self::REQUEST);
        $this->assertCount(2, $ratings);
        // Inês had one 5-star rating in the seed, now also a 4
        $this->assertSame(['average' => '4.5', 'count' => 2], (new RatingRepository($this->db))->averageOf(self::INES));
    }

    public function testSomeoneElseCannotRate(): void
    {
        $this->closeRequest8();

        $this->assertArrayHasKey('rating', $this->closing->rate(self::RUI, self::REQUEST, ['stars' => '1', 'comment' => '']));
        $this->assertSame(0, (int) $this->fetchValue('SELECT count(*) FROM ratings WHERE request_id = 8'));
    }
}
