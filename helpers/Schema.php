<?php

declare(strict_types=1);

final class Schema
{
    public static function resource(string $name): array
    {
        $resources = self::resources();

        if (!isset($resources[$name])) {
            throw new InvalidArgumentException('Recurso não encontrado: ' . $name);
        }

        return $resources[$name];
    }

    public static function resources(): array
    {
        return [
            'users' => [
                'table' => 'users',
                'primary_key' => 'id',
                'fillable' => ['name', 'email', 'phone', 'password', 'role', 'status', 'avatar'],
                'required' => ['name', 'email', 'phone', 'password'],
                'searchable' => ['name', 'email', 'phone'],
                'filters' => ['role', 'status'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'restaurants' => [
                'table' => 'restaurants',
                'primary_key' => 'id',
                'fillable' => ['user_id', 'name', 'description', 'logo', 'cover_image', 'category', 'address', 'latitude', 'longitude', 'phone', 'email', 'opening_hours', 'delivery_fee', 'min_order_value', 'avg_delivery_time', 'status', 'commission_rate'],
                'required' => ['user_id', 'name', 'address', 'phone'],
                'searchable' => ['name', 'category', 'address', 'phone', 'email'],
                'filters' => ['user_id', 'status', 'category'],
                'json_fields' => ['opening_hours'],
                'timestamps' => true,
            ],
            'addresses' => [
                'table' => 'addresses',
                'primary_key' => 'id',
                'fillable' => ['user_id', 'label', 'street', 'number', 'complement', 'neighborhood', 'city', 'state', 'postal_code', 'latitude', 'longitude', 'is_default'],
                'required' => ['user_id', 'street', 'neighborhood', 'city'],
                'searchable' => ['label', 'street', 'neighborhood', 'city'],
                'filters' => ['user_id', 'city', 'is_default'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'categories' => [
                'table' => 'categories',
                'primary_key' => 'id',
                'fillable' => ['restaurant_id', 'name', 'description', 'display_order', 'status'],
                'required' => ['restaurant_id', 'name'],
                'searchable' => ['name', 'description'],
                'filters' => ['restaurant_id', 'status'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'products' => [
                'table' => 'products',
                'primary_key' => 'id',
                'fillable' => ['restaurant_id', 'category_id', 'name', 'description', 'image', 'price', 'promotional_price', 'preparation_time', 'status', 'is_featured'],
                'required' => ['restaurant_id', 'category_id', 'name', 'price'],
                'searchable' => ['name', 'description'],
                'filters' => ['restaurant_id', 'category_id', 'status', 'is_featured'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'orders' => [
                'table' => 'orders',
                'primary_key' => 'id',
                'fillable' => ['order_number', 'client_id', 'restaurant_id', 'delivery_id', 'address_id', 'subtotal', 'delivery_fee', 'discount', 'total', 'status', 'payment_method', 'payment_status', 'notes', 'cancellation_reason', 'estimated_delivery_time', 'confirmed_at', 'ready_at', 'delivered_at'],
                'required' => ['order_number', 'client_id', 'restaurant_id', 'address_id', 'subtotal', 'total', 'payment_method'],
                'searchable' => ['order_number', 'notes', 'cancellation_reason'],
                'filters' => ['client_id', 'restaurant_id', 'delivery_id', 'status', 'payment_status'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'order_items' => [
                'table' => 'order_items',
                'primary_key' => 'id',
                'fillable' => ['order_id', 'product_id', 'product_name', 'quantity', 'unit_price', 'subtotal', 'notes'],
                'required' => ['order_id', 'product_id', 'product_name', 'quantity', 'unit_price', 'subtotal'],
                'searchable' => ['product_name', 'notes'],
                'filters' => ['order_id', 'product_id'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'deliveries' => [
                'table' => 'deliveries',
                'primary_key' => 'id',
                'fillable' => ['order_id', 'delivery_id', 'pickup_latitude', 'pickup_longitude', 'delivery_latitude', 'delivery_longitude', 'current_latitude', 'current_longitude', 'status', 'distance_km', 'delivery_fee', 'delivery_time', 'assigned_at', 'picked_up_at', 'delivered_at'],
                'required' => ['order_id', 'delivery_fee'],
                'searchable' => ['status'],
                'filters' => ['order_id', 'delivery_id', 'status'],
                'json_fields' => [],
                'timestamps' => true,
            ],
            'payments' => [
                'table' => 'payments',
                'primary_key' => 'id',
                'fillable' => ['order_id', 'amount', 'payment_method', 'status', 'transaction_id', 'payment_data', 'paid_at', 'refunded_at'],
                'required' => ['order_id', 'amount', 'payment_method'],
                'searchable' => ['transaction_id'],
                'filters' => ['order_id', 'status', 'payment_method'],
                'json_fields' => ['payment_data'],
                'timestamps' => true,
            ],
            'reviews' => [
                'table' => 'reviews',
                'primary_key' => 'id',
                'fillable' => ['order_id', 'user_id', 'restaurant_id', 'delivery_id', 'type', 'rating', 'comment'],
                'required' => ['order_id', 'user_id', 'type', 'rating'],
                'searchable' => ['comment', 'type'],
                'filters' => ['order_id', 'user_id', 'restaurant_id', 'delivery_id', 'type', 'rating'],
                'json_fields' => [],
                'timestamps' => true,
            ],
        ];
    }
}
