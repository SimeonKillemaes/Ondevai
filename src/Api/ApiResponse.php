<?php

declare(strict_types=1);

namespace OndeVai\Api;

/**
 * One API answer: status and JSON body. Built by handlers, sent by send() in the front controller,
 * so tests can look at an answer without a web server.
 */
final class ApiResponse
{
    /** @param array<string, mixed>|null $data null = no body (204) */
    private function __construct(
        public readonly int $status,
        public readonly ?array $data,
        public readonly ?ApiError $error = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function json(array $data, int $status = 200): self
    {
        return new self($status, $data);
    }

    public static function noContent(): self
    {
        return new self(204, null);
    }

    /** The only way to answer an error: {"error": {"code": "…", "message": "…"}} with the code's status. */
    public static function error(ApiError $error, ?string $message = null): self
    {
        return new self($error->status(), [
            'error' => ['code' => $error->value, 'message' => $message ?? $error->message()],
        ], $error);
    }

    /** The body as JSON text (UTF-8, accents and slashes kept as they are), or '' for 204. */
    public function body(): string
    {
        if ($this->data === null) {
            return '';
        }

        return json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }

    public function send(): void
    {
        http_response_code($this->status);
        header('Content-Type: application/json; charset=utf-8');
        header('Cache-Control: no-store');
        echo $this->body();
    }
}
