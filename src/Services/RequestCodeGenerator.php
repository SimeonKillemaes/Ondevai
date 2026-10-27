<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Random request codes, entered by the helper at the (simulated) till.
 * No 0/O and no 1/I, so the code cannot be misread.
 */
final class RequestCodeGenerator
{
    public const LENGTH = 8;
    public const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    public function generate(): string
    {
        $code = '';
        for ($i = 0; $i < self::LENGTH; $i++) {
            // random_int is cryptographically secure, so codes cannot be predicted
            $code .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
        }

        return $code;
    }
}
