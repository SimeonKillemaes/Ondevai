<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Clock;
use OndeVai\Core\Transaction;
use OndeVai\Repositories\ConnectCodeRepository;
use OndeVai\Repositories\ConnectionRepository;
use OndeVai\Repositories\UserRepository;
use PDO;

/**
 * Connecting a Distill account (US-29, US-30; contract section 2, "Connecting accounts").
 *
 * 1. The user confirms on /connect/distill → createCode(): a one-time code, valid 5 minutes.
 * 2. Distill sends the code to POST /api/v1/connections/exchange → exchange(): the code is used
 *    and the connection is created, in one transaction.
 * 3. Disconnecting (from Distill with DELETE, or from the profile) removes the connection.
 */
final class ConnectionService
{
    public const CODE_LENGTH = 16;
    public const CODE_MINUTES = 5;

    public function __construct(
        private readonly PDO $db,
        private readonly ConnectCodeRepository $codes,
        private readonly ConnectionRepository $connections,
        private readonly UserRepository $users,
        private readonly Clock $clock,
    ) {
    }

    /** Creates a one-time code for this user; only its hash is stored. Returns the code itself (once). */
    public function createCode(int $userId, string $state, string $returnUrl): string
    {
        $code = self::randomCode();
        $expiresAt = $this->clock->now()->modify('+' . self::CODE_MINUTES . ' minutes');

        $this->codes->insert($userId, self::hash($code), $state, $returnUrl, $expiresAt);

        return $code;
    }

    /**
     * Exchanges a code for a connection. In one transaction: the code is marked as used and the
     * user's connection is created or replaced.
     *
     * @return array{connectionId: string, ondevaiEmail: string, firstName: string}|null null = code_invalid
     */
    public function exchange(string $code): ?array
    {
        if ($code === '' || strlen($code) > 100) {
            return null;
        }

        return Transaction::run($this->db, function () use ($code): ?array {
            $userId = $this->codes->useOnce(self::hash($code), $this->clock->now());
            if ($userId === null) {
                return null; // unknown, already used or expired
            }

            $connectionId = 'con_' . bin2hex(random_bytes(8));
            $this->connections->replaceForUser($userId, $connectionId);
            $user = $this->users->findById($userId);

            return [
                'connectionId' => $connectionId,
                'ondevaiEmail' => (string) $user['email'],
                'firstName' => self::firstName((string) $user['name']),
            ];
        });
    }

    /** DELETE /api/v1/connections/{id}: removes the connection; an unknown id is fine too (contract: always 204). */
    public function disconnect(string $connectionId): void
    {
        $this->connections->deleteByConnectionId($connectionId);
    }

    /** Disconnect from the OndeVai profile. Returns false when there was no connection. */
    public function disconnectUser(int $userId): bool
    {
        return $this->connections->deleteForUser($userId);
    }

    /** @return array{connection_id: string, created_at: string}|null */
    public function connectionFor(int $userId): ?array
    {
        return $this->connections->findForUser($userId);
    }

    public static function hash(string $code): string
    {
        return hash('sha256', $code);
    }

    /** OndeVai keeps one name field; "Ana Rodrigues" → "Ana". */
    public static function firstName(string $name): string
    {
        return explode(' ', trim($name), 2)[0];
    }

    private static function randomCode(): string
    {
        $alphabet = InviteCodeGenerator::ALPHABET;
        $code = '';
        for ($i = 0; $i < self::CODE_LENGTH; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)]; // cryptographically secure
        }

        return $code;
    }
}
