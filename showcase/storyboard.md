# Leadova product demo

**Format:** 90 seconds, 1920 × 1080, 30 fps, H.264/AAC MP4.

The user approved synthetic demonstration records from the existing schema. The local app was seeded through `seed_demo.php`; no production database or website source files were changed. Every product screen was captured from an authenticated Playwright session against the local Laravel API. The soundtrack is original, generated for this video. A visible **Demo data / Synthetic records** label distinguishes footage from live discovery.

| Time | Scene | Message |
| --- | --- | --- |
| 0–7.5 s | Brand | Business intelligence in one clear workspace |
| 7.5–15 s | Login | Private team access |
| 15–22.5 s | Dashboard | Businesses, opportunities, follow-ups |
| 22.5–30 s | Discovery | Location, category, service scope |
| 30–37.5 s | Discovery history | Review run status and results |
| 37.5–45 s | Businesses | Shared directory and contact context |
| 45–52.5 s | Opportunities | Service pipeline and prioritization |
| 52.5–60 s | Intelligence reports | Findings and supporting evidence |
| 60–67.5 s | CRM | Seven-stage pipeline |
| 67.5–75 s | Follow-ups | Ownership and next steps |
| 75–82.5 s | Team | Admin and staff workspace |
| 82.5–90 s | Brand | From discovery to the next conversation |

## Reproduce locally

1. Start local MySQL, Redis, Laravel and Next.js. Use a local-only API origin for Next.js.
2. On an **empty local** database, run `php showcase/seed_demo.php`. Credentials are written to the ignored `showcase/input/demo-login.json`.
3. Run `node showcase/capture.mjs` for Playwright captures.
4. Place the original soundtrack at `showcase/audio/original-score.wav` and run `python showcase/video/render.py`.

The demo seeder refuses to run if the environment is not local or users/businesses already exist. Captures and exported media are ignored by Git to avoid publishing local credentials or generated data.
