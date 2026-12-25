# AI discovery architecture — Phase 2

Status: architecture baseline. Candidate staging, the bounded offline browser worker, grounded audit checks, manual evidence-bound interpretation, and frontend review controls have been implemented. Local Phase 8 checks passed, with deployment and live-provider gates still open. Automated AI discovery remains disabled. See `ai-discovery-phase3.md` through `ai-discovery-phase8.md`. Reviewed 2026-12-20.

## Decision and source boundary

Leadova keeps Laravel as the owner of jobs, validation, authentication, canonical business records, evidence, scoring, budgets, and audit logs. Next.js remains the UI. A small Node.js Playwright worker is a bounded execution component invoked by Laravel queue jobs, not a second CRM or a public API. Gemini generates focused queries and summarizes *stored, independently sourced* evidence. It does not create authoritative facts or numeric scores.

Gemini Search grounding is **excluded from candidate ingestion**. Its [current additional terms](https://aistudio.google.com/docs/terms#grounding-with-google-search) prohibit collecting grounded links to build an index or identify pages for crawling. Grounding may be evaluated later for a separate end-user answer display that follows those terms, but its links must not enter discovery runs. Do not use Gemini Maps grounding to populate durable businesses either. The live candidate provider remains Geoapify Places; Overture is an operator-controlled licensed file import. A second live search adapter requires a written storage/retention/attribution review first. No Google Search, Google Maps, Meta Ad Library, or registry scraping is authorized by this plan.

The [Gemini structured output documentation](https://ai.google.dev/gemini-api/docs/structured-output) supports schema-constrained JSON; application validation is still required. [Computer Use documentation](https://ai.google.dev/gemini-api/docs/computer-use) says the application executes returned browser actions itself. [Playwright documentation](https://playwright.dev/docs/network) notes that routing does not cover service-worker-handled requests unless service workers are blocked. Exact SDK and model versions must be pinned and checked again when Phase 3/4 code is written; no model ID is hardcoded in this plan.

## Existing integration points

| Responsibility | Existing file or table | Planned extension |
| --- | --- | --- |
| API | `app/Http/Controllers/DiscoveryController.php`, `routes/api.php` | Add AI configuration, start, progress, cancel, and result review endpoints under `/api/v1/discovery` |
| Queue | `app/Jobs/RunDiscovery.php`, `RunAudit.php`, `routes/console.php` | Add AI orchestration jobs and bounded browser jobs on dedicated queues; preserve standard discovery and audit paths |
| Provider and budget | `Services/Discovery/DiscoveryManager.php`, `GeoapifyProvider.php`, `integration_accounts`, `provider_limits`, `provider_request_logs`, `usage_records` | Provider interface, Gemini adapter, per-run reservations, actual token and browser usage |
| Canonical identity | `businesses`, `business_aliases`, `business_merge_reviews`, `business_sources`, `business_field_observations`, `contacts` | Candidate staging and source review before canonical ingestion; never create one business per service |
| Intelligence | `AuditEngine.php`, `AuditAnalyzer.php`, `SafeWebsiteFetcher.php`, `PageSpeedProvider.php`, `findings`, `evidence`, `opportunities`, `opportunity_findings` | Feed browser observations into existing audits/evidence, then run existing deterministic scorer |
| Qualification | `LeadQualification.php`, `Contactability.php`, `lead_reviews` | Continue current verified-channel and staff approval gate |
| Frontend | `frontend/src/components/live/discovery.tsx`, `frontend/src/lib/api.ts`, `frontend/src/lib/navigation.ts` | Add AI mode and monitoring within current discovery module; use existing API/error/state helpers |
| Auth | `auth:sanctum`, `active.session`, `can:admin`, Admin/Staff roles | Staff can run and review within workspace; admin alone configures integrations, caps, and worker limits |

The applied MySQL schema is defined by Laravel migrations. Root `db.sql` is a reference catalog and must not become a second schema source. The local database is empty, so no live provider coverage or model quality has been demonstrated.

## Pipeline

1. **Validate and reserve.** Authenticated user submits location, category, services, conditions, selected approved provider, result/page/time limits, and a budget ceiling. Laravel rejects unconfigured providers or insufficient caps before queuing.
2. **Plan queries.** Gemini receives only the discovery objective and allowed geography/categories. It returns a bounded JSON array. Laravel validates length, geography, category relevance, duplicates, and prohibited search instructions; a deterministic template is the fallback if Gemini is unavailable.
3. **Search.** The selected permitted provider returns candidates and source terms. Geoapify continues through the existing adapter. Query, provider, source ID/URL, retrieval time, and usage are recorded. A search snippet alone is never treated as a verified business fact.
4. **Stage and deduplicate.** Normalize identities, website domains, and locations. Exact external ID matches reuse existing records; uncertain matches enter `business_merge_reviews`. Candidate URLs are not trusted until business-site identity checks succeed. Do not create a parallel business table or CRM.
5. **Inspect.** If an eligible business has a public website, enqueue a bounded browser check. Prefer the existing safe HTML fetch and DOM extraction. Use Playwright only for pages requiring rendering or navigation. Check robots and provider rules, then inspect home/about/services/contact with page, byte, request, and wall-clock limits.
6. **Analyze.** Programmatic analyzers produce website/SEO findings. PageSpeed runs only when configured. Advertising and business-profile signals stay `unable-to-verify` without licensed sources. Gemini may explain *stored finding IDs*; unsupported assertions are rejected.
7. **Score and review.** Existing `OpportunityScorer` calculates scores from versioned rules and evidence. Existing `LeadQualification` and contactability checks gate qualification; staff review before sales use. Businesses and opportunities remain canonical and available to the existing CRM.
8. **Report.** Persist stage progress, per-candidate results, errors, job attempts, token/request cost, partial success, and final counts. Notifications reference the run. A failure for one site does not erase successful candidates.

## Proposed schema migration

Additive Laravel migrations only. Before coding, reconcile exact column names, indexes, and foreign keys with the existing MySQL migration chain.

| New table or column | Purpose and key constraints |
| --- | --- |
| `discovery_searches` additions | `mode` (`standard`/`ai`), JSON service/condition selection, page/request/time caps, per-run budget cap, selected weekdays, run limit. Keep current `search_type` manual/scheduled and current records valid. |
| `discovery_runs` additions | `phase`, `current_query_id`, website queued/running/completed/failed counts, duplicate count, cancellation request and reason, actual/estimated spend. Status must distinguish cancelled and partial; old statuses retain meaning. |
| `discovery_queries` | Workspace/run FK, bounded query text, ordinal, generator/model version, state, provider, error and timestamps; unique `(run_id, ordinal)` and stable ordering. |
| `discovery_candidates` | Workspace/run/source FKs, provider external ID, normalized identity and proposed website, verification state, canonical business ID nullable, duplicate-review ID nullable, failure reason. Unique provider external ID per run; no independent CRM identity. |
| `browser_inspections` | Workspace/run/candidate/business FKs, status, page/request/byte counts, start/end/expiry, reason code, execution version. One inspection per candidate per attempt; idempotency key. |
| `browser_page_observations` | Inspection FK, page URL, final URL, role (home/about/services/contact), title, metadata summary, DOM observation JSON, fetched timestamp and content hash. Store minimal extracted evidence, not unrestricted page archives. |
| `ai_usage_events` | Workspace/run/candidate FK, provider/model/task, request ID, input/output tokens, status/latency, configured price-version reference, estimated cost, created time. No raw prompts or secrets in ordinary logs. |
| `ai_interpretations` | Run/candidate/business FK, schema version, referenced finding/evidence IDs, validated explanation, status, model, timestamp. Reject orphan evidence references. |

Reuse `sources`, `evidence`, `audits`, `job_attempts`, `provider_request_logs`, `opportunity_score_history`, `lead_reviews`, and `audit_logs`. Add indexes beginning with `workspace_id` on all new workspace-scoped tables and bounded retention for candidate/page/AI material. Migration rollback must leave existing canonical records untouched.

## API contract draft

All paths are relative to `/api/v1`; follow the existing `{data, meta}` and normalized `{error: {code, message, fields?}}` conventions. Exact request/response JSON schemas will be added to `docs/api/openapi.yaml` before client implementation.

| Method and path | Contract | Access |
| --- | --- | --- |
| `GET /discovery/ai/capabilities` | Configured provider/model availability, terms approval flags, editable limits, and unavailable reasons; no secrets | Admin/Staff |
| `POST /discovery/ai/runs` | Search configuration plus idempotency key; returns `202` with run ID and queued state | Admin/Staff |
| `GET /discovery/ai/runs/{id}` | Stage, query, progress counters, error totals, usage/cost, cancellation state, timestamps | Admin/Staff, workspace scoped |
| `GET /discovery/ai/runs/{id}/queries` | Paginated query states and permitted provider names | Admin/Staff, workspace scoped |
| `GET /discovery/ai/runs/{id}/candidates` | Paginated candidate identity, source, duplicate/website status and linked business ID | Admin/Staff, workspace scoped |
| `POST /discovery/ai/runs/{id}/cancel` | Idempotent cancellation request; workers stop at safe stage boundaries | Admin/Staff, workspace scoped |
| `POST /discovery/ai/candidates/{id}/review` | Staff approve/reject candidate site identity or send duplicate to review; no direct CRM bypass | Admin/Staff, workspace scoped |
| `GET/PATCH /integrations/gemini` | Status/model and write-only key configuration; never return key | Admin only |
| `GET/PATCH /discovery/ai/settings` | Worker limits, per-run/day/month budget caps, optional Computer Use switch | Admin only |

Existing `/discovery/searches`, schedules, runs, results, business, audit, opportunity and lead-review endpoints stay functional. Automated AI schedules must be explicitly created/enabled and share the same reservation, status, and cancellation semantics.

## Worker and network boundary

Laravel dispatches a signed, short-lived inspection request to a private Node worker over a local authenticated channel or queue. The worker returns structured observations to Laravel; it has no direct database or provider-secret access. Each task gets a fresh browser context, blocked service workers and downloads, no persistent cookies, no form submission, and a hard process timeout. Allow only HTTP/HTTPS on standard ports. Validate the initial host, every redirect, every request destination, and resolved IP against localhost, private, link-local, and metadata ranges. Enforce this both in request interception and at container/network egress; Playwright routing alone is insufficient because DNS rebinding and browser behavior can bypass an application-only check. Permit only same-site navigation after the initial approved business URL. Limit pages, requests, response bytes, screenshots, and CPU/memory. Treat page text and model action suggestions as untrusted input.

Computer Use is optional for a small subset of sites where DOM extraction fails. Its action interpreter allowlists read-only navigation/scroll actions, rejects clicks that submit, log in, download, purchase, or send, and counts every model turn against the run budget. Disable the capability by default until its selected model, account access, API contract, and isolation tests are verified.

## Implementation gates

1. Choose a second live provider only after documenting field storage, attribution, retention, quotas, and permitted search use. Geoapify remains the only configured live candidate source until then.
2. Confirm Gemini project/model availability with the operator's credentials; choose configurable, currently supported models for query generation and optional Computer Use. Record an explicit pricing version rather than hardcoding assumed prices.
3. Add migration and OpenAPI schemas, then generate frontend types and test workspace scoping and rollback.
4. Implement AI query generation and candidate staging before Playwright. Verify duplicate handling and partial provider failures against existing CRM data.
5. Deploy the browser worker only with verified egress isolation and adversarial URL/redirect tests. Keep it disabled if that isolation is unavailable.
6. Connect existing audit/scoring/qualification code, then add UI monitoring, cancellation, and usage. Test with mocked external responses; no real API credits in automated tests.
7. Run existing backend/frontend suites, contract check, clean MySQL migration, and an end-to-end pilot with real credentials before enabling automatic schedules.
