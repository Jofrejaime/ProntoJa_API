# ProntoJá API

API em PHP puro, construída diretamente sobre o esquema MySQL em `database/schema.sql`.

## Requisitos

- PHP 8.1+
- MySQL 8+
- Apache com `mod_rewrite` ou Nginx com redirecionamento equivalente

## Configuração

1. Copie `.env.example` para `.env`.
2. Ajuste as credenciais do banco de dados.
3. Importe `database/schema.sql` no MySQL.
4. Aponte o document root para `backend/` ou carregue `backend/index.php` como front controller.

## Verificação rápida

- `GET /api/health` para confirmar ligação ao banco.
- `GET /api` para ver a lista de rotas expostas.

## Fluxo base

- Autenticação com JWT via `POST /api/auth/login`.
- Registo de cliente via `POST /api/auth/register`.
- CRUD DB-first para entidades principais como `restaurants`, `products`, `categories`, `addresses`.
- Fluxo de pedidos em `POST /api/orders` e `PUT /api/orders/{id}/status`.

## Observações

- O backend usa `PDO` com prepared statements.
- Os recursos seguem o esquema do banco definido em `database/schema.sql`.
- Campos JSON como `opening_hours` e `payment_data` são serializados automaticamente quando enviados como arrays.
