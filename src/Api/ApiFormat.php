<?php

declare(strict_types=1);

namespace OndeVai\Api;

use DateTimeImmutable;
use DateTimeZone;

/** How values are written in API answers (contract section 1). */
final class ApiFormat
{
    /**
     * A database timestamp as ISO 8601 in UTC with offset, without fractions of a second:
     * "2026-12-12 18:05:00.123+01" → "2026-12-12T17:05:00+00:00".
     */
    public static function timestamp(string $databaseValue): string
    {
        return (new DateTimeImmutable($databaseValue))
            ->setTimezone(new DateTimeZone('UTC'))
            ->format('Y-m-d\TH:i:sP');
    }
}
