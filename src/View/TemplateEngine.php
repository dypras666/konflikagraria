<?php

declare(strict_types=1);

namespace App\View;

use RuntimeException;

final class TemplateEngine
{
    /** @var array<string, string> */
    private array $sections = [];

    /** @var list<string> */
    private array $sectionStack = [];

    private string $baseDir;

    public function __construct(string $baseDir)
    {
        $this->baseDir = rtrim($baseDir, '/\\');
    }

    /**
     * Render a template file with isolated scope.
     *
     * @param array<string, mixed> $data
     */
    public function render(string $template, array $data = []): string
    {
        $path = $this->resolvePath($template);
        $render = function (string $__path, array $__data): string {
            extract($__data, EXTR_SKIP);
            ob_start();
            try {
                include $__path;
                return (string) ob_get_clean();
            } catch (\Throwable $e) {
                ob_end_clean();
                throw $e;
            }
        };

        return $render($path, $data);
    }

    /**
     * Render a page view wrapped inside a layout template.
     *
     * @param array<string, mixed> $data
     */
    public function renderWithLayout(string $view, string $layout, array $data = []): string
    {
        $this->sections = [];
        $this->sectionStack = [];

        $content = $this->render($view, $data);
        $layoutData = array_merge($data, ['content' => $content]);

        return $this->render($layout, $layoutData);
    }

    /**
     * Render a reusable partial template.
     *
     * @param array<string, mixed> $data
     */
    public function partial(string $partial, array $data = []): string
    {
        return $this->render('partials/' . ltrim($partial, '/'), $data);
    }

    public function startSection(string $name): void
    {
        $this->sectionStack[] = $name;
        ob_start();
    }

    public function endSection(): void
    {
        if (empty($this->sectionStack)) {
            throw new RuntimeException('Tidak ada section aktif untuk ditutup.');
        }
        $name = array_pop($this->sectionStack);
        $this->sections[$name] = (string) ob_get_clean();
    }

    public function section(string $name, string $default = ''): string
    {
        return $this->sections[$name] ?? $default;
    }

    public function e(string $value): string
    {
        return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    private function resolvePath(string $template): string
    {
        $clean = str_replace('\\', '/', trim($template, '/\\'));
        if ($clean === '' || str_contains($clean, '..')) {
            throw new RuntimeException("Path template tidak valid: {$template}");
        }
        if (!str_ends_with($clean, '.php')) {
            $clean .= '.php';
        }
        $fullPath = $this->baseDir . '/' . $clean;
        if (!is_file($fullPath)) {
            throw new RuntimeException("Template tidak ditemukan: {$clean}");
        }
        return $fullPath;
    }
}
