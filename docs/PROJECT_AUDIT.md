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
| Backend tests | 85 passing | `php artisan test` |
| Frontend unit/component tests | 19 passing | `npm test` |
| E2E against the real API (mobile + desktop) | Written | `e2e/test-flow.spec.ts`, `e2e/acceptance.spec.ts` |
| Docker images and compose, Coolify guide | Written | `Dockerfile`s, `docs/DEPLOYMENT.md` |

## Performance and memory work (2026-11-30)

| Change | Effect |
| --- | --- |
| Vite vendor chunks matched by path; authenticated shell (`AppLayout`) lazy-loaded | Entry chunk 437 KB → 108 KB; first-load JS ~362 KB → ~211 KB gzip |
| `recharts` replaced by dependency-free SVG/CSS charts (`components/charts/Charts.tsx`) | Chart chunk 409 KB → 6 KB |
| Indexes `test_attempts(status, expires_at)` and `results(institution_id, created_at)` | Per-minute `attempts:finalize-expired` and dashboards no longer scan whole tables |
| PDF report aggregates (institution, group, teacher) computed in SQL | Memory no longer grows with the number of results |
| `Model::preventLazyLoading()` outside production (tests fail, local logs) | N+1 regressions surface early |
| Compose tuning: php-fpm pool and worker recycling, MySQL `performance_schema=OFF`, Redis `maxmemory` + `volatile-lru`, config caching on worker/scheduler | Lower and bounded RAM use; see `docs/DEPLOYMENT.md` step 7 |

## Not verified / known limitations

- Docker images were not built locally (Docker is not installed on the development machine);
  CI builds them.
- The CI MySQL 8.4 job has not run yet (no remote push, no commits yet); locally the suite runs on SQLite.
- No load test has been executed; no throughput numbers are claimed.
- `.xlsx` export builds the whole workbook in memory (PhpSpreadsheet); very large exports may need a
  row cap or CSV streaming.
