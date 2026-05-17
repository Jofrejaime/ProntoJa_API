<?php

declare(strict_types=1);

final class OrderController
{
    public function index(Request $request): array
    {
        $pdo = Database::pdo();
        $user = $request->user();
        $role = $user['role'] ?? 'client';

        $conditions = [];
        $bindings = [];

        if ($role === 'client') {
            $conditions[] = 'client_id = :client_id';
            $bindings['client_id'] = (int) $user['id'];
        } elseif ($role === 'restaurant') {
            $restaurant = $request->attribute('restaurant');

            if (is_array($restaurant)) {
                $conditions[] = 'restaurant_id = :restaurant_id';
                $bindings['restaurant_id'] = (int) $restaurant['id'];
            }
        } elseif ($role === 'delivery') {
            $conditions[] = 'delivery_id = :delivery_id';
            $bindings['delivery_id'] = (int) $user['id'];
        }

        $whereSql = $conditions !== [] ? 'WHERE ' . implode(' AND ', $conditions) : '';

        $statement = $pdo->prepare('SELECT * FROM orders ' . $whereSql . ' ORDER BY id DESC LIMIT 100');
        $statement->execute($bindings);

        return ['items' => $statement->fetchAll()];
    }

    public function show(Request $request, int $orderId): array
    {
        $order = $this->findAccessibleOrder($request, $orderId);
        $pdo = Database::pdo();

        $itemsStatement = $pdo->prepare('SELECT * FROM order_items WHERE order_id = :order_id ORDER BY id ASC');
        $itemsStatement->execute(['order_id' => $orderId]);

        $deliveryStatement = $pdo->prepare('SELECT * FROM deliveries WHERE order_id = :order_id LIMIT 1');
        $deliveryStatement->execute(['order_id' => $orderId]);

        $paymentStatement = $pdo->prepare('SELECT * FROM payments WHERE order_id = :order_id ORDER BY id DESC LIMIT 1');
        $paymentStatement->execute(['order_id' => $orderId]);

        return [
            'order' => $order,
            'items' => $itemsStatement->fetchAll(),
            'delivery' => $deliveryStatement->fetch() ?: null,
            'payment' => $paymentStatement->fetch() ?: null,
        ];
    }

    public function store(Request $request): array
    {
        $user = $request->user();
        $payload = $request->all();
        $required = ['restaurant_id', 'address_id', 'payment_method', 'items'];

        foreach ($required as $field) {
            if (!array_key_exists($field, $payload) || $payload[$field] === '' || $payload[$field] === null) {
                Response::error('Campo obrigatório em falta: ' . $field, 422);
            }
        }

        $items = $payload['items'];

        if (!is_array($items) || $items === []) {
            Response::error('O pedido precisa de pelo menos um item.', 422);
        }

        $pdo = Database::pdo();

        $addressStatement = $pdo->prepare('SELECT * FROM addresses WHERE id = :id AND user_id = :user_id LIMIT 1');
        $addressStatement->execute([
            'id' => (int) $payload['address_id'],
            'user_id' => (int) $user['id'],
        ]);

        $address = $addressStatement->fetch();

        if (!$address) {
            Response::error('Endereço inválido para este utilizador.', 403);
        }

        // Verify restaurant exists and is active
        $restaurantStatement = $pdo->prepare('SELECT * FROM restaurants WHERE id = :id LIMIT 1');
        $restaurantStatement->execute(['id' => (int) $payload['restaurant_id']]);
        $restaurant = $restaurantStatement->fetch();

        if (!$restaurant || ($restaurant['status'] ?? 'inactive') !== 'active') {
            Response::error('Restaurante inválido ou inactivo.', 403);
        }

        $pdo->beginTransaction();

        try {
            $subtotal = 0.0;
            $normalizedItems = [];

            $maxPrep = 0;
            foreach ($items as $item) {
                if (!is_array($item) || empty($item['product_id']) || empty($item['quantity'])) {
                    throw new RuntimeException('Estrutura inválida nos itens do pedido.');
                }

                $productStatement = $pdo->prepare('SELECT * FROM products WHERE id = :id AND restaurant_id = :restaurant_id LIMIT 1');
                $productStatement->execute([
                    'id' => (int) $item['product_id'],
                    'restaurant_id' => (int) $payload['restaurant_id'],
                ]);

                $product = $productStatement->fetch();

                if (!$product) {
                    throw new RuntimeException('Produto inválido: ' . $item['product_id']);
                }

                // product must be available
                if (in_array($product['status'] ?? 'inactive', ['inactive', 'out_of_stock'], true)) {
                    throw new RuntimeException('Produto indisponível no momento: ' . $product['name']);
                }

                $prep = (int) ($product['preparation_time'] ?? 0);
                if ($prep > $maxPrep) {
                    $maxPrep = $prep;
                }

                $quantity = max(1, (int) $item['quantity']);
                $unitPrice = (float) ($product['promotional_price'] ?: $product['price']);
                $itemSubtotal = $unitPrice * $quantity;
                $subtotal += $itemSubtotal;

                $normalizedItems[] = [
                    'product_id' => (int) $product['id'],
                    'product_name' => (string) $product['name'],
                    'quantity' => $quantity,
                    'unit_price' => number_format($unitPrice, 2, '.', ''),
                    'subtotal' => number_format($itemSubtotal, 2, '.', ''),
                    'notes' => $item['notes'] ?? null,
                ];
            }

            // determine delivery fee: payload overrides restaurant default
            $deliveryFee = array_key_exists('delivery_fee', $payload) ? (float) $payload['delivery_fee'] : (float) ($restaurant['delivery_fee'] ?? 0);
            $discount = (float) ($payload['discount'] ?? 0);
            $total = max(0, $subtotal + $deliveryFee - $discount);
            $orderNumber = $this->generateOrderNumber();

            // estimated delivery time in minutes = restaurant avg + max item prep
            $avg = (int) ($restaurant['avg_delivery_time'] ?? 30);
            $estimatedMinutes = max(5, $avg + $maxPrep);
            $estimatedAt = date('Y-m-d H:i:s', time() + ($estimatedMinutes * 60));

            $orderStatement = $pdo->prepare(
                'INSERT INTO orders (order_number, client_id, restaurant_id, address_id, subtotal, delivery_fee, discount, total, status, payment_method, payment_status, notes, estimated_delivery_time) VALUES (:order_number, :client_id, :restaurant_id, :address_id, :subtotal, :delivery_fee, :discount, :total, :status, :payment_method, :payment_status, :notes, :estimated_delivery_time)'
            );

            $orderStatement->execute([
                'order_number' => $orderNumber,
                'client_id' => (int) $user['id'],
                'restaurant_id' => (int) $payload['restaurant_id'],
                'address_id' => (int) $payload['address_id'],
                'subtotal' => number_format($subtotal, 2, '.', ''),
                'delivery_fee' => number_format($deliveryFee, 2, '.', ''),
                'discount' => number_format($discount, 2, '.', ''),
                'total' => number_format($total, 2, '.', ''),
                'status' => 'pending',
                'payment_method' => $payload['payment_method'],
                'payment_status' => 'pending',
                'notes' => $payload['notes'] ?? null,
                'estimated_delivery_time' => $estimatedAt,
            ]);

            $orderId = (int) $pdo->lastInsertId();

            $itemStatement = $pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, quantity, unit_price, subtotal, notes) VALUES (:order_id, :product_id, :product_name, :quantity, :unit_price, :subtotal, :notes)'
            );

            foreach ($normalizedItems as $item) {
                $itemStatement->execute([
                    'order_id' => $orderId,
                    'product_id' => $item['product_id'],
                    'product_name' => $item['product_name'],
                    'quantity' => $item['quantity'],
                    'unit_price' => $item['unit_price'],
                    'subtotal' => $item['subtotal'],
                    'notes' => $item['notes'],
                ]);
            }

            $paymentStatement = $pdo->prepare(
                'INSERT INTO payments (order_id, amount, payment_method, status) VALUES (:order_id, :amount, :payment_method, :status)'
            );

            $paymentStatement->execute([
                'order_id' => $orderId,
                'amount' => number_format($total, 2, '.', ''),
                'payment_method' => $payload['payment_method'],
                'status' => 'pending',
            ]);

            $deliveryStatement = $pdo->prepare(
                'INSERT INTO deliveries (order_id, delivery_fee, status, pickup_latitude, pickup_longitude, delivery_latitude, delivery_longitude) VALUES (:order_id, :delivery_fee, :status, :pickup_lat, :pickup_lng, :delivery_lat, :delivery_lng)'
            );

            $deliveryStatement->execute([
                'order_id' => $orderId,
                'delivery_fee' => number_format($deliveryFee, 2, '.', ''),
                'status' => 'pending',
                'pickup_lat' => $restaurant['latitude'] ?? null,
                'pickup_lng' => $restaurant['longitude'] ?? null,
                'delivery_lat' => $address['latitude'] ?? null,
                'delivery_lng' => $address['longitude'] ?? null,
            ]);

            $pdo->commit();

            return $this->show($request, $orderId);
        } catch (Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            Response::error($throwable->getMessage(), 422);
        }
    }

    public function updateStatus(Request $request, int $orderId): array
    {
        $user = $request->user();
        $payload = $request->all();
        $status = $payload['status'] ?? null;

        if (!$status) {
            Response::error('Status não informado.', 422);
        }

        $allowedByRole = [
            'client' => ['cancelled'],
            'restaurant' => ['confirmed', 'preparing', 'ready', 'rejected'],
            'delivery' => ['in_delivery', 'delivered'],
            'admin' => ['confirmed', 'preparing', 'ready', 'in_delivery', 'delivered', 'cancelled', 'rejected'],
        ];

        $role = $user['role'] ?? 'client';
        $allowedStatuses = $allowedByRole[$role] ?? [];

        if (!in_array($status, $allowedStatuses, true)) {
            Response::error('Status não permitido para o perfil autenticado.', 403);
        }

        $this->findAccessibleOrder($request, $orderId);
        $pdo = Database::pdo();

        $map = [
            'confirmed' => 'confirmed_at = NOW()',
            'ready' => 'ready_at = NOW()',
            'delivered' => 'delivered_at = NOW()',
        ];

        $extraSql = $map[$status] ?? '';
        $sql = 'UPDATE orders SET status = :status' . ($extraSql !== '' ? ', ' . $extraSql : '') . ' WHERE id = :id';
        $statement = $pdo->prepare($sql);
        $statement->execute([
            'status' => $status,
            'id' => $orderId,
        ]);

        if ($status === 'delivered') {
            $deliveryStatement = $pdo->prepare('UPDATE deliveries SET status = "delivered", delivered_at = NOW() WHERE order_id = :order_id');
            $deliveryStatement->execute(['order_id' => $orderId]);
        }

        if ($status === 'in_delivery') {
            $deliveryStatement = $pdo->prepare('UPDATE deliveries SET status = "in_transit", picked_up_at = COALESCE(picked_up_at, NOW()) WHERE order_id = :order_id');
            $deliveryStatement->execute(['order_id' => $orderId]);
        }

        return $this->show($request, $orderId);
    }

    public function restaurantOrders(Request $request): array
    {
        $restaurant = $this->restaurantContext($request);
        $status = trim((string) ($request->input('status', '')));
        $pdo = Database::pdo();

        $conditions = ['restaurant_id = :restaurant_id'];
        $bindings = ['restaurant_id' => (int) $restaurant['id']];

        if ($status !== '') {
            $conditions[] = 'status = :status';
            $bindings['status'] = $status;
        }

        $whereSql = 'WHERE ' . implode(' AND ', $conditions);
        $statement = $pdo->prepare('SELECT * FROM orders ' . $whereSql . ' ORDER BY id DESC LIMIT 200');
        $statement->execute($bindings);

        return [
            'restaurant' => $restaurant,
            'items' => $statement->fetchAll(),
        ];
    }

    public function restaurantAccept(Request $request, int $orderId): array
    {
        return $this->transitionRestaurantOrder($request, $orderId, 'confirmed');
    }

    public function restaurantReject(Request $request, int $orderId): array
    {
        $reason = trim((string) ($request->input('reason', $request->input('cancellation_reason', ''))));

        if ($reason === '') {
            Response::error('Motivo da rejeição é obrigatório.', 422);
        }

        return $this->transitionRestaurantOrder($request, $orderId, 'rejected', ['cancellation_reason' => $reason]);
    }

    public function restaurantPreparing(Request $request, int $orderId): array
    {
        return $this->transitionRestaurantOrder($request, $orderId, 'preparing');
    }

    public function restaurantReady(Request $request, int $orderId): array
    {
        return $this->transitionRestaurantOrder($request, $orderId, 'ready');
    }

    public function availableDeliveries(Request $request): array
    {
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'SELECT d.*, o.order_number, o.total, o.status AS order_status, o.restaurant_id, r.name AS restaurant_name, a.street, a.number, a.neighborhood, a.city
             FROM deliveries d
             INNER JOIN orders o ON o.id = d.order_id
             INNER JOIN restaurants r ON r.id = o.restaurant_id
             INNER JOIN addresses a ON a.id = o.address_id
             WHERE d.status = "pending" AND o.status = "ready" AND d.delivery_id IS NULL
             ORDER BY d.id DESC'
        );
        $statement->execute();

        return ['items' => $statement->fetchAll()];
    }

    public function myDeliveries(Request $request): array
    {
        $user = $request->user();
        $pdo = Database::pdo();
        $statement = $pdo->prepare(
            'SELECT d.*, o.order_number, o.total, o.status AS order_status, o.restaurant_id, r.name AS restaurant_name
             FROM deliveries d
             INNER JOIN orders o ON o.id = d.order_id
             INNER JOIN restaurants r ON r.id = o.restaurant_id
             WHERE d.delivery_id = :delivery_id OR o.delivery_id = :delivery_id
             ORDER BY d.id DESC'
        );
        $statement->execute(['delivery_id' => (int) $user['id']]);

        return ['items' => $statement->fetchAll()];
    }

    public function deliveryAccept(Request $request, int $orderId): array
    {
        $user = $request->user();
        $delivery = $this->loadDeliveryAssignment($orderId);

        if ((int) $delivery['delivery_id'] !== 0) {
            Response::error('Pedido já atribuído a outro entregador.', 409);
        }

        if (($delivery['status'] ?? null) !== 'pending' || ($delivery['order_status'] ?? null) !== 'ready') {
            Response::error('Pedido não disponível para atribuição.', 422);
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $pdo->prepare('UPDATE orders SET delivery_id = :delivery_id WHERE id = :id')
                ->execute([
                    'delivery_id' => (int) $user['id'],
                    'id' => $orderId,
                ]);

            $pdo->prepare('UPDATE deliveries SET delivery_id = :delivery_id, status = "assigned", assigned_at = NOW() WHERE order_id = :order_id')
                ->execute([
                    'delivery_id' => (int) $user['id'],
                    'order_id' => $orderId,
                ]);

            $pdo->commit();

            return $this->show($request, $orderId);
        } catch (Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            Response::error($throwable->getMessage(), 500);
        }
    }

    public function deliveryPickup(Request $request, int $orderId): array
    {
        $user = $request->user();
        $delivery = $this->loadDeliveryAssignment($orderId);

        if ((int) $delivery['delivery_id'] !== (int) $user['id']) {
            Response::error('Sem permissão para actualizar esta entrega.', 403);
        }

        if (!in_array((string) $delivery['status'], ['assigned'], true)) {
            Response::error('A entrega precisa estar atribuída antes da recolha.', 422);
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $pdo->prepare('UPDATE deliveries SET status = "picked_up", picked_up_at = NOW() WHERE order_id = :order_id')
                ->execute(['order_id' => $orderId]);

            $pdo->prepare('UPDATE orders SET status = "in_delivery" WHERE id = :id')
                ->execute(['id' => $orderId]);

            $pdo->commit();

            return $this->show($request, $orderId);
        } catch (Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            Response::error($throwable->getMessage(), 500);
        }
    }

    public function deliveryDelivered(Request $request, int $orderId): array
    {
        $user = $request->user();
        $delivery = $this->loadDeliveryAssignment($orderId);

        if ((int) $delivery['delivery_id'] !== (int) $user['id']) {
            Response::error('Sem permissão para actualizar esta entrega.', 403);
        }

        $pdo = Database::pdo();
        $pdo->beginTransaction();

        try {
            $pdo->prepare('UPDATE deliveries SET status = "delivered", delivered_at = NOW() WHERE order_id = :order_id')
                ->execute(['order_id' => $orderId]);

            $pdo->prepare('UPDATE orders SET status = "delivered", delivered_at = NOW() WHERE id = :id')
                ->execute(['id' => $orderId]);

            $pdo->commit();

            return $this->show($request, $orderId);
        } catch (Throwable $throwable) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }

            Response::error($throwable->getMessage(), 500);
        }
    }

    public function deliveryLocation(Request $request, int $orderId): array
    {
        $user = $request->user();
        $payload = $request->all();
        $latitude = $payload['current_latitude'] ?? null;
        $longitude = $payload['current_longitude'] ?? null;

        if ($latitude === null || $longitude === null) {
            Response::error('Coordenadas actuais são obrigatórias.', 422);
        }

        $delivery = $this->loadDeliveryAssignment($orderId);

        if ((int) $delivery['delivery_id'] !== (int) $user['id']) {
            Response::error('Sem permissão para actualizar esta entrega.', 403);
        }

        $pdo = Database::pdo();
        $statement = $pdo->prepare('UPDATE deliveries SET current_latitude = :latitude, current_longitude = :longitude WHERE order_id = :order_id');
        $statement->execute([
            'latitude' => $latitude,
            'longitude' => $longitude,
            'order_id' => $orderId,
        ]);

        return $this->show($request, $orderId);
    }

    private function findAccessibleOrder(Request $request, int $orderId): array
    {
        $pdo = Database::pdo();
        $user = $request->user();
        $role = $user['role'] ?? 'client';

        $statement = $pdo->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
        $statement->execute(['id' => $orderId]);
        $order = $statement->fetch();

        if (!$order) {
            Response::error('Pedido não encontrado.', 404);
        }

        if ($role === 'client' && (int) $order['client_id'] !== (int) $user['id']) {
            Response::error('Sem permissão para visualizar este pedido.', 403);
        }

        if ($role === 'restaurant') {
            $restaurant = $request->attribute('restaurant');

            if (!is_array($restaurant) || (int) $order['restaurant_id'] !== (int) $restaurant['id']) {
                Response::error('Sem permissão para visualizar este pedido.', 403);
            }
        }

        if ($role === 'delivery' && !in_array((int) $order['delivery_id'], [0, (int) $user['id']], true)) {
            Response::error('Sem permissão para visualizar este pedido.', 403);
        }

        return $order;
    }

    private function generateOrderNumber(): string
    {
        return 'PJ' . date('YmdHis') . random_int(1000, 9999);
    }

    private function restaurantContext(Request $request): array
    {
        $restaurant = $request->attribute('restaurant');

        if (!is_array($restaurant)) {
            Response::error('Perfil de restaurante não encontrado.', 403);
        }

        return $restaurant;
    }

    private function transitionRestaurantOrder(Request $request, int $orderId, string $status, array $extra = []): array
    {
        $restaurant = $this->restaurantContext($request);
        $order = $this->loadRestaurantOrder($orderId, (int) $restaurant['id']);

        $allowedTransitions = [
            'confirmed' => ['pending'],
            'preparing' => ['confirmed'],
            'ready' => ['preparing'],
            'rejected' => ['pending', 'confirmed'],
        ];

        if (!in_array((string) $order['status'], $allowedTransitions[$status] ?? [], true)) {
            Response::error('Transição de status inválida para este pedido.', 422);
        }

        $pdo = Database::pdo();
        $sql = 'UPDATE orders SET status = :status';
        $bindings = [
            'status' => $status,
            'id' => $orderId,
        ];

        if ($status === 'confirmed') {
            $sql .= ', confirmed_at = NOW()';
        }

        if ($status === 'ready') {
            $sql .= ', ready_at = NOW()';
        }

        if ($status === 'rejected') {
            $sql .= ', cancellation_reason = :cancellation_reason';
            $bindings['cancellation_reason'] = $extra['cancellation_reason'] ?? null;
        }

        $sql .= ' WHERE id = :id';
        $pdo->prepare($sql)->execute($bindings);

        if ($status === 'rejected') {
            $pdo->prepare('UPDATE deliveries SET status = "failed" WHERE order_id = :order_id')
                ->execute(['order_id' => $orderId]);
        }

        return $this->show($request, $orderId);
    }

    private function loadRestaurantOrder(int $orderId, int $restaurantId): array
    {
        $statement = Database::pdo()->prepare('SELECT * FROM orders WHERE id = :id AND restaurant_id = :restaurant_id LIMIT 1');
        $statement->execute([
            'id' => $orderId,
            'restaurant_id' => $restaurantId,
        ]);
        $order = $statement->fetch();

        if (!$order) {
            Response::error('Pedido não encontrado para este restaurante.', 404);
        }

        return $order;
    }

    private function loadDeliveryAssignment(int $orderId): array
    {
        $statement = Database::pdo()->prepare(
            'SELECT d.*, o.status AS order_status FROM deliveries d INNER JOIN orders o ON o.id = d.order_id WHERE d.order_id = :order_id LIMIT 1'
        );
        $statement->execute(['order_id' => $orderId]);
        $delivery = $statement->fetch();

        if (!$delivery) {
            Response::error('Entrega não encontrada.', 404);
        }

        return $delivery;
    }
}
