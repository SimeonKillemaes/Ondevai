<?php

declare(strict_types=1);

namespace OndeVai\Tests\Support;

use DateTimeImmutable;
use DateTimeZone;
use OndeVai\Core\Clock;
use OndeVai\Core\SystemClock;

/** A clock that always says the same time, so tests about deadlines are repeatable. */
final class FixedClock implements Clock
{
    private DateTimeImmutable $now;

    public function __construct(string $now)
    {
        $this->now = new DateTimeImmutable($now, new DateTimeZone(SystemClock::TIMEZONE));
    }

    public function now(): DateTimeImmutable
    {
        return $this->now;
    }
}
