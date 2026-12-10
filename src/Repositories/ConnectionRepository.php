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

    /** @return array{connection_id: string, created_at: string}|null */
    public function findForUser(int $userId): ?array
    {
        $statement = $this->db->prepare('SELECT connection_id, created_at FROM distill_connections WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return $statement->fetch() ?: null;
    }

    /**
     * One connection per OndeVai account: a new one replaces the old one in a single statement,
     * with a new connection id, so the old id stops working.
     */
    public function replaceForUser(int $userId, string $connectionId): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO distill_connections (connection_id, user_id) VALUES (:connection_id, :user_id)
             ON CONFLICT (user_id) DO UPDATE SET connection_id = EXCLUDED.connection_id, created_at = now()'
        );
        $statement->execute(['connection_id' => $connectionId, 'user_id' => $userId]);
    }

    /** @return bool true when a connection was removed */
    public function deleteByConnectionId(string $connectionId): bool
    {
        $statement = $this->db->prepare('DELETE FROM distill_connections WHERE connection_id = :connection_id');
        $statement->execute(['connection_id' => $connectionId]);

        return $statement->rowCount() > 0;
    }

    /** @return bool true when a connection was removed */
    public function deleteForUser(int $userId): bool
    {
        $statement = $this->db->prepare('DELETE FROM distill_connections WHERE user_id = :user_id');
        $statement->execute(['user_id' => $userId]);

        return $statement->rowCount() > 0;
    }
}
