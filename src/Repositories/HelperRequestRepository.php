<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/**
 * Read-only SQL for the API endpoints 3.1 and 3.3 (what Distill may see of a helper's requests).
 * The requester's first name is cut out in SQL, so the full name never leaves the database.
 */
final class HelperRequestRepository
{
    /** First word of the name, e.g. "Joana Silva" → "Joana" (same rule as ConnectionService::firstName). */
    private const FIRST_NAME = "split_part(trim(u.name), ' ', 1)";

    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * 3.1: the requests this helper has accepted and not yet bought, oldest acceptance first.
     *
     * @return list<array{id: int, code: string, status: string, requester_first_name: string, accepted_at: string, deadline: string}>
     */
    public function acceptedByHelper(int $helperId): array
    {
        $statement = $this->db->prepare(
            'SELECT r.id, r.request_code AS code, r.status, ' . self::FIRST_NAME . " AS requester_first_name,
                    a.accepted_at, r.deadline
               FROM requests r
               JOIN assignments a ON a.request_id = r.id
               JOIN users u ON u.id = r.requester_id
              WHERE a.helper_id = :helper_id AND r.status = 'accepted'
              ORDER BY a.accepted_at, r.id"
        );
        $statement->execute(['helper_id' => $helperId]);

        return $statement->fetchAll();
    }

    /**
     * The allowed stores of several requests in one query.
     *
     * @param list<int> $requestIds
     * @return list<array{request_id: int, id: int, name: string}>
     */
    public function storesOf(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }
        $statement = $this->db->prepare(
            'SELECT rs.request_id, s.id, s.name
               FROM request_stores rs
               JOIN stores s ON s.id = rs.store_id
              WHERE rs.request_id = ANY (CAST(:ids AS integer[]))
              ORDER BY rs.request_id, s.name'
        );
        $statement->execute(['ids' => self::idArray($requestIds)]);

        return $statement->fetchAll();
    }

    /**
     * The items of several requests in one query, in the order the requester typed them.
     *
     * @param list<int> $requestIds
     * @return list<array{request_id: int, id: int, position: int, product: string, brand: ?string, rule: string, quantity: int}>
     */
    public function itemsOf(array $requestIds): array
    {
        if ($requestIds === []) {
            return [];
        }
        $statement = $this->db->prepare(
            'SELECT request_id, id, position, product, brand, rule, quantity
               FROM request_items
              WHERE request_id = ANY (CAST(:ids AS integer[]))
              ORDER BY request_id, position, id'
        );
        $statement->execute(['ids' => self::idArray($requestIds)]);

        return $statement->fetchAll();
    }

    /**
     * 3.3: one request by its code, with its helper (null when nobody accepted it).
     *
     * @return array{code: string, status: string, requester_first_name: string, helper_id: ?int, amount: ?string, repaid: bool, updated_at: string}|null
     */
    public function statusByCode(string $code): ?array
    {
        $statement = $this->db->prepare(
            'SELECT r.request_code AS code, r.status, ' . self::FIRST_NAME . ' AS requester_first_name,
                    a.helper_id, a.amount, (a.requester_confirmed_at IS NOT NULL) AS repaid, r.updated_at
               FROM requests r
               JOIN users u ON u.id = r.requester_id
               LEFT JOIN assignments a ON a.request_id = r.id
              WHERE r.request_code = :code'
        );
        $statement->execute(['code' => $code]);

        return $statement->fetch() ?: null;
    }

    /** [3, 32] → "{3,32}", a PostgreSQL array literal (only integers, so nothing to escape). */
    private static function idArray(array $ids): string
    {
        return '{' . implode(',', array_map('intval', $ids)) . '}';
    }
}
