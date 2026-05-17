<?php

declare(strict_types=1);

final class AuthController
{
    public function register(Request $request): array
    {
        $payload = $request->all();
        $required = ['name', 'email', 'phone', 'password'];

        foreach ($required as $field) {
            if (empty($payload[$field])) {
                Response::error('Campo obrigatório em falta: ' . $field, 422);
            }
        }

        $pdo = Database::pdo();
        $check = $pdo->prepare('SELECT id FROM users WHERE email = :email LIMIT 1');
        $check->execute(['email' => $payload['email']]);

        if ($check->fetch()) {
            Response::error('Já existe um utilizador com este email.', 409);
        }

        $passwordHash = password_hash((string) $payload['password'], PASSWORD_BCRYPT);

        $statement = $pdo->prepare(
            'INSERT INTO users (name, email, phone, password, role, status) VALUES (:name, :email, :phone, :password, :role, :status)'
        );

        $statement->execute([
            'name' => $payload['name'],
            'email' => $payload['email'],
            'phone' => $payload['phone'],
            'password' => $passwordHash,
            'role' => 'client',
            'status' => 'active',
        ]);

        $userId = (int) $pdo->lastInsertId();

        return SessionManager::issue($userId, 'client');
    }

    public function login(Request $request): array
    {
        $payload = $request->all();
        $identifier = $payload['identifier'] ?? $payload['email'] ?? $payload['phone'] ?? null;
        $password = $payload['password'] ?? null;

        if (!$identifier || !$password) {
            Response::error('Credenciais inválidas.', 422);
        }

        $pdo = Database::pdo();
        $statement = $pdo->prepare('SELECT * FROM users WHERE email = :email OR phone = :phone LIMIT 1');
        $statement->execute([
            'email' => $identifier,
            'phone' => $identifier,
        ]);
        $user = $statement->fetch();

        if (!$user || !password_verify((string) $password, (string) $user['password'])) {
            Response::error('Credenciais inválidas.', 401);
        }

        if (($user['status'] ?? null) !== 'active') {
            Response::error('Utilizador inactivo ou bloqueado.', 403);
        }

        return SessionManager::issue((int) $user['id'], (string) $user['role'], $user);
    }

    public function me(Request $request): array
    {
        return [
            'user' => $request->user(),
            'restaurant' => $request->attribute('restaurant'),
        ];
    }

    public function refresh(Request $request): array
    {
        $payload = $request->all();
        $refreshToken = $payload['refresh_token'] ?? $request->bearerToken();

        if (!is_string($refreshToken) || trim($refreshToken) === '') {
            Response::error('Refresh token não informado.', 422);
        }

        return [
            'session' => SessionManager::refresh(trim($refreshToken)),
        ];
    }

    public function forgotPassword(Request $request): array
    {
        $payload = $request->all();
        $email = $payload['email'] ?? null;

        if (!is_string($email) || trim($email) === '') {
            Response::error('Email não informado.', 422);
        }

        return PasswordResetBroker::create(trim($email));
    }

    public function resetPassword(Request $request): array
    {
        $payload = $request->all();
        $token = $payload['token'] ?? null;
        $password = $payload['password'] ?? null;
        $confirmation = $payload['password_confirmation'] ?? null;

        if (!is_string($token) || trim($token) === '') {
            Response::error('Token de recuperação não informado.', 422);
        }

        if (!is_string($password) || trim($password) === '') {
            Response::error('Nova palavra-passe não informada.', 422);
        }

        if ($confirmation !== null && $password !== $confirmation) {
            Response::error('As palavras-passe não coincidem.', 422);
        }

        return PasswordResetBroker::reset(trim($token), (string) $password);
    }

    public function logout(Request $request): array
    {
        $payload = $request->all();
        $refreshToken = $payload['refresh_token'] ?? $request->bearerToken();

        if (is_string($refreshToken) && trim($refreshToken) !== '') {
            SessionManager::revoke(trim($refreshToken));
        }

        return [
            'logged_out' => true,
        ];
    }
}
