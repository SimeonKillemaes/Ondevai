<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use DateTimeImmutable;
use PDO;

/**
 * All SQL for points_ledger: one row per rewarded delivery (kind "delivery", +points) or per
 * discount used at Continente (kind "discount_used", -points, simulated). Balance = sum of the rows.
 */
final class PointsRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Locks the helper's user row until the end of the transaction, so two of their deliveries
     * closing at the same moment are counted one after the other (no 6th credit in a week).
     */
    public function lockHelper(int $helperId): void
    {
        $this->db->prepare('SELECT 1 FROM users WHERE id = :id FOR UPDATE')->execute(['id' => $helperId]);
    }

    /** Rewarded deliveries of this helper for this requester between $from (included) and $to (not included). */
    public function countForPair(int $helperId, int $requesterId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $statement = $this->db->prepare(
            "SELECT count(*) FROM points_ledger p JOIN requests r ON r.id = p.request_id
              WHERE p.user_id = :helper_id AND p.kind = 'delivery' AND r.requester_id = :requester_id
                AND p.created_at >= :from AND p.created_at < :to"
        );
        $statement->execute([
            'helper_id' => $helperId,
            'requester_id' => $requesterId,
            'from' => $from->format(DATE_ATOM),
            'to' => $to->format(DATE_ATOM),
        ]);

        return (int) $statement->fetchColumn();
    }

    /** Rewarded deliveries of this helper between $from (included) and $to (not included). */
    public function countForHelper(int $helperId, DateTimeImmutable $from, DateTimeImmutable $to): int
    {
        $statement = $this->db->prepare(
            "SELECT count(*) FROM points_ledger
              WHERE user_id = :helper_id AND kind = 'delivery' AND created_at >= :from AND created_at < :to"
        );
        $statement->execute(['helper_id' => $helperId, 'from' => $from->format(DATE_ATOM), 'to' => $to->format(DATE_ATOM)]);

        return (int) $statement->fetchColumn();
    }

    /** The unique request_id makes a second credit for the same request impossible. */
    public function credit(int $helperId, int $requestId, int $points, DateTimeImmutable $at): void
    {
        $this->db->prepare(
            "INSERT INTO points_ledger (user_id, kind, request_id, points, created_at)
             VALUES (:user_id, 'delivery', :request_id, :points, :created_at)"
        )->execute(['user_id' => $helperId, 'request_id' => $requestId, 'points' => $points, 'created_at' => $at->format(DATE_ATOM)]);
    }

    public function balanceOf(int $userId): int
    {
        $statement = $this->db->prepare('SELECT coalesce(sum(points), 0) FROM points_ledger WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return (int) $statement->fetchColumn();
    }

    /**
     * The points history for the rewards page, newest first: credited deliveries (with the requester
     * and the store of the Continente confirmation) and discounts used (with the store).
     *
     * @return list<array{kind: string, created_at: string, points: int, requester_first_name: ?string, store_name: ?string}>
     */
    public function historyOf(int $userId): array
    {
        $statement = $this->db->prepare(
            "SELECT p.kind, p.created_at, p.points,
                    split_part(u.name, ' ', 1) AS requester_first_name,
                    coalesce(used_at.name, paid_at.name) AS store_name
               FROM points_ledger p
               LEFT JOIN requests r ON r.id = p.request_id
               LEFT JOIN users u ON u.id = r.requester_id
               LEFT JOIN till_transactions t ON t.request_id = p.request_id
               LEFT JOIN stores paid_at ON paid_at.id = t.store_id
               LEFT JOIN stores used_at ON used_at.id = p.store_id
              WHERE p.user_id = :user_id
              ORDER BY p.created_at DESC"
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }
}
