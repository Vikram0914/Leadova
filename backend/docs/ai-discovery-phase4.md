# Phase 4: isolated browser inspection

This phase adds an on-demand, bounded browser inspection of an existing business website. It records observed page structure and visible text for later human review. It does not generate an AI lead, audit score, or outreach claim. Automated AI discovery remains disabled by the readiness gate.

## Flow

1. `POST /api/v1/businesses/{id}/browser-inspections` queues one inspection (`page_limit` 1–4).
2. Laravel's `browser` queue worker checks robots.txt and fetches the homepage and permitted about, services, and contact pages through `SafeWebsiteFetcher`. Its existing URL, DNS, redirect, size, and timeout controls apply.
3. Laravel passes only those fetched HTML documents to a short-lived Playwright container. The container has no network, runs as `pwuser` with Chromium sandboxing, seccomp, a read-only filesystem, no new privileges, and memory/CPU/process limits. Browser routing fulfills only the supplied top-level documents and aborts every other request. JavaScript is disabled.
4. The worker returns bounded title, description, headings, visible text, links, contact-form count, viewport, and blocked-request count. Laravel stores these with retrieval times in `browser_inspections` and `browser_page_observations`.
5. Poll `GET /api/v1/browser-inspections/{id}` for `queued`, `running`, `complete`, or `failed`. `GET /api/v1/businesses/{id}/browser-inspections` lists history.

The observation is not evidence of a live advertisement or verified contact channel. Pages requiring client-side JavaScript may yield incomplete observations; the worker does not invent missing content. The worker cannot follow links or fetch resources. It does not receive provider keys or database credentials.

## Local setup

Prerequisites: Docker daemon, Laravel dependencies, database and Redis from the backend setup.

```powershell
cd G:\Leadova\browser-worker
docker build -t leadova-browser-worker:phase4 .
```

Set these **backend** environment values to the built image and an absolute host path to the included seccomp profile:

```dotenv
BROWSER_WORKER_IMAGE=leadova-browser-worker:phase4
BROWSER_SECCOMP_PROFILE=G:/Leadova/browser-worker/seccomp_profile.json
```

Start a separate queue worker in `backend/`:

```powershell
php artisan migrate
php artisan queue:work redis --queue=browser --tries=2 --timeout=90
```

The PHP worker needs permission to call Docker. Use a dedicated host or Docker daemon access policy: access to the Docker socket is privileged. The browser container itself never mounts the socket. The included seccomp profile is the Playwright project profile; pin and review it when updating the image. The image and npm package are both pinned to Playwright 1.66.1. Do not remove `--network none` to make a site work.

## Verification and limits

`npm test` in `browser-worker/` tests the input boundary; `npm run test:isolation` probes the container with Laravel's Docker flags. Backend tests cover page selection, mixed public/private DNS answers, and redirect rejection. A local container probe verified non-root execution, no inherited host secret, read-only application files, blocked outbound network, blocked metadata/local/external resources and iframes, disabled page JavaScript, and a bounded resource-request flood. Validate the same controls in the deployment environment before enabling inspection broadly; Docker security behavior is host dependent. The readiness endpoint keeps `browser_isolation` false until that review and AI pipeline integration are complete.

The current API request is manual, authenticated, and rate limited. The business detail page offers an inspection control. Browser results are stored as observations. A website audit can cite recent contact-page and contact-form observations with their original source URL and retrieval time; these observations are not automatically promoted to canonical contact fields. The source retention task removes old browser inspections according to workspace retention.
