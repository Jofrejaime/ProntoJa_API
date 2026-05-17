<?php

declare(strict_types=1);

final class Router
{
    private array $routes = [];

    public function add(string $method, string $path, callable $handler, array $options = []): void
    {
        $this->routes[] = [
            'method' => strtoupper($method),
            'path' => rtrim($path, '/') ?: '/',
            'handler' => $handler,
            'options' => $options,
        ];
    }

    public function get(string $path, callable $handler, array $options = []): void
    {
        $this->add('GET', $path, $handler, $options);
    }

    public function post(string $path, callable $handler, array $options = []): void
    {
        $this->add('POST', $path, $handler, $options);
    }

    public function put(string $path, callable $handler, array $options = []): void
    {
        $this->add('PUT', $path, $handler, $options);
    }

    public function patch(string $path, callable $handler, array $options = []): void
    {
        $this->add('PATCH', $path, $handler, $options);
    }

    public function delete(string $path, callable $handler, array $options = []): void
    {
        $this->add('DELETE', $path, $handler, $options);
    }

    public function dispatch(Request $request): void
    {
        $path = $request->path();
        $method = $request->method();

        if ($method === 'OPTIONS') {
            Response::json(null, 204);
        }

        foreach ($this->routes as $route) {
            if ($route['method'] !== $method) {
                continue;
            }

            $parameters = $this->match($route['path'], $path);

            if ($parameters === null) {
                continue;
            }

            if (($route['options']['auth'] ?? false) === true) {
                AuthMiddleware::resolve($request, $route['options']['roles'] ?? []);
            }

            $result = ($route['handler'])($request, $parameters);

            if ($result !== null) {
                Response::success($result);
            }

            return;
        }

        Response::error('Endpoint não encontrado.', 404);
    }

    private function match(string $routePath, string $requestPath): ?array
    {
        $routePath = rtrim($routePath, '/') ?: '/';
        $requestPath = rtrim($requestPath, '/') ?: '/';

        $pattern = preg_replace('/\{([a-zA-Z_][a-zA-Z0-9_]*)\}/', '(?P<$1>[^/]+)', $routePath);
        $pattern = '#^' . $pattern . '$#';

        if (!preg_match($pattern, $requestPath, $matches)) {
            return null;
        }

        $parameters = [];

        foreach ($matches as $key => $value) {
            if (is_string($key)) {
                $parameters[$key] = $value;
            }
        }

        return $parameters;
    }
}
