<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for till_transactions: purchases confirmed by Continente (simulated). */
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
}
