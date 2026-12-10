<?php

declare(strict_types=1);

namespace OndeVai\Repositories;

use PDO;

/** The log of API calls (table api_calls, docs/data-model.md §5). Never holds a partner key. */
final class ApiCallRepository
{
    public function __construct(private readonly PDO $db)
    {
    }

    public function insert(
        string $direction,
        string $keyLabel,
        ?string $actingUser,
        string $method,
        string $path,
        int $status,
        ?string $errorCode,
        ?string $requestCode,
        int $durationMs,
    ): void {
        $statement = $this->db->prepare(
            'INSERT INTO api_calls (direction, key_label, acting_user, method, path, status, error_code, request_code, duration_ms)
             VALUES (:direction, :key_label, :acting_user, :method, :path, :status, :error_code, :request_code, :duration_ms)'
        );
        $statement->execute([
            'direction' => $direction,
            'key_label' => $keyLabel,
            'acting_user' => $actingUser,
            'method' => $method,
            'path' => $path,
            'status' => $status,
            'error_code' => $errorCode,
            'request_code' => $requestCode,
            'duration_ms' => $durationMs,
        ]);
    }
}
