<?php
declare(strict_types=1);

namespace App\Core;

final class Router
{
    /** @var array<int, array{method:string, pattern:string, regex:string, handler:array, options:array}> */
    private array $routes = [];

    public function get(string $pattern, array $handler, array $options = []): void
    {
        $this->add('GET', $pattern, $handler, $options);
    }

    public function post(string $pattern, array $handler, array $options = []): void
    {
        $this->add('POST', $pattern, $handler, $options);
    }

    public function add(string $method, string $pattern, array $handler, array $options = []): void
    {
        $regex = '#^' . preg_replace_callback('/\{(\w+)\}/', static fn($m) => '(?P<' . $m[1] . '>[0-9]+|[A-Za-z0-9_\-\.]+)', $pattern) . '$#';
        $this->routes[] = ['method' => $method, 'pattern' => $pattern, 'regex' => $regex, 'handler' => $handler, 'options' => $options];
    }

    /** @return array{0: array|null, 1: array, 2: bool} [route, params, methodMismatch] */
    public function match(string $method, string $path): array
    {
        $mismatch = false;
        foreach ($this->routes as $route) {
            if (preg_match($route['regex'], $path, $m)) {
                if ($route['method'] !== $method && !($method === 'HEAD' && $route['method'] === 'GET')) {
                    $mismatch = true;
                    continue;
                }
                $params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                return [$route, $params, false];
            }
        }
        return [null, [], $mismatch];
    }
}
