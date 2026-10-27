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
