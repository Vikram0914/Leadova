# Phase 3 — search and candidate discovery

Implemented 2026-12-20, with automated AI runs still disabled by governance gates.

## Available now

- `SearchProviderRegistry` and `DiscoverySearchProvider` isolate the approved live provider. Geoapify continues to execute the existing structured category/location search. Unknown providers fail closed. Overture remains an operator-controlled file import, not a live search adapter.
- `SearchQueryPlanner` bounds location-specific query suggestions, removes case-insensitive duplicates, and rejects URL and search-operator instructions. `GET /api/v1/discovery/ai/query-preview?category=Dentist&area=Anna%20Nagar&city=Chennai` returns deterministic suggestions **without executing them**. Geoapify does not accept these free-text queries; its existing adapter uses structured filters.
- `GeminiQueryGenerator` supports configured model and server-only API key, schema-constrained JSON, response validation, and token-count extraction. It has no public or scheduled call path yet because per-run/day AI spend reservations are unfinished. A missing key/model leaves it unavailable. No model identifier is hardcoded.
- `discovery_candidates` stages permitted Geoapify identities with source URL, retrieval and retention timestamps, status, and canonical business link. `RunDiscovery` stages each item, then uses existing `DiscoveryManager::ingest`, alias matching, and merge review. `GET /api/v1/discovery/runs/{id}/candidates` exposes the paginated stage history. No second business or CRM model was created.
- Source storage checks reject a candidate with no exact OSM source URL rather than persisting an unattributed business. These failures contribute to the run's partial status.

## Still required before AI runs

The readiness endpoint remains closed. Gemini query generation must be called only after atomic per-run/daily/monthly token and cost reservations, with persisted usage events and bounded retries. A second search provider requires documented rights for durable business fields; [Gemini Google Search grounding cannot be used to harvest links for crawling](https://aistudio.google.com/docs/terms#grounding-with-google-search). Candidate retention cleanup, website ownership confirmation, browser isolation, and full AI evidence validation remain separate gates. The browser worker is Phase 4.

No real Gemini or Geoapify requests were made in automated tests. Run `php artisan test`, `php artisan tinker --execute="require base_path('scripts/candidate_smoke.php');"`, and `python scripts/check_api_contract.py` to verify this phase locally.
