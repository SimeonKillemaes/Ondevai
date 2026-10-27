<?php

declare(strict_types=1);

namespace OndeVai\Core;

final class Response
{
    /** Sends the browser to another page and stops the script. */
    public static function redirect(string $path): never
    {
        // 303 See Other: after a POST, the browser loads the new page with GET
        header('Location: ' . $path, true, 303);
        exit;
    }
}
