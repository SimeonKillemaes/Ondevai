<?php

declare(strict_types=1);

namespace OndeVai\Core;

use RuntimeException;

/** Stops the request and shows the friendly error page with this status and message. */
final class HttpException extends RuntimeException
{
    public function __construct(public readonly int $status, string $message)
    {
        parent::__construct($message);
    }
}
