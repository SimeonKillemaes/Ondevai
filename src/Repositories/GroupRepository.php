<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use DateTimeImmutable;
use OndeVai\Core\Transaction;
use PDO;

/** All SQL for groups and their members. */
final class GroupRepository
{
    /**
     * Search ignores capitals and Portuguese accents: "leca" finds "Leça". translate() swaps each
     * accented letter for the plain one, lower() then handles the capitals.
     */
    private const ACCENTED = 'áàâãäçéèêëíìîïóòôõöúùûüÁÀÂÃÄÇÉÈÊËÍÌÎÏÓÒÔÕÖÚÙÛÜ';
    private const PLAIN = 'aaaaaceeeeiiiiooooouuuuAAAAACEEEEIIIIOOOOOUUUU';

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

    /**
     * My groups: with type, my role, the number of members and the number of requests I can
     * bring along there (open, before the deadline, shared with the group, not my own).
     *
     * @return list<array{id: int, name: string, type: string, role: string, member_count: int, open_count: int}>
     */
    public function myGroups(int $userId, DateTimeImmutable $now): array
    {
        $statement = $this->db->prepare(
            "SELECT g.id, g.name, g.type, m.role,
                    (SELECT count(*) FROM group_members all_m WHERE all_m.group_id = g.id) AS member_count,
                    (SELECT count(*) FROM requests r
                       JOIN request_groups rg ON rg.request_id = r.id AND rg.group_id = g.id
                      WHERE r.status = 'open' AND r.deadline > :now AND r.requester_id <> :requester_id) AS open_count
               FROM user_groups g
               JOIN group_members m ON m.group_id = g.id
              WHERE m.user_id = :user_id
              ORDER BY g.name"
        );
        $statement->execute(['user_id' => $userId, 'requester_id' => $userId, 'now' => $now->format(DATE_ATOM)]);

        return $statement->fetchAll();
    }

    /** US-18: the group and its creator as admin, together or not at all. Returns the new id. */
    public function create(string $name, string $type, string $inviteCode, int $creatorId): int
    {
        return Transaction::run($this->db, function () use ($name, $type, $inviteCode, $creatorId): int {
            $statement = $this->db->prepare(
                'INSERT INTO user_groups (name, type, invite_code, created_by)
                 VALUES (:name, :type, :invite_code, :created_by) RETURNING id'
            );
            $statement->execute(['name' => $name, 'type' => $type, 'invite_code' => $inviteCode, 'created_by' => $creatorId]);
            $groupId = (int) $statement->fetchColumn();

            $this->db->prepare("INSERT INTO group_members (group_id, user_id, role) VALUES (:group_id, :user_id, 'admin')")
                ->execute(['group_id' => $groupId, 'user_id' => $creatorId]);

            return $groupId;
        });
    }

    public function inviteCodeExists(string $code): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM user_groups WHERE invite_code = :code');
        $statement->execute(['code' => $code]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * The group with this user's role, or null when the user is not a member.
     *
     * @return array{id: int, name: string, type: string, invite_code: string, role: string, member_count: int}|null
     */
    public function findForMember(int $groupId, int $userId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT g.id, g.name, g.type, g.invite_code, m.role,
                    (SELECT count(*) FROM group_members all_m WHERE all_m.group_id = g.id) AS member_count
               FROM user_groups g
               JOIN group_members m ON m.group_id = g.id AND m.user_id = :user_id
              WHERE g.id = :id'
        );
        $statement->execute(['id' => $groupId, 'user_id' => $userId]);

        return $statement->fetch() ?: null;
    }

    /** @return array{id: int, name: string, type: string, member_count: int}|null */
    public function find(int $groupId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT g.id, g.name, g.type,
                    (SELECT count(*) FROM group_members m WHERE m.group_id = g.id) AS member_count
               FROM user_groups g WHERE g.id = :id'
        );
        $statement->execute(['id' => $groupId]);

        return $statement->fetch() ?: null;
    }

    /** @return array{id: int, name: string, type: string, member_count: int}|null */
    public function findByInviteCode(string $code): ?array
    {
        $statement = $this->db->prepare(
            'SELECT g.id, g.name, g.type,
                    (SELECT count(*) FROM group_members m WHERE m.group_id = g.id) AS member_count
               FROM user_groups g WHERE g.invite_code = :code'
        );
        $statement->execute(['code' => $code]);

        return $statement->fetch() ?: null;
    }

    public function isMember(int $groupId, int $userId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM group_members WHERE group_id = :group_id AND user_id = :user_id');
        $statement->execute(['group_id' => $groupId, 'user_id' => $userId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * US-19/23: true when the user was added; false when they already were a member.
     * ON CONFLICT DO NOTHING: joining twice (also two clicks at the same moment) has no effect.
     */
    public function addMember(int $groupId, int $userId): bool
    {
        $statement = $this->db->prepare(
            "INSERT INTO group_members (group_id, user_id, role) VALUES (:group_id, :user_id, 'member')
             ON CONFLICT (group_id, user_id) DO NOTHING"
        );
        $statement->execute(['group_id' => $groupId, 'user_id' => $userId]);

        return $statement->rowCount() === 1;
    }

    /**
     * Members with their role and rating: the admin first, then in the order they joined.
     *
     * @return list<array{user_id: int, first_name: string, role: string, joined_at: string, rating: ?string, rating_count: int}>
     */
    public function membersOf(int $groupId): array
    {
        $statement = $this->db->prepare(
            "SELECT m.user_id, split_part(u.name, ' ', 1) AS first_name, m.role, m.joined_at,
                    (SELECT round(avg(stars), 1) FROM ratings WHERE to_user_id = m.user_id) AS rating,
                    (SELECT count(*) FROM ratings WHERE to_user_id = m.user_id) AS rating_count
               FROM group_members m
               JOIN users u ON u.id = m.user_id
              WHERE m.group_id = :group_id
              ORDER BY m.role = 'admin' DESC, m.joined_at, m.user_id"
        );
        $statement->execute(['group_id' => $groupId]);

        return $statement->fetchAll();
    }

    /**
     * US-23: public groups whose name contains every word (capitals and accents ignored).
     * Private groups are excluded here, in the query itself.
     *
     * @param list<string> $words
     * @return list<array{id: int, name: string, member_count: int, is_member: bool}>
     */
    public function searchPublic(array $words, int $userId, int $limit): array
    {
        $conditions = [];
        $params = ['user_id' => $userId, 'limit' => $limit];
        foreach (array_values($words) as $i => $word) {
            $conditions[] = "lower(translate(g.name, :accented_$i, :plain_$i))
                             LIKE '%' || lower(translate(:word_$i, :accented_w$i, :plain_w$i)) || '%'";
            // \ % _ have a special meaning in LIKE; escaped, "50%" only finds a literal "50%"
            $params["word_$i"] = addcslashes($word, '\\%_');
            $params["accented_$i"] = $params["accented_w$i"] = self::ACCENTED;
            $params["plain_$i"] = $params["plain_w$i"] = self::PLAIN;
        }
        if ($conditions === []) {
            return [];
        }

        $statement = $this->db->prepare(
            "SELECT g.id, g.name,
                    (SELECT count(*) FROM group_members m WHERE m.group_id = g.id) AS member_count,
                    EXISTS (SELECT 1 FROM group_members me WHERE me.group_id = g.id AND me.user_id = :user_id) AS is_member
               FROM user_groups g
              WHERE g.type = 'public' AND " . implode(' AND ', $conditions) . '
              ORDER BY g.name
              LIMIT :limit'
        );
        $statement->execute($params);

        return $statement->fetchAll();
    }

    /**
     * Locks the group until the end of the transaction, so two members leaving at the same moment
     * are handled one after the other (both can never think the other one is still there).
     */
    public function lock(int $groupId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM user_groups WHERE id = :id FOR UPDATE');
        $statement->execute(['id' => $groupId]);

        return $statement->fetchColumn() !== false;
    }

    public function removeMember(int $groupId, int $userId): void
    {
        $this->db->prepare('DELETE FROM group_members WHERE group_id = :group_id AND user_id = :user_id')
            ->execute(['group_id' => $groupId, 'user_id' => $userId]);
    }

    public function makeAdmin(int $groupId, int $userId): void
    {
        $this->db->prepare("UPDATE group_members SET role = 'admin' WHERE group_id = :group_id AND user_id = :user_id")
            ->execute(['group_id' => $groupId, 'user_id' => $userId]);
    }

    /** Members and request links go with it (on delete cascade); the requests themselves stay. */
    public function delete(int $groupId): void
    {
        $this->db->prepare('DELETE FROM user_groups WHERE id = :id')->execute(['id' => $groupId]);
    }
}
