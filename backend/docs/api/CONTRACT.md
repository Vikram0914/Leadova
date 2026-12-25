# Leadova API contract

`openapi.yaml` is the machine-readable inventory of the **implemented** HTTP surface: 81 Laravel `/api/v1` operations plus the browser CSRF cookie endpoint. Run `python scripts/check_api_contract.py` from `backend/` to compare it with Laravel's route table. From `frontend/`, run `npm run generate:api-types` and `npm run typecheck` after changing the contract.

## Shared rules

- Authentication uses the Laravel first-party session cookie. First call `GET /sanctum/csrf-cookie` on the Laravel origin (outside `/api/v1`), then send credentials and the `X-XSRF-TOKEN` header on mutations. Admin accounts are created by an existing Admin or the secure `leadova:bootstrap-admin` CLI command. There is no registration route.
- Record IDs are decimal strings. The server derives `workspace_id` from the session and returns 401 or 403 for unauthorized access.
- Lists use `{ "data": [], "meta": { "page": 1, "per_page": 20, "total": 0, "last_page": 1 } }`, with a maximum `per_page` of 100. Object responses use `{ "data": {...} }`. Queue starts return 202. Creation normally returns 201.
- Validation errors use `error.code`, `error.message`, and `error.fields`; `request_id` is optional and is not currently emitted by every handler. The frontend must handle 401, 403, 404, 409, 422, 429, and 503. The OpenAPI schemas describe primary fields; less-used responses still have generic object payloads and need field-level refinement before external client release.
- Timestamps should be interpreted as UTC and localized with the workspace timezone. Some older endpoints still emit database datetime strings rather than normalized ISO 8601; normalize these in a follow-up contract hardening pass.
- `Idempotency-Key` for manual discovery is planned, **not yet implemented**. Scheduled run deduplication uses the stored search and due window. Do not assume POST replay is safe.
- Empty collections return an empty `data` array, never fictional businesses or usage. Provider keys, passwords, and reset tokens are absent from read responses.

## Exact route families

| Family | Implemented paths and behavior |
| --- | --- |
| Auth | `POST /auth/login`, `POST /auth/logout`, `GET /auth/me`, `POST /auth/forgot-password`, `POST /auth/reset-password`; CSRF cookie at `GET /sanctum/csrf-cookie` on the Laravel origin |
| Users and workspace | Admin: `GET,POST /users`, `GET,PATCH /users/{id}`, `PATCH /users/{id}/status`, `GET /users/{id}/activity`, `GET /users/{id}/assignments`, `GET,PATCH /workspace`. Password changes are fields on `PATCH /users/{id}`; there is no separate password path. Notification preferences are `GET,PATCH /notification-preferences`. |
| Businesses | `GET,POST /businesses`, `GET,PATCH /businesses/{id}`, `POST /businesses/{id}/contacts`, `PATCH /businesses/{id}/contacts/{contactId}`. Business detail embeds contacts, sources, and opportunities. `GET,POST /activities` and `GET /audits` accept `business_id` filters. Owner assignment is a field on `PATCH /businesses/{id}`. Admin imports and merge review use `/business-imports` and `/merge-reviews`. |
| Discovery | `GET /discovery/providers`, Admin `PATCH /discovery/providers/geoapify`; `POST /discovery/searches` starts a manual run; `GET /discovery/runs`, `GET /discovery/runs/{id}`, `GET /discovery/runs/{id}/results`. Scheduled searches use `GET,POST /discovery/schedules`, `GET,PATCH /discovery/schedules/{id}`, and `PATCH /discovery/schedules/{id}/enabled`. There is no general search-list endpoint; run history and schedule list are the read surfaces. |
| Opportunities and CRM | `GET,POST /opportunities`, `GET,PATCH /opportunities/{id}`. Status and owner are fields on PATCH; detail embeds findings and score history. `POST /opportunities/{id}/rescore`, `PATCH /opportunities/{id}/review`. The dashboard `pipeline` aggregate and filtered opportunities list supply CRM; there is no `/crm/pipeline` endpoint. |
| Intelligence | `GET /audits`, `GET /audits/{id}`, `GET /reports`, `GET /reports/{id}`, `POST /businesses/{businessId}/audits`, `POST /audits/{id}/rerun`, `PATCH /findings/{id}/review`. Admin scoring rules use `GET,POST /score-rules`. Reports alias the audits read endpoints. |
| Follow-ups | `GET,POST /follow-ups`, `GET,PATCH /follow-ups/{id}`, `POST /follow-ups/{id}/complete`, `POST /follow-ups/{id}/reopen`. Rescheduling is `PATCH /follow-ups/{id}` with `due_at`. The list accepts `view=calendar` and date bounds; records are returned as a paginated list for the frontend to place on a calendar. |
| Outreach and notifications | `GET,POST /outreach-drafts`, `GET,PATCH /outreach-drafts/{id}`, `PATCH /outreach-drafts/{id}/approval`; `GET /notifications`, `PATCH /notifications/{id}/read`. Draft approval checks suppression. Admin suppression routes are `GET,POST /suppression-records`. No sending endpoint exists. |
| Automation, integrations, usage | Admin: `GET,POST /automation/rules`, `GET,PATCH /automation/rules/{id}`, `PATCH /automation/rules/{id}/enabled`, `GET /automation/executions`, `POST /automation/executions/{id}/retry`, `GET /integrations/geoapify/status`, `PATCH /discovery/providers/geoapify`, `GET /usage`, `GET /usage/requests`. Integration secrets remain server-side. |
| Dashboard and audit history | `GET /dashboard`; Admin `GET /admin/audit-logs` with pagination and filters. The audit-log path is under `/admin`, not `/audit-logs`. |

## Remaining contract hardening

Field-level schemas for some administrative and nested responses are still generic. Normalize all legacy timestamps and error envelopes, add request IDs, and introduce idempotent manual discovery before declaring the contract stable for third-party clients. Keep the OpenAPI route set equal to Laravel's route table as these changes land.
