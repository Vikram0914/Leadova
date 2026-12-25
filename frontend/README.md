# Leadova frontend

Next.js App Router client for the Laravel API in `../backend`. Product pages read workspace records from `/api/v1`; there is no production demo dataset or browser-persisted domain store.

## Local start

1. Start MySQL, Redis, the Laravel API, queue worker, and scheduler using `../backend/README.md`.
2. Configure a workspace and initial admin with Laravel's `leadova:bootstrap-admin` command.
3. Set `NEXT_PUBLIC_API_ORIGIN=http://localhost:8000` in `.env.local` if the API is not at that default.
4. Run `npm ci`, then `npm run dev`, and open `http://localhost:3000/login`.

Keep the browser frontend and Laravel API on the same hostname for session cookies. The API client obtains the CSRF cookie before mutations when necessary, sends credentials, normalizes API errors, and clears cached workspace data on logout or session expiry. The login, forgot-password, and reset-password flows use Laravel endpoints. An unconfigured discovery provider is shown as unavailable; no placeholder results are generated.

## Production on the current cPanel server

This is the Next.js server build. Keep the Node 22 process running as the `golora1` user through systemd, with Apache proxying `leadova.golora.in` to `127.0.0.1:3000`. The frontend source and `.env.production` belong in the application directory, not the public document root. The Laravel API runs separately at `https://api.leadova.golora.in`.

The public API origin is `NEXT_PUBLIC_API_ORIGIN=https://api.leadova.golora.in` in `.env.production`. Next.js embeds this value during `npm run build`: **rebuild and restart the service** after changing it. Do not upload an old `.next` build or use `http://localhost:8000` in production. Build as the cPanel account user, not root:

```bash
cd /home/golora1/public_html/leadova.golora.in/frontend
printf 'NEXT_PUBLIC_API_ORIGIN=https://api.leadova.golora.in\n' > .env.production
npm ci
npm run build
```

Then, as root, restart the already configured service with `systemctl restart leadova-frontend` and inspect `systemctl status leadova-frontend --no-pager`. The production bundle should contain the HTTPS API origin. Laravel must set `FRONTEND_URL=https://leadova.golora.in`, `SANCTUM_STATEFUL_DOMAINS=leadova.golora.in`, `SESSION_DOMAIN=.leadova.golora.in`, and secure cookies. Test `/login` and a protected route after deployment.

## Checks

Run `npm run typecheck`, `npm run lint`, `npm run build`, and `npm run check:production-data`. The last command fails if production source contains mock imports or persisted domain stores. Use `npm run generate:api-types` when the OpenAPI contract changes.

The shared API client is `src/lib/api.ts`. New API-backed pages use TanStack Query through `src/lib/query-provider.tsx`; query keys and mutation invalidation are in `src/components/live/`. Staff, settings, intelligence, notifications, and breadcrumbs also use the shared query cache.

