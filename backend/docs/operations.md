# Operations, budgets and governance

All routes below use `/api/v1`, session authentication, and the current workspace. Automation, usage, integration status and administrative audit routes require Admin. Notifications and dashboard are available to authenticated Admin and Staff users.

## Automation

`GET/POST /automation/rules`, `GET/PATCH /automation/rules/{id}`, and `PATCH /automation/rules/{id}/enabled` persist rules. Supported triggers are `opportunity_assigned`, `follow_up_overdue`, `discovery_run_complete`, and `discovery_run_failed`. The sole supported action is `notify_admins`. An optional `configuration.service` limits opportunity events to a service. Each trigger and event key creates at most one execution per rule. `GET /automation/executions` provides paginated history; `POST /automation/executions/{id}/retry` retries a failed execution after its rule is enabled. A queue worker must be running. The scheduler checks overdue follow-ups every five minutes; direct due reminders are deduplicated by follow-up and due date.

## Notifications

Assignment, overdue follow-up, and discovery outcome notifications are persisted. `GET /notifications` and `PATCH /notifications/{id}/read` expose each user's records. Notification preferences are applied before inserts. Automation-generated admin notifications use a separate event key, so job retries do not duplicate them. Notification delivery is in-app only.

## Usage and budgets

Before a Geoapify discovery job makes network calls, the worker atomically reserves its maximum estimated credits under the integration row lock. A missing API key, disabled integration, unset unit cost, missing provider request/credit caps, or zero workspace budget stops the run with an explicit status. The configured cost per credit is an **operator estimate**, not a provider invoice. Geoapify does not return an actual currency charge per response, so `actual_spend` is `null`. The request ledger records reserved credits, HTTP status, latency, provider request ID when returned, estimated unit cost and associated discovery run. Successful responses replace the places reservation with credits based on returned results. Failed calls can retain reserved estimates for conservative budget enforcement until reconciled. `GET /usage` gives the monthly summary; `GET /usage/requests` gives the paginated ledger. Reporting and budget enforcement use the workspace timezone for the monthly window.

The integration status route reports configured/enabled state and the last request status. It never returns the API key. Set the key in server environment configuration. A configured key is verified by the next live discovery request; a status page alone does not prove network access.

## Dashboard

`GET /dashboard` derives counts and charts from workspace records. Discovery trend covers the current local day and preceding six local days, in the workspace timezone, with an exclusive UTC upper bound. Business, opportunity, and open follow-up KPIs are current snapshots. Overdue means an incomplete follow-up with a due instant before now. Discovery results sum persisted run result counts. No demo records are generated for this endpoint.

## Audit and data governance

Administrative configuration changes write audit rows in the same transaction as the change. `GET /admin/audit-logs` paginates the append-only API history. There is no update or delete API for audit rows. Database administrators still have direct database access, so protect database credentials and maintain offsite backups.

Back up MySQL consistently and test restore to a separate environment before release. Retain Redis queue state only as operational data; MySQL is the durable record. A correction should create a new observation or update the canonical field through the authorized API, preserving source and activity history. Review uncertain business merges before applying them. Delete or anonymize personal data only through a documented, authorized retention request after checking legal and provider obligations; do not silently remove audit events. Add a scheduled retention implementation and restoration drill before production deployment. Suppression records block outreach draft approval and must be checked before any future send capability is added.
