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

/**
 * A small line icon as inline SVG (no icon font or extra request). Icons are decorative:
 * the text next to them always says the same, so screen readers skip them (aria-hidden).
 */
function icon(string $name): string
{
    $paths = [
        'basket' => '<path d="M5 10h14l-1.5 9h-11z"/><path d="M9 10l3-6 3 6"/>',
        'route' => '<circle cx="6" cy="18" r="2"/><circle cx="18" cy="6" r="2"/><path d="M8 18h7a3 3 0 0 0 0-6H9a3 3 0 0 1 0-6h7"/>',
        'list' => '<path d="M9 6h11M9 12h11M9 18h11"/><path d="M4 6h.01M4 12h.01M4 18h.01"/>',
        'box' => '<path d="M3 7l9-4 9 4-9 4z"/><path d="M3 7v10l9 4 9-4V7"/><path d="M12 11v10"/>',
        'star' => '<path d="M12 3l2.7 5.6 6.1.9-4.4 4.3 1 6.1L12 17l-5.4 2.9 1-6.1-4.4-4.3 6.1-.9z"/>',
        'people' => '<circle cx="9" cy="8" r="3"/><path d="M3 20a6 6 0 0 1 12 0"/><path d="M16 5a3 3 0 0 1 0 6M18 20a6 6 0 0 0-3-5.2"/>',
        'search' => '<circle cx="11" cy="11" r="6"/><path d="M20 20l-4.5-4.5"/>',
        'arrow' => '<path d="M5 12h14M13 6l6 6-6 6"/>',
        'pin' => '<path d="M12 21s-6-5.3-6-10a6 6 0 0 1 12 0c0 4.7-6 10-6 10z"/><circle cx="12" cy="11" r="2"/>',
        'clock' => '<circle cx="12" cy="12" r="8"/><path d="M12 8v4l3 2"/>',
        'store' => '<path d="M4 9l1.5-5h13L20 9"/><path d="M4 9h16v2a3 3 0 0 1-5.3 2 3 3 0 0 1-5.4 0A3 3 0 0 1 4 11z"/><path d="M5 13v7h14v-7"/>',
        'compass' => '<circle cx="12" cy="12" r="9"/><path d="M15.5 8.5l-2 5-5 2 2-5z"/>',
        'back' => '<path d="M19 12H5M11 18l-6-6 6-6"/>',
        'check' => '<path d="M5 12.5l4.5 4.5L19 7"/>',
    ];

    return '<svg class="icon" viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.75"'
        . ' stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' . ($paths[$name] ?? '') . '</svg>';
}

/**
 * The box above a form with errors: how many fields need attention, each message as a link
 * that jumps to the message next to its field (the messages have the id "<field>-error").
 *
 * @param array<string, string> $errors field => message
 * @param list<string> $order the fields in the order they appear on the page (others follow)
 */
function error_summary(array $errors, array $order = []): string
{
    if ($errors === []) {
        return '';
    }
    $position = array_flip($order);
    uksort($errors, fn (string $a, string $b): int => ($position[$a] ?? PHP_INT_MAX) <=> ($position[$b] ?? PHP_INT_MAX));

    $items = '';
    foreach ($errors as $field => $message) {
        $items .= '<li><a href="#' . e($field) . '-error">' . e($message) . '</a></li>';
    }
    $count = count($errors);

    return '<div class="alert alert--error" role="alert"><p class="alert__title">Please correct '
        . ($count === 1 ? 'this field' : "these $count fields") . ':</p><ul class="alert__list">' . $items . '</ul></div>';
}

/**
 * Who verified a paid amount (assignments.verified_by), as short text:
 * the simulated Continente till, or a receipt checked by Distill (API 3.2).
 */
function verified_text(?string $verifiedBy): string
{
    return $verifiedBy === 'distill_receipt' ? 'receipt checked by Distill' : 'confirmed by Continente (simulation)';
}

/**
 * A store name without the repeated "Continente " in front (every store is a Continente), as HTML:
 * the word is only hidden visually, so screen readers and labels still have the full name.
 */
function store_name(string $name): string
{
    $short = preg_replace('/^Continente\s+/u', '', $name);

    return ($short !== $name ? '<span class="visually-hidden">Continente </span>' : '') . e((string) $short);
}

/**
 * The stores of a request as small boxes ("chips") instead of one long line of text.
 * "Continente " is only hidden visually (every store is a Continente); screen readers still hear
 * the full name. When the request allows every store, one chip "Every store" is shown.
 *
 * @param list<string>|string|null $names a list, or the names joined with "|" by the repositories
 */
function store_chips(array|string|null $names, bool $allStores = false): string
{
    if ($allStores) {
        return '<span class="store-chips"><span class="store-chip store-chip--all">Every store</span></span>';
    }

    $list = is_array($names) ? $names : array_filter(explode('|', (string) $names), 'strlen');
    $chips = [];
    foreach ($list as $name) {
        $chips[] = '<span class="store-chip">' . store_name($name) . '</span>';
    }

    // the hidden commas make screen readers pause between the stores
    return '<span class="store-chips">' . implode('<span class="visually-hidden">, </span>', $chips) . '</span>';
}
