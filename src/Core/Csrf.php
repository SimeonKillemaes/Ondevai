<?php

declare(strict_types=1);

namespace OndeVai\Core;

/**
 * Protection against cross-site request forgery: every form carries a secret
 * token from the session, and a POST without the right token is refused.
 * Another website cannot know the token, so it cannot submit our forms.
 */
final class Csrf
{
    private const SESSION_KEY = '_csrf';
    public const FIELD_NAME = '_csrf';

    public static function token(): string
    {
        if (empty($_SESSION[self::SESSION_KEY])) {
            $_SESSION[self::SESSION_KEY] = bin2hex(random_bytes(32));
        }

        return $_SESSION[self::SESSION_KEY];
    }

    /** Hidden input to put inside every POST form. */
    public static function field(): string
    {
        return '<input type="hidden" name="' . self::FIELD_NAME . '" value="' . e(self::token()) . '">';
    }

    public static function isValid(string $submitted): bool
    {
        $expected = $_SESSION[self::SESSION_KEY] ?? '';

        // hash_equals compares in constant time, so the token cannot be guessed by timing
        return $expected !== '' && hash_equals($expected, $submitted);
    }

    /** New token, e.g. after logging in. */
    public static function regenerate(): void
    {
        unset($_SESSION[self::SESSION_KEY]);
    }
}
