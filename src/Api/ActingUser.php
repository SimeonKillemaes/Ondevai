<?php

declare(strict_types=1);

namespace OndeVai\Api;

/**
 * The person an API call is made for (header X-Acting-User, contract section 2).
 *
 * This only says who it is; it decides nothing. Each endpoint applies its own rule later,
 * for example 403 not_connected when $hasConnection is false, or 403 not_the_helper.
 */
final class ActingUser
{
    public function __construct(
        /** The header as sent, trimmed and in lower case; null when the header is missing. */
        public readonly ?string $givenEmail,
        /** The OndeVai user with that email, or null when nobody has it. */
        public readonly ?int $userId = null,
        public readonly ?string $email = null,
        /** True when that user has connected a Distill account (table distill_connections). */
        public readonly bool $hasConnection = false,
    ) {
    }

    public static function none(): self
    {
        return new self(null);
    }

    public function isKnown(): bool
    {
        return $this->userId !== null;
    }
}
