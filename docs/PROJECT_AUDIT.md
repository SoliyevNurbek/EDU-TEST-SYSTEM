# Project audit and status

Last updated: 2026-11-30.

## Phase 0 findings (initial state)

- The GitHub repository had no history; a Laravel/Inertia monolith had been scaffolded locally.
- `frontend/` did not exist; the backend was half-converted from Inertia (package removed but
  `HandleInertiaRequests` still registered), so 7 of 8 tests failed.
- No `/api/v1` API existed besides the test-attempt endpoints on web routes.
- The existing schema, models and `TestAttemptService` were sound and were kept.

## Delivered

| Area | Status | Evidence |
| --- | --- | --- |
| Separate projects (own composer/package, env, Dockerfile, CI) | Done | `backend/`, `frontend/` |
| REST API `/api/v1` for all modules (140 routes) | Done | `routes/api.php` |
| OpenAPI contract, checked against routes | Done | `docs/openapi.yaml`, `ApiContractTest` |
| Sanctum cookie auth, CSRF, CORS, password reset to SPA | Done | `AuthenticationTest`, `SecurityTest` |
| Role and ownership authorization | Done | `AuthorizationTest`, policies |
| Tenant isolation | Done | `TenantIsolationTest` |
| Test engine (snapshot, server timer, idempotent autosave, duplicate-submit protection) | Done | `TestEngineTest`, `TestEngineEdgeCasesTest` |
| Superadmin / Admin / Teacher / Student apps | Done | `frontend/src/apps/*` |
| Native `.xlsx` import (queued, max 10 000 rows) and export | Done | `phpoffice/phpspreadsheet`, `App\Support\Spreadsheet\Xlsx`, `ImportExportTest` |
| Server-generated PDF reports (student, group, institution, teacher, test) | Done | `dompdf/dompdf`, `PdfReportController`, `PdfReportTest` |
| Question image upload (JPEG/PNG/WebP, storage quota) | Done | `QuestionImageController`, `QuestionImageTest` |
| Subscription plan limits and features enforced on create/import/upload | Done | `PlanLimits::ensureCanAdd/ensureFeature/ensureStorage`, `PlanLimitsTest` |
| Test notifications (published, upcoming, opened, deadline) | Done | `TestNotifier`, `NotificationTest` |
| Backend tests | 97 passing | `php artisan test` |
| Frontend unit/component tests | 28 passing | `npm test` |
| E2E against the real API (mobile + desktop) | Passing in CI | `e2e/test-flow.spec.ts`, `e2e/acceptance.spec.ts` |
| Docker images and compose, Coolify guide | Written | `Dockerfile`s, `docs/DEPLOYMENT.md` |

## Performance and memory work (2026-11-30 / 2026-12-01)

| Change | Effect |
| --- | --- |
| Vite vendor chunks matched by path; authenticated shell (`AppLayout`) lazy-loaded | Entry chunk 437 KB → 108 KB; first-load JS ~362 KB → ~211 KB gzip |
| `recharts` replaced by dependency-free SVG/CSS charts (`components/charts/Charts.tsx`) | Chart chunk 409 KB → 6 KB |
| Indexes `test_attempts(status, expires_at)` and `results(institution_id, created_at)` | Per-minute `attempts:finalize-expired` and dashboards no longer scan whole tables |
| PDF report aggregates (institution, group, teacher) computed in SQL | Memory no longer grows with the number of results |
| `Model::preventLazyLoading()` outside production (tests fail, local logs) | N+1 regressions surface early |
| `axios` replaced by a small fetch client; `zod` → `zod/mini` (Uzbek default messages) | Shared `data` chunk 240 KB → 121 KB (gzip 76 → 38 KB) |
| `.xlsx` export streamed row by row to temp files + `ext-zip` instead of an in-memory PhpSpreadsheet workbook | 30 000 rows: 149 MB / 10.6 s → 0.1 MB / 1.6 s (`XlsxTest`) |
| `.xlsx`/`.csv` import streamed with `ZipArchive` + `XMLReader` / `fgetcsv` (`XlsxReader`) instead of loading a PhpSpreadsheet workbook | 10 000 rows: 62 MB / 5.9 s → 7 MB / 0.44 s (`SpreadsheetReadTest`) |
| Admin dashboard reuses plan-usage counts, one grouped role count, 30-day totals derived from the daily rows | 25 → 14 SQL queries (`AdminDashboardTest`); superadmin 17 → 7, teacher 19 → 13 (`PlatformAndTeacherDashboardTest`) |
| Compose tuning: php-fpm pool and worker recycling, MySQL `performance_schema=OFF`, Redis `maxmemory` + `volatile-lru`, config caching on worker/scheduler | Lower and bounded RAM use; see `docs/DEPLOYMENT.md` step 7 |

## Load test (2026-12-01)

Manual workflow `.github/workflows/load-test.yml` (k6 against the production compose stack, data from
`backend/tests/Load/seed.php`): 200 students sign in, open a 10-question test, autosave every answer and
submit — 3 000 requests, 0 failed.

| Scenario | login p95 | start p95 | autosave p95 | submit p95 | api / MySQL peak RAM |
| --- | --- | --- | --- | --- | --- |
| Sign-ins spread over 30 s (typical exam start) | 332 ms | 64 ms | 50 ms | 53 ms | 85 MB / 243 MB |
| All 200 sign in at the same instant (bcrypt cost 12) | 13.1 s | 1.8 s | 0.5 s | 0.5 s | 90 MB / 245 MB |
| All 200 sign in at the same instant (bcrypt cost 10) | 4.2 s | 2.0 s | 0.7 s | 0.6 s | 92 MB / 244 MB |

The burst case is CPU-bound by bcrypt; the cost was lowered from 12 to 10 (OWASP minimum, owner's
decision) and older hashes are rehashed on the next login. The first run found
deadlocks: 71 of 200 simultaneous attempt starts failed with 500 (InnoDB gap locks from a locking read on
`test_attempts`); fixed in `TestAttemptService::start`.

## Not verified / known limitations

- Docker is not installed on the development machine; CI builds the images and the backend
  `Docker smoke (compose)` job boots the full production stack (api, worker, scheduler, MySQL, Redis),
  checks PHP extensions against `composer.lock`, seeds, logs in through the SPA cookie flow and reads
  `/api/v1/superadmin/health`.
- The suite runs on MySQL 8.4 locally (database `edutest_test`) and in CI.
- Load numbers come from a GitHub-hosted runner (4 vCPU, everything on one VM, default compose
  tuning); they are a baseline for regressions, not a capacity guarantee for a production host.
- `.xlsx` import reads stored cell values only (number formats such as dates are not applied); the
  import templates contain text and plain numbers.
