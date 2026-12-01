<?php
namespace Oslo\Http;

final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->routes['GET'][$pattern] = $handler;
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->routes['POST'][$pattern] = $handler;
    }

    /** @return array{0: callable, 1: array}|null */
    public function match(string $method, string $path): ?array
    {
        foreach ($this->routes[$method === 'HEAD' ? 'GET' : $method] ?? [] as $pattern => $handler) {
            $regex = '#^' . preg_replace('#\\\\\{([a-z]+)\\\\\}#', '(?<$1>[^/]+?)', preg_quote($pattern, '#')) . '$#u';
            if (preg_match($regex, $path, $m)) {
                return [$handler, array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY)];
            }
        }
        return null;
    }
}
