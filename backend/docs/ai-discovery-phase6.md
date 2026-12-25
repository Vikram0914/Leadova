# Phase 6: evidence-bound advisory interpretation

This phase adds optional Gemini interpretation for a persisted service opportunity. Laravel still calculates the numeric opportunity score and lead eligibility through its existing rule version and qualification checks. AI output cannot update either value.

## Request and result

`POST /api/v1/opportunities/{id}/interpretations` queues one job. Poll `GET /api/v1/ai-interpretations/{id}` or list recent jobs with `GET /api/v1/opportunities/{id}/interpretations`. All routes require an authenticated user in the opportunity's workspace.

The job selects at most 12 current, sourced, non-rejected evidence records associated with the opportunity. Gemini returns only one to three evidence IDs and one action from `review_website`, `verify_contact`, `prepare_outreach`, or `request_more_evidence`. Laravel rejects unknown, duplicate, stale, unrelated, or unverified references. It builds the displayed explanation from the stored finding title and evidence summary. Model prose is never used as a claim. The record retains the model, token counts, evidence IDs, action, and deterministic score snapshot.

Only one queued/running interpretation per opportunity is allowed. A workspace row lock enforces the daily request count at creation time. An Admin can configure the encrypted API key, model, daily limit, and estimated token prices in Settings → Google Gemini. Backend `GEMINI_*` and AI price environment values remain defaults when no workspace override exists. The default daily limit is zero, so no paid interpretation runs until an operator sets a cap. The queued job snapshots its model and estimated prices; it reads the current server-held key when it runs. Start a dedicated worker: `php artisan queue:work redis --queue=ai-interpretation --tries=1 --timeout=45`. Jobs are not retried automatically after a provider call, avoiding duplicate billable attempts.

This is a manual advisory endpoint. It does not send outreach, qualify a lead, change an opportunity stage, or start automated AI discovery. Model cost pricing and per-business/per-run budgets are still needed before the broader automation gate can open. No live Gemini request was made during automated tests; tests use a fake provider response.
