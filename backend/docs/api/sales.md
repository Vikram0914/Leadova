# Sales API (v1)

All paths below are under `/api/v1`, require a Sanctum session cookie, and are scoped to the signed-in user's workspace. Dates are returned as ISO 8601 UTC strings. IDs are strings. List responses use `{ data: [...], meta: { page, per_page, total, last_page } }` and accept `page` and `per_page` (1–100). Mutations accept JSON and return `{ data: ... }`. Validation errors use `error.code = VALIDATION_ERROR` and `error.fields`.

| Resource | Endpoints | Query/filter fields |
| --- | --- | --- |
| Businesses | `GET/POST /businesses`, `GET/PATCH /businesses/{id}` | `search`, `industry`, `city`, `owner_id`, `sort`, `direction` |
| Contacts | `POST /businesses/{id}/contacts`, `PATCH /businesses/{id}/contacts/{contactId}` | — |
| Imported businesses | `POST /business-imports`, `GET /merge-reviews`, `PATCH /merge-reviews/{id}` | Admin only |
| Opportunities | `GET/POST /opportunities`, `GET/PATCH /opportunities/{id}` | `search`, `status`, `service`, `owner_id`, `business_id`, `sort`, `direction` |
| Follow-ups | `GET/POST /follow-ups`, `GET/PATCH /follow-ups/{id}`, `POST /follow-ups/{id}/complete`, `POST /follow-ups/{id}/reopen` | `status`, `owner_id`, `business_id`, `from`, `to`, `view` |
| Activity | `GET/POST /activities` | `business_id`, `opportunity_id`, `user_id`, `kind` |
| Outreach drafts | `GET/POST /outreach-drafts`, `GET/PATCH /outreach-drafts/{id}`, `PATCH /outreach-drafts/{id}/approval` | `opportunity_id`, `approval_status` |
| Suppression | `GET/POST /suppression-records` | Admin only |
| Audits and reports | `GET /audits`, `GET /reports`, `GET /audits/{id}`, `GET /reports/{id}` | `business_id`, `service`, `status` |

Create a business with `name`, `industry`, `area`, and `city`. Owner, website, location details, and website condition are optional. Create an opportunity with `business_id` and one of `website`, `seo`, `business-profile`, `google-ads`, or `meta-ads`; a business can have one opportunity per service. A new opportunity's `score` and `confidence` are `null` until the evidence-based scoring phase runs. Update its `status` to one of `new`, `qualified`, `contacted`, `interested`, `negotiation`, `converted`, or `lost`, and/or set `owner_id` to an active user.

Create a follow-up with `business_id`, active `owner_id`, `title`, and ISO `due_at`; optionally include `opportunity_id` and `notes`. Update `due_at` to reschedule it. `GET /follow-ups` derives `open`, `overdue`, or `completed` from the stored due and completion times. `from`/`to` serve calendar windows.

Create an activity with `business_id`, `kind` (`note`, `call`, or `email`), `summary`, and optional `opportunity_id`. Activity has no update or delete endpoint. Business and opportunity assignment, CRM stage changes, follow-up changes, and draft changes append activity in the same database transaction.

Create a draft with `opportunity_id`, `channel` (`email` or `whatsapp`), and `body`; optional `subject` and `language`. `PATCH /outreach-drafts/{id}/approval` accepts `pending`, `approved`, or `rejected`. Only Admin can approve. Approval checks suppression records. Editing resets approval to `draft`. No endpoint sends outreach.

Imported businesses require provider identity, external ID, retrieved time, name, industry, area, and city. An exact provider/external ID returns the existing business. A possible name/location match creates a pending review instead of silently merging. Admin review can mark it separate or merge source, contact, alias, and field provenance into the existing business. The import endpoint is admin-only pending the provider integration phase; callers must supply genuine source information.

All write APIs persist in MySQL. The current prototype business, CRM, follow-up, and outreach pages still read mock stores; their frontend cutover belongs to Phase 6 of `BACKEND_ROADMAP.md`.
