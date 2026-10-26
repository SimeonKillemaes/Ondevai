<?php

declare(strict_types=1);

namespace OndeVai\Core;

use InvalidArgumentException;

/**
 * Renders a template from src/Views and wraps it in a layout.
 * The template's HTML is passed to the layout as $content.
 */
final class View
{
    private const VIEWS_DIR = __DIR__ . '/../Views';

    /** @param array<string, mixed> $data variables available in the template */
    public static function render(string $view, array $data = [], ?string $layout = 'layout'): string
    {
        $content = self::renderFile($view, $data);

        if ($layout === null) {
            return $content;
        }

        return self::renderFile($layout, $data + ['content' => $content]);
    }

    /** @param array<string, mixed> $data */
    private static function renderFile(string $view, array $data): string
    {
        if (!preg_match('#^[a-z0-9_-]+(/[a-z0-9_-]+)*$#i', $view)) {
            throw new InvalidArgumentException("Invalid view name: $view");
        }

        $file = self::VIEWS_DIR . "/$view.php";
        if (!is_file($file)) {
            throw new InvalidArgumentException("View not found: $view");
        }

        extract($data, EXTR_SKIP);
        ob_start();
        try {
            require $file;
        } catch (\Throwable $exception) {
            ob_end_clean();
            throw $exception;
        }

        return (string) ob_get_clean();
    }
}
