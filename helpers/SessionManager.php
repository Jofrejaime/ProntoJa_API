<?php

declare(strict_types=1);

final class SessionManager
{
    public static function issue(int $userId, string $role, ?array $user = null): array
    {
        $pdo = Database::pdo();
        $user = $user ?? self::loadUser($userId);

        if (!is_array($user)) {
            Response::error('Utilizador não encontrado.', 404);
        }

        $refreshToken = bin2hex(random_bytes(48));
        $refreshExpiresAt = (new DateTimeImmutable())->add(new DateInterval('P' . max(1, (int) APP_CONFIG['refresh_ttl_days']) . 'D'));

        $statement = $pdo->prepare(
            'INSERT INTO refresh_tokens (user_id, token_hash, expires_at, user_agent, ip_address) VALUES (:user_id, :token_hash, :expires_at, :user_agent, :ip_address)'
        );
        $statement->execute([
            'user_id' => $userId,
            'token_hash' => self::hash($refreshToken),
            'expires_at' => $refreshExpiresAt->format('Y-m-d H:i:s'),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? null,
            'ip_address' => $_SERVER['REMOTE_ADDR'] ?? null,
        ]);

        $accessToken = Jwt::encode(
            [
                'sub' => $userId,
                'role' => $role,
            ],
            (string) APP_CONFIG['key'],
            (int) APP_CONFIG['jwt_ttl_minutes']
        );

        unset($user['password']);

        return [
            'access_token' => $accessToken,
            'refresh_token' => $refreshToken,
            'token_type' => 'Bearer',
            'expires_in_minutes' => (int) APP_CONFIG['jwt_ttl_minutes'],
            'refresh_expires_in_days' => (int) APP_CONFIG['refresh_ttl_days'],
            'user' => $user,
        ];
    }

    public static function refresh(string $refreshToken): array
    {
        $pdo = Database::pdo();
        $tokenRow = self::findValidRefreshToken($refreshToken);

        if (!is_array($tokenRow)) {
            Response::error('Refresh token inválido ou expirado.', 401);
        }

        $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE id = :id')
            ->execute(['id' => (int) $tokenRow['id']]);

        $user = self::loadUser((int) $tokenRow['user_id']);

        if (!is_array($user)) {
            Response::error('Utilizador não encontrado.', 404);
        }

        if (($user['status'] ?? null) !== 'active') {
            Response::error('Utilizador inactivo ou bloqueado.', 403);
        }

        return self::issue((int) $user['id'], (string) $user['role'], $user);
    }

    public static function revoke(string $refreshToken): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE token_hash = :token_hash')
            ->execute(['token_hash' => self::hash($refreshToken)]);
    }

    public static function revokeAllForUser(int $userId): void
    {
        $pdo = Database::pdo();
        $pdo->prepare('UPDATE refresh_tokens SET revoked_at = NOW() WHERE user_id = :user_id AND revoked_at IS NULL')
            ->execute(['user_id' => $userId]);
    }

    private static function findValidRefreshToken(string $refreshToken): ?array
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'SELECT * FROM refresh_tokens WHERE token_hash = :token_hash AND revoked_at IS NULL AND expires_at > NOW() LIMIT 1'
        );
        $statement->execute(['token_hash' => self::hash($refreshToken)]);

        $tokenRow = $statement->fetch();

        return is_array($tokenRow) ? $tokenRow : null;
    }

    private static function loadUser(int $userId): ?array
    {
        $statement = Database::pdo()->prepare('SELECT id, name, email, phone, password, role, status, avatar, created_at, updated_at FROM users WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $userId]);
        $user = $statement->fetch();

        return is_array($user) ? $user : null;
    }

    private static function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
