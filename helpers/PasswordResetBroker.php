<?php

declare(strict_types=1);

final class PasswordResetBroker
{
    public static function create(string $email): array
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare('SELECT id, name, email FROM users WHERE email = :email LIMIT 1');
        $statement->execute(['email' => $email]);
        $user = $statement->fetch();

        if (!is_array($user)) {
            return [
                'sent' => true,
                'message' => 'Se o email existir, foi gerado um link de recuperação.',
            ];
        }

        $token = bin2hex(random_bytes(48));
        $expiresAt = (new DateTimeImmutable())->add(new DateInterval('PT' . max(1, (int) APP_CONFIG['password_reset_ttl_minutes']) . 'M'));

        $pdo->prepare('INSERT INTO password_reset_tokens (user_id, email, token_hash, expires_at) VALUES (:user_id, :email, :token_hash, :expires_at)')
            ->execute([
                'user_id' => (int) $user['id'],
                'email' => $email,
                'token_hash' => self::hash($token),
                'expires_at' => $expiresAt->format('Y-m-d H:i:s'),
            ]);

        return [
            'sent' => true,
            'message' => 'Se o email existir, foi gerado um link de recuperação.',
            'recovery_token' => $token,
            'expires_in_minutes' => (int) APP_CONFIG['password_reset_ttl_minutes'],
        ];
    }

    public static function reset(string $token, string $newPassword): array
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'SELECT * FROM password_reset_tokens WHERE token_hash = :token_hash AND used_at IS NULL AND expires_at > NOW() LIMIT 1'
        );
        $statement->execute(['token_hash' => self::hash($token)]);
        $resetRow = $statement->fetch();

        if (!is_array($resetRow)) {
            Response::error('Token de recuperação inválido ou expirado.', 401);
        }

        $passwordHash = password_hash($newPassword, PASSWORD_BCRYPT);

        $pdo->beginTransaction();

        try {
            $pdo->prepare('UPDATE users SET password = :password WHERE id = :id')
                ->execute([
                    'password' => $passwordHash,
                    'id' => (int) $resetRow['user_id'],
                ]);

            $pdo->prepare('UPDATE password_reset_tokens SET used_at = NOW() WHERE id = :id')
                ->execute(['id' => (int) $resetRow['id']]);

            SessionManager::revokeAllForUser((int) $resetRow['user_id']);

            $pdo->commit();

            return [
                'reset' => true,
                'message' => 'Palavra-passe actualizada com sucesso.',
            ];
        } catch (Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            Response::error($throwable->getMessage(), 500);
        }
    }

    private static function hash(string $value): string
    {
        return hash('sha256', $value);
    }
}
