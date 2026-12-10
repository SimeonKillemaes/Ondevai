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
            "SELECT r.id, r.status, r.deadline, r.request_code, a.accepted_at, a.amount, a.amount_verified, a.verified_by,
                    split_part(u.name, ' ', 1) AS requester_first_name,
                    (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
                    (SELECT string_agg(s.name, '|' ORDER BY s.name)
                       FROM request_stores rs JOIN stores s ON s.id = rs.store_id WHERE rs.request_id = r.id) AS store_names,
                    (SELECT count(*) FROM request_stores rs WHERE rs.request_id = r.id) = (SELECT count(*) FROM stores) AS all_stores,
                    EXISTS (SELECT 1 FROM receipt_matches m WHERE m.request_id = r.id) AS receipt_checked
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
            'SELECT r.id, r.status, r.cancel_reason, r.deadline, r.request_code, r.estimated_total, r.requester_id, a.helper_id,
                    a.accepted_at, a.amount, a.amount_verified, a.verified_by, a.delivered_at,
                    a.requester_confirmed_at, a.helper_confirmed_at, a.points_result,
                    u.name AS requester_name, u.address AS requester_address, u.postcode AS requester_postcode,
                    (SELECT round(avg(stars), 1) FROM ratings WHERE to_user_id = r.requester_id) AS requester_rating,
                    (SELECT count(*) FROM ratings WHERE to_user_id = r.requester_id) AS requester_rating_count,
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

    /** The amount paid; verified = confirmed by Continente (simulated). */
    /** Payment reported in OndeVai; verified only when the simulated Continente till confirmed it. */
    public function setAmount(int $requestId, string $amount, bool $verified): void
    {
        $this->db->prepare(
            'UPDATE assignments SET amount = :amount, amount_verified = :verified, verified_by = :verified_by
              WHERE request_id = :request_id'
        )->execute([
            'amount' => $amount,
            'verified' => $verified ? 'true' : 'false',
            'verified_by' => $verified ? 'continente_simulation' : null,
            'request_id' => $requestId,
        ]);
    }

    /** API 3.2: the amount from a passed Distill receipt check counts as verified (points rules unchanged). */
    public function setReceiptCheckedAmount(int $requestId, string $amount): void
    {
        $this->db->prepare(
            "UPDATE assignments SET amount = :amount, amount_verified = true, verified_by = 'distill_receipt'
              WHERE request_id = :request_id"
        )->execute(['amount' => $amount, 'request_id' => $requestId]);
    }

    public function setDelivered(int $requestId): void
    {
        $this->db->prepare('UPDATE assignments SET delivered_at = now() WHERE request_id = :request_id')
            ->execute(['request_id' => $requestId]);
    }

    /**
     * What closing needs: the status, both confirmations, the amount and who is who.
     *
     * @return array<string, mixed>|null
     */
    public function findForClosing(int $requestId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT r.id, r.status, r.requester_id, a.helper_id, a.amount, a.amount_verified, a.verified_by,
                    a.requester_confirmed_at, a.helper_confirmed_at, a.points_result
               FROM requests r
               LEFT JOIN assignments a ON a.request_id = r.id
              WHERE r.id = :request_id'
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetch() ?: null;
    }

    /**
     * Step 1 of closing: the requester confirms "I have paid and received my groceries".
     * Only once, only by the requester and only while the request is delivered.
     */
    public function confirmByRequester(int $requestId, int $requesterId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE assignments a SET requester_confirmed_at = now()
               FROM requests r
              WHERE a.request_id = r.id AND r.id = :id AND r.requester_id = :requester_id
                AND r.status = 'delivered' AND a.requester_confirmed_at IS NULL"
        );
        $statement->execute(['id' => $requestId, 'requester_id' => $requesterId]);

        return $statement->rowCount() === 1;
    }

    /** Part of closing: the helper confirmed "Payment received", and why there were (no) points. */
    public function setHelperConfirmed(int $requestId, string $pointsResult): void
    {
        $this->db->prepare('UPDATE assignments SET helper_confirmed_at = now(), points_result = :points_result WHERE request_id = :request_id')
            ->execute(['points_result' => $pointsResult, 'request_id' => $requestId]);
    }

    public function countForRequest(int $requestId): int
    {
        $statement = $this->db->prepare('SELECT count(*) FROM assignments WHERE request_id = :request_id');
        $statement->execute(['request_id' => $requestId]);

        return (int) $statement->fetchColumn();
    }
}
