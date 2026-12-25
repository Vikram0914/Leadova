# Leadova release security check

The source changes in this workspace do not update the live server automatically. Apply the steps below from the Leadova server and verify the public responses afterward.

## Before upload

1. Run `python scripts/package_release.py` locally. Inspect both JSON manifests in `release/`. Only the two generated source ZIPs are intended for private transfer; never put either archive under a web document root.
2. Keep `backend/.env`, `frontend/.env.production`, database exports, logs, test fixtures, and existing ZIP backups out of uploads and Git. The release script excludes the nested `frontend/src/src.zip` and `backend/app/app.zip` archives found locally.
3. Build Next.js from the uploaded source as the site user. `productionBrowserSourceMaps: false` and `experimental.serverSourceMaps: false` are set in `frontend/next.config.ts`. The local production build has zero `.map` files under `.next/static` and `.next/server`. A fresh build and restart are required for this to take effect on the live site.
4. Set `APP_ENV=production` and `APP_DEBUG=false` in the **server** `backend/.env`, then clear and rebuild Laravel's config cache. Do not upload the local development `.env`.

If `composer install --no-dev` reports `Laravel\\Pail\\PailServiceProvider not found`, the server has stale generated `backend/bootstrap/cache/packages.php` or `services.php` from a development install. After confirming you are inside Leadova's `backend/`, remove only those two generated manifests. If Composer's post-autoload script invokes PHP 8.2 while the app needs PHP 8.4.1+, run `composer dump-autoload --no-dev --optimize --no-scripts`, then invoke `php artisan package:discover` directly with the working PHP binary. Confirm `php artisan about` works. Never upload `bootstrap/cache` generated files from a development machine. Pail is a development-only Composer dependency.

## Apache on cPanel

The security include is in `deploy/leadova-apache-security.conf`. Install it in the SSL virtual host include directory for **both** `leadova.golora.in` and `api.leadova.golora.in`, alongside the existing proxy include. Do not replace the proxy configuration. For any HTTP virtual host that remains publicly reachable, install the same rules in its `std/2_4` include directory or redirect HTTP to HTTPS.

From a root shell, after uploading `deploy/leadova-apache-security.conf` to the named Leadova project path:

```bash
install -d /etc/apache2/conf.d/userdata/ssl/2_4/golora1/leadova.golora.in
install -d /etc/apache2/conf.d/userdata/ssl/2_4/golora1/api.leadova.golora.in
install -m 644 /home/golora1/public_html/leadova.golora.in/deploy/leadova-apache-security.conf /etc/apache2/conf.d/userdata/ssl/2_4/golora1/leadova.golora.in/leadova-security.conf
install -m 644 /home/golora1/public_html/leadova.golora.in/deploy/leadova-apache-security.conf /etc/apache2/conf.d/userdata/ssl/2_4/golora1/api.leadova.golora.in/leadova-security.conf
/usr/local/cpanel/scripts/rebuildhttpdconf
httpd -t
/usr/local/cpanel/scripts/restartsrv_httpd
```

These rules deny `.git`, `.env`, archives, dumps, logs, private keys, and source maps, and disable Apache directory indexes. Confirm the include is present in the rebuilt virtual hosts and test both hostnames. The current frontend proxy returns a 200 HTML shell for unknown paths; after installing the include, blocked paths should return 403 or 404, not a 200 fallback.

Review existing ZIPs and dumps under `/home/golora1/public_html/leadova.golora.in` and move them to a private directory outside `public_html`. Keep only the application source required to run; never leave a release archive in a served directory.

## Preview deployments

No preview host is configured in this workspace. For **each** future preview virtual host, install `deploy/leadova-preview-auth.conf` in its SSL userdata include. Create its `AuthUserFile` outside all document roots with `htpasswd`, ensure Apache can read it, and use HTTPS. Test an unauthenticated request: it must return 401 with a Basic authentication challenge before serving a page or asset. Do not copy the preview authentication include into the production site.

## Repository and secrets

There is no Git repository in this workspace and no hosted GitHub repository yet. Create a **private** repository, set the correct Git author identity, inspect `git status` before the first commit, and make ordinary dated commits going forward. Commit timestamps record project history; they are not standalone proof of authorship. The root and frontend `.gitignore` files exclude environment files, dependencies, builds, archives, and logs. `LICENSE` identifies Vikram JR as the copyright owner of original Leadova code.

Once the repository exists, check GitHub **Settings → Advanced Security** for Secret Protection and enable secret scanning and push protection if your account or organization plan supports them. GitHub's private-repository availability varies by owner and plan. Keep the local package secret-pattern check even when hosted scanning is enabled.

Rotate any credential that actually appeared in committed history, a publicly served file, a shared archive, or logs. Review Geoapify, Gemini, PageSpeed, Twilio, BuiltWith, Hunter, database, mail, Redis, and other configured keys by name without printing their values. A key's presence in `backend/.env` alone does not establish a leak. Plan any `APP_KEY` rotation carefully because it affects Laravel encrypted values and sessions.

## Final checks

- Rebuild frontend as `golora1` and restart `leadova-frontend`; restart the Laravel queue worker after backend updates.
- Verify live `.js.map`, `.env`, `.git/HEAD`, `.zip`, `.sql`, and directory paths return 403/404 and never file content or a 200 HTML fallback for blocked paths.
- Verify the API health endpoint works and an unauthenticated protected API returns JSON 401. The public check on 2026-12-24 found HTTP 500 on protected API reads; inspect the newest Laravel exception before considering release complete.
- The API 500 was reproduced locally: a browser request without `Accept: application/json` attempted to redirect to an undefined `login` route. `backend/bootstrap/app.php` now prevents redirecting API guests; the regression test passes. Upload this file and clear/rebuild Laravel config and route caches before rechecking live.
- Recheck `APP_DEBUG=false` on the server and that root `/` on the API no longer shows Laravel's welcome page.
