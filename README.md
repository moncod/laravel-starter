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
| POST | `/api/v1/auth/forgot-password` | No |
| POST | `/api/v1/auth/reset-password` | No |
| POST | `/api/v1/auth/logout` | Bearer token |
| GET | `/api/v1/auth/me` | Bearer token |

Send a token returned by login with each authenticated request:

```http
Authorization: Bearer {token}
```

Responses use a stable JSON envelope. Successful responses include `success`, `message`, and `data`; errors include `success`, `message`, and `errors`. Validation failures return HTTP 422 and field-level errors. Unauthenticated requests return HTTP 401.

### Password reset

The password-reset flow uses Laravel's native broker and the existing
`password_reset_tokens` table. Set `PASSWORD_RESET_URL` to the Flutter deep-link
or web destination. Laravel adds URL-encoded `token` and `email` query values.

```env
MAIL_MAILER=log
PASSWORD_RESET_URL=flutterstarter://app/reset-password
```

Submit `email` to the forgot-password endpoint. Then submit `token`, `email`,
`password`, and `password_confirmation` to the reset-password endpoint. A
successful reset revokes all existing Sanctum tokens and requires a fresh
login. Use a real SMTP-compatible mailer to test delivery. Reset links are
short-lived bearer credentials and must not be logged or persisted.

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

## Notifications

Laravel database notifications are the persistent source of truth. `NotificationService` writes a native database notification immediately and then dispatches `SendPushNotification` to the configured queue. FCM is only an attention/delivery mechanism; a push failure never removes notification history.

Authenticated endpoints:

| Method | Endpoint | Purpose |
| --- | --- | --- |
| GET | `/api/v1/notifications?page=1&per_page=20` | Paginated history |
| GET | `/api/v1/notifications/unread-count` | Authoritative badge count |
| PATCH | `/api/v1/notifications/{id}/read` | Mark an owned notification read |
| POST | `/api/v1/notifications/read-all` | Mark the current user's notifications read |
| POST | `/api/v1/device-tokens` | Idempotently register/reassign an FCM token |
| DELETE | `/api/v1/device-tokens` | Remove the current user's supplied token |

Device tokens are globally unique. Registering an existing token transfers it to the authenticated user, which prevents pushes going to a previous account on a shared device. Tokens are never returned by these APIs. FCM `UNREGISTERED`, `NOT_FOUND`, and token-specific `INVALID_ARGUMENT` responses remove the affected token; temporary provider/network failures are retried by the queue job.

Configure FCM HTTP v1 with a service account file outside source control:

```env
FIREBASE_PROJECT_ID=your-firebase-project-id
GOOGLE_APPLICATION_CREDENTIALS=/absolute/secure/path/service-account.json
QUEUE_CONNECTION=database
```

Run `php artisan migrate`, then keep a production queue worker running, for example `php artisan queue:work --tries=3`. The starter uses Google's maintained `google/auth` library to mint short-lived OAuth access tokens; legacy FCM server keys are not supported. Create reusable notifications through `App\Services\Notifications\NotificationService`; keep payload data limited to notification IDs, categories, and safe navigation/resource hints.

The service account configured by `GOOGLE_APPLICATION_CREDENTIALS` must either
belong to `FIREBASE_PROJECT_ID` or be granted a role containing
`cloudmessaging.messages.create` on that target project. After correcting IAM
or credentials, restart the queue worker and retry failed jobs with
`php artisan queue:retry all`.

Automated tests fake the push boundary and never contact Firebase. For a manual test, configure credentials, migrate, start a queue worker, register a real device through Flutter, and invoke `NotificationService::send(...)` from Tinker or application code. No public test-push endpoint is included.
