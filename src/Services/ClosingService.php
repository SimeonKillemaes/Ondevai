<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Clock;
use OndeVai\Core\Transaction;
use OndeVai\Repositories\AssignmentRepository;
use OndeVai\Repositories\PointsRepository;
use OndeVai\Repositories\RatingRepository;
use OndeVai\Repositories\RequestRepository;
use PDO;
use PDOException;

/**
 * Closing a request (flow 4): the two confirmations (rest of US-16), points (US-17)
 * and the mutual rating (US-25).
 */
final class ClosingService
{
    private const UNIQUE_VIOLATION = '23505';

    public function __construct(
        private readonly PDO $db,
        private readonly RequestRepository $requests,
        private readonly AssignmentRepository $assignments,
        private readonly PointsRepository $points,
        private readonly RatingRepository $ratings,
        private readonly Clock $clock,
        private readonly PointsService $pointsRules = new PointsService(),
        private readonly RatingRules $ratingRules = new RatingRules(),
    ) {
    }

    /** Step 1, the requester: "I have paid and received my groceries". Null when saved, otherwise the reason. */
    public function confirmPaidByRequester(int $requesterId, int $requestId): ?string
    {
        $state = $this->assignments->findForClosing($requestId);
        if ($state === null || (int) $state['requester_id'] !== $requesterId || $state['helper_id'] === null) {
            return 'This request does not exist.';
        }

        $reason = ClosingRules::requesterCannotConfirm($state);
        if ($reason !== null) {
            return $reason;
        }

        // The UPDATE checks everything again, so a double click cannot confirm twice
        return $this->assignments->confirmByRequester($requestId, $requesterId) ? null : 'You have already confirmed.';
    }

    /**
     * Step 2, the helper: "Payment received". Closes the request and decides the points, all in
     * one transaction. Returns the points result (a PointsService constant) or the reason it could not close.
     *
     * @return array{error: ?string, pointsResult: ?string}
     */
    public function confirmPaymentReceived(int $helperId, int $requestId): array
    {
        $state = $this->assignments->findForClosing($requestId);
        if ($state === null || $state['helper_id'] === null || (int) $state['helper_id'] !== $helperId) {
            return ['error' => 'This delivery does not exist.', 'pointsResult' => null];
        }

        $reason = ClosingRules::helperCannotConfirm($state);
        if ($reason !== null) {
            return ['error' => $reason, 'pointsResult' => null];
        }

        try {
            $result = Transaction::run($this->db, fn (): ?string => $this->closeWithPoints($requestId, $helperId));
        } catch (PDOException $exception) {
            // The unique request_id in points_ledger: credited already, so it was closed already
            if ($exception->getCode() === self::UNIQUE_VIOLATION) {
                return ['error' => 'This request is already closed.', 'pointsResult' => null];
            }
            throw $exception;
        }

        return $result === null
            ? ['error' => 'This request is already closed.', 'pointsResult' => null]
            : ['error' => null, 'pointsResult' => $result];
    }

    /** Inside the transaction. Null when the request was not (or no longer) waiting to be closed. */
    private function closeWithPoints(int $requestId, int $helperId): ?string
    {
        // Atomic "WHERE status = 'delivered'": of two confirmations at the same moment, only the first closes
        if (!$this->requests->markClosed($requestId, $helperId)) {
            return null;
        }

        // Count this helper's earlier rewards one closing at a time (no 6th credit by two parallel closings)
        $this->points->lockHelper($helperId);
        $state = $this->assignments->findForClosing($requestId);
        $now = $this->clock->now();
        [$monthStart, $monthEnd] = PointsService::monthRange($now);
        [$weekStart, $weekEnd] = PointsService::weekRange($now);

        $decision = $this->pointsRules->decide(
            (bool) $state['amount_verified'],
            (string) $state['amount'],
            $this->points->countForPair($helperId, (int) $state['requester_id'], $monthStart, $monthEnd),
            $this->points->countForHelper($helperId, $weekStart, $weekEnd),
        );

        $this->assignments->setHelperConfirmed($requestId, $decision['result']);
        if ($decision['points'] > 0) {
            $this->points->credit($helperId, $requestId, $decision['points'], $now);
        }

        return $decision['result'];
    }

    /**
     * US-25: rate the other side of a closed request once.
     *
     * @param array{stars: string, comment: string} $input
     * @return array<string, string> errors; empty when saved
     */
    public function rate(int $raterId, int $requestId, array $input): array
    {
        $request = $this->assignments->findForClosing($requestId);
        if ($request === null) {
            return ['rating' => 'This request does not exist.'];
        }

        $result = $this->ratingRules->validate($request, $raterId, $this->ratings->hasRated($requestId, $raterId), $input);
        if ($result['errors'] !== []) {
            return $result['errors'];
        }

        try {
            $this->ratings->create($requestId, $raterId, $result['toUserId'], $result['stars'], $result['comment']);
        } catch (PDOException $exception) {
            // unique (request_id, from_user_id): a second rating at the same moment
            if ($exception->getCode() === self::UNIQUE_VIOLATION) {
                return ['rating' => 'You have already rated this request.'];
            }
            throw $exception;
        }

        return [];
    }

    /** @return list<array<string, mixed>> */
    public function ratingsFor(int $requestId): array
    {
        return $this->ratings->forRequest($requestId);
    }
}
