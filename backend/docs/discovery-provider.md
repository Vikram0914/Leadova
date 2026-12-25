# Geoapify discovery integration

Live Geoapify results and Overture imports exclude clearly public institutions and facilities before import, including IIT Madras, Madras Institute of Technology, government hospitals such as GH Chennai, municipal bodies, police stations, and places with public operator tags. Private schools, colleges, clinics, and hospitals remain eligible. This conservative source filter does not predict conversion. Existing CRM records remain for staff review and are not deleted by the rule.

Address capture: Geoapify Places returns `formatted`, `street`, `housenumber`, and address lines. New imports store `full_address` only when street-level detail is present and the active source storage review includes `full_address`; a zone or locality alone is not a full address. Existing businesses can be enriched with the official Place Details `details` feature (one credit per request) using `php artisan leadova:refresh-business-addresses --workspace=1 --limit=20`. The command enforces configured request, credit, daily, and workspace budget caps and prints an `--after-id` cursor for the next batch. Provider responses without street-level detail remain unavailable; staff may enter a confirmed address in Edit Business. Provider-derived addresses retain source provenance and expire with the approved retention period.

Geoapify Places is the selected provider for the initial Chennai release. Its Places API supports category and location boundary searches, returns OSM sourced GeoJSON, and permits storing results with attribution. Production use requires a Geoapify API key, an enabled workspace integration, request and credit caps, and review of the applicable ODbL obligations. Leadova does not use Google Places as a durable lead source because Google's Places policy restricts storing business names, addresses, and other Places content.

Sources: [Geoapify Places API](https://www.geoapify.com/places-api/), [Geoapify Places documentation](https://apidocs.geoapify.com/docs/places/), [Geoapify pricing](https://www.geoapify.com/pricing/), [Geoapify terms](https://www.geoapify.com/terms-and-conditions/), [OSM copyright](https://www.openstreetmap.org/copyright), [OSM license FAQ](https://osmfoundation.org/wiki/License/Licence_and_Legal_FAQ), [Google Places policies](https://developers.google.com/maps/documentation/places/web-service/policies).

## Setup

1. Create a Geoapify project and API key. Put `GEOAPIFY_API_KEY` in `backend/.env` or a server secret manager. Never expose it to Next.js.
2. As Admin, configure Geoapify in the Integrations UI or `PATCH /api/v1/discovery/providers/geoapify` with `enabled`, `monthly_request_cap`, `monthly_credit_cap`, and `estimated_cost_per_credit` (a positive operator estimate based on the plan). Set a positive workspace monthly budget in Settings. The API will not search until the key, caps, estimate, and budget are configured. See [service setup](../../SERVICE_API_SETUP.md).
3. Run `php artisan queue:work redis --queue=default` and `php artisan schedule:work` (or cron `schedule:run` each minute).
4. Show `© OpenStreetMap contributors` and Geoapify attribution wherever imported results appear. Keep OSM derived data and staff-entered CRM data distinguishable using the stored source and field observations. Review ODbL share alike obligations before distributing any derived database.

## Fields and limits

The adapter stores place ID, name, available address parts, website, optional contact fields, OSM source URL, retrieval timestamp, and source/license reference. It does not retain raw provider responses, ratings, reviews, images, or unknown fields. Missing website or contact is represented as unknown, never inferred. Imported fields have source links and retrieval timestamps; OSM sourced fields have no fixed expiry under the current Geoapify storage statement, subject to license and correction handling.

Geoapify's current free plan states **3,000 credits per day**, up to **5 requests per second**. Places requests cost about **one credit per 20 returned places**; Leadova also makes one geocoding request to resolve the requested Chennai location. Plans and limits may change, so configure conservative caps and check the provider dashboard. No live Chennai result count has been verified without a key. Searches may yield fewer results where OSM coverage or optional fields are sparse. The first release accepts Chennai, Tamil Nadu, India only.

## Behavior

Manual searches persist a search and queue a run. Scheduled searches advance their due time in a transaction; a unique `(search_id, scheduled_for)` constraint prevents duplicate runs for a due window. Runs expose queued, running, complete, partial, and failed states and stored counts. A missing key or disabled integration is reported as unavailable; it never produces sample businesses. Provider 429 and server errors have bounded queue retries; quota and budget failures are visible. Result ingestion is idempotent within a run and exact provider IDs reuse a canonical business. Name/location matches go to merge review. New opportunities are not manufactured from discovery results; qualified count remains zero until a real qualification rule is implemented.

The Next.js discovery pages use the live API and show persisted run status and results.
