<?php

declare(strict_types=1);

final class Request
{
    private array $body;
    private array $attributes = [];

    public function __construct()
    {
        $rawInput = file_get_contents('php://input') ?: '';
        $decoded = json_decode($rawInput, true);

        $this->body = is_array($decoded) ? $decoded : $_POST;
    }

    public function method(): string
    {
        return strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
    }

    public function path(): string
    {
        $path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';

        return $path !== '/' ? rtrim($path, '/') : $path;
    }

    public function all(): array
    {
        return array_replace($_GET, $this->body);
    }

    public function input(string $key, mixed $default = null): mixed
    {
        return $this->body[$key] ?? $_GET[$key] ?? $default;
    }

    public function only(array $keys): array
    {
        $payload = [];

        foreach ($keys as $key) {
            if (array_key_exists($key, $this->body)) {
                $payload[$key] = $this->body[$key];
            }
        }

        return $payload;
    }

    public function header(string $name, mixed $default = null): mixed
    {
        $serverKey = 'HTTP_' . strtoupper(str_replace('-', '_', $name));

        return $_SERVER[$serverKey] ?? $default;
    }

    public function bearerToken(): ?string
    {
        $authorization = $this->header('Authorization');

        if (!is_string($authorization) || !preg_match('/Bearer\s+(.*)$/i', $authorization, $matches)) {
            return null;
        }

        return trim($matches[1]);
    }

    public function setAttribute(string $key, mixed $value): void
    {
        $this->attributes[$key] = $value;
    }

    public function attribute(string $key, mixed $default = null): mixed
    {
        return $this->attributes[$key] ?? $default;
    }

    public function setUser(array $user): void
    {
        $this->attributes['user'] = $user;
    }

    public function user(): ?array
    {
        $user = $this->attributes['user'] ?? null;

        return is_array($user) ? $user : null;
    }
}
