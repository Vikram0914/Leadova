# Discovery API (v1)

All routes require the first-party authenticated session. IDs are strings, timestamps are ISO 8601 UTC, and list responses include `meta.page`, `per_page`, `total`, and `last_page`.

| Route | Purpose |
| --- | --- |
| `GET /api/v1/discovery/providers` | Geoapify setup, availability, caps, attribution |
| `PATCH /api/v1/discovery/providers/geoapify` | Admin: enable or pause; set monthly request and credit caps |
| `POST /api/v1/discovery/searches` | Validate and queue a manual search; returns HTTP 202 with run ID |
| `GET /api/v1/discovery/runs` | Paginated history, filterable by search and status |
| `GET /api/v1/discovery/runs/{id}` | Poll real run status, progress, errors, and counts |
| `GET /api/v1/discovery/runs/{id}/results` | Paginated canonical business results |
| `GET/POST /api/v1/discovery/schedules` | List and create scheduled searches |
| `GET/PATCH /api/v1/discovery/schedules/{id}` | Show or edit a scheduled search |
| `PATCH /api/v1/discovery/schedules/{id}/enabled` | Pause or resume a schedule |

Search input: `name`, `country=India`, a valid Indian `state` and `city`, optional `area` and six-digit `pin`, a supported `category`, optional `keywords`, `service` (`any`, `website`, `seo`, `business-profile`, `google-ads`, `meta-ads`), `provider_key=geoapify`, and `result_limit` (1–200). Scheduled input also requires `frequency` (`daily`, `weekly`, `monthly`) and accepts `next_run_at` and `enabled`. Repeat searches with the same location, category, keyword, and provider advance Geoapify's result offset, even when they were started as separate manual searches. Already imported place IDs are filtered. The configured daily request, monthly credit, per-run spend, and workspace budget limits still apply.

The server returns `PROVIDER_UNAVAILABLE` for manual searches without an enabled integration and API key. Queued scheduled runs record `failed` with a specific error code if the provider is unavailable or budgets are exhausted. No mock fallback is used. The provider requires a server-side key and real provider responses; see [discovery-provider.md](../discovery-provider.md).
