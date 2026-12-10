<?php

declare(strict_types=1);

namespace OndeVai\Api;

use JsonException;

/**
 * Turns a request body into an array, safely. Anything that is not a JSON object sent as
 * application/json, or that is too large, is refused with 400 invalid_body.
 */
final class JsonBody
{
    /** 64 KB: far more than a receipt match with dozens of lines needs. */
    public const MAX_BYTES = 65536;

    /**
     * @return array<string, mixed>
     * @throws ApiException
     */
    public static function parse(string $raw, ?string $contentType, int $maxBytes = self::MAX_BYTES): array
    {
        if (!self::isJsonContentType($contentType)) {
            throw new ApiException(ApiError::InvalidBody, 'The body must be sent as application/json.');
        }
        if (strlen($raw) > $maxBytes) {
            throw new ApiException(ApiError::InvalidBody, 'The body is too large.');
        }

        try {
            $data = json_decode($raw, true, 32, JSON_THROW_ON_ERROR);
        } catch (JsonException) {
            throw new ApiException(ApiError::InvalidBody, 'The body is not valid JSON.');
        }

        // Only a JSON object ({…}) is a valid body; a list, a number or a string is not.
        // Valid JSON that starts with "{" is always an object (also the empty one, {}).
        if (!is_array($data) || !str_starts_with(ltrim($raw), '{')) {
            throw new ApiException(ApiError::InvalidBody, 'The body must be a JSON object.');
        }

        return $data;
    }

    /**
     * Reads at most $maxBytes + 1 bytes of the real request body, so a huge body is never loaded
     * into memory; one byte more than allowed is enough for parse() to see that it is too large.
     */
    public static function readInput(int $maxBytes = self::MAX_BYTES): string
    {
        $stream = fopen('php://input', 'rb');
        if ($stream === false) {
            return '';
        }
        $raw = stream_get_contents($stream, $maxBytes + 1);
        fclose($stream);

        return $raw === false ? '' : $raw;
    }

    /** "application/json" and "application/json; charset=utf-8" are fine; anything else is not. */
    private static function isJsonContentType(?string $contentType): bool
    {
        if ($contentType === null) {
            return false;
        }
        $type = strtolower(trim(explode(';', $contentType, 2)[0]));

        return $type === 'application/json';
    }
}
