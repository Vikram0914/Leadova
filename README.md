# Leadova

<p align="center">
  <img src="frontend/public/leadova-mark.png" alt="Leadova logo" width="112" />
</p>

<p align="center"><strong>Evidence-backed lead discovery and human-led sales management.</strong></p>

Leadova is a private lead research and sales workspace for finding businesses, checking what can be verified about their digital presence, and managing a human-led sales process. It combines a Next.js frontend with a Laravel API, MySQL records, and Redis jobs. It is intended for one shared workspace with **Admin** and **Staff** roles. There is no public registration and no production demo dataset.

Leadova does **not** claim that a discovered business wants to buy a service. It separates a discovered business, an evidence-backed service opportunity, a contactable prospect, and a staff-qualified sales lead. Advertising activity remains *unable to verify* unless an approved source supports a specific finding.

## How it works

1. An Admin configures a permitted discovery source, approves its storage fields and retention, sets provider caps and a positive workspace budget, and starts the Laravel workers and scheduler.
2. Staff run a location/category search in **Discover Leads**, or an Admin schedules searches. Geoapify searches run in Redis jobs; Overture Places is an operator-controlled file import. Runs report queued, running, partial, complete, failed, or budget-blocked states from real jobs.
3. Geoapify results with a valid phone number are staged first. A separate worker checks source rights and website or SEO evidence. Only candidates with at least one supported, positively scored service opportunity are promoted into the canonical business directory; candidates without supported evidence remain staged as skipped records. Phone numbers are format checked, not automatically verified as reachable.
4. Promotion saves the business, phone, dated evidence, report, and opportunity together. Additional audits may run afterward. Uncertain matches and unavailable checks do not create new canonical businesses. Operator-controlled Overture and manual entry remain separate workflows with their own review rules.
5. Staff inspect the business profile, confirm contact information, review opportunity evidence, and qualify leads. The Businesses directory opens on **Leads**: a current phone record and at least one opportunity are required. **All businesses** still contains older research records and manually created records that may need contact correction. Qualification and outreach impose stricter verified-contact and evidence rules.
6. Sales staff move opportunities through **New → Qualified → Contacted → Interested → Negotiation → Converted/Lost**, assign owners, schedule follow-ups, log activities, and edit outreach drafts. Sending messages is not automated.
7. Admins review usage, budgets, source approvals, integrations, staff, settings, and audit logs. Source expiry removes or redacts provider-derived material while preserving unrelated sales history.

## Main features

| Area | What is available |
| --- | --- |
| Workspace | API-backed overview, KPIs, service mix, pipeline, recent businesses, and follow-ups. |
| Discovery | Manual and scheduled searches, location suggestions, run history, result review, quotas, and budget checks. |
| Business directory | Search, filters, pagination, profiles, contacts, full addresses when verified street detail exists, duplicate review, and source attribution. |
| Intelligence | Website/SEO audits, dated evidence and findings, uncertainty states, review actions, versioned deterministic scoring, and opportunity history. |
| Lead qualification | Contactability score, contact verification, suppression checks, staff review, and source funnel measurement. |
| CRM | Seven stages, drag and drop, assignments, follow-ups, activity history, and human-approved outreach drafts. |
| Administration | Admin-created staff accounts, role enforcement, workspace settings, source storage review, provider caps, usage, invoices, notifications, and audit logs. |

The frontend reads persistent Laravel APIs. Clearing browser storage does not erase business data. An empty database shows actionable empty states. Scores rank documented service gaps; they are not conversion probabilities.

## Interface preview

These captures show the login and discovery flows with local example content. Live records and provider availability depend on the configured workspace.

| Sign in | Discover leads |
| --- | --- |
| <img src="docs/assets/login.png" alt="Leadova sign-in screen" width="560" /> | <img src="docs/assets/discovery.png" alt="Leadova discovery search screen" width="560" /> |

## Architecture

```mermaid
flowchart LR
    UI[Next.js frontend] -->|Session and typed API requests| API[Laravel API]
    API --> DB[(MySQL records)]
    API --> Q[(Redis queues and cache)]
    Q --> Jobs[Discovery and audit workers]
    Jobs --> Providers[Approved providers and public sites]
    Jobs --> DB
```

| Directory | Role |
| --- | --- |
| `frontend/` | Next.js 16 App Router, React, TypeScript, Tailwind CSS, UI components, and typed API client. |
| `backend/` | Laravel 13 `/api/v1` API, session authentication, permissions, migrations, ingestion, scoring, queues, and scheduler. |
| `browser-worker/` | Isolated browser inspection worker; deploy only when its network and resource restrictions are in place. |
| `deploy/` | Example queue service and Apache security/preview includes for the current cPanel deployment. |
| `scripts/` | Release packaging and manifest generation. |

MySQL stores durable records and database sessions. Redis handles queues and cache. Laravel owns authorization, validation, provider calls, budgets, and scoring. Next.js owns the UI; only `NEXT_PUBLIC_API_ORIGIN` belongs in the browser build. See the [API contract](backend/docs/api/openapi.yaml) and [contract conventions](backend/docs/api/CONTRACT.md). Root [`db.sql`](db.sql) is a schema-only snapshot generated from a disposable MySQL 8.4 database after applying every migration; **Laravel migrations are the schema source of truth**. Check for drift with `python scripts/update_db_sql.py --check`. Run `php artisan migrate` for setup and deployment.

To refresh the snapshot, migrate a **new disposable MySQL 8.4 database**, export its schema with `mysqldump --no-data --no-tablespaces --skip-add-drop-table --skip-comments --skip-dump-date --set-gtid-purged=OFF -u USER -p DATABASE > db.sql.generated`, then run `python scripts/update_db_sql.py --dump db.sql.generated` from the repository root. Remove the temporary dump afterward. The old hand-written query catalog was removed because Laravel code now owns application queries.

## Integrations and evidence boundaries

| Integration | Purpose | Current behavior and requirements |
| --- | --- | --- |
| Geoapify Places/Geocoding | Live location suggestions and business discovery | Requires a server key, enabled integration, source storage approval, positive request/credit caps, estimated price, budget, Redis worker, and provider access. OSM-derived fields require attribution and review of applicable terms. |
| Overture Maps Places | Additional open-data business candidates | Operator downloads a licensed release and imports it with `leadova:import-overture`. It is **not** a live API. Source-level licenses and retained fields must be approved. |
| Public business websites | Website/SEO findings and published contact paths | Bounded, robots-aware checks with private-network/SSRF controls; failed or blocked checks do not invent findings. |
| Google PageSpeed Insights | Optional dated mobile performance score | Requires a server API key and enabled check. The score is informational; it does not directly change an opportunity score. |
| Google Gemini | Optional manual interpretation of stored evidence | Requires a server key, supported model ID, daily/token limits, positive cost estimates, and budget. Output must refer to current evidence; deterministic scoring and human review remain authoritative. Automated AI discovery remains disabled. |
| Twilio Lookup | Optional phone line-type enrichment | Disabled until credentials, caps, budget, and source approval are configured. A mobile classification does not prove ownership or reachability. |
| BuiltWith | Optional website technology evidence | Disabled until credentials, caps, budget, and source approval are configured. Missing technology does not automatically become a sales need. |
| Hunter | Optional business email enrichment | Disabled until credentials, caps, budget, and source approval are configured. Found emails are unverified. |
| SMTP provider | Password reset delivery | Requires server SMTP settings and a verified sender in production. |

Direct Foursquare Places import is blocked until a contract permits CRM storage/reuse. Google Maps Places and Google Business Profile are not unrestricted prospect databases. Google/Meta ad checks currently report **unable to verify**; the UI may prioritize review of ad opportunities but does not fabricate ad activity or absence. Outreach remains an editable, human-approved draft workflow with no automatic sending. See [provider setup](PROSPECT_PROVIDER_SETUP.md), [service setup](SERVICE_API_SETUP.md), [source governance](backend/docs/source-storage-review.md), and [intelligence rules](backend/docs/intelligence.md).

Provider keys can be entered by an Admin in the relevant Settings sections or configured in the server's `backend/.env`. The backend writes Settings-entered keys to that file and returns only whether a key is configured. The PHP process must have permission to update it. Never put provider keys in `frontend/.env*`, `NEXT_PUBLIC_*`, a URL, or Git. Provider configuration alone does not establish that its API works; run a small permitted check and inspect the result.

## Local prerequisites

- PHP compatible with `backend/composer.lock` (the current lockfile requires PHP 8.4.1 or newer; local target is PHP 8.5), Composer, and PHP extensions required by Composer, including `pdo_mysql`.
- Node.js 22 and npm for Next.js.
- Docker with Compose for the supplied MySQL 8.4 and Redis 7.4 services, or equivalent local services.
- A working PHP CA trust store for HTTPS provider and website checks.

Check installed package requirements with `composer install` and the lockfiles rather than guessing compatibility. The Docker Compose credentials are **local development only**.

## Start locally

Run these commands in separate terminals from a fresh checkout. On Windows PowerShell, use `Copy-Item` instead of `cp` if needed.

```bash
# Repository root: local MySQL on 127.0.0.1:3307 and Redis on 127.0.0.1:6379
docker compose up -d --wait

cd backend
composer install
cp .env.example .env
# Edit DB_PASSWORD to match compose.yaml: leadova_local_only
php artisan key:generate
php artisan migrate
php artisan leadova:bootstrap-admin --workspace="Leadova" --name="Your name" --email="you@example.com"
```

The bootstrap command prompts privately for the initial Admin password. Set `APP_URL=http://localhost:8000`, `FRONTEND_URL=http://localhost:3000`, `SANCTUM_STATEFUL_DOMAINS=localhost:3000,127.0.0.1:3000`, and database/Redis settings in `backend/.env`. Use `localhost` consistently in the browser; mixing it with `127.0.0.1` can break session cookies.

Start the API, default/audit worker, and scheduler in separate `backend/` terminals:

```bash
php artisan serve --host=127.0.0.1 --port=8000
php artisan queue:work redis --queue=default,audits --sleep=2 --tries=3 --timeout=90
php artisan schedule:work
```

Then start the frontend:

```bash
cd frontend
npm ci
# If needed, set NEXT_PUBLIC_API_ORIGIN=http://localhost:8000 in .env.local
npm run dev
```

Open `http://localhost:3000/login`. `GET http://localhost:8000/up` checks Laravel boot; `GET http://localhost:8000/api/v1/health` checks MySQL and Redis. A fresh installation contains no fictional businesses. An Admin can create Staff accounts in Team Management. No public sign-up exists. Configure a real mailer before testing password reset delivery outside development; `MAIL_MAILER=log` writes reset messages to local logs.

## Configure discovery and intelligence

1. Add a Geoapify key in **Settings → API credentials** or set `GEOAPIFY_API_KEY` in `backend/.env`.
2. Enable the integration and set positive request/credit caps plus an estimated INR cost. Set a positive workspace monthly budget.
3. In **Settings → Source storage review**, approve the provider's current source host, terms/license, allowed retained fields (including `full_address` only if permitted), retention period, and review expiry. Review the actual provider terms before approval.
4. Confirm the `default` and `audits` queues are running. Run a small search in Discover Leads, then inspect Discovery History and Intelligence Reports. Partial/failed results should show their real cause.
5. Add optional PageSpeed, Gemini, Twilio, BuiltWith, or Hunter credentials and approvals only when you intend to use them. Their absence does not block baseline Geoapify discovery.

For Overture imports, use the current import and licensing instructions in [PROSPECT_PROVIDER_SETUP.md](PROSPECT_PROVIDER_SETUP.md). The import must be a permitted extract with an approved source; it is never seeded automatically.

## Production deployment

The current installation uses `leadova.golora.in` for Next.js and `api.leadova.golora.in` for Laravel behind Apache/cPanel. Adjust hostnames, paths, account names, and credentials for your own server. Keep the Laravel document root at `backend/public`; never serve the repository root, `.env`, archives, logs, or database dumps. Run Next.js as an unprivileged site user and reverse proxy to its local port. The current example queue unit is [deploy/leadova-queue.service](deploy/leadova-queue.service).

1. Transfer reviewed source privately. Run `python scripts/package_release.py` locally and inspect `release/*-manifest.json`. Do not leave ZIPs under `public_html` after extracting. Preserve the server's `backend/.env` and `frontend/.env.production` rather than replacing them with local files.
2. Set production server values in `backend/.env`: `APP_ENV=production`, `APP_DEBUG=false`, HTTPS `APP_URL`, HTTPS `FRONTEND_URL`, MySQL/Redis credentials, `SANCTUM_STATEFUL_DOMAINS`, `SESSION_DOMAIN`, `SESSION_SECURE_COOKIE=true`, mail settings, and any approved provider keys. `SESSION_DRIVER=database` requires migrations. Restrict access to `.env` and keep its backup outside the web root.
3. In `backend/`, run `composer install --no-dev --optimize-autoloader`, `php artisan migrate --force`, `php artisan config:clear`, `php artisan config:cache`, and `php artisan queue:restart` using the PHP binary that satisfies the lockfile. Set a cron entry for `php artisan schedule:run` every minute. Keep the queue worker supervised.
4. Set `NEXT_PUBLIC_API_ORIGIN=https://api.leadova.golora.in` in the server's `frontend/.env.production`, then run `npm ci` and `npm run build` as the site user. Restart the Next.js systemd service. That public origin is embedded at build time, so a source upload without a rebuild will not change the live UI.
5. Install the [Apache security include](deploy/leadova-apache-security.conf) for both virtual hosts, disable directory listings, keep previews behind authentication, and verify sensitive paths are denied. See [security release steps](SECURITY_RELEASE_CHECK.md) and the [public exposure report](PUBLIC_EXPOSURE_REPORT.md).
6. Verify `/login`, sign-in, `GET /api/v1/health`, an unauthenticated protected API returning JSON 401, one permitted discovery job, audit processing, staff permissions, password reset, logs, backup/restore, and the next scheduled run. Never run `migrate:fresh` on live data.

Laravel's [deployment guidance](https://laravel.com/docs/13.x/deployment), [migrations](https://laravel.com/docs/13.x/migrations), [queues](https://laravel.com/docs/13.x/queues), and [scheduler](https://laravel.com/docs/13.x/scheduling) document the production commands. Next.js documents [Node server deployment](https://nextjs.org/docs/app/getting-started/deploying) and [build-time public environment variables](https://nextjs.org/docs/app/guides/environment-variables). For this project's cPanel-specific checks, see [CPANEL_UPDATE_CHECK.md](CPANEL_UPDATE_CHECK.md).

## Quality checks and operations

```bash
cd backend
php artisan test
python scripts/check_api_contract.py
php artisan route:list --path=api/v1
php artisan queue:failed

cd ../frontend
npm run typecheck
npm run lint
npm run build
npm run check:production-data
```

The OpenAPI inventory is in `backend/docs/api/openapi.yaml`; regenerate frontend types with `npm run generate:api-types` when the contract changes. The latest local verification for this README used a passing Next.js production build and 68 passing backend tests; this does not verify the current server deployment.

If a run remains queued, verify that the worker's **working directory is this project's `backend/`** and that it listens to both `default` and `audits`. After backend deployment, `php artisan queue:restart` asks long-lived workers to reload code. Scheduled searches and daily source expiry require the scheduler. For a failed audit, inspect the stored audit error, queue failures, and `backend/storage/logs/`; do not replace failed checks with invented findings. Back up MySQL and test restore before relying on live data.

If a production Composer install reports `Laravel\\Pail\\PailServiceProvider not found`, remove the generated `backend/bootstrap/cache/packages.php` and `services.php` manifests on the server. If Composer's `post-autoload-dump` script then invokes an older PHP binary, run `composer dump-autoload --no-dev --optimize --no-scripts` and run `php artisan package:discover` separately using the PHP binary that satisfies the lockfile. Verify with `php artisan about`. Those manifests may still list Pail from a development install even though Pail is absent from `--no-dev` dependencies. Never deploy generated `bootstrap/cache` manifests from a development machine.

## Security, rights, and limits

Leadova uses first-party session cookies and CSRF protection. Admin/Staff permissions are enforced by Laravel, not only by hidden UI controls. Source storage reviews, provenance, expiry, cost reservations, and human correction are part of the workflow. Provider contracts and laws may change, so operators must verify current terms before activating each source and before retaining or redistributing its fields. No provider integration guarantees qualified or contactable leads.

Current gaps include unverified Google/Meta ad activity, disabled automated AI discovery, no automatic outreach delivery, and the need for a live provider pilot and deployment-level security validation. The [backend roadmap](BACKEND_ROADMAP.md) records remaining work; a green local test suite is not a production approval.

## Ownership

Original Leadova code is proprietary. Copyright © 2026 Vikram JR. See [LICENSE](LICENSE). Third-party packages and source datasets keep their own licenses and attribution requirements.
