<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/**
 * All SQL for request_receipt_checks: per request, the last lookup at Distill (API 4.2, at most once
 * every 30 seconds) and what it answered, and the reason the last receipt was refused.
 */
final class ReceiptCheckRepository
{
    public const LOOKUP_INTERVAL_SECONDS = 30;

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * Claims the lookup for this request: true when the last lookup was at least 30 seconds ago (or never).
     * One statement, so two page loads at the same moment cannot both get true.
     */
    public function claimLookup(int $requestId): bool
    {
        $statement = $this->db->prepare(
            "INSERT INTO request_receipt_checks (request_id, last_lookup_at) VALUES (:request_id, now())
             ON CONFLICT (request_id) DO UPDATE SET last_lookup_at = now()
              WHERE request_receipt_checks.last_lookup_at IS NULL
                 OR request_receipt_checks.last_lookup_at <= now() - make_interval(secs => :seconds)
             RETURNING request_id"
        );
        $statement->execute(['request_id' => $requestId, 'seconds' => self::LOOKUP_INTERVAL_SECONDS]);

        return $statement->fetchColumn() !== false;
    }

    public function setLookupStatus(int $requestId, string $status): void
    {
        $this->db->prepare(
            'INSERT INTO request_receipt_checks (request_id, lookup_status) VALUES (:request_id, :status)
             ON CONFLICT (request_id) DO UPDATE SET lookup_status = EXCLUDED.lookup_status'
        )->execute(['request_id' => $requestId, 'status' => $status]);
    }

    /** Saves why OndeVai refused a receipt for this request (by request code, as Distill sends it). */
    public function recordRefusal(string $requestCode, string $errorCode): void
    {
        $this->db->prepare(
            'INSERT INTO request_receipt_checks (request_id, refusal_code, refused_at)
             SELECT id, :error_code, now() FROM requests WHERE request_code = :code
             ON CONFLICT (request_id) DO UPDATE SET refusal_code = EXCLUDED.refusal_code, refused_at = EXCLUDED.refused_at'
        )->execute(['code' => $requestCode, 'error_code' => $errorCode]);
    }

    /**
     * A new guest session starts with a clean slate: no old refusal and no old lookup answer.
     *
     * @param list<int> $requestIds
     */
    public function clear(array $requestIds): void
    {
        $statement = $this->db->prepare(
            'UPDATE request_receipt_checks SET lookup_status = NULL, refusal_code = NULL, refused_at = NULL WHERE request_id = :request_id'
        );
        foreach ($requestIds as $requestId) {
            $statement->execute(['request_id' => $requestId]);
        }
    }

    /** @return array{lookup_status: ?string, refusal_code: ?string, refused_at: ?string}|null */
    public function stateOf(int $requestId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT lookup_status, refusal_code, refused_at FROM request_receipt_checks WHERE request_id = :request_id'
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetch() ?: null;
    }

    /**
     * What a lookup needs: the request's code and status, its accepted helper (the X-Acting-User of 4.2)
     * and its requester (who may also press "Check again").
     *
     * @return array{id: int, code: string, status: string, requester_id: int, requester_first_name: string, helper_id: int, helper_email: string}|null
     *         null when the request has no accepted helper
     */
    public function requestForLookup(int $requestId): ?array
    {
        $statement = $this->db->prepare(
            "SELECT r.id, r.request_code AS code, r.status, r.requester_id,
                    split_part(trim(q.name), ' ', 1) AS requester_first_name, a.helper_id, u.email AS helper_email
               FROM requests r
               JOIN assignments a ON a.request_id = r.id
               JOIN users u ON u.id = a.helper_id
               JOIN users q ON q.id = r.requester_id
              WHERE r.id = :request_id"
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetch() ?: null;
    }
}
