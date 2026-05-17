<?php

declare(strict_types=1);

final class HealthController
{
    public function index(Request $request): array
    {
        $pdo = Database::pdo();
        $databaseStatus = true;

        try {
            $pdo->query('SELECT 1');
        } catch (Throwable) {
            $databaseStatus = false;
        }

        return [
            'name' => APP_CONFIG['name'],
            'environment' => APP_CONFIG['env'],
            'timestamp' => date(DATE_ATOM),
            'database' => $databaseStatus,
            'user' => $request->user(),
        ];
    }
}
