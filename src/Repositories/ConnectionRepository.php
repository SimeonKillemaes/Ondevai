<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** Connections between an OndeVai account and a Distill account (table distill_connections). */
final class ConnectionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function existsForUser(int $userId): bool
    {
        $statement = $this->db->prepare('SELECT EXISTS (SELECT 1 FROM distill_connections WHERE user_id = :user_id)');
        $statement->execute(['user_id' => $userId]);

        return (bool) $statement->fetchColumn();
    }
}
