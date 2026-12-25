# Leadova cPanel update check

## Full business addresses

Upload the current backend and frontend changes, then run `php artisan migrate --force` from `backend/` and rebuild/restart the Next.js frontend as described below. The Business view now uses `full_address`; it no longer presents a zone or area as a street address. In Settings → Source storage review, review Geoapify's current terms and record an approval that includes `full_address` among allowed fields. New discovery results with street-level address data will then retain it. For existing businesses, run `php artisan leadova:refresh-business-addresses --workspace=1 --limit=20` from `backend/`; the command uses the stored Geoapify place ID and one Place Details credit per attempted business within configured caps. Continue with its printed `--after-id` value. If the provider has no street-level address, the record remains explicitly unavailable and staff can fill it in Edit Business.

Upload the current `frontend/src`, `backend/app`, `backend/routes`, and `backend/database/migrations` directories together. Also upload `frontend/package.json`, `frontend/package-lock.json`, and the current API contract if you use generated client types. Do not replace the server's `backend/.env`.

Run these checks on the server before testing in the browser:

```bash
cd /home/golora1/public_html/leadova.golora.in
grep -n 'Geoapify API key' frontend/src/components/admin/api-credentials.tsx
grep -n 'api_key.*sometimes' backend/app/Http/Controllers/DiscoveryController.php
grep -n 'location-picker-panel' frontend/src/components/live/discovery.tsx
cd backend
php artisan migrate:status
php artisan migrate --force
php artisan route:clear
php artisan route:list --path=api/v1/discovery
```

If any `grep` prints nothing, the new source was not uploaded to that path. If `migrate:status` or `migrate` fails, resolve that database error before attempting source storage review.

Build Next.js as the site account. The `.next` directory must be owned by `golora1` because previous root builds caused permission errors.

```bash
systemctl stop leadova-frontend
chown -R golora1:golora1 /home/golora1/public_html/leadova.golora.in/frontend/.next
runuser -u golora1 -- /bin/bash -c 'cd /home/golora1/public_html/leadova.golora.in/frontend && PATH=/opt/cpanel/ea-nodejs22/bin:$PATH npm run build'
systemctl start leadova-frontend
systemctl status leadova-frontend --no-pager -l
```

The `chown` command above targets only the confirmed Leadova `.next` directory. If that directory does not exist, skip that line. A successful build followed by a service restart is required before uploaded TSX changes appear in the browser.

The backend PHP account must have write permission to `backend/.env` for in-app API key saves. The API returns only key presence. If Save reports HTTP 503, inspect file ownership and permissions. If source storage review reports HTTP 500, check the newest exception in `backend/storage/logs/leadova.json.log` and confirm migrations are current. Never paste API keys into logs or chat.

## Redis queue worker

Discovery jobs run in the `default` Redis queue; website and SEO audits run in the `audits` queue. A queued job stays queued until a worker whose working directory is Leadova's `backend/` processes its queue. Workers running from `/home/golora1/public_html` belong to another application and do not process these queues.

Verify the PHP binary before installing the worker:

```bash
/usr/local/bin/php -v
```

It must show a PHP version supported by this Laravel installation. Then upload [`deploy/leadova-queue.service`](deploy/leadova-queue.service) and, as root, install and start it:

```bash
install -m 644 /home/golora1/public_html/leadova.golora.in/deploy/leadova-queue.service /etc/systemd/system/leadova-queue.service
systemctl daemon-reload
systemctl enable --now leadova-queue
systemctl status leadova-queue --no-pager -l
journalctl -u leadova-queue -n 50 --no-pager
```

After deploying backend code changes, run `php artisan queue:restart` from Leadova's `backend/` so the service starts a new worker with the updated code. The Discovery History page polls active runs every five seconds; a processed run changes from `queued` to `running`, then to a final status. Use `php artisan queue:failed` to inspect permanently failed jobs.

For already imported discovery businesses with websites, queue their initial website and SEO audits once without repeating the provider search:

```bash
cd /home/golora1/public_html/leadova.golora.in/backend
php artisan leadova:queue-discovery-audits --workspace=1 --limit=100
```

The command skips services that already have an audit. Automatic audits use the bounded website check and do not call PageSpeed. Every newly imported business receives a website report; businesses with a recorded website also receive an SEO report. A missing website creates a scored opportunity only when a current approved provider snapshot explicitly records that no website field was listed. Older imports without that snapshot receive a partial, unable-to-verify report. Other service opportunities appear only when a report contains a scored finding.

After uploading the current backend code, run `php artisan migrate --force` and `php artisan queue:restart`. Confirm that the Leadova worker is running with `--queue=default,audits`. For existing discovered businesses, use `php artisan leadova:queue-discovery-audits --workspace=1 --limit=500`; use the printed `--after-id` value to process later batches. Add `--retry-failed` to retry older failed audits without repeating the paid provider search. New discovery runs schedule reports automatically after each business is saved. An audit queue error makes the run partial and can be repaired with this command.

Discovery now accepts up to 200 requested results per run. Repeat searches with the same location, category, keyword, and provider advance through Geoapify results and skip known place IDs. Ambiguous name/location matches stay in merge review and are excluded from new run result counts and automatic audits. Website and SEO audits check the homepage plus up to three linked same-host pages, subject to robots.txt and the bounded fetcher. Upload both frontend and backend changes, rebuild Next.js, restart `leadova-frontend` and `leadova-queue`, then start a new search or rerun an audit to observe the new behavior. Existing completed runs and reports are not rewritten.

If audits failed because a development machine's CA certificate path was deployed, correct `AUDIT_CA_BUNDLE` in `backend/.env` to a readable Linux CA bundle or leave it empty to use PHP/cURL's system trust store. Then run `php artisan config:clear`, `php artisan config:cache`, restart `leadova-queue`, and retry failed audits without repeating the paid discovery search:

```bash
cd /home/golora1/public_html/leadova.golora.in/backend
php artisan leadova:queue-discovery-audits --workspace=1 --limit=100 --retry-failed
```
