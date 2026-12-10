<?php

declare(strict_types=1);

namespace OndeVai\Api;

use RuntimeException;

/** Thrown anywhere in the API to stop with one of the contract's errors; ApiKernel turns it into the answer. */
final class ApiException extends RuntimeException
{
    public function __construct(public readonly ApiError $error, ?string $userMessage = null)
    {
        parent::__construct($userMessage ?? $error->message());
    }
}
