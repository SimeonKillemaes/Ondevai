<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for till_transactions: payments registered at the simulated Continente till. */
final class TillTransactionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function create(int $requestId, int $storeId, string $cardNumber, string $amount): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO till_transactions (request_id, store_id, card_number, amount)
             VALUES (:request_id, :store_id, :card_number, :amount)
             RETURNING id'
        );
        $statement->execute([
            'request_id' => $requestId,
            'store_id' => $storeId,
            'card_number' => $cardNumber,
            'amount' => $amount,
        ]);

        return (int) $statement->fetchColumn();
    }

    /** @return array<string, mixed>|null the payment with the store name, for the receipt */
    public function findWithStore(int $id): ?array
    {
        $statement = $this->db->prepare(
            'SELECT t.*, s.name AS store_name, r.request_code
               FROM till_transactions t
               JOIN stores s ON s.id = t.store_id
               JOIN requests r ON r.id = t.request_id
              WHERE t.id = :id'
        );
        $statement->execute(['id' => $id]);

        return $statement->fetch() ?: null;
    }
}
