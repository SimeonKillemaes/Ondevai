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
     * The first statement is the same atomic "WHERE status = 'open'" check as accept and cancel:
     * it locks the row, so an accept at the same moment waits and then finds the request changed,
     * or this update finds it accepted. Returns false (and changes nothing) when it is not open
     * or not this requester's.
     */
    public function update(int $requestId, int $requesterId, RequestDraft $draft): bool
    {
        return Transaction::run($this->db, function () use ($requestId, $requesterId, $draft): bool {
            $statement = $this->db->prepare(
                "UPDATE requests SET visible_to_all = :visible_to_all, deadline = :deadline, estimated_total = :estimated_total
                  WHERE id = :id AND requester_id = :requester_id AND status = 'open'"
            );
            $statement->execute([
                'id' => $requestId,
                'requester_id' => $requesterId,
                'visible_to_all' => $draft->visibleToAll ? 'true' : 'false',
                'deadline' => $draft->deadline->format(DATE_ATOM),
                'estimated_total' => $draft->estimatedTotal,
            ]);
            if ($statement->rowCount() !== 1) {
                return false;
            }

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
        $statement = $this->db->prepare("UPDATE requests SET status = 'expired', updated_at = now() WHERE status = 'open' AND deadline < :now");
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
                    (SELECT a.amount FROM assignments a WHERE a.request_id = r.id) AS amount,
                    (SELECT split_part(u.name, ' ', 1) FROM assignments a JOIN users u ON u.id = a.helper_id
                      WHERE a.request_id = r.id) AS helper_first_name,
                    (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
                    (SELECT string_agg(s.name, '|' ORDER BY s.name)
                       FROM request_stores rs JOIN stores s ON s.id = rs.store_id
                      WHERE rs.request_id = r.id) AS store_names,
                    (SELECT count(*) FROM request_stores rs WHERE rs.request_id = r.id) = (SELECT count(*) FROM stores) AS all_stores,
                    EXISTS (SELECT 1 FROM receipt_matches m WHERE m.request_id = r.id) AS receipt_checked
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
            'SELECT r.*, a.helper_id, a.amount, a.amount_verified, a.verified_by, a.requester_confirmed_at, a.helper_confirmed_at,
                    h.name AS helper_name,
                    (SELECT round(avg(stars), 1) FROM ratings WHERE to_user_id = a.helper_id) AS helper_rating,
                    (SELECT count(*) FROM ratings WHERE to_user_id = a.helper_id) AS helper_rating_count
               FROM requests r
               LEFT JOIN assignments a ON a.request_id = r.id
               LEFT JOIN users h ON h.id = a.helper_id
              WHERE r.id = :id AND r.requester_id = :requester_id'
        );
        $statement->execute(['id' => $requestId, 'requester_id' => $requesterId]);

        return $statement->fetch() ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function itemsOf(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, product, brand, quantity, rule, outcome FROM request_items WHERE request_id = :id ORDER BY position'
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

    /** @return list<array{id: int, name: string}> the stores of a request, by name */
    public function storesOf(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT s.id, s.name FROM request_stores rs JOIN stores s ON s.id = rs.store_id
              WHERE rs.request_id = :id ORDER BY s.name'
        );
        $statement->execute(['id' => $requestId]);

        return $statement->fetchAll();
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

    // --- Helping (flow 3) ---

    /**
     * Columns a helper may see: never the requester's address. The requester's coordinates
     * and their usual store's coordinates are only used to calculate the distance.
     */
    private const HELPER_VIEW = "
        SELECT r.id, r.status, r.requester_id, r.deadline, r.estimated_total, r.visible_to_all,
               split_part(u.name, ' ', 1) AS requester_first_name,
               u.latitude AS requester_latitude, u.longitude AS requester_longitude,
               hs.latitude AS home_store_latitude, hs.longitude AS home_store_longitude,
               (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
               (SELECT string_agg(s.name, '|' ORDER BY s.name)
                  FROM request_stores rs JOIN stores s ON s.id = rs.store_id WHERE rs.request_id = r.id) AS store_names,
                    (SELECT count(*) FROM request_stores rs WHERE rs.request_id = r.id) = (SELECT count(*) FROM stores) AS all_stores,
               (SELECT string_agg(rs.store_id::text, ',') FROM request_stores rs WHERE rs.request_id = r.id) AS store_id_list,
               (SELECT string_agg(rg.group_id::text, ',') FROM request_groups rg WHERE rg.request_id = r.id) AS group_id_list,
               (SELECT round(avg(stars), 1) FROM ratings WHERE to_user_id = r.requester_id) AS requester_rating,
               (SELECT count(*) FROM ratings WHERE to_user_id = r.requester_id) AS requester_rating_count
          FROM requests r
          JOIN users u ON u.id = r.requester_id
          JOIN stores hs ON hs.id = u.home_store_id";

    /**
     * Open, unexpired requests of other users that allow this store. Who may see which one
     * (everyone / group members) is decided by FeedRules, so that rule lives in one place.
     *
     * @return list<array<string, mixed>>
     */
    public function openForFeed(int $helperId, int $storeId, DateTimeImmutable $now): array
    {
        $statement = $this->db->prepare(self::HELPER_VIEW . "
            WHERE r.status = 'open' AND r.deadline > :now AND r.requester_id <> :helper_id
              AND EXISTS (SELECT 1 FROM request_stores rs WHERE rs.request_id = r.id AND rs.store_id = :store_id)");
        $statement->execute(['now' => $now->format(DATE_ATOM), 'helper_id' => $helperId, 'store_id' => $storeId]);

        return array_map([$this, 'withIdLists'], $statement->fetchAll());
    }

    /** One request as a helper sees it (any status); visibility is checked by the caller. */
    public function findForHelper(int $requestId): ?array
    {
        $statement = $this->db->prepare(self::HELPER_VIEW . ' WHERE r.id = :id');
        $statement->execute(['id' => $requestId]);
        $row = $statement->fetch();

        return $row ? $this->withIdLists($row) : null;
    }

    /**
     * US-09: accept in one transaction. The UPDATE only changes the request when it is still open,
     * not the helper's own, before its deadline and visible to this helper; it also locks the row,
     * so of two helpers at the same moment only the first changes it. Then the assignment is saved;
     * its unique request_id is a second safety net.
     * Returns false when the request could not be accepted (nothing is saved).
     */
    public function accept(int $requestId, int $helperId, DateTimeImmutable $now): bool
    {
        return Transaction::run($this->db, function () use ($requestId, $helperId, $now): bool {
            $statement = $this->db->prepare(
                "UPDATE requests r SET status = 'accepted', updated_at = now()
                  WHERE r.id = :id AND r.status = 'open' AND r.requester_id <> :helper_id AND r.deadline > :now
                    AND (r.visible_to_all OR EXISTS (
                        SELECT 1 FROM request_groups rg JOIN group_members gm ON gm.group_id = rg.group_id
                         WHERE rg.request_id = r.id AND gm.user_id = :member_id))"
            );
            $statement->execute([
                'id' => $requestId,
                'helper_id' => $helperId,
                'member_id' => $helperId,
                'now' => $now->format(DATE_ATOM),
            ]);
            if ($statement->rowCount() !== 1) {
                return false;
            }

            $this->db->prepare('INSERT INTO assignments (request_id, helper_id) VALUES (:request_id, :helper_id)')
                ->execute(['request_id' => $requestId, 'helper_id' => $helperId]);

            return true;
        });
    }

    /**
     * Saves the checklist, but only while the request is accepted (not after checkout).
     *
     * @param array<int, string> $outcomes item id => outcome
     */
    public function saveOutcomes(int $requestId, array $outcomes): bool
    {
        return Transaction::run($this->db, function () use ($requestId, $outcomes): bool {
            // Locks the request, so checkout cannot happen halfway through saving the checklist
            $lock = $this->db->prepare("SELECT 1 FROM requests WHERE id = :id AND status = 'accepted' FOR UPDATE");
            $lock->execute(['id' => $requestId]);
            if ($lock->fetchColumn() === false) {
                return false;
            }

            $update = $this->db->prepare('UPDATE request_items SET outcome = :outcome WHERE id = :id AND request_id = :request_id');
            foreach ($outcomes as $itemId => $outcome) {
                $update->execute(['outcome' => $outcome, 'id' => $itemId, 'request_id' => $requestId]);
            }

            return true;
        });
    }

    /** accepted → bought (when the payment is reported). */
    public function markBought(int $requestId): bool
    {
        $statement = $this->db->prepare("UPDATE requests SET status = 'bought', updated_at = now() WHERE id = :id AND status = 'accepted'");
        $statement->execute(['id' => $requestId]);

        return $statement->rowCount() === 1;
    }

    /**
     * accepted → cancelled ("nothing_available"), only by the helper who accepted it and only when every
     * item is skipped. Like the other status changes one atomic UPDATE: if anything changed in the
     * meantime (payment reported, an item not skipped), nothing happens and it returns false.
     */
    public function cancelNothingAvailable(int $requestId, int $helperId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE requests SET status = 'cancelled', cancel_reason = 'nothing_available', updated_at = now()
              WHERE id = :id AND status = 'accepted'
                AND EXISTS (SELECT 1 FROM assignments a WHERE a.request_id = requests.id AND a.helper_id = :helper_id)
                AND EXISTS (SELECT 1 FROM request_items i WHERE i.request_id = requests.id)
                AND NOT EXISTS (SELECT 1 FROM request_items i WHERE i.request_id = requests.id AND i.outcome <> 'skipped')"
        );
        $statement->execute(['id' => $requestId, 'helper_id' => $helperId]);

        return $statement->rowCount() === 1;
    }

    /** bought → delivered, only by the helper who accepted it. */
    public function markDelivered(int $requestId, int $helperId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE requests SET status = 'delivered', updated_at = now()
              WHERE id = :id AND status = 'bought'
                AND EXISTS (SELECT 1 FROM assignments a WHERE a.request_id = requests.id AND a.helper_id = :helper_id)"
        );
        $statement->execute(['id' => $requestId, 'helper_id' => $helperId]);

        return $statement->rowCount() === 1;
    }

    /**
     * Step 2 of closing (rest of US-16): delivered → closed, when the helper confirms "Payment received".
     * Only after the requester confirmed, only by the helper, and atomic: two confirmations at the
     * same moment can never close the request twice (the second finds it already closed).
     */
    public function markClosed(int $requestId, int $helperId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE requests SET status = 'closed', updated_at = now()
              WHERE id = :id AND status = 'delivered'
                AND EXISTS (SELECT 1 FROM assignments a
                             WHERE a.request_id = requests.id AND a.helper_id = :helper_id
                               AND a.requester_confirmed_at IS NOT NULL)"
        );
        $statement->execute(['id' => $requestId, 'helper_id' => $helperId]);

        return $statement->rowCount() === 1;
    }

    /** "1,3" from the database → [1, 3] in store_ids / group_ids. */
    private function withIdLists(array $row): array
    {
        $toInts = fn (?string $list): array => $list === null || $list === '' ? [] : array_map('intval', explode(',', $list));
        $row['store_ids'] = $toInts($row['store_id_list']);
        $row['group_ids'] = $toInts($row['group_id_list']);
        unset($row['store_id_list'], $row['group_id_list']);

        return $row;
    }

    /** US-22: true when the request was open and belonged to this requester, and is now cancelled. */
    public function cancelOpenByRequester(int $requestId, int $requesterId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE requests SET status = 'cancelled', cancel_reason = 'by_requester', updated_at = now()
              WHERE id = :id AND requester_id = :requester_id AND status = 'open'"
        );
        $statement->execute(['id' => $requestId, 'requester_id' => $requesterId]);

        return $statement->rowCount() === 1;
    }

    // --- groups (flow 5) ---

    /**
     * US-27: the open requests of this requester that are shared with this group, with all their
     * groups. With $lock the rows stay locked until the end of the transaction, so a helper cannot
     * accept one of them halfway through leaving.
     *
     * @return list<array{id: int, request_code: string, deadline: string, visible_to_all: bool, item_count: int, group_ids: list<int>, store_ids: list<int>}>
     */
    public function openOfRequesterInGroup(int $requesterId, int $groupId, bool $lock = false): array
    {
        $statement = $this->db->prepare(
            "SELECT r.id, r.request_code, r.deadline, r.visible_to_all,
                    (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
                    (SELECT string_agg(rs.store_id::text, ',') FROM request_stores rs WHERE rs.request_id = r.id) AS store_id_list,
                    (SELECT string_agg(rg.group_id::text, ',') FROM request_groups rg WHERE rg.request_id = r.id) AS group_id_list
               FROM requests r
              WHERE r.requester_id = :requester_id AND r.status = 'open'
                AND EXISTS (SELECT 1 FROM request_groups rg WHERE rg.request_id = r.id AND rg.group_id = :group_id)
              ORDER BY r.deadline" . ($lock ? ' FOR UPDATE OF r' : '')
        );
        $statement->execute(['requester_id' => $requesterId, 'group_id' => $groupId]);

        return array_map([$this, 'withIdLists'], $statement->fetchAll());
    }

    /** US-27: the request is no longer shared with this group. */
    public function unlinkGroup(int $requestId, int $groupId): void
    {
        $this->db->prepare('DELETE FROM request_groups WHERE request_id = :request_id AND group_id = :group_id')
            ->execute(['request_id' => $requestId, 'group_id' => $groupId]);
    }

    /**
     * US-27: open → cancelled when nobody can see the request any more. The SQL checks it once more
     * itself (not shared with everyone, no group left), so a request that is still visible somewhere
     * is never cancelled by mistake.
     */
    public function cancelWithNoVisibilityLeft(int $requestId): bool
    {
        $statement = $this->db->prepare(
            "UPDATE requests SET status = 'cancelled', cancel_reason = 'no_visibility_left', updated_at = now()
              WHERE id = :id AND status = 'open' AND NOT visible_to_all
                AND NOT EXISTS (SELECT 1 FROM request_groups rg WHERE rg.request_id = requests.id)"
        );
        $statement->execute(['id' => $requestId]);

        return $statement->rowCount() === 1;
    }

    /**
     * The group page: open, unexpired requests shared with this group, nearest deadline first.
     *
     * @return list<array<string, mixed>>
     */
    public function openForGroup(int $groupId, DateTimeImmutable $now): array
    {
        $statement = $this->db->prepare(
            "SELECT r.id, r.requester_id, r.deadline, r.estimated_total,
                    split_part(u.name, ' ', 1) AS requester_first_name,
                    (SELECT count(*) FROM request_items i WHERE i.request_id = r.id) AS item_count,
                    (SELECT string_agg(s.name, '|' ORDER BY s.name)
                       FROM request_stores rs JOIN stores s ON s.id = rs.store_id WHERE rs.request_id = r.id) AS store_names,
                    (SELECT count(*) FROM request_stores rs WHERE rs.request_id = r.id) = (SELECT count(*) FROM stores) AS all_stores
               FROM requests r
               JOIN users u ON u.id = r.requester_id
              WHERE r.status = 'open' AND r.deadline > :now
                AND EXISTS (SELECT 1 FROM request_groups rg WHERE rg.request_id = r.id AND rg.group_id = :group_id)
              ORDER BY r.deadline"
        );
        $statement->execute(['group_id' => $groupId, 'now' => $now->format(DATE_ATOM)]);

        return $statement->fetchAll();
    }
}
