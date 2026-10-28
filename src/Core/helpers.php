<?php

declare(strict_types=1);

/**
 * Escape a value for safe output in HTML (text and attribute values).
 * Use it on every value that is printed in a view.
 */
function e(?string $value): string
{
    return htmlspecialchars($value ?? '', ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
}

/**
 * A database timestamp shown in Lisbon time, e.g. "Wed 28 Oct, 18:00".
 */
function local_time(string $timestamp, string $format = 'D j M, H:i'): string
{
    return (new DateTimeImmutable($timestamp))
        ->setTimezone(new DateTimeZone(OndeVai\Core\SystemClock::TIMEZONE))
        ->format($format);
}

/** An amount from the database shown as "€12.50". */
function euro(string|float $amount): string
{
    return '€' . number_format((float) $amount, 2, '.', ',');
}

/** "★ 4.5 · 2 ratings", or "no ratings yet" (US-25). */
function rating_text(string|float|null $average, int|string $count): string
{
    $count = (int) $count;
    if ($average === null || $count === 0) {
        return 'no ratings yet';
    }

    return '★ ' . number_format((float) $average, 1) . ' · ' . $count . ($count === 1 ? ' rating' : ' ratings');
}

/**
 * Attributes that mark an input as invalid and link it to its error message,
 * so screen readers read the error together with the field.
 *
 * @param array<string, string> $errors
 */
function error_attrs(array $errors, string $field): string
{
    return isset($errors[$field])
        ? ' aria-invalid="true" aria-describedby="' . e($field) . '-error"'
        : '';
}

/**
 * The error message shown right below a field (empty when the field is fine).
 *
 * @param array<string, string> $errors
 */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field])
        ? '<p class="field-error" id="' . e($field) . '-error">' . e($errors[$field]) . '</p>'
        : '';
}
