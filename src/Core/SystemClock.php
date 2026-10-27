<?php

declare(strict_types=1);

namespace OndeVai\Core;

use DateTimeImmutable;
use DateTimeZone;

/** The real time, in the app's time zone (Europe/Lisbon). */
final class SystemClock implements Clock
{
    public const TIMEZONE = 'Europe/Lisbon';

    public function now(): DateTimeImmutable
    {
        return new DateTimeImmutable('now', new DateTimeZone(self::TIMEZONE));
    }
}
