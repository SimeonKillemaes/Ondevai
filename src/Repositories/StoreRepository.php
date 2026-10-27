<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for the stores table (read-only in the MVP). */
final class StoreRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return list<array{id: int, name: string}> sorted by name, for dropdowns */
    public function all(): array
    {
        return $this->db->query('SELECT id, name FROM stores ORDER BY name')->fetchAll();
    }

    /** @return list<int> */
    public function ids(): array
    {
        return array_map('intval', $this->db->query('SELECT id FROM stores')->fetchAll(PDO::FETCH_COLUMN));
    }

    public function findById(int $id): ?array
    {
        $statement = $this->db->prepare('SELECT * FROM stores WHERE id = :id');
        $statement->execute(['id' => $id]);

        return $statement->fetch() ?: null;
    }
}
