<?php

declare(strict_types=1);

namespace OndeVai\Controllers;

use OndeVai\Core\Csrf;
use OndeVai\Core\HttpException;
use OndeVai\Core\Request;
use OndeVai\Core\View;

abstract class Controller
{
    /** @param array<string, mixed> $data */
    protected function render(string $view, array $data = [], int $status = 200): void
    {
        http_response_code($status);
        echo View::render($view, $data);
    }

    /** Call at the start of every POST action. */
    protected function verifyCsrf(): void
    {
        if (!Csrf::isValid(Request::post(Csrf::FIELD_NAME))) {
            throw new HttpException(419, 'This form has expired. Please go back, reload the page and try again.');
        }
    }
}
