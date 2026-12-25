# Additional prospect providers

These integrations start disabled. Deploy the backend and frontend changes together, run `php artisan migrate --force` from `backend/`, then restart the Laravel queue worker and rebuild/restart the Next.js frontend. Use the hosting account's PHP version supported by `backend/composer.json`.

## What each provider does

| Provider | Leadova path | Required setup |
| --- | --- | --- |
| Overture Maps Places | Server-side `leadova:import-overture` command. Import creates dated source/field records, queues audits, and queues configured enrichment. | Download a Places GeoJSONSeq extract under its source-specific licenses. Review source, fields, attribution, and retention in Settings first. |
| Twilio Lookup | Checks one current Indian phone number per business and records whether Twilio classified it as mobile. It does **not** verify who owns or answers the number. | Account SID, auth token, daily/monthly limits, INR estimate, workspace budget, source storage approval. |
| BuiltWith | Looks up the website's observed technologies. Missing technology is not scored as a missing marketing service. | API key, limits, INR estimate, workspace budget, source storage approval. |
| Hunter | Looks up generic, found business emails with a source URL. New contacts remain unverified and do not bypass the mobile requirement. | API key, limits, INR estimate, workspace budget, source storage approval. |
| Foursquare Places | **Blocked.** Overture can include Foursquare-contributed open data under its published license, but direct Foursquare API data is not imported. | Obtain a written agreement allowing CRM storage/reuse and review its fields and retention before building or enabling direct import. |

## Configure

1. In **Settings → Additional lead providers**, enter each credential and positive daily/monthly request caps and estimated INR cost per request. The API writes credentials into `backend/.env`; saved values are never returned.
2. Set a positive workspace monthly budget.
3. In **Settings → Source storage review**, record each provider's current terms, license or agreement reference, allowed fields, retention and review expiry. For Twilio use `line_type`; for BuiltWith use `technology`; for Hunter use `email`. Review the provider's current plan terms before approving.
4. Enable each provider. Discovery queues enrichment for newly inserted businesses when prerequisites are met. Admins can also request a check from a business profile. The business profile shows pending, failed and dated results.
5. Keep human contact verification and suppression controls in place. An API classification or email discovery never automatically qualifies a lead for outreach.

## Overture import

The importer accepts GeoJSONSeq Places records for India and requires `--release` in `YYYY-MM-DD.N` form. It checks the country, coordinates, per-source license, business category, duplicate identifiers and storage approval. A freeform address is stored only when it contains a street signal. Check the upstream schema before preparing extracts: <https://docs.overturemaps.org/guides/places/> and <https://docs.overturemaps.org/attribution/>.

Example: `php artisan leadova:import-overture /path/to/india-places.geojsonseq --workspace=1 --release=2026-12-17.0 --limit=5000`

## Source documentation

- Twilio Lookup: <https://www.twilio.com/docs/lookup/v2-api/line-type-intelligence>
- BuiltWith API and data license: <https://api.builtwith.com/llms.txt>, <https://builtwith.com/data-licensing>
- Hunter API and terms: <https://hunter.io/api-documentation/v2>, <https://hunter.io/terms-of-service/>
- Foursquare Places: <https://docs.foursquare.com/data-products/docs/places-api>

Provider costs shown in Leadova are estimates until invoice reconciliation. No live provider request can be verified without your credentials and approved terms.
