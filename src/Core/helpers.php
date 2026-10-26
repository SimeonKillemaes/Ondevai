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
