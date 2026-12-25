# Public exposure check — 2026-12-24

Read-only unauthenticated requests were sent to `https://leadova.golora.in` and `https://api.leadova.golora.in`. Sensitive responses were classified by status and content type without printing response bodies. This is a sample of common paths, not an exhaustive penetration test.

| Public path group | Frontend host | API host | Finding |
| --- | --- | --- | --- |
| `/`, `/login` | 200 HTML | API `/` 200 HTML | Frontend login shell is public; API still serves Laravel's welcome page until updated. |
| `/.env`, `/.git/HEAD` | 200 Next.js HTML shell | 404 HTML | No direct environment or Git file download observed; frontend fallback should be blocked explicitly. |
| `/frontend/src.zip`, `/backend/backend.zip`, `/backend/database.zip` | 200 Next.js HTML shell | 404 for analogous API paths | No ZIP bytes observed. Existing local archives should be removed from any web-served directory. |
| `/test`, `/debug`, `/phpinfo.php` | 200 Next.js HTML shell | 404 HTML | No test or debug page content observed; frontend unknown routes return the app shell. |
| `/_next/static/...js` | 200 JavaScript | Not tested | 13 referenced JavaScript assets were publicly downloadable, as required for the web app. They contained no source-map reference or key pattern detected by this limited scan. |
| `/_next/static/...js.map` | 200 HTML shell | Not tested | Four sampled map paths did not return map content; status is still 200 due to the frontend fallback. |
| `/api/v1/health` | Frontend 200 HTML shell | 200 JSON | Public health response confirms database and Redis connectivity. |
| Protected API GETs (businesses, opportunities, users, dashboard, notifications, discovery runs, audits, follow-ups, auth/me) | Not applicable | 500 HTML | **Unexpected server error.** The response did not expose a stack trace in the tested body; the Laravel log is needed to identify the cause. Expected unauthenticated behavior is JSON 401. |
| Additional source/debug probes: `composer.json`, `package.json`, `db.sql`, `README.md`, `AGENTS.md`, `server-status`, `telescope`, `_debugbar`, PHPUnit path, `config/database.php`, SQLite database, backup ZIP | 200 HTML fallback | 404 HTML | No source file or debug output observed. |
| `/storage/logs/leadova.json.log` | 200 HTML fallback | 403 HTML | The API host denied direct log access. |

The public test cannot establish repository privacy, server filesystem permissions, preview authentication, or whether a credential was exposed in older uploads. No live server or repository settings were changed by this check. Apply `SECURITY_RELEASE_CHECK.md`, then repeat the public probes.

Follow-up: requests to protected API routes with `Accept: application/json` returned JSON 401. A local regression test reproduced HTTP 500 when the header was absent and identified the missing `login` redirect route. The local fix is in `backend/bootstrap/app.php`; the live server is unchanged until it is deployed.

Local checks: 171 production source files and 37 built static files were scanned for several common hardcoded key patterns. No match was found. This cannot prove that no key was ever present in an older upload or archive. The production build produced zero `.map` files under `.next/static` and `.next/server`.
