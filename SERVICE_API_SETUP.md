# Service and API setup for Leadova

This guide lists the services the current application uses and where to obtain their credentials. Keep all secrets in `backend/.env` or a server secret manager. Never put them in `frontend/.env`, a `NEXT_PUBLIC_*` variable, Git, or a browser request.

| Service | Purpose | What you need |
| --- | --- | --- |
| Geoapify Places and Geocoding | Live lead discovery in Chennai | Geoapify API key, provider limits, workspace budget |
| Overture Maps Places | Second permitted source for Chennai candidates | No API key; download a bounded, licensed Places release and import it |
| Google PageSpeed Insights | Optional mobile website and SEO audit score | Google Cloud API key with PageSpeed Insights API enabled |
| SMTP mail provider | Deliver password-reset mail outside local development | SMTP host, port, username, password, verified sender |
| MySQL 8.4 and Redis 7.4 | Database, sessions, cache, and jobs | Local Docker services or production connection credentials; no third-party API key |
| Website and SEO homepage checks | Audit a business website's HTML | No external API key; an outbound network connection and trusted CA certificates |

AI summaries, Google/Meta advertising checks, external business-profile checks, and automatic outreach sending are **not connected**. Getting keys for them will not activate these features. Current outreach remains a human-approved draft workflow.

Google Maps Places is not used to populate the durable CRM because [Google's Places policy](https://developers.google.com/maps/documentation/places/web-service/policies) restricts storing most place content. Google Business Profile APIs apply to accounts and locations the owner authorizes, not arbitrary prospects. The [Meta Ad Library API](https://developers.facebook.com/docs/graph-api/reference/ads_archive) does not provide a reliable general commercial-ad signal for Chennai leads; an empty result must not be interpreted as no advertising.

## Google PageSpeed Insights

Create a Google Cloud project, enable the PageSpeed Insights API, and create an API key in the Cloud Console. Restrict it to the PageSpeed Insights API and to the backend's outgoing IP if available. Follow [Google's PageSpeed API key guide](https://developers.google.com/speed/docs/insights/v5/get-started). Sign in as Admin and enter the key under **Settings → Google PageSpeed Insights**, then enable the check. Laravel writes `PAGESPEED_API_KEY` to `backend/.env`; the API never returns it.

PageSpeed runs only during a website or SEO audit of a recorded public business website. The report stores a dated mobile category score and provenance, not Google's raw response. If the service is unavailable, the report shows a partial check rather than inventing a score.

## 1. Geoapify: obtain the discovery API key

For the second source, follow [the Overture import and qualification guide](backend/docs/lead-qualification.md). Overture is a release-file import, so there is no API credential to enter in Settings. The importer skips records with unknown source licenses and routes possible duplicates to review.

**In-app setup:** After creating the key, sign in as Admin and open **Settings → API credentials**. Paste the key there, set provider caps and estimated cost, enable discovery, and save. The backend writes `GEOAPIFY_API_KEY` to `backend/.env`; the API never returns the key. The PHP account serving the API must be able to write that file. Keep `backend/.env` outside the web root and restrict its file permissions. Set a positive monthly budget in Settings before searching.

1. Sign in or create an account at [Geoapify MyProjects](https://myprojects.geoapify.com/).
2. Create a project for Leadova. Geoapify creates its first key automatically. Open **API keys** and copy it. Use separate keys for development and production when practical. See [Geoapify's key guide](https://myprojects.geoapify.com/help/api-keys/).
3. For a server with a fixed outgoing IP, restrict the production key to that IP in MyProjects. Leadova calls Geoapify from Laravel, so a browser origin/referrer restriction is not appropriate for this key.
4. Alternatively, copy `backend/.env.example` to `backend/.env` if needed, then set:

   ```dotenv
   GEOAPIFY_API_KEY=your_key_here
   ```

5. The in-app Geoapify key takes effect on the next request, including when Laravel configuration is cached. If you change other environment settings manually, refresh the Laravel configuration and restart long-running workers as needed.
6. Sign in as **Admin**. In **Integrations**, enable Geoapify and set monthly request and credit caps plus an **estimated cost per credit** based on your [Geoapify plan](https://www.geoapify.com/pricing/). In **Settings**, set a positive workspace monthly budget. All of these are required before a search can run. The estimate is a Leadova budget input, not a billed amount reported by Geoapify.
7. Start the Redis queue worker and scheduler as described in [backend/README.md](backend/README.md). Open **Discover Leads** and run a small Chennai search. Review its real status and results in run history. An integration shown as configured only confirms that a key exists; the search verifies access and available quota.

The API uses both [Geoapify Geocoding](https://apidocs.geoapify.com/docs/geocoding/) and [Places](https://apidocs.geoapify.com/docs/places/). Review [Geoapify's terms](https://www.geoapify.com/terms-and-conditions/) and [OpenStreetMap attribution and license](https://www.openstreetmap.org/copyright) before using or redistributing imported data. Leadova displays source attribution and stores provenance.

For cost controls, enter Geoapify's estimated cost per credit and the workspace monthly budget in INR. Set `PROVIDER_REQUESTS_PER_DAY`, `DISCOVERY_BUSINESSES_PER_RUN`, and `DISCOVERY_SPEND_PER_RUN` in `backend/.env`. Manual AI interpretations require positive input and output token price estimates in INR, configured in Settings or through the server environment defaults; zero blocks new requests. Token, attempt, and browser page limit variable names are listed in `backend/.env.example`. After a billing month closes, an Admin can record a supplier invoice with `POST /api/v1/usage/invoices` using its reference, currency, amount, INR conversion rate, and a source note. `GET /api/v1/usage?month=YYYY-MM` reports actual spend only when invoices cover every used provider in that month; otherwise actual figures remain unavailable.

**Gemini in Settings:** Sign in as Admin and open **Settings → Google Gemini**. Enter the Gemini API key, a model ID available to your account, a daily interpretation limit, and estimated INR prices per 1,000 input and output tokens. Enable interpretations and save. Laravel writes `GEMINI_API_KEY` to `backend/.env` and never returns it to the browser. These workspace settings are used for manual evidence interpretations; the model, limit, and price environment values remain optional defaults until workspace settings are saved. A positive workspace monthly budget is still required. Automated AI discovery remains gated off.

## 2. Email: configure password-reset delivery

Local development uses `MAIL_MAILER=log`; reset messages go to Laravel logs rather than an inbox. For a deployed site, choose an SMTP provider, verify the sender address or domain in that provider's console, and create SMTP credentials. Enter the values it supplies in `backend/.env`:

```dotenv
MAIL_MAILER=smtp
MAIL_HOST=your_provider_smtp_host
MAIL_PORT=your_provider_smtp_port
MAIL_USERNAME=your_provider_smtp_username
MAIL_PASSWORD=your_provider_smtp_password
MAIL_FROM_ADDRESS=verified_sender@yourdomain.example
MAIL_FROM_NAME="Leadova"
```

Set `MAIL_SCHEME` only if your provider's transport instructions require it. Restart Laravel and queue workers after updating the environment. Test **Forgot password** with an admin-created account and confirm the message arrives. See [Laravel's mail configuration guide](https://laravel.com/docs/13.x/mail). A mail provider's **HTTP API key** is different from SMTP credentials; this application currently uses Laravel's SMTP transport for delivery.

## 3. MySQL and Redis

For local development, run `docker compose up -d --wait` from the repository root. `compose.yaml` starts the required MySQL and Redis versions; match `DB_*` and `REDIS_*` in `backend/.env` to that file. For production, obtain the database and Redis connection details from your hosting provider, use private networking, and set strong passwords. Neither service needs a Geoapify-style API key. Follow [backend/README.md](backend/README.md) for migrations, the initial admin command, worker, scheduler, and health checks.

## 4. Website and SEO audits

These checks fetch the business website from an isolated Laravel audit worker. No third-party API account is required. Run the `audits` queue worker described in [backend/README.md](backend/README.md). If the server lacks a usable certificate trust store, set `AUDIT_CA_BUNDLE` in `backend/.env` to an installed CA bundle path. An unavailable or unverified signal should remain visibly uncertain; adding an unrelated advertising API key will not change that.

## Verification checklist

- [ ] `GET /api/v1/health` reports the database and Redis as healthy.
- [ ] Admin sign-in works and **Integrations** shows Geoapify configured after the key is installed.
- [ ] Geoapify is enabled with request/credit caps, an estimated cost per credit, and a positive workspace budget.
- [ ] A small Chennai discovery run completes or displays a real provider error; its results and usage survive refresh.
- [ ] A password-reset message arrives through the configured SMTP provider.
- [ ] Website/SEO audit jobs run on the dedicated audit worker and display real findings or a clear partial/failed state.

Do not paste live credentials into issues or chat. Rotate any key that has been exposed. Review provider quota and billing in Geoapify MyProjects; Leadova's cost figures are estimates derived from configured rates.
