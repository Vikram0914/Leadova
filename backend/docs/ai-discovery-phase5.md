# Phase 5: grounded intelligence checks

The existing independent audit jobs remain the entry point: `POST /api/v1/businesses/{id}/audits` with `website`, `seo`, `google-ads`, `meta-ads`, or `business-profile`. Each job stores dated findings and evidence, and the report API exposes source, observation state, confidence, and freshness. This phase expands the checks and connects recent Phase 4 browser observations to website audits.

## Implemented

- Website and SEO audits now check robots.txt before requesting the homepage. A denial or fetch failure is recorded as a failed audit, not as a website defect.
- Website audits can cite a contact page or form observed by a completed browser inspection from the previous seven days. Evidence uses the page URL and original retrieval time; form submission and delivery are not assumed.
- Homepage SEO analysis checks title, description, H1, noindex, canonical link, image alt attributes, JSON-LD script presence, and internal links. Findings say what was observed in the fetched response, including when content could be rendered later by JavaScript.
- PageSpeed mobile scores continue to use the configured API and are marked partial if that check fails. Deterministic scoring still uses only the existing weighted issue keys; the new informational findings cannot inflate an opportunity score.
- Google/Meta advertising and business-profile audits remain `partial` with `unable-to-verify` evidence when no approved source exists. They do not assert absence of ads, profile completeness, spend, reviews, or rankings.

## Remaining external-data boundary

Approved advertising and public profile sources, their field storage terms, budgets, and credentials are still needed for those checks. No Gemini interpretation or automatic AI discovery is enabled here. Phase 6 will handle grounded interpretation and qualification; it must not convert `unable-to-verify` into a confirmed issue.
