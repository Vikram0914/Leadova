# Phase 7: frontend research workflow

The Next.js discovery interface now reads the AI readiness endpoint and shows the backend's pending gates. Automated AI discovery stays unavailable while those gates are false; the existing Geoapify manual search remains usable. Discovery history shows persisted candidates and links linked CRM businesses to their existing profiles.

On a business profile, staff can queue a bounded browser inspection, choose a page limit, and review persisted status and page observations. On an opportunity detail, staff can request an advisory interpretation and review its selected evidence, controlled next action, token usage, and deterministic score snapshot. Both panels poll queued/running jobs, show loading and error states, and preserve the established dashboard styling.

These controls require the corresponding backend services and workers. An unconfigured browser worker or Gemini model returns an explicit API error. No simulated results or local browser records are substituted. The browser inspection and AI interpretation are manual actions; they do not start an automated AI discovery run or change qualification and CRM state.

The existing backend readiness gate prevents the full AI-powered discovery mode from starting. Phase 8 must verify the deployment security boundary, costs, permissions, and a real provider-backed pilot before that mode can be enabled.
