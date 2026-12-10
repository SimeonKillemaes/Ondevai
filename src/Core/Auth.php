<?php

declare(strict_types=1);

namespace OndeVai\Core;

/**
 * Who is logged in. Only the user id and name are kept in the session.
 */
final class Auth
{
    public static function login(int $userId, string $name): void
    {
        // New session id on log in, so an id an attacker planted beforehand becomes useless
        session_regenerate_id(true);
        Csrf::regenerate();
        $_SESSION['user_id'] = $userId;
        $_SESSION['user_name'] = $name;
    }

    public static function logout(): void
    {
        $_SESSION = [];
        $cookie = session_get_cookie_params();
        setcookie(session_name(), '', [
            'expires' => time() - 3600,
            'path' => $cookie['path'],
            'secure' => $cookie['secure'],
            'httponly' => $cookie['httponly'],
            'samesite' => $cookie['samesite'],
        ]);
        session_destroy();
    }

    public static function check(): bool
    {
        return self::userId() !== null;
    }

    public static function userId(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    public static function userName(): string
    {
        return (string) ($_SESSION['user_name'] ?? '');
    }

    /** Keep the name in the header up to date after a profile change. */
    public static function rename(string $name): void
    {
        $_SESSION['user_name'] = $name;
    }

    /** Guard for pages that need a logged-in user; returns the user id. */
    public static function requireLogin(): int
    {
        $userId = self::userId();
        if ($userId === null) {
            Session::flash('notice', 'Please log in to continue.');
            Response::redirect('/login');
        }

        return $userId;
    }

    /**
     * After logging in or registering, go back to the page that sent the user to log in:
     * the invite link (US-19) or the Distill connect page (US-29).
     * Only these two OndeVai paths are kept, so this can never send someone to another website.
     */
    public static function rememberReturnPath(string $path): void
    {
        if (self::isAllowedReturnPath($path)) {
            $_SESSION['return_path'] = $path;
        }
    }

    /** The remembered path (once), or null. */
    public static function takeReturnPath(): ?string
    {
        $path = $_SESSION['return_path'] ?? null;
        unset($_SESSION['return_path']);

        return is_string($path) && self::isAllowedReturnPath($path) ? $path : null;
    }

    public static function isAllowedReturnPath(string $path): bool
    {
        // "D": "$" is the real end of the text, so a trailing line break does not slip through
        return preg_match('#^/join/[A-Za-z0-9]+$#D', $path) === 1
            || preg_match('#^/connect/distill\?[\x21-\x7E]+$#D', $path) === 1;
    }

    /** Guard for the register and log-in pages: logged-in users go to the dashboard. */
    public static function requireGuest(): void
    {
        if (self::check()) {
            Response::redirect('/dashboard');
        }
    }
}
