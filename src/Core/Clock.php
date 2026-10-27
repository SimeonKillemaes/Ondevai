<?php

declare(strict_types=1);

namespace OndeVai\Core;

use DateTimeImmutable;

/**
 * "What time is it now?" as an object, so tests can use a fixed time
 * for rules about deadlines and expiry.
 */
interface Clock
{
    public function now(): DateTimeImmutable;
}
