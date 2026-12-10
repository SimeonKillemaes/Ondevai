<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use DateTimeImmutable;
use PDO;

/** One-time connect codes (table distill_connect_codes). Only the SHA-256 hash of a code is stored. */
final class ConnectCodeRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function insert(int $userId, string $codeHash, string $state, string $returnUrl, DateTimeImmutable $expiresAt): void
    {
        $statement = $this->db->prepare(
            'INSERT INTO distill_connect_codes (user_id, code_hash, state, return_url, expires_at)
             VALUES (:user_id, :code_hash, :state, :return_url, :expires_at)'
        );
        $statement->execute([
            'user_id' => $userId,
            'code_hash' => $codeHash,
            'state' => $state,
            'return_url' => $returnUrl,
            'expires_at' => $expiresAt->format(DATE_ATOM),
        ]);
    }

    /**
     * Uses the code once: one atomic UPDATE that only finds an unused, unexpired code.
     * Two exchanges at the same moment: the database lets only one UPDATE change the row,
     * the other finds used_at already set and gets nothing back.
     *
     * @return int|null the user id, or null when the code is unknown, used or expired
     */
    public function useOnce(string $codeHash, DateTimeImmutable $now): ?int
    {
        $statement = $this->db->prepare(
            'UPDATE distill_connect_codes SET used_at = :now
             WHERE code_hash = :code_hash AND used_at IS NULL AND expires_at > :now
             RETURNING user_id'
        );
        $statement->execute(['code_hash' => $codeHash, 'now' => $now->format(DATE_ATOM)]);
        $userId = $statement->fetchColumn();

        return $userId === false ? null : (int) $userId;
    }
}
