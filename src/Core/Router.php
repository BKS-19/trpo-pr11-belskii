<?php

declare(strict_types=1);

namespace App\Core;

final class Router
{
    private array $routes = [];

    public function __construct(
        private \Closure $notFound,
        private \Closure $methodNotAllowed
    ) {
    }

    public function add(string $method, string $path, callable $action): void
    {
        $pattern = preg_quote($path, '~');
        $pattern = str_replace('\\{id\\}', '([0-9]+)', $pattern);
        $this->routes[] = [$method, '~^' . $pattern . '$~D', $action];
    }

    public function dispatch(string $method, string $uri): void
    {
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $allowed = [];

        foreach ($this->routes as [$routeMethod, $pattern, $action]) {
            if (!preg_match($pattern, $path, $matches)) {
                continue;
            }

            if ($method === $routeMethod) {
                $action(...array_slice($matches, 1));
                return;
            }

            $allowed[] = $routeMethod;
        }

        if ($allowed !== []) {
            header('Allow: ' . implode(', ', array_unique($allowed)));
            ($this->methodNotAllowed)();
            return;
        }

        ($this->notFound)();
    }
}
