# Deployment (Docker + Coolify)

Two independent Coolify applications from two images. Database, Redis, queue worker
and scheduler belong to the backend.

```
app.edutest.uz  ──►  edu-test-frontend  (nginx, port 80, static SPA)
                          │  HTTPS + cookies (/api/v1)
api.edutest.uz  ──►  edu-test-backend   (nginx + php-fpm, port 8080)
                     ├─ worker     php artisan queue:work
                     ├─ scheduler  php artisan schedule:work
                     ├─ MySQL 8.4  (persistent volume)
                     └─ Redis 7    (cache, sessions, queue)
```

## 1. Backend

1. In Coolify create **MySQL 8.4** and **Redis 7** resources (or deploy `backend/docker-compose.yml` as a Docker Compose resource, which already contains them).
2. Create an application from the backend repository (or `backend/` base directory), build pack **Dockerfile**, port **8080**, domain `https://api.edutest.uz`.
3. Environment variables (secrets only in Coolify, never in Git):

```dotenv
APP_ENV=production
APP_DEBUG=false
APP_KEY=base64:...                 # php artisan key:generate --show
APP_URL=https://api.edutest.uz
FRONTEND_URL=https://app.edutest.uz
SANCTUM_STATEFUL_DOMAINS=app.edutest.uz
CORS_ALLOWED_ORIGINS=https://app.edutest.uz
SESSION_DOMAIN=.edutest.uz
SESSION_SECURE_COOKIE=true
SESSION_DRIVER=redis
CACHE_STORE=redis
QUEUE_CONNECTION=redis
DB_CONNECTION=mysql
DB_HOST=<mysql host>
DB_PORT=3306
DB_DATABASE=edutest
DB_USERNAME=edutest
DB_PASSWORD=<secret>
REDIS_HOST=<redis host>
REDIS_PASSWORD=<secret>
MAIL_MAILER=smtp                   # plus MAIL_* for password-reset emails
SUPERADMIN_EMAIL=<first superadmin>
SUPERADMIN_PASSWORD=<secret>
```

4. Migrations run automatically on container start (`AUTORUN_LARAVEL_MIGRATION=true`). They are additive;
   no destructive migration runs without review. After the first deploy run once:
   `php artisan db:seed --force` (roles + superadmin; no sample data in production).
5. Add two more services from the **same image** with the same variables plus
   `AUTORUN_ENABLED=true`, `AUTORUN_LARAVEL_MIGRATION=false`, `AUTORUN_LARAVEL_STORAGE_LINK=false`
   (caches config/routes on start, migrations stay with the API service):
   **worker** (`php artisan queue:work --tries=3 --max-time=3600 --max-jobs=1000 --memory=128`) and
   **scheduler** (`php artisan schedule:work`). Disable their HTTP health check.
6. Health check path: `/up`. Platform health with database/cache/queue details: `GET /api/v1/superadmin/health`.
7. Memory / speed tuning (defaults in `backend/docker-compose.yml`, override per host size):

   | Variable | Default | Effect |
   | --- | --- | --- |
   | `PHP_FPM_PM_MAX_CHILDREN` | `10` | Max php-fpm workers (~40–60 MB each when busy) |
   | `PHP_FPM_PM_MAX_REQUESTS` | `500` | Recycle a worker after N requests (caps leaked memory) |
   | `MYSQL_INNODB_BUFFER_POOL_SIZE` | `256M` | MySQL data cache; raise when the data set grows |
   | `REDIS_MAXMEMORY` | `256mb` | Redis cap; `volatile-lru` evicts only cache/session keys, never queued jobs |

   MySQL runs with `performance_schema=OFF` (saves ~200–400 MB). OPcache is on with
   timestamp validation off, so code changes need a container restart (normal for image deploys).

## 2. Frontend

1. Create an application from the frontend repository (or `frontend/`), build pack **Dockerfile**, port **80**, domain `https://app.edutest.uz`.
2. Build variables (compiled into the bundle, public): `VITE_API_BASE_URL=https://api.edutest.uz`, `VITE_APP_NAME=EDU Test`, `VITE_APP_ENV=production`.
3. Health check path: `/healthz`.

Frontend and backend deploy independently. A backend change that alters the API must update
`backend/docs/openapi.yaml` (enforced by `ApiContractTest`) and stay backward compatible within `/api/v1`.

## 3. Additional subdomains

To serve the SPA also on `admin.`, `teacher.`, `student.` or `superadmin.edutest.uz`, add the domain
to the frontend application and append it to `SANCTUM_STATEFUL_DOMAINS` and `CORS_ALLOWED_ORIGINS`
on the backend. All of them share the `.edutest.uz` session cookie.

## 4. Checks after a deploy

- `https://api.edutest.uz/up` → 200
- `https://app.edutest.uz/healthz` → 200
- Log in, confirm `/api/v1/auth/me` returns the user and the response sets cookies for `.edutest.uz`.
- Superadmin → System health: database, cache and queue OK; failed jobs 0.

## 5. Backups

Schedule MySQL dumps in Coolify (daily, encrypted off-site storage, tested restore). Redis holds
sessions/cache/queue only and can be rebuilt.
