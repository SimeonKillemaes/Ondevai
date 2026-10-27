<?php

declare(strict_types=1);

namespace OndeVai\Core;

final class Request
{
    /** A text field from the submitted form; '' when missing or not text. */
    public static function post(string $key, bool $trim = true): string
    {
        $value = $_POST[$key] ?? '';
        if (!is_string($value)) {
            return '';
        }

        return $trim ? trim($value) : $value;
    }

    /**
     * Several text fields at once.
     *
     * @param list<string> $keys
     * @return array<string, string>
     */
    public static function only(array $keys): array
    {
        $values = [];
        foreach ($keys as $key) {
            $values[$key] = self::post($key);
        }

        return $values;
    }
}
