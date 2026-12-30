# Browser workflow tests

Run `npm run test:e2e` from `frontend/`. The test runner needs PHP with MySQL support, Docker Desktop, and Playwright browsers installed (`npx playwright install`).

The runner starts an ephemeral MySQL 8.4 container on `127.0.0.1:3317`, migrates it, creates a test-only admin, and starts Laravel and Next.js on ports 8100 and 3100. It rejects a cached Laravel configuration so that tests cannot accidentally use another database. Live provider keys are blanked; discovery uses a dummy key and a localhost fixture. Playwright stops the container after the suite. No business data is seeded; the workflow test creates its own records through the UI.

The workflow covers admin sign-in and staff creation, staff sign-in and business/follow-up creation, then refreshes both users' pages to verify persistent, shared records. The separate auth smoke tests check the public screens with an unauthenticated API response.

The role-access test creates a Staff account, verifies Settings is absent from navigation, checks direct `/settings` access shows the admin-only page, and confirms `GET /api/v1/workspace` returns HTTP 403.

# Controlled discovery queue test

`discovery.spec.ts` signs in as the test admin, submits two searches, confirms each run is queued, processes the isolated database queue, then checks the completed and failed states through the API and history page. The fixture server listens only on `127.0.0.1:8101` and returns an empty successful Bakery batch or an HTTP 401 Restaurant batch. It uses a dummy key and spends no Geoapify credits. Run it with `npx playwright test e2e/discovery.spec.ts --project=chromium` from `frontend/`.

