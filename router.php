<?php

declare(strict_types=1);

final class DevRouter
{
    public function __construct(private readonly string $rootDir)
    {
    }

    public function dispatch(string $requestUri): bool
    {
        $uriPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';

        if (preg_match('#^/(src|storage|templates|tools/geo)(/|$)#', $uriPath) || $uriPath === '/router.php') {
            http_response_code(403);
            header('Content-Type: text/plain; charset=utf-8');
            echo '403 Forbidden';
            return true;
        }

        $target = $this->rootDir . $uriPath;
        if ($uriPath !== '/' && is_file($target)) {
            return false;
        }

        require $this->rootDir . '/index.php';
        return true;
    }
}

$router = new DevRouter(__DIR__);
return $router->dispatch($_SERVER['REQUEST_URI'] ?? '/');
