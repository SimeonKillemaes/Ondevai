<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for groups and their members. */
final class GroupRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @return list<array{id: int, name: string}> the groups this user is a member of, by name */
    public function groupsOfMember(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT g.id, g.name FROM user_groups g
               JOIN group_members m ON m.group_id = g.id
              WHERE m.user_id = :user_id
              ORDER BY g.name'
        );
        $statement->execute(['user_id' => $userId]);

        return $statement->fetchAll();
    }
}
