# edu-test-backend

Laravel 13 REST API for the EDU Test platform. It owns all business logic:
authentication, roles, tenant isolation, question bank, the test engine,
grading, rankings, reports, audit logging and subscriptions.

## Requirements

PHP 8.3 (mbstring, pdo_mysql, redis), Composer 2, MySQL 8.4 (development, tests and production), Redis 7 in production.

## Setup

```bash
composer install
cp .env.example .env                     # set DB_USERNAME / DB_PASSWORD
php artisan key:generate
# MySQL databases: edutest_dev (app) and edutest_test (tests)
php artisan migrate --seed
php artisan serve                        # http://localhost:8000
php artisan queue:work                   # notifications
php artisan schedule:work                # finalizes expired attempts every minute
```

`db:seed` creates the four roles and, when `SUPERADMIN_EMAIL` / `SUPERADMIN_PASSWORD`
are set, the platform superadmin. With `APP_ENV=local` it also creates a sample
institution (accounts in the root README). No default credentials exist in production.

## API

- Base path `/api/v1`, JSON only. Contract: [`docs/openapi.yaml`](docs/openapi.yaml), also served at `GET /api/v1/openapi.yaml`.
- `tests/Feature/Api/ApiContractTest.php` fails when a route is added or removed without updating the contract.
- Lists: `?search=`, `?filter[key]=`, `?sort=col|-col`, `?page=`, `?per_page=` (≤100) → `{ data, links, meta }`.
- Errors: `{ message, errors? }` with 401/403/404/409/419/422/429.

| Area | Prefix | Middleware |
| --- | --- | --- |
| Auth | `/auth` | `throttle:login` on login |
| Superadmin | `/superadmin` | `auth:sanctum`, `active`, `role:superadmin` |
| Admin | `/admin` | `… role:admin` |
| Teacher | `/teacher` | `… role:teacher` + policies (subject assignment, authorship) |
| Student | `/student` | `… role:student` + attempt ownership policy |

## Authentication

Sanctum SPA cookies: the SPA calls `GET /sanctum/csrf-cookie`, then `POST /api/v1/auth/login`
(`login` = email or student number). Nothing is stored in `localStorage`.
For `app.edutest.uz` + `api.edutest.uz` set:

```dotenv
APP_URL=https://api.edutest.uz
FRONTEND_URL=https://app.edutest.uz
SANCTUM_STATEFUL_DOMAINS=app.edutest.uz
CORS_ALLOWED_ORIGINS=https://app.edutest.uz
SESSION_DOMAIN=.edutest.uz
SESSION_SECURE_COOKIE=true
```

Future subdomains (`admin.`, `teacher.`, `student.`, `superadmin.edutest.uz`) only need to be
added to `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS`. If the SPA is ever served from a
different registrable domain, cookie auth no longer applies and the auth design must be revisited.

## Multi-tenancy

The tenant is always the authenticated user's `institution_id`, never a request value.
Tenant models use the `BelongsToInstitution` global scope (route binding included, so other
tenants' records answer 404); `exists`/`unique` rules are scoped per institution; users are
resolved through role- and tenant-checked route bindings. Covered by `TenantIsolationTest`.

## Test engine

`App\Services\TestAttemptService`: server-side timer (`expires_at`), question snapshot per attempt
(later edits never change past attempts), correct answers never leave the server, idempotent autosave
(`Idempotency-Key` header + unique `(attempt_id, question_id)`), locked transactional submit (repeat
submits return the same result), and `attempts:finalize-expired` scheduled every minute.

## Tests

```bash
php artisan test            # 47 feature tests
vendor/bin/pint --test
```

Tests run on MySQL 8.4 (database `edutest_test`); CI uses a `mysql:8.4` service (`.github/workflows/ci.yml`).

## Docker

`Dockerfile` builds one image (nginx + php-fpm on port 8080, migrations run on start).
`docker-compose.yml` runs `api`, `worker`, `scheduler`, `mysql:8.4` and `redis:7`.
See the root `docs/DEPLOYMENT.md` for Coolify.
