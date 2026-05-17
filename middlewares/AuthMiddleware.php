<?php

declare(strict_types=1);

final class AuthMiddleware
{
    public static function resolve(Request $request, array $roles = []): array
    {
        $token = $request->bearerToken();

        if ($token === null) {
            Response::error('Token de autenticação ausente.', 401);
        }

        try {
            $payload = Jwt::decode($token, (string) APP_CONFIG['key']);
        } catch (Throwable $throwable) {
            Response::error($throwable->getMessage(), 401);
        }

        $pdo = Database::pdo();
        $statement = $pdo->prepare('SELECT * FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => (int) ($payload['sub'] ?? 0)]);
        $user = $statement->fetch();

        if (!$user) {
            Response::error('Utilizador autenticado não encontrado.', 401);
        }

        if (($user['status'] ?? null) !== 'active') {
            Response::error('Utilizador inactivo ou bloqueado.', 403);
        }

        if ($roles !== [] && !in_array($user['role'], $roles, true)) {
            Response::error('Sem permissão para executar esta operação.', 403);
        }

        $request->setUser($user);

        if (($user['role'] ?? null) === 'restaurant') {
            $restaurantStatement = $pdo->prepare('SELECT * FROM restaurants WHERE user_id = :user_id ORDER BY id ASC LIMIT 1');
            $restaurantStatement->execute(['user_id' => (int) $user['id']]);
            $request->setAttribute('restaurant', $restaurantStatement->fetch() ?: null);
        }

        return $user;
    }
}
