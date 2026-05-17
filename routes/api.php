<?php

declare(strict_types=1);

$router = new Router();

$healthController = new HealthController();
$authController = new AuthController();
$resourceController = new ResourceController();
$orderController = new OrderController();
$reviewController = new ReviewController();

$router->get('/api', static function (Request $request, array $params) {
	return [
		'name' => APP_CONFIG['name'],
		'version' => '1.0',
		'status' => 'running',
		'endpoints' => [
			'GET /api/health',
			'GET /api',
			'POST /api/auth/register',
			'POST /api/auth/login',
			'POST /api/auth/refresh',
			'POST /api/auth/forgot-password',
			'POST /api/auth/reset-password',
			'POST /api/auth/logout',
			'GET /api/me',
			'GET /api/restaurants',
			'GET /api/restaurants/{id}',
			'GET /api/restaurants/{id}/menu',
			'GET /api/products',
			'GET /api/products/{id}',
			'GET /api/categories',
			'GET /api/categories/{id}',
			'GET /api/addresses',
			'POST /api/addresses',
			'GET /api/addresses/{id}',
			'PUT /api/addresses/{id}',
			'DELETE /api/addresses/{id}',
			'POST /api/restaurants',
			'PUT /api/restaurants/{id}',
			'DELETE /api/restaurants/{id}',
			'POST /api/categories',
			'PUT /api/categories/{id}',
			'DELETE /api/categories/{id}',
			'POST /api/products',
			'PUT /api/products/{id}',
			'DELETE /api/products/{id}',
			'GET /api/orders',
			'POST /api/orders',
			'GET /api/orders/{id}',
			'PUT /api/orders/{id}/status',
			'GET /api/restaurant/orders',
			'GET /api/restaurant/orders/{id}',
			'PUT /api/restaurant/orders/{id}/accept',
			'PUT /api/restaurant/orders/{id}/reject',
			'PUT /api/restaurant/orders/{id}/preparing',
			'PUT /api/restaurant/orders/{id}/ready',
			'GET /api/deliveries',
			'PUT /api/deliveries/{id}',
			'GET /api/deliveries/available',
			'GET /api/deliveries/me',
			'PUT /api/deliveries/{id}/accept',
			'PUT /api/deliveries/{id}/pickup',
			'PUT /api/deliveries/{id}/delivered',
			'PUT /api/deliveries/{id}/location',
			'GET /api/payments',
			'POST /api/reviews/restaurant',
			'POST /api/reviews/delivery',
		],
	];
});

$router->get('/api/health', static fn (Request $request, array $params) => $healthController->index($request));

$router->post('/api/auth/register', static fn (Request $request, array $params) => $authController->register($request));
$router->post('/api/auth/login', static fn (Request $request, array $params) => $authController->login($request));
$router->post('/api/auth/refresh', static fn (Request $request, array $params) => $authController->refresh($request));
$router->post('/api/auth/forgot-password', static fn (Request $request, array $params) => $authController->forgotPassword($request));
$router->post('/api/auth/reset-password', static fn (Request $request, array $params) => $authController->resetPassword($request));
$router->post('/api/auth/logout', static fn (Request $request, array $params) => $authController->logout($request), ['auth' => true]);
$router->get('/api/me', static fn (Request $request, array $params) => $authController->me($request), ['auth' => true]);

$router->get('/api/restaurants', static fn (Request $request, array $params) => $resourceController->index($request, 'restaurants'));
$router->get('/api/restaurants/{id}', static fn (Request $request, array $params) => $resourceController->show($request, 'restaurants', (int) $params['id']));
$router->get('/api/restaurants/{id}/menu', static fn (Request $request, array $params) => $resourceController->menu($request, (int) $params['id']));

$router->get('/api/products', static fn (Request $request, array $params) => $resourceController->index($request, 'products'));
$router->get('/api/products/{id}', static fn (Request $request, array $params) => $resourceController->show($request, 'products', (int) $params['id']));

$router->get('/api/categories', static fn (Request $request, array $params) => $resourceController->index($request, 'categories'));
$router->get('/api/categories/{id}', static fn (Request $request, array $params) => $resourceController->show($request, 'categories', (int) $params['id']));

$router->get('/api/addresses', static fn (Request $request, array $params) => $resourceController->index($request, 'addresses'), ['auth' => true, 'roles' => ['client', 'admin']]);
$router->post('/api/addresses', static fn (Request $request, array $params) => $resourceController->store($request, 'addresses'), ['auth' => true, 'roles' => ['client', 'admin']]);
$router->get('/api/addresses/{id}', static fn (Request $request, array $params) => $resourceController->show($request, 'addresses', (int) $params['id']), ['auth' => true, 'roles' => ['client', 'admin']]);
$router->put('/api/addresses/{id}', static fn (Request $request, array $params) => $resourceController->update($request, 'addresses', (int) $params['id']), ['auth' => true, 'roles' => ['client', 'admin']]);
$router->delete('/api/addresses/{id}', static fn (Request $request, array $params) => $resourceController->destroy($request, 'addresses', (int) $params['id']), ['auth' => true, 'roles' => ['client', 'admin']]);

$router->post('/api/restaurants', static fn (Request $request, array $params) => $resourceController->store($request, 'restaurants'), ['auth' => true, 'roles' => ['admin', 'restaurant']]);
$router->put('/api/restaurants/{id}', static fn (Request $request, array $params) => $resourceController->update($request, 'restaurants', (int) $params['id']), ['auth' => true, 'roles' => ['admin', 'restaurant']]);
$router->delete('/api/restaurants/{id}', static fn (Request $request, array $params) => $resourceController->destroy($request, 'restaurants', (int) $params['id']), ['auth' => true, 'roles' => ['admin']]);

$router->post('/api/categories', static fn (Request $request, array $params) => $resourceController->store($request, 'categories'), ['auth' => true, 'roles' => ['admin', 'restaurant']]);
$router->put('/api/categories/{id}', static fn (Request $request, array $params) => $resourceController->update($request, 'categories', (int) $params['id']), ['auth' => true, 'roles' => ['admin', 'restaurant']]);
$router->delete('/api/categories/{id}', static fn (Request $request, array $params) => $resourceController->destroy($request, 'categories', (int) $params['id']), ['auth' => true, 'roles' => ['admin', 'restaurant']]);

$router->post('/api/products', static fn (Request $request, array $params) => $resourceController->store($request, 'products'), ['auth' => true, 'roles' => ['admin', 'restaurant']]);
$router->put('/api/products/{id}', static fn (Request $request, array $params) => $resourceController->update($request, 'products', (int) $params['id']), ['auth' => true, 'roles' => ['admin', 'restaurant']]);
$router->delete('/api/products/{id}', static fn (Request $request, array $params) => $resourceController->destroy($request, 'products', (int) $params['id']), ['auth' => true, 'roles' => ['admin', 'restaurant']]);

$router->get('/api/orders', static fn (Request $request, array $params) => $orderController->index($request), ['auth' => true, 'roles' => ['client', 'restaurant', 'delivery', 'admin']]);
$router->post('/api/orders', static fn (Request $request, array $params) => $orderController->store($request), ['auth' => true, 'roles' => ['client', 'admin']]);
$router->get('/api/orders/{id}', static fn (Request $request, array $params) => $orderController->show($request, (int) $params['id']), ['auth' => true, 'roles' => ['client', 'restaurant', 'delivery', 'admin']]);
$router->put('/api/orders/{id}/status', static fn (Request $request, array $params) => $orderController->updateStatus($request, (int) $params['id']), ['auth' => true, 'roles' => ['client', 'restaurant', 'delivery', 'admin']]);

$router->get('/api/restaurant/orders', static fn (Request $request, array $params) => $orderController->restaurantOrders($request), ['auth' => true, 'roles' => ['restaurant', 'admin']]);
$router->put('/api/restaurant/orders/{id}/accept', static fn (Request $request, array $params) => $orderController->restaurantAccept($request, (int) $params['id']), ['auth' => true, 'roles' => ['restaurant', 'admin']]);
$router->put('/api/restaurant/orders/{id}/reject', static fn (Request $request, array $params) => $orderController->restaurantReject($request, (int) $params['id']), ['auth' => true, 'roles' => ['restaurant', 'admin']]);
$router->put('/api/restaurant/orders/{id}/preparing', static fn (Request $request, array $params) => $orderController->restaurantPreparing($request, (int) $params['id']), ['auth' => true, 'roles' => ['restaurant', 'admin']]);
$router->put('/api/restaurant/orders/{id}/ready', static fn (Request $request, array $params) => $orderController->restaurantReady($request, (int) $params['id']), ['auth' => true, 'roles' => ['restaurant', 'admin']]);
$router->get('/api/restaurant/orders/{id}', static fn (Request $request, array $params) => $orderController->show($request, (int) $params['id']), ['auth' => true, 'roles' => ['restaurant', 'admin']]);

$router->get('/api/deliveries/available', static fn (Request $request, array $params) => $orderController->availableDeliveries($request), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->get('/api/deliveries/me', static fn (Request $request, array $params) => $orderController->myDeliveries($request), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->put('/api/deliveries/{id}/accept', static fn (Request $request, array $params) => $orderController->deliveryAccept($request, (int) $params['id']), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->put('/api/deliveries/{id}/pickup', static fn (Request $request, array $params) => $orderController->deliveryPickup($request, (int) $params['id']), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->put('/api/deliveries/{id}/delivered', static fn (Request $request, array $params) => $orderController->deliveryDelivered($request, (int) $params['id']), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->put('/api/deliveries/{id}/location', static fn (Request $request, array $params) => $orderController->deliveryLocation($request, (int) $params['id']), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->get('/api/deliveries', static fn (Request $request, array $params) => $resourceController->index($request, 'deliveries'), ['auth' => true, 'roles' => ['delivery', 'admin']]);
$router->put('/api/deliveries/{id}', static fn (Request $request, array $params) => $resourceController->update($request, 'deliveries', (int) $params['id']), ['auth' => true, 'roles' => ['delivery', 'admin']]);

$router->get('/api/payments', static fn (Request $request, array $params) => $resourceController->index($request, 'payments'), ['auth' => true, 'roles' => ['admin', 'restaurant', 'client']]);

$router->post('/api/reviews/restaurant', static fn (Request $request, array $params) => $reviewController->createRestaurantReview($request), ['auth' => true, 'roles' => ['client', 'admin']]);
$router->post('/api/reviews/delivery', static fn (Request $request, array $params) => $reviewController->createDeliveryReview($request), ['auth' => true, 'roles' => ['client', 'admin']]);

return $router;
