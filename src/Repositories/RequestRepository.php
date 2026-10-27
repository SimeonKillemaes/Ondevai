<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use DateTimeImmutable;
use OndeVai\Core\Transaction;
use OndeVai\Services\RequestDraft;
use PDO;

/** All SQL for requests and their items, stores and groups. */
final class RequestRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** Saves the request and everything that belongs to it in one transaction; returns the new id. */
    public function create(int $requesterId, RequestDraft $draft, string $code): int
    {
        return Transaction::run($this->db, function () use ($requesterId, $draft, $code): int {
            $statement = $this->db->prepare(
                "INSERT INTO requests (requester_id, status, visible_to_all, deadline, estimated_total, request_code)
                 VALUES (:requester_id, 'open', :visible_to_all, :deadline, :estimated_total, :request_code)
                 RETURNING id"
            );
            $statement->execute([
                'requester_id' => $requesterId,
                'visible_to_all' => $draft->visibleToAll ? 'true' : 'false',
                'deadline' => $draft->deadline->format(DATE_ATOM),
                'estimated_total' => $draft->estimatedTotal,
                'request_code' => $code,
            ]);
            $requestId = (int) $statement->fetchColumn();

            $this->insertDetails($requestId, $draft);

            return $requestId;
        });
    }

    /**
     * US-28: replaces a request's contents, but only while it is still open.
     * The row is locked first (FOR UPDATE), so a helper cannot accept it halfway through.
     * Returns false (and changes nothing) when the request is not open or not this requester's.
     */
    public function update(int $requestId, int $requesterId, RequestDraft $draft): bool
    {
        return Transaction::run($this->db, function () use ($requestId, $requesterId, $draft): bool {
            $lock = $this->db->prepare(
                'SELECT status FROM requests WHERE id = :id AND requester_id = :requester_id FOR UPDATE'
            );
            $lock->execute(['id' => $requestId, 'requester_id' => $requesterId]);
            if ($lock->fetchColumn() !== 'open') {
                return false;
            }

            $statement = $this->db->prepare(
                'UPDATE requests SET visible_to_all = :visible_to_all, deadline = :deadline, estimated_total = :estimated_total
                  WHERE id = :id'
            );
            $statement->execute([
                'id' => $requestId,
                'visible_to_all' => $draft->visibleToAll ? 'true' : 'false',
                'deadline' => $draft->deadline->format(DATE_ATOM),
                'estimated_total' => $draft->estimatedTotal,
            ]);

            foreach (['request_items', 'request_stores', 'request_groups'] as $table) {
                // table names cannot be parameters; these three are fixed in the code, never user input
                $this->db->prepare("DELETE FROM $table WHERE request_id = :id")->execute(['id' => $requestId]);
            }
            $this->insertDetails($requestId, $draft);

            return true;
        });
    }

    /** Items, stores and groups of a request (used by create and update). */
    private function insertDetails(int $requestId, RequestDraft $draft): void
    {
        $insertItem = $this->db->prepare(
            'INSERT INTO request_items (request_id, position, product, brand, quantity, rule)
             VALUES (:request_id, :position, :product, :brand, :quantity, :rule)'
        );
        foreach ($draft->items as $index => $item) {
            $insertItem->execute([
                'request_id' => $requestId,
                'position' => $index + 1,
                'product' => $item['product'],
                'brand' => $item['brand'],
                'quantity' => $item['quantity'],
                'rule' => $item['rule'],
            ]);
        }

        $insertStore = $this->db->prepare('INSERT INTO request_stores (request_id, store_id) VALUES (:request_id, :store_id)');
        foreach ($draft->storeIds as $storeId) {
            $insertStore->execute(['request_id' => $requestId, 'store_id' => $storeId]);
        }

        $insertGroup = $this->db->prepare('INSERT INTO request_groups (request_id, group_id) VALUES (:request_id, :group_id)');
        foreach ($draft->groupIds as $groupId) {
            $insertGroup->execute(['request_id' => $requestId, 'group_id' => $groupId]);
        }
    }

    public function codeExists(string $code): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM requests WHERE request_code = :code');
        $statement->execute(['code' => $code]);

        return $statement->fetchColumn() !== false;
    }

    /** US-06: open requests whose deadline has passed become expired. Returns how many changed. */
    public function expireOpenBefore(DateTimeImmutable $now): int
    {
        $statement = $this->db->prepare("UPDATE requests SET status = 'expired' WHERE status = 'open' AND deadline < :now");
        $statement->execute(['now' => $now->format(DATE_ATOM)]);

        return $statement->rowCount();
    }

    /**
     * The requester's requests with item count and store names.
     * Active ones first by nearest deadline, then the others newest first.
     *
     * @return list<array<string, mixed>>
     */
    public function listByRequester(int $requesterId): array
    {
        $statement = $this->db->prepare(
            "SELECT r.id, r.status, r.deadline, r.estimated_total, r.request_code, r.created_at,
                    (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
                    (SELECT string_agg(s.name, ', ' ORDER BY s.name)
                       FROM request_stores rs JOIN stores s ON s.id = rs.store_id
                      WHERE rs.request_id = r.id) AS store_names
               FROM requests r
              WHERE r.requester_id = :requester_id
              ORDER BY (r.status IN ('open', 'accepted', 'bought', 'delivered')) DESC,
                       CASE WHEN r.status IN ('open', 'accepted', 'bought', 'delivered') THEN r.deadline END ASC,
                       r.created_at DESC"
        );
        $statement->execute(['requester_id' => $requesterId]);

        return $statement->fetchAll();
    }

    /**
     * The request, only when it belongs to this requester; with the amount once bought.
     *
     * @return array<string, mixed>|null
     */
    public function findForRequester(int $requestId, int $requesterId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT r.*, a.amount, a.amount_verified
               FROM requests r
               LEFT JOIN assignments a ON a.request_id = r.id
              WHERE r.id = :id AND r.requester_id = :requester_id'
        );
        $statement->execute(['id' => $requestId, 'requester_id' => $requesterId]);

        return $statement->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function itemsOf(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT product, brand, quantity, rule, outcome FROM request_items WHERE request_id = :id ORDER BY position'
        );
        $statement->execute(['id' => $requestId]);

        return $statement->fetchAll();
    }

    /** @return list<int> for filling in the edit form */
    public function storeIdsOf(int $requestId): array
    {
        $statement = $this->db->prepare('SELECT store_id FROM request_stores WHERE request_id = :id');
        $statement->execute(['id' => $requestId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<int> for filling in the edit form */
    public function groupIdsOf(int $requestId): array
    {
        $statement = $this->db->prepare('SELECT group_id FROM request_groups WHERE request_id = :id');
        $statement->execute(['id' => $requestId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /** @return list<string> */
    public function storeNamesOf(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT s.name FROM request_stores rs JOIN stores s ON s.id = rs.store_id
              WHERE rs.request_id = :id ORDER BY s.name'
        );
        $statement->execute(['id' => $requestId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /** @return list<string> */
    public function groupNamesOf(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT g.name FROM request_groups rg JOIN user_groups g ON g.id = rg.group_id
              WHERE rg.request_id = :id ORDER BY g.name'
        );
        $statement->execute(['id' => $requestId]);

        return $statement->fetchAll(PDO::FETCH_COLUMN);
    }

    /** US-22: true when the request was open and belonged to this requester, and is now cancelled. */
    public function cancelOpenByRequester(int $requestId, int $requesterId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE requests SET status = 'cancelled', cancel_reason = 'by_requester'
              WHERE id = :id AND requester_id = :requester_id AND status = 'open'"
        );
        $statement->execute(['id' => $requestId, 'requester_id' => $requesterId]);

        return $statement->rowCount() === 1;
    }
}
