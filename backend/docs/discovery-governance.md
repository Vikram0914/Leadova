# Discovery governance gates

Status: partial implementation, 2026-12-20. **Automated AI discovery is disabled.** `GET /api/v1/discovery/ai/readiness` reports four closed gates; `POST /api/v1/discovery/ai/runs` always returns HTTP 409. Do not represent the safeguards below as production complete.

## Implemented now

- `DiscoveryGovernance::assertStorable` rejects unreviewed provider/field pairs and missing source URL or license reference. Geoapify, Overture, business-website contact scans, and operator-licensed imports now require a matching, current **provider-specific** approval. Geoapify searches fail before provider requests when its approval is absent; individual fields are checked again during ingestion.
- Admins record a source approval at `POST /api/v1/discovery/storage-approvals` or Settings → Source storage review with provider key, source host, exact license reference, terms URL, allowed fields, retention days, review note, and approval expiry. Approval is audit logged. This is an operator attestation, not an automatic legal determination.
- Imported sources, observations, and contacts carry retrieval and expiry dates. Manual business changes create source-free correction observations; manual contact corrections detach the old source and clear verification. The daily `leadova:expire-sources` command removes expired provider fields and contacts, redacts stale evidence and drafts, recalculates scores, and preserves opportunities and activity history. When no independent identity remains, the business becomes an expired placeholder for its CRM history.
- `DiscoveryGovernance::assertEvidence` rejects missing, duplicate, stale, uncertain, unrelated, or unsourced evidence references. Manual Gemini interpretation selects only current evidence IDs and a controlled next action; Laravel assembles the explanation from stored evidence. Human review and deterministic scoring remain authoritative.
- Geoapify reserves requests and credits against daily/monthly caps, per-run limits, and the workspace budget. Manual AI interpretation and browser inspection reserve tokens/pages under the same workspace budget lock. Estimates use configured INR prices; failed work with uncertain provider charges retains its reservation. Completed-month provider invoices can be recorded by an admin with currency, conversion rate, reference, and source note. Actual spend stays unavailable until every used provider has an invoice for that month.
- Existing safe website fetcher blocks private/link-local addresses and unsafe redirects. Website contact checks also respect robots and host cooldown. A separate offline Playwright container now renders supplied pages with no network, seccomp, resource limits, and blocked requests. Its local adversarial smoke passed; deployment isolation approval remains open.

## Mandatory production checklist

### Search provider compliance

- [ ] Document and approve storage/reuse terms for every live discovery source and every retained field. The provider-specific approval mechanism is implemented; an authorized operator must still review and record the terms for the actual account and every source host before live use.
- [x] Enforce field-level provenance and expiry through Geoapify, Overture, operator-licensed import, website contact scan, manual business updates, and contact corrections.
- [x] Implement and test retention, correction, and deletion of expired provider-derived canonical data, contacts, evidence, and source records without losing unrelated sales history.

### Browser security

- [ ] Deploy an isolated Playwright container with no database or secret credentials and enforced network egress restrictions. The local Docker image, Laravel runner, and browser queue worker are configured and running; production deployment and daemon access review remain open.
- [ ] Prove with adversarial tests that localhost, private, link-local, metadata, DNS-rebinding, and redirect targets cannot be reached. Local container probes blocked these destinations; mixed DNS answers and 3xx responses are rejected in backend tests. Repeat DNS-rebinding and egress probes on the production host.
- [x] Enforce navigation, download, page, byte, CPU, memory, and wall-clock limits; reject submit/send/purchase/login actions. Only supplied main-frame pages render, JavaScript and downloads are disabled, no user actions execute, and request, input, output, page, process, memory, CPU, and time limits are enforced. Recheck deployment settings before production use.

### AI evidence integrity

- [x] Manual AI interpretations contain only cited evidence IDs and a controlled next action. Each persisted citation includes source URL/provider, observation time/state, and confidence. The model cannot create factual findings through this path.
- [x] Run `assertEvidence` for the requested opportunity before persistence and on detail reads. Reject extra structured output keys and invalidate interpretations when cited evidence is rejected or expires.
- [x] Human finding rejection invalidates citing interpretations. Human review and deterministic score history remain authoritative; interpretations store a score snapshot but never calculate or change the score.

These checks cover the manual interpretation path. Automated AI discovery remains disabled and requires its own integrated validation and adversarial review before this release gate can open.

### Cost management

- [x] Manual browser inspections and AI interpretations reserve per-business pages/tokens and cap AI attempts. Geoapify discovery checks per-run business/spend ceilings. Reservations use a workspace row lock and a unique subject key. Automated AI run orchestration is still disabled.
- [ ] Daily/monthly provider and AI caps and retry-idempotent reservations are implemented. Local smoke checks cap rejection, retry, unstarted cancellation, and conservative timeout reservation. Parallel worker contention, real provider timeouts, and cancellation of already-running work still need deployment-level tests.
- [x] Admins can record completed-month Geoapify/Gemini invoices through `POST /api/v1/usage/invoices`; duplicate references are rejected and changes are audit logged. Usage shows actual spend and actual cost per qualified opportunity only when all used providers have invoices for that month; otherwise both remain null with an explicit reason. Invoice provenance and INR conversion are operator supplied, not automatically verified.

Configure Gemini's key, model, daily limit, and AI price per 1,000 input/output tokens in Admin Settings; backend environment values remain defaults. Other resource caps remain in backend environment settings. Prices and the workspace budget are treated as INR. Zero AI prices block new interpretations until pricing is reviewed. Use `GET /api/v1/usage?month=YYYY-MM` to review a completed billing month.

The 12 items are release gates for **AI-powered** discovery. Existing Geoapify/manual workflows retain their current scope. A 50–100 business pilot with documented provenance, zero unsafe browser egress, zero unsupported verified claims, and no budget overruns is required before any scale-up.

## Failure policy

| Failure | Action |
| --- | --- |
| Unknown provider rights, field, source URL, or expired approval | `PROVIDER_NOT_APPROVED` or `STORAGE_APPROVAL_REQUIRED` fails the run before a provider request. Per-result policy rejection records `SOURCE_POLICY_REJECTED` on the run, removes any staged candidate, and keeps it out of the canonical directory. Other permitted results may still be imported, producing a partial run. |
| Browser isolation unavailable or unsafe target detected | A request returns `BROWSER_UNAVAILABLE` if isolation is not configured. A queued job rechecks availability; unsafe URL, DNS, or redirect targets fail with a specific website error before Playwright runs. Secondary pages may be skipped with a partial inspection while safe pages remain visible. |
| AI output fails schema or evidence validation | `INVALID_AI_OUTPUT` or `EVIDENCE_INVALID` fails the interpretation and clears advisory text and references. Stored observations and deterministic opportunity scores remain unchanged. |
| Cost cannot be reserved inside configured caps | Geoapify never calls the provider, and its run becomes `budget_blocked` with the precise cap error. Manual AI and browser requests return HTTP 409 before dispatch. No fabricated results or usage are recorded. |

## Local verification

Run `php artisan test`, `php artisan tinker --execute="require base_path('scripts/governance_smoke.php');"`, `php artisan tinker --execute="require base_path('scripts/failure_policy_smoke.php');"`, `php artisan tinker --execute="require base_path('scripts/ai_evidence_integrity_smoke.php');"`, and `php artisan tinker --execute="require base_path('scripts/cost_management_smoke.php');"`. The smoke scripts roll back their temporary records. `python scripts/check_api_contract.py` checks that governance endpoints remain in OpenAPI.
