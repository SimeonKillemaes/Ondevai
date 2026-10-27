<?php

declare(strict_types=1);

namespace OndeVai\Core;

/**
 * Starts the PHP session with safe cookie settings and keeps one-time
 * "flash" messages that are shown on the next page (after a redirect).
 */
final class Session
{
    private const FLASH_KEY = '_flash';

    public static function start(bool $secureCookie): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        ini_set('session.use_strict_mode', '1');   // refuse session ids the server did not create
        ini_set('session.use_only_cookies', '1');  // never accept a session id in the URL
        session_name('ondevai_session');
        session_set_cookie_params([
            'lifetime' => 0,           // until the browser is closed
            'path' => '/',
            'secure' => $secureCookie, // HTTPS only in production
            'httponly' => true,        // JavaScript cannot read the cookie
            'samesite' => 'Lax',       // not sent with POSTs from other sites
        ]);
        session_start();
    }

    /** @param 'success'|'notice'|'error' $type */
    public static function flash(string $type, string $message): void
    {
        $_SESSION[self::FLASH_KEY][] = ['type' => $type, 'message' => $message];
    }

    /** Returns the flash messages and removes them, so each is shown once. */
    public static function takeFlashes(): array
    {
        $messages = $_SESSION[self::FLASH_KEY] ?? [];
        unset($_SESSION[self::FLASH_KEY]);

        return $messages;
    }
}
