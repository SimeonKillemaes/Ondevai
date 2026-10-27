<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for assignments: which helper accepted which request, the amount and delivery. */
final class AssignmentRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * My tasks: requests this helper accepted. Still to do first (nearest deadline first),
     * then finished ones (newest first).
     *
     * @return list<array<string, mixed>>
     */
    public function tasksOfHelper(int $helperId): array
    {
        $statement = $this->db->prepare(
            "SELECT r.id, r.status, r.deadline, r.request_code, a.accepted_at, a.amount, a.amount_verified,
                    split_part(u.name, ' ', 1) AS requester_first_name,
                    (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
                    (SELECT string_agg(s.name, ', ' ORDER BY s.name)
                       FROM request_stores rs JOIN stores s ON s.id = rs.store_id WHERE rs.request_id = r.id) AS store_names
               FROM assignments a
               JOIN requests r ON r.id = a.request_id
               JOIN users u ON u.id = r.requester_id
              WHERE a.helper_id = :helper_id
              ORDER BY (r.status IN ('accepted', 'bought', 'delivered')) DESC,
                       CASE WHEN r.status IN ('accepted', 'bought', 'delivered') THEN r.deadline END ASC,
                       a.accepted_at DESC"
        );
        $statement->execute(['helper_id' => $helperId]);

        return $statement->fetchAll();
    }

    /**
     * One task, only for the helper who accepted it. This is the only place a helper gets
     * the requester's street address (US-01, US-09).
     *
     * @return array<string, mixed>|null
     */
    public function findTask(int $requestId, int $helperId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT r.id, r.status, r.deadline, r.request_code, r.estimated_total,
                    a.accepted_at, a.amount, a.amount_verified, a.delivered_at,
                    u.name AS requester_name, u.address AS requester_address, u.postcode AS requester_postcode,
                    h.card_number AS helper_card
               FROM assignments a
               JOIN requests r ON r.id = a.request_id
               JOIN users u ON u.id = r.requester_id
               JOIN users h ON h.id = a.helper_id
              WHERE a.request_id = :request_id AND a.helper_id = :helper_id'
        );
        $statement->execute(['request_id' => $requestId, 'helper_id' => $helperId]);

        return $statement->fetch() ?: null;
    }

    /** The amount paid; verified = it came from the (simulated) till. */
    public function setAmount(int $requestId, string $amount, bool $verified): void
    {
        $this->db->prepare('UPDATE assignments SET amount = :amount, amount_verified = :verified WHERE request_id = :request_id')
            ->execute(['amount' => $amount, 'verified' => $verified ? 'true' : 'false', 'request_id' => $requestId]);
    }

    public function setDelivered(int $requestId): void
    {
        $this->db->prepare('UPDATE assignments SET delivered_at = now() WHERE request_id = :request_id')
            ->execute(['request_id' => $requestId]);
    }

    public function countForRequest(int $requestId): int
    {
        $statement = $this->db->prepare('SELECT count(*) FROM assignments WHERE request_id = :request_id');
        $statement->execute(['request_id' => $requestId]);

        return (int) $statement->fetchColumn();
    }
}
