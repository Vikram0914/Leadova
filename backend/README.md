# Leadova API

Laravel 13 API for the existing Next.js frontend. Identity, staff, businesses, sales, discovery, intelligence, automation, usage, and dashboard endpoints are implemented. `docs/api/openapi.yaml` inventories the live HTTP surface; see `docs/api/CONTRACT.md` for route conventions and remaining schema hardening. No production mock data is seeded.

See [qualified lead workflow](docs/lead-qualification.md) for the Overture Places import, website contact verification, staff review, and source funnel. No Overture or Geoapify business records appear until a real extract is imported or a live search runs.

## Pinned platform

| Component | Target |
| --- | --- |
| PHP | 8.5 (current lockfile includes dependencies requiring at least 8.4.1) |
| Laravel | 13.x; exact package versions in `composer.lock` |
| MySQL | 8.4 LTS, InnoDB, `utf8mb4` |
| Redis | 7.4 |
| Node | 22.x |
| Next.js | 16.5.3, pinned in `frontend/package-lock.json` |

The local machine has PHP 8.5 and Node 22. MySQL 8.4 and Redis 7.4 run in local Docker containers using `compose.yaml`. XAMPP's MariaDB 10.4 is separate and is not used for Leadova.

## Local setup

1. Run `docker compose up -d --wait` from the repository root for local MySQL 8.4 and Redis 7.4. This uses the development-only credentials in `compose.yaml` and exposes ports only on localhost. PHP needs `pdo_mysql`; Predis supplies the Redis client. For an external database, create an empty `leadova` database and a dedicated user. Do not run `db.sql` into it.
2. Run `composer install` in `backend/`.
3. Copy `.env.example` to `.env`, then set `APP_KEY` using `php artisan key:generate`, database credentials, `APP_URL`, `FRONTEND_URL`, and `SANCTUM_STATEFUL_DOMAINS`. Configure a real mail transport before using password recovery outside local development. Keep `.env` out of version control.
4. Run `php artisan migrate`. The migrations, not root `db.sql`, own the live schema.
5. Run `php artisan leadova:bootstrap-admin --workspace="Your workspace" --name="Your name" --email="you@example.com"`. The command prompts privately for a password and refuses to add another bootstrap admin.
6. Start the API with `php artisan serve --host=127.0.0.1 --port=8000`, a worker with `php artisan queue:work redis --tries=3 --backoff=5`, and the scheduler with `php artisan schedule:work` in separate terminals.
7. Run the frontend separately from `frontend/` using `npm ci` and `npm run dev`.

`GET /up` tests application boot. `GET /api/v1/health` tests MySQL and Redis, returning HTTP 503 when either is unavailable. `php artisan route:list --path=api/v1` shows implemented routes. `SESSION_LIFETIME` is a 24-hour ceiling; the workspace `session_minutes` policy enforces a shorter idle timeout.

## Session and deployment topology

Development uses `http://localhost:3000` for Next.js and `http://localhost:8000` for Laravel. Use one hostname consistently; mixing `localhost` and `127.0.0.1` breaks cookie expectations. Set `FRONTEND_URL=http://localhost:3000` and include `localhost:3000` in `SANCTUM_STATEFUL_DOMAINS`. Request `/sanctum/csrf-cookie` before login; the frontend API client must send credentials and the XSRF header.

Production should serve the frontend and API over HTTPS on the same site or parent domain, e.g. `app.example.com` and `api.example.com`, with matching session/cookie and CORS settings. Reverse proxy `/api/v1/*` and `/sanctum/*` to Laravel and the application routes to Next.js. Set `APP_DEBUG=false`, secure cookies, trusted proxy configuration, real secrets, and an explicit CORS origin. Do not expose MySQL, Redis, `.env`, or worker endpoints publicly.

### Integration API keys

Set `GEOAPIFY_API_KEY`, `GEMINI_API_KEY`, and `PAGESPEED_API_KEY` in the server's `backend/.env`. Laravel reads them through `config/services.php`; the Settings page only reports whether each key is present and controls non-secret settings. API requests reject an `api_key` field. Never put keys in `routes/api.php`, frontend environment files, or browser requests.

After changing `backend/.env`, run `php artisan config:clear` followed by `php artisan config:cache`, then restart queue workers so they load the new configuration. The `2026_12_21_000001_clear_legacy_integration_api_keys` migration deletes previously saved encrypted integration keys from the database. Set the `.env` keys before deploying and migrating or the integrations will become unavailable until you do. Keep `.env` private and out of source control.

Run Laravel queue workers under a process supervisor and schedule `php artisan schedule:run` every minute. Run a separate `php artisan queue:work redis --queue=audits --timeout=90` worker for website checks, with restricted network egress and a CA bundle; see `docs/intelligence.md`. Back up MySQL and test restore before production launch. Use `/up` for liveness and `/api/v1/health` for readiness. The JSON log channel writes to `storage/logs/leadova.json.log` and should be shipped to monitoring in production.

## Contracts and tests

The API route contract is `docs/api/openapi.yaml`. Run `python scripts/check_api_contract.py` to verify all documented `/api/v1` methods match Laravel routes. From `frontend/`, run `npm run generate:api-types` to update `src/types/api.generated.ts`, then run `npm run typecheck`. Some administrative response schemas still need field-level refinement before external clients use this contract.

Run `php artisan test`, `php artisan migrate:fresh` against a disposable MySQL database, and `php artisan migrate:rollback --step=2` to verify schema setup and rollback. Never run `migrate:fresh` against a database holding user data.
