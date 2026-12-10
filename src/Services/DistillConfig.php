<?php

declare(strict_types=1);

namespace OndeVai\Services;

use OndeVai\Core\Env;

/**
 * Settings for the integration with Distill, in one place.
 * The origin comes from the contract (docs/API_CONTRACT.md, section 2) and can be changed with
 * DISTILL_ORIGIN without touching the code.
 */
final class DistillConfig
{
    public const DEFAULT_ORIGIN = 'https://distill-ma7f.vercel.app';

    /** Distill's origin without a trailing slash, e.g. "https://distill-ma7f.vercel.app". */
    public static function origin(): string
    {
        $origin = trim((string) Env::get('DISTILL_ORIGIN', ''));

        return rtrim($origin === '' ? self::DEFAULT_ORIGIN : $origin, '/');
    }
}
