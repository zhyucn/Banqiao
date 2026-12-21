<?php

declare(strict_types=1);

namespace Banqiao\System;

/**
 * 轻量路由：支持命名占位符、方法区分与 405。
 */
final class Router
{
    /** @var array<string, list<array{regex: string, params: list<string>, handler: callable|array{0: class-string, 1: string}}>> */
    private array $routes = [];

    /** @var array<string, string> */
    private array $constraints = [
        'id' => '[1-9][0-9]*',
        'page' => '[1-9][0-9]*',
        'slug' => '[a-z0-9]+(?:-[a-z0-9]+)*',
        'year' => '[0-9]{4}',
        'month' => '0[1-9]|1[0-2]',
        'archive' => '[0-9]{4}_(?:0[1-9]|1[0-2])',
    ];

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function get(string $pattern, callable|array $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function post(string $pattern, callable|array $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    /**
     * @param callable|array{0: class-string, 1: string} $handler
     */
    public function add(string $method, string $pattern, callable|array $handler): void
    {
        $method = strtoupper($method);
        $segments = $pattern === '/' ? [] : explode('/', trim($pattern, '/'));
        $regexParts = [];
        $params = [];

        foreach ($segments as $segment) {
            if (preg_match('/^\{([a-z]+)\}$/', $segment, $match) === 1) {
                $name = $match[1];
                $constraint = $this->constraints[$name] ?? '[^/]+';
                $regexParts[] = '(?P<' . $name . '>' . $constraint . ')';
                $params[] = $name;
                continue;
            }
            $regexParts[] = preg_quote($segment, '~');
        }

        $regex = '~^/' . implode('/', $regexParts) . '$~uD';
        $this->routes[$method][] = [
            'regex' => $regex,
            'params' => $params,
            'handler' => $handler,
        ];
    }

    public function dispatch(string $method, string $path): void
    {
        $method = strtoupper($method);
        $lookupMethod = $method === 'HEAD' ? 'GET' : $method;
        $allowed = [];
        if (str_ends_with($path, '.html')) {
            $path = substr($path, 0, -5);
        }

        foreach ($this->routes as $routeMethod => $routes) {
            foreach ($routes as $route) {
                if (preg_match($route['regex'], $path, $matches) !== 1) {
                    continue;
                }
                $allowed[] = $routeMethod;
                if ($routeMethod !== $lookupMethod) {
                    continue;
                }

                $arguments = [];
                foreach ($route['params'] as $name) {
                    $value = (string) ($matches[$name] ?? '');
                    $arguments[] = in_array($name, ['id', 'page', 'year', 'month'], true)
                        ? (int) $value
                        : $value;
                }

                $handler = $route['handler'];
                if (is_array($handler)) {
                    /** @var class-string $class */
                    $class = $handler[0];
                    $controller = new $class();
                    $result = $controller->{$handler[1]}(...$arguments);
                } else {
                    $result = $handler(...$arguments);
                }
                if (is_string($result)) {
                    echo $result;
                }

                return;
            }
        }

        if ($allowed !== []) {
            $allowed = array_values(array_unique($allowed));
            header('Allow: ' . implode(', ', $allowed));
            abort(405, '不支持该请求方法。');
        }

        abort(404);
    }
}
