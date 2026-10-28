<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for ratings (US-25). */
final class RatingRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** unique (request_id, from_user_id) in the database: one rating per person per request */
    public function create(int $requestId, int $fromUserId, int $toUserId, int $stars, ?string $comment): void
    {
        $this->db->prepare(
            'INSERT INTO ratings (request_id, from_user_id, to_user_id, stars, comment)
             VALUES (:request_id, :from_user_id, :to_user_id, :stars, :comment)'
        )->execute([
            'request_id' => $requestId,
            'from_user_id' => $fromUserId,
            'to_user_id' => $toUserId,
            'stars' => $stars,
            'comment' => $comment,
        ]);
    }

    public function hasRated(int $requestId, int $fromUserId): bool
    {
        $statement = $this->db->prepare('SELECT 1 FROM ratings WHERE request_id = :request_id AND from_user_id = :from_user_id');
        $statement->execute(['request_id' => $requestId, 'from_user_id' => $fromUserId]);

        return $statement->fetchColumn() !== false;
    }

    /**
     * Both ratings of a request (0, 1 or 2), with the first name of the person who gave it.
     *
     * @return list<array{from_user_id: int, to_user_id: int, stars: int, comment: ?string, from_first_name: string}>
     */
    public function forRequest(int $requestId): array
    {
        $statement = $this->db->prepare(
            "SELECT r.from_user_id, r.to_user_id, r.stars, r.comment, split_part(u.name, ' ', 1) AS from_first_name
               FROM ratings r JOIN users u ON u.id = r.from_user_id
              WHERE r.request_id = :request_id"
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetchAll();
    }

    /** @return array{average: ?string, count: int} average rounded to 1 decimal, null without ratings */
    public function averageOf(int $userId): array
    {
        $statement = $this->db->prepare(
            'SELECT round(avg(stars), 1) AS average, count(*) AS count FROM ratings WHERE to_user_id = :user_id'
        );
        $statement->execute(['user_id' => $userId]);
        $row = $statement->fetch();

        return ['average' => $row['average'], 'count' => (int) $row['count']];
    }
}
