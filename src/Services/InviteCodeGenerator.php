<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Random invite codes for the link /join/{code} (US-18, US-19).
 * Long enough that nobody can guess a private group's link; no 0/O, 1/l/I, so it can be read aloud.
 */
final class InviteCodeGenerator
{
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnpqrstuvwxyz23456789';

    public function generate(): string
    {
        $code = '';
        for ($i = 0; $i < GroupRules::INVITE_CODE_LENGTH; $i++) {
            // random_int is cryptographically secure, so codes cannot be predicted
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
