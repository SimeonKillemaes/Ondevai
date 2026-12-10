<?php

declare(strict_types=1);

namespace OndeVai\Services;

/**
 * Rules for the connect page /connect/distill (US-29, contract section 2), without a database.
 *
 * - returnUrl must start with Distill's origin followed by "/", so OndeVai never sends anyone
 *   to another site ("https://distill-ma7f.vercel.app.evil.com/…" does not start with
 *   "https://distill-ma7f.vercel.app/").
 * - state must be present and of reasonable length; it is passed back unchanged.
 */
final class ConnectRules
{
    public const STATE_MIN = 8;
    public const STATE_MAX = 256;
    public const RETURN_URL_MAX = 2000;

    public const INVALID_LINK = 'This link to connect Distill is not valid. Please start again from Distill.';

    /** True when both parameters may be used. */
    public static function isValid(string $state, string $returnUrl, string $origin): bool
    {
        return self::isValidState($state) && self::isAllowedReturnUrl($returnUrl, $origin);
    }

    /** 8–256 visible characters (no spaces or control characters). */
    public static function isValidState(string $state): bool
    {
        // "D": "$" is the real end of the text, so a trailing line break does not slip through
        return preg_match('/^[\x21-\x7E]{' . self::STATE_MIN . ',' . self::STATE_MAX . '}$/D', $state) === 1;
    }

    public static function isAllowedReturnUrl(string $returnUrl, string $origin): bool
    {
        if (strlen($returnUrl) > self::RETURN_URL_MAX || preg_match('/^[\x21-\x7E]+$/D', $returnUrl) !== 1) {
            return false; // empty, too long, or with spaces / control characters (e.g. a line break)
        }
        if (str_contains($returnUrl, '\\')) {
            return false; // some browsers read "\" as "/"
        }

        return str_starts_with($returnUrl, rtrim($origin, '/') . '/');
    }

    /**
     * returnUrl with the parameters added and URL-encoded: "?code=…&state=…", or "&…" when
     * returnUrl already has a query. A "#fragment" stays at the end.
     *
     * @param array<string, string> $parameters
     */
    public static function redirectUrl(string $returnUrl, array $parameters): string
    {
        [$url, $fragment] = array_pad(explode('#', $returnUrl, 2), 2, null);
        $query = http_build_query($parameters, '', '&', PHP_QUERY_RFC3986);

        return $url . (str_contains($url, '?') ? '&' : '?') . $query . ($fragment !== null ? '#' . $fragment : '');
    }
}
