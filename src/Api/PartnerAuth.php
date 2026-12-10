<?php

declare(strict_types=1);

namespace OndeVai\Api;

use OndeVai\Core\Env;

/**
 * Checks the partner key Distill sends in "Authorization: Bearer <key>" (contract, section 2).
 *
 * Two keys can be valid at once, so a key can be replaced with an overlap: Distill switches
 * from the old key (ONDEVAI_INBOUND_KEY_PREVIOUS) to the new one (ONDEVAI_INBOUND_KEY), then the
 * old variable is removed. The answer is a label for the log ("distill", "distill-previous"),
 * never the key itself.
 */
final class PartnerAuth
{
    public const LABEL_CURRENT = 'distill';
    public const LABEL_PREVIOUS = 'distill-previous';

    public function __construct(
        private readonly ?string $currentKey,
        private readonly ?string $previousKey = null,
    ) {
    }

    public static function fromEnvironment(): self
    {
        return new self(Env::get('ONDEVAI_INBOUND_KEY'), Env::get('ONDEVAI_INBOUND_KEY_PREVIOUS'));
    }

    /**
     * Returns the label of the key that matches, or throws invalid_key.
     *
     * @throws ApiException
     */
    public function check(?string $authorizationHeader): string
    {
        $given = self::bearerToken($authorizationHeader);

        if ($given !== null) {
            if (self::matches($this->currentKey, $given)) {
                return self::LABEL_CURRENT;
            }
            if (self::matches($this->previousKey, $given)) {
                return self::LABEL_PREVIOUS;
            }
        }

        throw new ApiException(ApiError::InvalidKey);
    }

    private static function bearerToken(?string $header): ?string
    {
        if ($header === null || !preg_match('/^Bearer\s+(\S+)\s*$/i', $header, $match)) {
            return null;
        }

        return $match[1];
    }

    /** An unset or empty key never matches, so a missing variable can never open the API. */
    private static function matches(?string $expected, string $given): bool
    {
        if ($expected === null || trim($expected) === '') {
            return false;
        }

        // hash_equals takes the same time wherever the first difference is, so timing reveals nothing
        return hash_equals(trim($expected), $given);
    }
}
