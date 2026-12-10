<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** All SQL for Distill guest sessions (API 4.1): guest_sessions and guest_session_requests. */
final class GuestSessionRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    /** @param list<int> $requestIds the requests sent in the session's "requests" */
    public function create(string $sessionId, int $helperId, string $returnUrl, string $linkExpiresAt, int $sessionMinutes, array $requestIds): int
    {
        $statement = $this->db->prepare(
            'INSERT INTO guest_sessions (session_id, helper_id, return_url, link_expires_at, session_minutes)
             VALUES (:session_id, :helper_id, :return_url, :link_expires_at, :session_minutes)
             RETURNING id'
        );
        $statement->execute([
            'session_id' => $sessionId,
            'helper_id' => $helperId,
            'return_url' => $returnUrl,
            'link_expires_at' => $linkExpiresAt,
            'session_minutes' => $sessionMinutes,
        ]);
        $id = (int) $statement->fetchColumn();

        $link = $this->db->prepare('INSERT INTO guest_session_requests (guest_session_id, request_id) VALUES (:session, :request)');
        foreach (array_unique($requestIds) as $requestId) {
            $link->execute(['session' => $id, 'request' => $requestId]);
        }

        return $id;
    }

    /**
     * A session by Distill's sessionId.
     *
     * @return array{id: int, session_id: string, helper_id: int, helper_email: string, return_url: string, last_result: ?string}|null
     */
    public function find(string $sessionId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT s.id, s.session_id, s.helper_id, u.email AS helper_email, s.return_url, s.last_result
               FROM guest_sessions s
               JOIN users u ON u.id = s.helper_id
              WHERE s.session_id = :session_id'
        );
        $statement->execute(['session_id' => $sessionId]);

        return $statement->fetch() ?: null;
    }

    /** Whether the session covers this request. */
    public function covers(int $guestSessionId, int $requestId): bool
    {
        $statement = $this->db->prepare(
            'SELECT 1 FROM guest_session_requests WHERE guest_session_id = :session AND request_id = :request'
        );
        $statement->execute(['session' => $guestSessionId, 'request' => $requestId]);

        return $statement->fetchColumn() !== false;
    }

    public function setLastResult(int $guestSessionId, string $result): void
    {
        $this->db->prepare('UPDATE guest_sessions SET last_result = :result WHERE id = :id')
            ->execute(['result' => $result, 'id' => $guestSessionId]);
    }

    /**
     * The newest session that covers this request (also one the helper never opened).
     *
     * @return array{session_id: string, last_result: ?string, link_expires_at: string, session_minutes: int, created_at: string}|null
     */
    public function latestForRequest(int $requestId): ?array
    {
        $statement = $this->db->prepare(
            'SELECT s.session_id, s.last_result, s.link_expires_at, s.session_minutes, s.created_at
               FROM guest_sessions s
               JOIN guest_session_requests l ON l.guest_session_id = s.id
              WHERE l.request_id = :request_id
              ORDER BY s.created_at DESC, s.id DESC
              LIMIT 1'
        );
        $statement->execute(['request_id' => $requestId]);

        return $statement->fetch() ?: null;
    }

    /**
     * The ids of the requests a session covers (the fake Distill page builds a send for each).
     *
     * @return list<int>
     */
    public function requestIdsOf(int $guestSessionId): array
    {
        $statement = $this->db->prepare(
            'SELECT request_id FROM guest_session_requests WHERE guest_session_id = :session ORDER BY request_id'
        );
        $statement->execute(['session' => $guestSessionId]);

        return array_map('intval', $statement->fetchAll(\PDO::FETCH_COLUMN));
    }
}
