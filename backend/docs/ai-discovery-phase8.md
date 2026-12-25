# Phase 8: verification and release boundary

## Checks run locally

| Check | Result |
| --- | --- |
| Backend automated suite | 30 tests, 118 assertions passed |
| Browser input tests | Passed |
| Restricted Docker browser smoke | Passed: metadata, localhost, and external resources blocked; unsafe initial targets rejected |
| AI database smoke | Passed: workspace scoping, duplicate active-job protection, daily cap, unchanged deterministic score, closed AI discovery gate |
| API contract coverage | 102 Laravel operations covered |
| Fresh MySQL migration in disposable database | Passed; required tables present and no business records seeded |
| Frontend lint and production build | Passed |

The browser smoke uses the same Docker restrictions as Laravel's `OfflineBrowserRunner`. The MySQL migration smoke creates a uniquely named database, verifies its identity before migrating, and drops it afterward. The local app database is not wiped. The temporary database check needs an admin account allowed to create and drop databases; the ordinary application account is intentionally insufficient.

Reproduce the checks from the repository root:

```powershell
cd backend
php artisan test --compact
python scripts/check_api_contract.py
php artisan tinker --execute="require base_path('scripts/ai_phase8_smoke.php');"
```

Build the pinned browser image once, then run the isolation check:

```powershell
cd browser-worker
docker build -t leadova-browser-worker:phase4 .
npm test
npm run test:isolation
```

The disposable MySQL check is `php artisan tinker --execute="require base_path('scripts/fresh_schema_smoke.php');"` with `PHASE8_MYSQL_ADMIN_USER` and `PHASE8_MYSQL_ADMIN_PASSWORD` set to an account scoped to local verification. Never run `migrate:fresh` against the application database. In `frontend/`, run `npm run lint` and `npm run build`.

## Remaining release gates

- The current environment has no approved live Geoapify/Gemini pilot credentials, so no real 50–100 business quality, provenance, contactability, or conversion pilot ran. Do not report live lead yield from these tests.
- The browser isolation result is local. Repeat egress and DNS-rebinding tests on the deployment host before enabling browser inspection broadly. Verify Docker daemon access, secrets isolation, retention, and cleanup there.
- Automated AI discovery still returns HTTP 409. Manual AI, browser inspections, and Geoapify now have cost reservations and caps; the automated AI run orchestrator and deployment-level concurrent-worker/timeout tests remain open. Admin invoice reconciliation is available for completed months, while unreconciled actual spend remains unavailable.
- Approved advertising and business-profile data sources are absent; those audits continue to report `unable-to-verify`.
- A signed-in browser workflow and responsive review against real API records remain for the release environment. The local API/frontend servers were not running during this check.

These open items keep the readiness gate closed. No automatic AI schedules should be enabled from this phase's local test results.
