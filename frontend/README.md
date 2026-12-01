# edu-test-frontend

React + TypeScript SPA for the EDU Test platform. It contains four role applications and
the shared auth pages, and talks to the backend only through the REST API `/api/v1`.

## Stack

React 19, TypeScript, Vite, Tailwind CSS 4 with shadcn/ui-style components (`src/components/ui`),
React Router 7, TanStack Query 5, React Hook Form + Zod, Lucide icons. HTTP is a small fetch wrapper and charts are dependency-free SVG/CSS.

## Setup

```bash
npm install
cp .env.example .env     # VITE_API_BASE_URL=http://localhost:8000
npm run dev              # http://localhost:5173
```

| Variable | Meaning |
| --- | --- |
| `VITE_API_BASE_URL` | Backend origin without `/api/v1` (production `https://api.edutest.uz`) |
| `VITE_APP_NAME` | Product name shown in the UI |
| `VITE_APP_ENV` | `local` / `staging` / `production` |

`VITE_*` values are compiled into the public bundle — never put secrets in them.

## Structure

```
src/
  app/          router (routes, guards), providers (auth, theme, query), layouts (sidebar, bottom nav)
  apps/         superadmin/, admin/, teacher/, student/  — pages per role
  features/     auth, institutions, academics, students, tests, attempts, results — API calls + schemas
  components/   ui/ (design system), shared/ (CrudPage, states, confirm, results), tables/, forms/, charts/
  services/api  fetch client (cookies, XSRF, 419 retry, timeout, error mapping), resource helper
  hooks/ lib/ types/ styles/ test/
```

Routes: `/auth/*`, `/superadmin/*`, `/admin/*`, `/teacher/*`, `/student/*`. After login users go to
their role home. Route guards are a convenience only — the API enforces every permission.

Auth uses Sanctum cookies (`withCredentials` + `withXSRFToken`); no token is kept in browser storage.
The test-taking screen (`apps/student/pages/TakeTestPage.tsx`) saves every answer immediately with an
idempotency key, keeps unsaved answers on the device during connection loss and resends them on
reconnect, and counts down from the server's `remaining_seconds`.

## Scripts

```bash
npm run lint        # eslint
npm run typecheck   # tsc -b
npm test            # vitest: unit + component tests (MSW stands in for the API in tests only)
npm run test:e2e    # playwright against the real backend (mobile + desktop)
npm run build
```

E2E needs the backend migrated and seeded with `APP_ENV=local` (sample institution).

## Docker

```bash
docker build --build-arg VITE_API_BASE_URL=https://api.edutest.uz -t edu-test-frontend .
docker run -p 8081:80 edu-test-frontend
```

nginx serves the build with SPA fallback, long-lived caching for hashed assets and security headers
(`nginx.conf`). Health check: `GET /healthz`.
