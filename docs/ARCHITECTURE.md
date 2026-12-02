# Architecture

## Applications

- **backend/** — Laravel 13 API (`/api/v1`). Thin controllers per role area
  (`App\Http\Controllers\Api\V1\{Auth,Superadmin,Admin,Teacher,Student}`), Form Requests,
  API Resources, Policies, services (`TestAttemptService`, `RankingService`, `MemberService`,
  `AuditLogger`), database transactions, queued notifications, scheduler.
- **frontend/** — React SPA. Role apps under `src/apps/*`, API access only through
  `src/services/api` and `src/features/*/api.ts`, shared design system in `src/components`.

They share nothing but the HTTP contract `backend/docs/openapi.yaml` (v1.0.0). Frontend
types in `frontend/src/types/api.ts` mirror it.

## Authentication and authorization

- Sanctum SPA cookie sessions, CSRF via `XSRF-TOKEN`, CORS with explicit origins and credentials.
- Role middleware per area (`role:admin`, …) plus `active` (disabled users and suspended institutions are rejected even with a live session).
- Policies: teachers manage questions of assigned subjects and their own tests; students only their own attempts.
- Login is rate limited per identity + IP; autosave and general API have their own limiters.

## Multi-tenancy

The authenticated user's `institution_id` is the tenant. `BelongsToInstitution` scopes queries and
route binding and stamps `institution_id` on create. Validation `exists`/`unique` rules are tenant-scoped.
Superadmins have no institution and use platform endpoints deliberately.

## Test engine

Start → snapshot of questions/options (correct ids stored server-side only) and `expires_at` →
idempotent autosave per question → submit inside a locked transaction → grading → `results` row.
Repeat submits return the stored result; expired attempts are graded by the scheduler or on the next request.
The SPA keeps unsaved answers locally during outages and resends them, using the server's remaining time.

## Data and infrastructure

- MySQL 8.4 (UTF8MB4) everywhere: development (`edutest_dev`), tests (`edutest_test`), production.
- Redis 7 for cache, sessions and queues.
- Separate images: backend (nginx + php-fpm, also used for worker and scheduler) and frontend (nginx static).
