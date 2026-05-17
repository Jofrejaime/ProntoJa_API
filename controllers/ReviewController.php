<?php

declare(strict_types=1);

final class ReviewController
{
    public function createRestaurantReview(Request $request): array
    {
        return $this->create($request, 'restaurant');
    }

    public function createDeliveryReview(Request $request): array
    {
        return $this->create($request, 'delivery');
    }

    private function create(Request $request, string $type): array
    {
        $user = $request->user();
        $payload = $request->all();

        foreach (['order_id', 'rating'] as $field) {
            if (!array_key_exists($field, $payload) || $payload[$field] === '' || $payload[$field] === null) {
                Response::error('Campo obrigatório em falta: ' . $field, 422);
            }
        }

        $rating = (int) $payload['rating'];

        if ($rating < 1 || $rating > 5) {
            Response::error('A avaliação deve estar entre 1 e 5.', 422);
        }

        $pdo = Database::pdo();
        $orderStatement = $pdo->prepare('SELECT * FROM orders WHERE id = :id LIMIT 1');
        $orderStatement->execute(['id' => (int) $payload['order_id']]);
        $order = $orderStatement->fetch();

        if (!$order) {
            Response::error('Pedido não encontrado.', 404);
        }

        $data = [
            'order_id' => (int) $payload['order_id'],
            'user_id' => (int) $user['id'],
            'restaurant_id' => $type === 'restaurant' ? (int) $order['restaurant_id'] : null,
            'delivery_id' => $type === 'delivery' ? (int) ($order['delivery_id'] ?? 0) ?: null : null,
            'type' => $type,
            'rating' => $rating,
            'comment' => $payload['comment'] ?? null,
        ];

        $statement = $pdo->prepare(
            'INSERT INTO reviews (order_id, user_id, restaurant_id, delivery_id, type, rating, comment) VALUES (:order_id, :user_id, :restaurant_id, :delivery_id, :type, :rating, :comment)'
        );
        $statement->execute($data);

        if ($type === 'restaurant') {
            $averageStatement = $pdo->prepare('SELECT AVG(rating) AS rating, COUNT(*) AS total_reviews FROM reviews WHERE restaurant_id = :restaurant_id AND type = "restaurant"');
            $averageStatement->execute(['restaurant_id' => (int) $order['restaurant_id']]);
            $aggregates = $averageStatement->fetch() ?: ['rating' => 0, 'total_reviews' => 0];

            $updateRestaurant = $pdo->prepare('UPDATE restaurants SET rating = :rating, total_reviews = :total_reviews WHERE id = :id');
            $updateRestaurant->execute([
                'rating' => number_format((float) ($aggregates['rating'] ?? 0), 2, '.', ''),
                'total_reviews' => (int) ($aggregates['total_reviews'] ?? 0),
                'id' => (int) $order['restaurant_id'],
            ]);
        }

        return [
            'review' => [
                'order_id' => (int) $payload['order_id'],
                'type' => $type,
                'rating' => $rating,
                'comment' => $payload['comment'] ?? null,
            ],
        ];
    }
}
