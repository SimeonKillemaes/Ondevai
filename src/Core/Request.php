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
     * "https://ondevai.onrender.com" or "http://localhost:8000", for links that are copied
     * and sent to others (the invite link). Render serves HTTPS through a proxy that says so
     * in X-Forwarded-Proto.
     */
    public static function baseUrl(): string
    {
        $https = ($_SERVER['HTTPS'] ?? '') === 'on' || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';

        return ($https ? 'https' : 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost');
    }

    /** A value from the URL query string (?store=2); '' when missing or not text. */
    public static function query(string $key): string
    {
        $value = $_GET[$key] ?? '';

        return is_string($value) ? trim($value) : '';
    }

    /**
     * Values of fields named like name="outcome[3]", keyed by the number in brackets.
     * Radio groups where nothing is chosen are simply missing.
     *
     * @return array<int, string>
     */
    public static function postMap(string $key): array
    {
        $values = $_POST[$key] ?? [];
        if (!is_array($values)) {
            return [];
        }

        $clean = [];
        foreach ($values as $index => $value) {
            if (is_int($index) && is_string($value)) {
                $clean[$index] = trim($value);
            }
        }

        return $clean;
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

    /**
     * The values of a group of checkboxes, e.g. name="stores[]".
     *
     * @return list<string>
     */
    public static function postList(string $key): array
    {
        $values = $_POST[$key] ?? [];
        if (!is_array($values)) {
            return [];
        }

        return array_values(array_map('trim', array_filter($values, 'is_string')));
    }

    /**
     * Repeated rows of fields, e.g. name="items[3][product]", renumbered 0, 1, 2…
     * (rows removed in the browser leave gaps in the numbers).
     *
     * @param list<string> $fields the fields every row has
     * @return list<array<string, string>>
     */
    public static function postRows(string $key, array $fields): array
    {
        $rows = $_POST[$key] ?? [];
        if (!is_array($rows)) {
            return [];
        }

        $clean = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $values = [];
            foreach ($fields as $field) {
                $values[$field] = is_string($row[$field] ?? null) ? trim($row[$field]) : '';
            }
            $clean[] = $values;
        }

        return $clean;
    }
}
