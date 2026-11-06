<?php

declare(strict_types=1);

namespace OndeVai\Tests\Http;

use RuntimeException;

/**
 * Starts the real app with PHP's built-in web server (php -S), like the Playwright tests do,
 * so the HTTP tests go through the front controller, router and controllers.
 * One server per port; all of them are stopped when PHPUnit ends.
 */
final class TestServer
{
    /** @var array<int, resource> port => process */
    private static array $processes = [];

    /**
     * @param array<string, string> $env environment variables for the app (they win over .env)
     * @return string base URL, e.g. http://127.0.0.1:8010
     */
    public static function start(int $port, array $env): string
    {
        $url = "http://127.0.0.1:$port";
        if (isset(self::$processes[$port])) {
            return $url;
        }

        $root = dirname(__DIR__, 2);
        $nowhere = PHP_OS_FAMILY === 'Windows' ? 'NUL' : '/dev/null';
        // An array command starts php directly (no shell), so proc_terminate really stops it
        $process = proc_open(
            [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root . '/public'],
            [0 => ['pipe', 'r'], 1 => ['file', $nowhere, 'w'], 2 => ['file', $nowhere, 'w']],
            $pipes,
            $root,
            $env + getenv()
        );
        if (!is_resource($process)) {
            throw new RuntimeException("Could not start the test server on port $port.");
        }
        self::$processes[$port] = $process;
        if (count(self::$processes) === 1) {
            register_shutdown_function([self::class, 'stopAll']);
        }

        self::waitUntilListening($port);

        return $url;
    }

    public static function stopAll(): void
    {
        foreach (self::$processes as $process) {
            proc_terminate($process);
            proc_close($process);
        }
        self::$processes = [];
    }

    private static function waitUntilListening(int $port): void
    {
        $deadline = microtime(true) + 20;
        while (microtime(true) < $deadline) {
            $socket = @fsockopen('127.0.0.1', $port, $errorCode, $errorMessage, 0.5);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(100_000);
        }

        throw new RuntimeException("The test server on port $port did not start. Is the port already in use?");
    }
}
