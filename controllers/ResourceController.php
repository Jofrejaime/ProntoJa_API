<?php

declare(strict_types=1);

final class ResourceController
{
    public function index(Request $request, string $resource): array
    {
        $config = Schema::resource($resource);
        $pdo = Database::pdo();

        [$whereSql, $bindings] = $this->buildWhereClause($config, $request->all());

        $page = max(1, (int) ($request->input('page', 1)));
        $perPage = min(100, max(1, (int) ($request->input('per_page', 20))));
        $offset = ($page - 1) * $perPage;

        $countStatement = $pdo->prepare('SELECT COUNT(*) AS total FROM ' . $config['table'] . ' ' . $whereSql);
        $countStatement->execute($bindings);
        $total = (int) ($countStatement->fetch()['total'] ?? 0);

        $sql = sprintf(
            'SELECT * FROM %s %s ORDER BY %s DESC LIMIT %d OFFSET %d',
            $config['table'],
            $whereSql,
            $config['primary_key'],
            $perPage,
            $offset
        );

        $statement = $pdo->prepare($sql);
        $statement->execute($bindings);

        return [
            'items' => $statement->fetchAll(),
            'pagination' => [
                'page' => $page,
                'per_page' => $perPage,
                'total' => $total,
                'total_pages' => (int) ceil($total / $perPage),
            ],
        ];
    }

    public function show(Request $request, string $resource, int $id): array
    {
        $config = Schema::resource($resource);
        $pdo = Database::pdo();
        $statement = $pdo->prepare('SELECT * FROM ' . $config['table'] . ' WHERE ' . $config['primary_key'] . ' = :id LIMIT 1');
        $statement->execute(['id' => $id]);
        $item = $statement->fetch();

        if (!$item) {
            Response::error('Registo não encontrado.', 404);
        }

        return ['item' => $item];
    }

    public function store(Request $request, string $resource): array
    {
        $config = Schema::resource($resource);
        $data = $this->filterPayload($config, $request->all());
        $this->applyOwnershipDefaults($resource, $request, $data);

        foreach ($config['required'] as $field) {
            if (!array_key_exists($field, $data) || $data[$field] === '' || $data[$field] === null) {
                Response::error('Campo obrigatório em falta: ' . $field, 422);
            }
        }

        if (isset($data['password'])) {
            $data['password'] = password_hash((string) $data['password'], PASSWORD_BCRYPT);
        }

        $this->normalizeJsonFields($config, $data);

        $columns = array_keys($data);
        $placeholders = array_map(static fn (string $column): string => ':' . $column, $columns);

        $sql = sprintf(
            'INSERT INTO %s (%s) VALUES (%s)',
            $config['table'],
            implode(', ', $columns),
            implode(', ', $placeholders)
        );

        $pdo = Database::pdo();
        $statement = $pdo->prepare($sql);
        $statement->execute($data);

        $id = (int) $pdo->lastInsertId();

        return $this->show($request, $resource, $id);
    }

    public function update(Request $request, string $resource, int $id): array
    {
        $config = Schema::resource($resource);
        $data = $this->filterPayload($config, $request->all());

        if ($data === []) {
            Response::error('Nenhum dado enviado para actualização.', 422);
        }

        if (isset($data['password'])) {
            $data['password'] = password_hash((string) $data['password'], PASSWORD_BCRYPT);
        }

        $this->normalizeJsonFields($config, $data);

        $assignments = [];

        foreach (array_keys($data) as $column) {
            $assignments[] = $column . ' = :' . $column;
        }

        $data['id'] = $id;

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s = :id',
            $config['table'],
            implode(', ', $assignments),
            $config['primary_key']
        );

        $pdo = Database::pdo();
        $statement = $pdo->prepare($sql);
        $statement->execute($data);

        return $this->show($request, $resource, $id);
    }

    public function destroy(Request $request, string $resource, int $id): array
    {
        $config = Schema::resource($resource);
        $pdo = Database::pdo();
        $statement = $pdo->prepare('DELETE FROM ' . $config['table'] . ' WHERE ' . $config['primary_key'] . ' = :id');
        $statement->execute(['id' => $id]);

        return ['deleted' => true, 'id' => $id];
    }

    public function menu(Request $request, int $restaurantId): array
    {
        $pdo = Database::pdo();

        $categoriesStatement = $pdo->prepare('SELECT * FROM categories WHERE restaurant_id = :restaurant_id AND status = "active" ORDER BY display_order ASC, id ASC');
        $categoriesStatement->execute(['restaurant_id' => $restaurantId]);
        $categories = $categoriesStatement->fetchAll();

        $productsStatement = $pdo->prepare('SELECT * FROM products WHERE restaurant_id = :restaurant_id AND status = "active" ORDER BY is_featured DESC, id ASC');
        $productsStatement->execute(['restaurant_id' => $restaurantId]);
        $products = $productsStatement->fetchAll();

        $groupedProducts = [];

        foreach ($products as $product) {
            $groupedProducts[(int) $product['category_id']][] = $product;
        }

        return [
            'restaurant_id' => $restaurantId,
            'categories' => array_map(
                static function (array $category) use ($groupedProducts): array {
                    $category['products'] = $groupedProducts[(int) $category['id']] ?? [];

                    return $category;
                },
                $categories
            ),
        ];
    }

    private function filterPayload(array $config, array $payload): array
    {
        $data = array_intersect_key($payload, array_flip($config['fillable']));

        foreach ($data as $field => $value) {
            if ($value === '') {
                $data[$field] = null;
            }
        }

        return $data;
    }

    private function normalizeJsonFields(array $config, array &$data): void
    {
        foreach ($config['json_fields'] as $field) {
            if (!array_key_exists($field, $data)) {
                continue;
            }

            if (is_array($data[$field])) {
                $data[$field] = json_encode($data[$field], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
            }
        }
    }

    private function buildWhereClause(array $config, array $queryParams): array
    {
        $conditions = [];
        $bindings = [];

        foreach ($config['filters'] as $filter) {
            if (!array_key_exists($filter, $queryParams) || $queryParams[$filter] === '' || $queryParams[$filter] === null) {
                continue;
            }

            $conditions[] = $filter . ' = :' . $filter;
            $bindings[$filter] = $queryParams[$filter];
        }

        $search = trim((string) ($queryParams['search'] ?? ''));

        if ($search !== '' && $config['searchable'] !== []) {
            $searchConditions = [];

            foreach ($config['searchable'] as $column) {
                $placeholder = 'search_' . $column;
                $searchConditions[] = $column . ' LIKE :' . $placeholder;
                $bindings[$placeholder] = '%' . $search . '%';
            }

            $conditions[] = '(' . implode(' OR ', $searchConditions) . ')';
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        return [$whereSql, $bindings];
    }

    private function applyOwnershipDefaults(string $resource, Request $request, array &$data): void
    {
        $user = $request->user();

        if (!is_array($user)) {
            return;
        }

        if ($resource === 'addresses' && ($user['role'] ?? null) !== 'admin') {
            $data['user_id'] = (int) $user['id'];
        }

        if ($resource === 'restaurants' && ($user['role'] ?? null) === 'restaurant') {
            $data['user_id'] = (int) $user['id'];
        }

        if (in_array($resource, ['categories', 'products'], true) && ($user['role'] ?? null) === 'restaurant') {
            $restaurant = $request->attribute('restaurant');

            if (is_array($restaurant)) {
                $data['restaurant_id'] = (int) $restaurant['id'];
            }
        }
    }
}
