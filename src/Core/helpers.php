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
