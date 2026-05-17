# Pedidos — Contratos de API

1) Criar pedido (cliente)
- POST /api/orders
- Autenticação: `auth` (role: client)
- Payload (application/json):
  {
    "restaurant_id": 123,
    "address_id": 456,
    "payment_method": "card|cash|pix",
    "delivery_fee": 3.50,
    "discount": 0.00,
    "notes": "Observações do cliente",
    "items": [
      { "product_id": 1, "quantity": 2, "notes": "sem cebola" },
      { "product_id": 5, "quantity": 1 }
    ]
  }
- Resposta 201/200: objeto consolidado com `order`, `items`, `delivery`, `payment` (ver `/api/orders/{id}`)

2) Atualizar status genérico (vários perfis)
- PUT /api/orders/{id}/status
- Autenticação: `auth`
- Payload: { "status": "confirmed|preparing|ready|in_delivery|delivered|cancelled|rejected" }
- Regras: cada papel tem permissões próprias (cliente: cancelled; restaurante: confirmed, preparing, ready, rejected; entrega: in_delivery, delivered; admin: todos)

3) Fluxo restaurante (endpoints específicos)
- GET /api/restaurant/orders?status=ready
  - Lista pedidos do restaurante
- PUT /api/restaurant/orders/{id}/accept
  - Marca `status = confirmed` e `confirmed_at = NOW()`
- PUT /api/restaurant/orders/{id}/reject
  - Payload: { "reason": "motivo" }
  - Marca `status = rejected`, define `cancellation_reason` e atualiza entrega como `failed`
- PUT /api/restaurant/orders/{id}/preparing
  - Marca `status = preparing`
- PUT /api/restaurant/orders/{id}/ready
  - Marca `status = ready` e `ready_at = NOW()`

4) Fluxo entregador (endpoints específicos)
- GET /api/deliveries/available
  - Lista entregas com deliveries.status = pending e orders.status = ready
- PUT /api/deliveries/{id}/accept
  - Entregador aceita: atribui `delivery_id` no pedido e `deliveries.status = assigned`, `assigned_at = NOW()`
- PUT /api/deliveries/{id}/pickup
  - Marca `deliveries.status = picked_up`, `picked_up_at = NOW()` e `orders.status = in_delivery`
- PUT /api/deliveries/{id}/delivered
  - Marca `deliveries.status = delivered`, `delivered_at = NOW()` e `orders.status = delivered`, `delivered_at = NOW()`
- PUT /api/deliveries/{id}/location
  - Payload: { "current_latitude": -23.5, "current_longitude": -46.6 }
  - Atualiza campos `current_latitude`, `current_longitude` em `deliveries`

5) Observações de implementação
- Criação de pedido é transaccional: `orders`, `order_items`, `payments`, `deliveries` são criados atomically.
- Validação: endereço pertence ao cliente; produtos pertencem ao restaurante; `items` não vazio.
- `order_number` gerado como `PJYYYYMMDDHHIISSxxxx`.
- Permissões: checadas via middleware `auth` e `roles` nas rotas.

6) Testes sugeridos
- Cliente cria pedido com itens válidos -> status `pending` e payment `pending`.
- Restaurante aceita e marca `ready` -> delivery aparece em `/api/deliveries/available`.
- Entregador aceita, recolhe, atualiza localização, e finaliza -> order `delivered`.

