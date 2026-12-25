# Leadova Backend and Full Website Roadmap

> Current deployment target: Next.js plus Laravel, MySQL, and Redis. Provider configuration and production verification remain.

## Definition of done

- [ ] Every protected page reads persistent records from Laravel APIs and shows a real loading, empty, error, or populated state.
- [ ] Every visible action writes to the API, survives refresh and a new browser session, and appears correctly for another authorized user.
- [ ] Login, password reset, session expiry, role permissions, and admin controls are enforced by Laravel.
- [ ] Real discovery and analysis use approved providers, record provenance, and report partial or failed jobs honestly.
- [ ] Scores are deterministic and explainable; AI output is advisory and grounded in stored evidence.
- [ ] No `@/mock-data`, seeded Zustand records, fake providers, fake activity, or simulated metrics remain in production paths.
- [ ] Empty database behavior is useful: an admin can create staff, configure integrations, run discovery, and build a pipeline without demo records.
- [ ] Automated tests, security checks, backups, monitoring, and deployment verification pass.

## Current baseline and decisions

- The frontend in `frontend/` is a Next.js App Router app with a typed Laravel API client. Production records come from Laravel, not browser-persisted mock stores.
- `db.sql` is a MySQL 8 schema and query catalog, not an applied migration or a finished backend. Laravel migrations must become the schema source of truth. Reconcile `db.sql` with migrations; do not maintain two independent schemas.
- Use one shared workspace for the initial release. Current UI roles are **Admin** and **Staff**. The revised blueprint describes Owner/Admin/Manager/Researcher, but the later user decision removed Owner and Manager and renamed Researcher to Staff; implement Admin/Staff unless requirements change.
- Laravel owns authentication, authorization, validation, persistence, scoring, audit logs, and integration orchestration. Next.js owns the UI and typed API client; do not duplicate domain logic in Next.js route handlers.
- Use MySQL for durable records and Redis for queues/cache. Use Laravel Scheduler for recurring work. Keep provider and AI credentials on the server.
- No production dataset is available yet. Real integrations require credentials, approved use terms, field/storage rules, and budgets. When an integration is unconfigured, show a clear setup or unavailable state; never substitute fabricated results.
- Keep outreach as editable, human-approved drafts. Actual sending is a separately approved capability, with suppression and delivery controls.

## Delivery sequence and progress

| Phase | Outcome | Status |
| --- | --- | --- |
| 0. Contracts and infrastructure | Stable API, environments, database and queue foundations | [ ] |
| 1. Identity and administration | Real users, login, permissions, settings, staff management | [x] |
| 2. Business and sales core | Persistent businesses, opportunities, CRM, follow-ups, activity | [ ] |
| 3. Discovery | Provider-backed manual and scheduled searches | [ ] |
| 4. Intelligence | Audits, evidence, reports, scoring and AI summaries | [ ] |
| 5. Automation and operations | Rules, notifications, usage, budgets, audit logs | [ ] |
| 6. Frontend cutover | All pages connected; mock paths removed | [ ] |
| 7. Release quality | Tested, monitored and deployable complete site | [ ] |

### 0. Contracts, repository and infrastructure

- [x] Create `backend/` Laravel API project and document local prerequisites, environment variables, setup, and start commands.
- [x] Pin supported PHP, Laravel, MySQL, Redis, Node, and Next.js versions; use current official docs before implementation.
- [x] Choose same-site or same-parent-domain deployment for browser session cookies; document CORS, CSRF, HTTPS, and proxy routing.
- [ ] Define versioned `/api/v1` request/response contracts, error format, validation format, pagination metadata, date/time format, enums, and stable IDs.
- [ ] Add OpenAPI or equivalent contract documentation and generate or validate TypeScript types against it.
- [x] Convert `db.sql` into ordered Laravel migrations. Review foreign keys, indexes, unique constraints, nullability, soft-delete/retention rules, and workspace scoping.
- [x] Close schema gaps before migration: password resets/session storage, score rule versions and score history, business identity aliases/merge review, provider provenance and retention limits, suppression/opt-out, notification preferences, job attempts, and per-provider budget caps.
- [x] Add factories/seeders for local and automated tests only; production setup creates only required workspace, roles/configuration, and an initial admin through a secure command.
- [x] Configure Redis queues, failed jobs, scheduler, structured logs, environment secret management, and health checks.

**Exit:** Fresh setup builds a database from migrations, starts API/worker/scheduler, serves a health endpoint, and produces no fictional business data.

**Phase 0 verification status (2026-12-20):** Laravel 13, Sanctum, migrations, governance tables, empty production seeder, initial-admin command, Redis queue configuration, scheduler entries, JSON logging, setup guide, OpenAPI draft, and generated TypeScript types are in place. MySQL 8.4 and Redis 7.4 run via local Compose; fresh migration, rollback, re-migration, readiness, empty queue worker, and scheduled queue monitor passed. The full product API contract remains open as later route families are specified, so the Phase 0 table status remains open.

### 1. Identity, staff and workspace controls

- [x] Implement admin-created accounts only; no public registration. Hash passwords and confirm passwords during validation without storing confirmation.
- [x] Implement login, logout, current-user endpoint, password reset, session renewal/expiry, and rate limits.
- [x] Use session-cookie authentication for the first-party frontend; configure CSRF and authenticated cross-origin requests correctly.
- [x] Define server policies for Admin and Staff on every route and record action; return 401/403 consistently.
- [x] Build staff create, list, search, sort, paginate, detail, edit, activation/deactivation, password change/reset, and activity endpoints.
- [x] Implement workspace, notifications, security, retention, and monthly budget settings with validation and audit events.
- [x] Replace demo role switching and static avatar identity with the authenticated user. Keep Settings admin-only unless permissions are changed.
- [x] Verify login, logout, forgotten password, direct URL access, expired sessions, and staff permission denial.

**Exit:** Two real users can sign in, an admin can manage staff, a staff user cannot call admin APIs, and identity remains correct across browser refreshes.

**Phase 1 verification status (2026-12-20):** Identity, staff, assignments, notification inbox/preferences, and workspace settings APIs are implemented and connected to their frontend screens. The MySQL 8.4/Redis live HTTP smoke passed CSRF-cookie login, session persistence, logout, admin list/settings, and staff 403. Headless Chrome passed direct URL login redirect, admin login, avatar identity, refresh persistence, staff creation, staff direct URL denial, and logout. Backend tests cover reset, idle expiry, rate limits, notifications, and authorization; 11 tests, frontend lint/type checking/build pass. Temporary smoke users were removed. Configure a production SMTP transport before launch. Other pages still use mock data until later cutover phases.

### 2. Canonical businesses and sales workflow

- [x] Implement business create/read/update, directory search/filter/sort/pagination, detail, ownership assignment, and contact management.
- [x] Store provider source, retrieval time, contact verification, correction state, and permitted retention for each imported field.
- [x] Implement conservative deduplication with external IDs and normalized identity; route uncertain matches to review instead of silently merging.
- [ ] Implement one business with multiple service opportunities. Add opportunity list/detail, filters, score, owner, and seven CRM stages.
- [x] Record stage transitions, owner changes, calls, emails, notes, and assignments as immutable activity events in the same transaction as the change.
- [x] Implement follow-up create/detail/edit/complete/reopen/reschedule, list and calendar queries, due/overdue status, and owner assignment.
- [ ] Implement outreach draft creation/editing, human approval, copy-ready display, and suppression check; no automatic send.
- [x] Apply server pagination and stable ordering to businesses, opportunities, activity history, audits, reports, follow-ups, and staff.

**Current gap:** New opportunities remain unscored until Phase 4 supplies evidence-based scoring. Outreach approval and suppression are implemented in the API, but copy-ready display and the sales page API cutover remain. The prototype sales pages still use mock stores.

**Exit:** A real business can be created or imported, assigned, given multiple opportunities and contacts, moved through CRM, and followed up; all changes survive refresh and are visible to another authorized user.

### 3. Provider-backed lead discovery

- [ ] Select and configure at least one approved, permitted discovery provider with real Chennai coverage. Document fields, pricing, quotas, storage and retention rules.
- [x] Implement provider adapters that normalize business identity, location, category, website, contact, source ID, and retrieval time.
- [x] Validate country/state/city/area/PIN, category, keyword, service, provider, and result limit on the server.
- [x] Persist manual search configuration, queue runs, expose queued/running/partial/complete/failed states, and store errors and results.
- [x] Add idempotent result ingestion, deduplication, rate limiting, bounded retries/backoff, per-provider quota and monthly budget checks.
- [x] Implement scheduled search create/edit/pause/resume; execute through Laravel Scheduler and queue workers with duplicate-run protection.
- [ ] Surface live run progress by polling or server events; provide result review and qualified counts from stored results.
- [x] Do not import fields or retain provider output beyond permitted terms; handle unavailable or exhausted providers visibly.

**Current gap:** Geoapify was selected and documented, but its key is not configured and live Chennai coverage has not been verified. The API exposes real progress for polling, while the Next.js discovery pages still use prototype state. A live provider-backed search and full exit test remain pending the key and frontend cutover.

**Exit:** A real search returns permitted provider results into the canonical directory, history reflects actual job state, and scheduled runs execute once per due window.

### 4. Intelligence, evidence and scoring

- [ ] Implement independent website, SEO, advertising, and business-profile audit jobs with dated reports and rerun controls.
- [x] Use documented or licensed sources only. Distinguish `observed`, `not found in this check`, and `unable to verify` for ad signals.
- [x] Store findings with severity, recommendation, source, evidence, observed date, confidence, and freshness; retain failed/partial checks honestly.
- [ ] Isolate website analysis workers and block SSRF targets, private/link-local/metadata IPs, unsafe redirects, excessive response sizes, and long-running fetches.
- [x] Create versioned scoring rules and factor breakdowns. Compute numeric scores server-side from structured evidence and confidence/freshness; record score history for reproducibility.
- [ ] Use AI only to summarize referenced findings and draft recommendations. Validate structured output and reject claims without source evidence.
- [x] Support human confirmation/rejection of findings and opportunities, with review activity and correction path.
- [x] Connect report list/detail and opportunity list/detail to real API data and expose source/date/uncertainty in the existing UI.

**Current gap:** Website and SEO checks run through a shared audit job on a dedicated queue. Advertising and profile checks explicitly return partial/unverifiable until approved sources exist. The worker process still needs production network isolation. No AI provider is configured, so summaries are rule based and the AI validation item remains open. Business directory and other prototype pages still need Phase 6 cutover.

**Exit:** A business can receive a real audit and service opportunity; every score can be recomputed from a named rule version and stored evidence.

### 5. Automation, notifications, usage and governance

- [x] Persist automation rules, enable/pause controls, trigger conditions, execution history, errors, and retries. The first supported action is an admin notification.
- [x] Implement real notification records and unread/read actions for due follow-ups, run completion/failure, and assigned work.
- [ ] Record provider request ID, latency, status, request count, unit cost, actual or estimated spend, and associated run/audit/opportunity. Discovery request logging is implemented; audit and opportunity attribution remain open.
- [ ] Enforce provider caps and workspace budget before expensive jobs; show warning/pause behavior and transparent cost calculations. Discovery preflight and usage API are implemented; audit costs and frontend controls remain open.
- [x] Implement integration status checks without exposing API keys to browser responses or logs.
- [ ] Implement append-only administrative audit events and paginated audit history. Define backup, retention, correction, deletion, and suppression workflows. API history and procedures are in place; automated retention and restore verification remain open.
- [x] Aggregate dashboard KPIs and charts from real persisted records with documented date windows and timezone handling.

**Current gap:** Phase 5 APIs are not connected to the prototype pages. The Geoapify key is pending; real provider spend and live searches cannot be verified yet. There is no provider cost attribution for audit or opportunity jobs. Retention execution and backup restore drills are release work. See `backend/docs/operations.md`.

**Exit:** Admin controls affect actual processing, usage/cost figures reconcile to stored events, notifications work, and every sensitive configuration change is auditable.

### 6. Frontend API cutover and mock removal

- [x] Add one typed API client with credentials, CSRF handling, validation-error mapping, auth expiry handling, request cancellation, and normalized error messages.
- [x] Use TanStack Query or server fetching for persisted data, with explicit cache keys/invalidation after mutations. Live pages, staff, settings, intelligence, notifications, and breadcrumbs use query keys and invalidation.
- [x] Replace `frontend/src/services/{dashboard,discovery,businesses,intelligence,sales,administration}.ts` mock reads with API calls and typed response adapters. Mock services were removed; live pages use the typed API client and endpoint response types.
- [x] Replace browser-persisted business, sales, discovery and admin records in `frontend/src/stores/{sales,discovery,admin}-store.ts`; migrate or discard old demo localStorage safely.
- [x] Remove direct `@/mock-data` imports from route dispatch, navigation, dashboard, business/sales/intelligence/admin components, and topbar. Detail breadcrumbs resolve names through the API.
- [x] Connect login/forgot-password, topbar notifications, profile identity, topbar search, and route authorization to real backend state.
- [ ] Connect every form and button to its mutation; show pending, success, validation, conflict, permission, empty, and retry states. Primary workflows use API mutations; complete route-by-route interaction and visual review is still required.
- [x] Ensure service opportunity defaults to New status, while filters and server pagination work for opportunities and reports.
- [x] Delete production mock-data module and fake providers/usage/role preview after all imports are removed; retain isolated test fixtures only under test directories.
- [x] Search the production source for `@/mock-data`, `seeded`, `demoToday`, simulated runs, fake providers, and persisted domain stores; resolve each match before release. Run `npm run check:production-data`.

**Current gap:** Authenticated browser checks covered all 17 primary routes at desktop and mobile widths. A business, opportunity, contact, and follow-up survived refresh; a Staff account was denied the admin Team page. Full mutation, multi-user visibility, accessibility, and responsive visual review remain open.

**Exit:** With an empty database, the UI shows actionable empty states. With real records, every page shows server data. Clearing browser storage does not erase business data.

## Page-to-API cutover matrix

| Frontend page | Laravel API capability | Key verification |
| --- | --- | --- |
| `/login`, `/forgot-password` | Auth, current user, reset password | Real credentials; no demo role swap |
| `/dashboard` | Aggregated metrics, charts, recent runs, follow-ups | Totals match database and filters |
| `/discovery`, `/discovery/history` | Search creation, run status/results, provider options | Real job lifecycle and errors |
| `/automation/schedules` | Schedule CRUD, pause/resume, next/last run | Scheduler persists and executes |
| `/businesses`, `/businesses/:id` | Directory/detail, contacts, sources, audits, activity | Search, pagination, ownership, details |
| `/opportunities`, `/opportunities/:id` | Service opportunities, score, evidence, status, owner | New default, filters, stage changes |
| `/reports`, `/reports/:id` | Audit list/detail, findings and evidence | Source, confidence, freshness, pagination |
| `/crm` | Stage columns, assignment, stage history | Seven stages persist across users |
| `/follow-ups`, `/follow-ups/:id` | List/calendar, create/edit/reschedule/complete | Status and due dates are correct |
| `/outreach` | Draft create/edit/approval, suppression | No automatic message sending |
| `/activity` | Paginated activity history | Complete audit trail of user actions |
| `/automation` | Rule CRUD/enable/execute/history | Worker outcomes reflected in UI |
| `/integrations`, `/usage` | Provider state, requests, costs, budgets | Values reconcile to usage records |
| `/team`, `/team/:id`, `/team/:id/edit` | Staff CRUD, status, password, staff activity | Admin-only writes; no role dropdown in table |
| `/settings`, `/ownership`, `/audit-logs` | Workspace settings, security, audit history | Permissions and pagination enforced |

## API contract inventory

Use `/api/v1` as the base. The exact implemented paths are in `backend/docs/api/openapi.yaml` and explained in `backend/docs/api/CONTRACT.md`. The CSRF cookie route is on the Laravel origin outside `/api/v1`; initial admin bootstrap is a CLI command.

- [x] `auth`: CSRF/bootstrap, login, logout, me, forgot/reset password.
- [x] `users`: list/create/detail/update/status/password/activity; `workspace`: settings and budget. Password changes use `PATCH /users/{id}`.
- [x] `businesses`: list/create/detail/update, contacts, sources, activities, audits, owner assignment. Detail embeds sources; activities and audits use filtered collection routes.
- [x] `discovery`: provider options, manual searches, runs, run results, schedules and pause/resume. General search listing is represented by run history and scheduled-search listing.
- [x] `opportunities`: list/detail, score factors, stage and assignment; `crm`: pipeline summary. Detail embeds score history and the dashboard supplies pipeline counts.
- [x] `audits` and `reports`: list/detail, findings/evidence, rerun and review.
- [x] `follow-ups`: list/calendar/detail/create/update/complete/reopen/reschedule. Calendar uses the paginated list with date bounds; reschedule uses PATCH.
- [x] `outreach`: drafts, edits, submit for approval, approve/reject; `notifications`: list/unread/read.
- [x] `automation`: rules and execution history; `integrations`: status and configuration; `usage`: spend and budgets.
- [x] `dashboard`: aggregate overview; `audit-logs`: filtered/paginated read.

**Contract status:** Route parity passes for all 81 Laravel operations. Some field schemas are still generic, and legacy timestamp/error formatting plus manual discovery idempotency need hardening before treating the OpenAPI file as a stable third-party contract.

## Verification and launch gates

### Gate A — Core platform

- [ ] Migration rollback/fresh setup and relationship constraints pass on a clean MySQL instance.
- [ ] Auth, CSRF, session expiry, password reset, role/record permissions, and validation are covered by backend feature tests.
- [ ] Business, opportunity, CRM, follow-up and activity workflows pass end-to-end with two users.

### Gate B — Real discovery and intelligence

- [ ] Provider sandbox/live test confirms allowed fields, costs, quotas, and retention requirements.
- [ ] Queue failure, retry, partial result, deduplication, schedule, and budget-stop scenarios pass.
- [ ] Audit evidence and score reconstruction pass; uncertain/unavailable ad findings cannot be presented as certainty.

### Gate C — Complete site

- [ ] Every row in the page-to-API matrix passes browser walkthrough at desktop, tablet and mobile widths.
- [ ] No production mock imports or localStorage-backed domain records remain; no dead actions or fake success toasts.
- [ ] Frontend lint/type check/build and backend tests/static analysis pass.
- [ ] Accessibility, error/empty states, pagination, filters, sorting, keyboard navigation and focus pass review.
- [ ] Production HTTPS, cookie/CORS/CSRF, secrets, backups/restore, monitoring, queue worker, scheduler, and rollback are verified.
- [ ] Production outreach and provider use receive the required business/legal review before activation.

## Implementation notes

- Do not mark a checkbox complete merely because the UI renders. Complete it only after API persistence and the relevant verification pass.
- Prefer vertical slices: implement a backend capability, connect its pages, test it, then move to the next capability. This keeps the site usable throughout the cutover.
- Keep the revised blueprint as product context; current user decisions on roles and UI take precedence.
- Laravel documentation reference used for this roadmap: [Sanctum SPA authentication](https://laravel.com/docs/13.x/sanctum) and [queues](https://laravel.com/docs/13.x/queues).
