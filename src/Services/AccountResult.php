<?php

declare(strict_types=1);

namespace OndeVai\Services;

/** Outcome of an account action: field errors, or success with an optional notice. */
final class AccountResult
{
    /** @param array<string, string> $errors */
    public function __construct(
        public readonly array $errors = [],
        public readonly ?int $userId = null,
        public readonly ?string $notice = null,
    ) {
    }

    public function ok(): bool
    {
        return $this->errors === [];
    }
}
