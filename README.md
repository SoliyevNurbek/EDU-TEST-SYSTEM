# EDU Test System

Multi-tenant education testing SaaS, split into two independent applications that
talk only over the REST API `/api/v1`:

| Project | Stack | Deploys as | Docs |
| --- | --- | --- | --- |
| [`backend/`](backend/README.md) — **edu-test-backend** | Laravel 13, PHP 8.3, Sanctum, MySQL 8.4, Redis 7 | API + queue worker + scheduler | [backend/README.md](backend/README.md) |
| [`frontend/`](frontend/README.md) — **edu-test-frontend** | React 19, TypeScript, Vite, Tailwind 4, TanStack Query | Static SPA on nginx | [frontend/README.md](frontend/README.md) |

Each folder is a self-contained project with its own `composer.json` / `package.json`,
`.env.example`, `Dockerfile`, `.dockerignore`, tests and `.github/workflows/ci.yml`,
so either can be moved to its own repository unchanged. The frontend never touches the
database or backend code; the backend has no knowledge of the frontend's design.

- API contract: [`backend/docs/openapi.yaml`](backend/docs/openapi.yaml) (served at `GET /api/v1/openapi.yaml`, version-checked by `ApiContractTest`)
- Architecture: [`docs/ARCHITECTURE.md`](docs/ARCHITECTURE.md)
- Deployment (Docker / Coolify): [`docs/DEPLOYMENT.md`](docs/DEPLOYMENT.md)
- Audit and status: [`docs/PROJECT_AUDIT.md`](docs/PROJECT_AUDIT.md)

## Quick start (local)

```bash
# 1. Backend — http://localhost:8000
cd backend
composer install
cp .env.example .env && php artisan key:generate   # MySQL 8.4: set DB_USERNAME / DB_PASSWORD
php artisan migrate --seed        # APP_ENV=local also seeds a sample institution
php artisan serve

# 2. Frontend — http://localhost:5173
cd frontend
npm install
cp .env.example .env
npm run dev
```

Local sample accounts (password `password`, created only when `APP_ENV=local`):
`superadmin@sample.test`, `admin@sample.test`, `teacher@sample.test`, `student@sample.test` (or student number `ST000001`).

## Tests

```bash
cd backend  && php artisan test                 # API, auth, authorization, tenancy, test engine, contract
cd frontend && npm test                         # unit + component (MSW in tests only)
cd frontend && npm run test:e2e                 # Playwright against the real running backend
```

## CI

`.github/workflows/backend.yml`, `frontend.yml` (path-filtered, monorepo) and
`integration.yml` (Playwright E2E across both). The per-project `ci.yml` files are
used once the folders become separate repositories.
