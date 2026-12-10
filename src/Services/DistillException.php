<?php

declare(strict_types=1);

namespace OndeVai\Services;

use RuntimeException;

/**
 * Distill refused a call ({"error":{"code","message"}}), gave no answer, or answered something we
 * cannot read. $errorCode is the contract's code; "unavailable" also covers "no answer in time",
 * and "bad_response" an answer that is not in the contract's shape.
 */
final class DistillException extends RuntimeException
{
    public const UNAVAILABLE = 'unavailable';
    public const BAD_RESPONSE = 'bad_response';

    public function __construct(public readonly string $errorCode, public readonly int $status = 0, string $message = '')
    {
        parent::__construct($message !== '' ? $message : $errorCode);
    }
}
