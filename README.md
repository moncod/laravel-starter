# Laravel API Starter for Flutter

A clean, reusable Laravel REST API foundation for Flutter applications. It uses Laravel Sanctum bearer tokens and PostgreSQL, while leaving all business modules for the application that adopts this starter.

## Architecture

```text
Flutter
   ↓
Dio
   ↓
Laravel REST API (/api/v1)
   ↓
Sanctum → API Resources
   ↓
Application Layer
   ↓
PostgreSQL
```

## API

The versioned API base URL is `/api/v1`. Add future APIs in their own route group (for example, `/api/v2`) without changing the existing contract.

| Method | Endpoint | Authentication |
| --- | --- | --- |
| POST | `/api/v1/auth/login` | No |
| POST | `/api/v1/auth/logout` | Bearer token |
| GET | `/api/v1/auth/me` | Bearer token |

Send a token returned by login with each authenticated request:

```http
Authorization: Bearer {token}
```

Responses use a stable JSON envelope. Successful responses include `success`, `message`, and `data`; errors include `success`, `message`, and `errors`. Validation failures return HTTP 422 and field-level errors. Unauthenticated requests return HTTP 401.

## Development

Configure PostgreSQL values in `.env`, then install dependencies and migrate the existing database:

```bash
composer install
php artisan migrate
php artisan serve
```

The starter does not create any business tables. Its existing migrations provide Laravel's users, cache, jobs, sessions, and Sanctum token tables.

## CORS

Flutter mobile clients are not constrained by browser CORS. For Flutter web or another browser client, set the explicit, comma-separated browser origins in `CORS_ALLOWED_ORIGINS` in `.env`; do not use `*` for production. The default development origins are `http://localhost:3000` and `http://127.0.0.1:3000`.

## Checks

```bash
php artisan test
composer lint:check
composer types:check
```
