<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for receipt matches from Distill (API 3.2): receipt_matches and receipt_match_lines. */
final class ReceiptMatchRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /**
     * The request with its helper, locked until the end of the transaction (SELECT … FOR UPDATE),
     * so two sends for the same request are handled one after the other.
     *
     * @return array{id: int, code: string, status: string, helper_id: ?int, accepted_at: ?string}|null
     */
    public function lockRequest(string $code): ?array
    {
        $statement = $this->db->prepare(
            'SELECT r.id, r.request_code AS code, r.status, a.helper_id, a.accepted_at
               FROM requests r
               LEFT JOIN assignments a ON a.request_id = r.id
              WHERE r.request_code = :code
                FOR UPDATE OF r'
        );
        $statement->execute(['code' => $code]);

        return $statement->fetch() ?: null;
    }

    /** @return array{id: int, receipt_reference: string, send_id: string}|null the request's current match */
    public function matchOf(int $requestId): ?array
    {
        $statement = $this->db->prepare('SELECT id, receipt_reference, send_id FROM receipt_matches WHERE request_id = :request_id');
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetch() ?: null;
    }

    /**
     * Makes sends of the same receipt wait for each other until the end of the transaction, also when they
     * are for different requests, so "same receiptReference, different sendId" cannot slip through twice.
     */
    public function lockReceiptReference(string $receiptReference): void
    {
        $this->db->prepare('SELECT pg_advisory_xact_lock(hashtext(:reference))')
            ->execute(['reference' => $receiptReference]);
    }

    /** 409 receipt_already_used: this receipt was sent before, on any request, with another sendId. */
    public function referenceUsedWithOtherSend(string $receiptReference, string $sendId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM receipt_matches WHERE receipt_reference = :reference AND send_id <> :send_id LIMIT 1'
        );
        $statement->execute(['reference' => $receiptReference, 'send_id' => $sendId]);

        return $statement->fetchColumn() !== false;
    }

    /** @return array<int, array{brand: ?string, rule: string}> the request's items by id */
    public function itemsOf(int $requestId): array
    {
        $statement = $this->db->prepare('SELECT id, brand, rule FROM request_items WHERE request_id = :request_id');
        $statement->execute(['request_id' => $requestId]);

        $items = [];
        foreach ($statement->fetchAll() as $row) {
            $items[(int) $row['id']] = ['brand' => $row['brand'], 'rule' => $row['rule']];
        }

        return $items;
    }

    /**
     * 409 line_already_used: one of these lineIds already belongs to ANOTHER request
     * (the request's own lines, from an earlier send, do not count: a retry replaces them).
     *
     * @param list<string> $lineIds
     */
    public function lineUsedElsewhere(array $lineIds, int $requestId): bool
    {
        if ($lineIds === []) {
            return false;
        }
        $statement = $this->db->prepare(
            'SELECT 1
               FROM receipt_match_lines l
               JOIN receipt_matches m ON m.id = l.receipt_match_id
              WHERE l.line_id = ANY (CAST(:line_ids AS text[])) AND m.request_id <> :request_id
              LIMIT 1'
        );
        $statement->execute(['line_ids' => self::textArray($lineIds), 'request_id' => $requestId]);

        return $statement->fetchColumn() !== false;
    }

    /** @return list<int> the request's allowed store ids */
    public function storeIdsOf(int $requestId): array
    {
        $statement = $this->db->prepare('SELECT store_id FROM request_stores WHERE request_id = :request_id');
        $statement->execute(['request_id' => $requestId]);

        return array_map('intval', $statement->fetchAll(PDO::FETCH_COLUMN));
    }

    /**
     * Saves the match, or replaces the request's current one (a retry): the old lines are removed first,
     * so they do not block their own lineIds. Returns the match id and its received_at.
     *
     * @param array{receipt_reference: string, send_id: string, source: string, store_id: int, store_name_read: string,
     *              purchased_at: string, receipt_total: string, total: string} $match
     * @return array{id: int, received_at: string}
     */
    public function save(int $requestId, array $match, ?int $existingMatchId): array
    {
        if ($existingMatchId !== null) {
            $this->db->prepare('DELETE FROM receipt_match_lines WHERE receipt_match_id = :id')->execute(['id' => $existingMatchId]);
            $statement = $this->db->prepare(
                'UPDATE receipt_matches
                    SET receipt_reference = :receipt_reference, send_id = :send_id, source = :source, store_id = :store_id,
                        store_name_read = :store_name_read, purchased_at = :purchased_at, receipt_total = :receipt_total,
                        total = :total, received_at = now()
                  WHERE id = :id
              RETURNING id, received_at'
            );
            $statement->execute($match + ['id' => $existingMatchId]);
        } else {
            $statement = $this->db->prepare(
                'INSERT INTO receipt_matches (request_id, receipt_reference, send_id, source, store_id, store_name_read,
                                              purchased_at, receipt_total, total)
                 VALUES (:request_id, :receipt_reference, :send_id, :source, :store_id, :store_name_read,
                         :purchased_at, :receipt_total, :total)
              RETURNING id, received_at'
            );
            $statement->execute($match + ['request_id' => $requestId]);
        }
        $row = $statement->fetch();

        return ['id' => (int) $row['id'], 'received_at' => (string) $row['received_at']];
    }

    /**
     * @param array{request_item_id: int, line_id: string, name: string, brand: ?string, quantity: string,
     *              unit: string, unit_price: string, price: string} $line
     */
    public function addLine(int $matchId, array $line): void
    {
        $this->db->prepare(
            'INSERT INTO receipt_match_lines (receipt_match_id, request_item_id, line_id, name, brand, quantity, unit, unit_price, price)
             VALUES (:match_id, :request_item_id, :line_id, :name, :brand, :quantity, :unit, :unit_price, :price)'
        )->execute($line + ['match_id' => $matchId]);
    }

    /** The item's outcome from the receipt, and its price (null when skipped). */
    public function setItemResult(int $itemId, int $requestId, string $outcome, ?string $receiptPrice): void
    {
        $this->db->prepare(
            'UPDATE request_items SET outcome = :outcome, receipt_price = :receipt_price WHERE id = :id AND request_id = :request_id'
        )->execute(['outcome' => $outcome, 'receipt_price' => $receiptPrice, 'id' => $itemId, 'request_id' => $requestId]);
    }

    /** ["ln_1", "ln_2"] → '{"ln_1","ln_2"}', a PostgreSQL text array literal with every value quoted and escaped. */
    private static function textArray(array $values): string
    {
        $quoted = array_map(
            fn (string $value): string => '"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $value) . '"',
            $values
        );

        return '{' . implode(',', $quoted) . '}';
    }

    /**
     * What the request page shows about a match (US-36, US-37): OndeVai's store name, the purchase time
     * and the amount to repay. The receipt's own total is deliberately not read: it may include the
     * helper's own shopping.
     *
     * @return array{store_name: string, purchased_at: string, total: string}|null
     */
    public function overviewOf(int $requestId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT s.name AS store_name, m.purchased_at, m.total
               FROM receipt_matches m
               JOIN stores s ON s.id = m.store_id
              WHERE m.request_id = :request_id'
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetch() ?: null;
    }

    /**
     * The request's items in list order with the result of the receipt check.
     *
     * @return list<array{id: int, position: int, product: string, brand: ?string, quantity: int, outcome: string, receipt_price: ?string}>
     */
    public function overviewItems(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT id, position, product, brand, quantity, outcome, receipt_price
               FROM request_items WHERE request_id = :request_id ORDER BY position, id'
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetchAll();
    }

    /**
     * The matched receipt lines of the request, in the order they were sent.
     *
     * @return list<array{request_item_id: int, name: string, brand: ?string, quantity: string, unit: string, unit_price: string, price: string}>
     */
    public function overviewLines(int $requestId): array
    {
        $statement = $this->db->prepare(
            'SELECT l.request_item_id, l.name, l.brand, l.quantity, l.unit, l.unit_price, l.price
               FROM receipt_match_lines l
               JOIN receipt_matches m ON m.id = l.receipt_match_id
              WHERE m.request_id = :request_id
              ORDER BY l.id'
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetchAll();
    }
}
