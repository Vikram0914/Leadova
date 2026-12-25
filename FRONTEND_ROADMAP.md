# Leadova Frontend Roadmap

> Status: Frontend QA complete; awaiting user review and approval | Scope: Frontend prototype only

## Progress tracker

- [x] 1. Foundation — project, design system, types, mock services
- [x] 2. Application shell — login, navigation, responsive layouts
- [x] 3. Dashboard — KPIs, charts, recent work, reminders
- [x] 4. Discovery — manual searches, schedules, run history
- [x] 5. Business intelligence — directory, profiles, opportunities, reports
- [x] 6. Sales workflow — CRM, activities, follow-ups, outreach drafts
- [x] 7. Administration — automation, integrations, usage, team, settings
- [x] 8. QA and review readiness — workflows, accessibility, responsive review

## Goal and scope

Build a complete, responsive frontend prototype for Leadova, the shared business intelligence and lead generation workspace. The prototype uses realistic, centralized mock data and supports the core discovery, intelligence, and sales workflows. Laravel, MySQL, real provider integrations, and production outreach begin only after frontend review and approval.

## Technology and implementation principles

- Next.js App Router, React, TypeScript, Tailwind CSS, shadcn/ui, and Lucide React.
- TanStack Query for server-style data access, TanStack Table for data grids, React Hook Form and Zod for forms, and Recharts for charts. Use Zustand only for shared client state that needs it.
- Keep mock records in one typed data layer. Pages and components call domain service functions so API clients can replace mock implementations later.
- Use one canonical business record with multiple service-specific opportunities. Show evidence, confidence, source, and verification date alongside recommendations.
- Make navigation, forms, filters, status changes, and drafts interactive in the prototype. Avoid dead links and decorative controls that appear functional but do nothing.

## Milestones

### 1. Foundation

**Deliverables:** Initialize the application; configure TypeScript, Tailwind CSS, shadcn/ui, Inter, Lucide icons, and the brand tokens. Establish reusable layout, form, data display, feedback, and domain components. Define typed models and a mock service boundary.

- [x] Initialize Next.js App Router, TypeScript, linting, and `src/` structure.
- [x] Configure Tailwind CSS, shadcn/ui, Inter, Lucide, and Leadova design tokens.
- [x] Build shared form, feedback, navigation, data display, and domain components.
- [x] Define typed models and centralized mock data services.
- [x] Verify a clean local build and representative mobile layouts.

**Acceptance:** The application builds; design tokens are consistent; representative components work at desktop and mobile widths; mock data is accessed through services rather than embedded in pages.

### 2. Application shell

**Deliverables:** Login and forgot-password screens; responsive sidebar, topbar, breadcrumbs, profile menu, notifications, and page layout. Group routes into Workspace, Lead Intelligence, Sales Management, Automation, and Administration.

- [x] Build login and forgot-password screens without public registration.
- [x] Build sidebar, topbar, breadcrumbs, profile menu, and notifications.
- [x] Add desktop collapse, mobile off-canvas navigation, and active route states.
- [x] Create every primary route and role-aware UI previews.
- [x] Check keyboard access and visible focus states.

**Acceptance:** Every primary route is reachable; active navigation and breadcrumbs match the page; sidebar collapses on desktop and opens off-canvas on mobile; keyboard navigation and focus states work.

### 3. Overview dashboard

**Deliverables:** KPI cards, discovery trends, opportunity service mix, pipeline summary, industry and location distribution, recent discoveries, and upcoming follow-ups.

- [x] Build KPI cards and discovery, service mix, pipeline, industry, and location charts.
- [x] Add recent discoveries and upcoming or overdue follow-ups.
- [x] Link summary items to relevant detail pages.
- [x] Derive every metric from the shared mock data layer.

**Acceptance:** Charts and cards derive from centralized mock data; loading and empty states are represented; dashboard links open the relevant detail views.

### 4. Lead discovery

**Deliverables:** Manual discovery form with location, category, keyword, service, provider, and result-limit controls; scheduled search setup; discovery history with statuses, counts, errors, and result review.

- [x] Build and validate manual search filters and result limits.
- [x] Simulate queued, running, partial, complete, and failed runs.
- [x] Build history filters, counts, errors, and result review.
- [x] Add scheduled search creation, editing, pause, and resume.
- [x] Show provider limits and mock usage estimates.

**Acceptance:** Inputs validate; filters and mock run states work; a run appears in history and can be reviewed; scheduled searches can be configured and paused in the UI.

### 5. Business intelligence

**Deliverables:** Searchable, sortable, filterable, paginated business directory; business detail pages; service-specific opportunity views; intelligence reports with findings, severity, evidence, confidence, source, date, and recommendations.

- [x] Build directory search, sort, filters, pagination, and detail navigation.
- [x] Show identity, contacts, sources, activity, audits, and multiple opportunities on each business profile.
- [x] Build opportunity list and detail views with scores, owners, status, and evidence.
- [x] Build website, SEO, advertising, and profile intelligence reports.
- [x] Flag stale or weak evidence and distinguish observed, not found, and unable to verify states.

**Acceptance:** One business can display multiple opportunities; directory-to-detail navigation works; findings distinguish observed, not found in this check, and unable to verify where relevant; stale or weak evidence is visible.

### 6. Sales workflow

**Deliverables:** CRM Kanban pipeline with New, Qualified, Contacted, Interested, Negotiation, Converted, and Lost stages; assignments; activity history; follow-up list and calendar views; editable outreach drafts with copy and approval states.

- [x] Build the seven-stage CRM pipeline and mock stage transitions.
- [x] Add assignment, notes, and activity logging interactions.
- [x] Build follow-up list and calendar views, including completion and rescheduling.
- [x] Generate evidence-based mock email and WhatsApp drafts.
- [x] Add draft editing, copying, and human approval state.

**Acceptance:** Stage and assignment changes update the mock UI; follow-ups can be completed; drafts can be generated from mock evidence, edited, and copied; outreach remains human-reviewed.

### 7. Automation and administration

**Deliverables:** Automation rules and execution history; scheduled search management; integration status; API usage, costs, and budgets; team management; role previews; workspace, notification, security, and retention settings; audit log views.

- [x] Build automation rules with enable/pause, history, and errors.
- [x] Build scheduled search and integration management screens.
- [x] Show usage, budgets, and cost per discovery, audit, and qualified opportunity.
- [x] Build team, role preview, settings, and audit log screens.
- [x] Make administrative controls coherent with mock state.

**Acceptance:** Enable/pause, budget, role, and settings interactions work in the prototype; role-based UI previews show appropriate actions; usage and cost screens use mock data consistently.

### 8. Quality assurance and frontend approval

**Deliverables:** Review all routes and workflows; add loading, empty, validation, error, and confirmation states; refine desktop, tablet, and mobile layouts; check accessibility and visual consistency.

- [x] Walk every route and remove dead links or inert controls.
- [x] Check forms, filters, search, sorting, pagination, and state transitions.
- [x] Review loading, empty, error, permission, and confirmation states.
- [x] Verify desktop, tablet, and mobile layouts.
- [x] Check labels, contrast, focus, keyboard access, and screen reader names.
- [x] Run lint and production build, then complete frontend review.

**Acceptance:** No dead primary links; forms, search, sort, filters, pagination, and navigation work; labels, contrast, focus states, and keyboard access are checked; the complete frontend is ready for user review.

## Mock data baseline

- [x] At least 30 demonstration businesses across Chennai locations and industries.
- [x] Multiple service opportunities per business, with varied scores, statuses, owners, and evidence quality.
- [x] Different website conditions and audit findings, including uncertain or unavailable observations.
- [x] Users representing Owner, Admin, Manager, and Researcher roles.
- [x] Discovery searches and runs, activity history, assignments, follow-ups, outreach drafts, and usage records.
- [x] Stable identifiers and consistent relationships across dashboard, directory, reports, and CRM.

## Release acceptance checklist

- [x] All primary pages, breadcrumbs, and navigation links work.
- [x] Dashboard cards and charts use centralized mock data.
- [x] Discovery filters, validation, run states, and history work.
- [x] Business search, sort, filter, pagination, and detail navigation work.
- [x] Multiple service opportunities appear under one business.
- [x] Reports expose evidence, confidence, source, date, and recommendations.
- [x] CRM stages, assignments, activities, and follow-ups work in the UI.
- [x] Outreach drafts can be generated, edited, and copied.
- [x] Role-based UI previews are coherent.
- [x] Desktop, tablet, and mobile layouts are usable.
- [x] Accessibility checks, lint, and production build pass.

## Review sequence

- [ ] **Gate 1 — Milestone 1:** Review design direction and shared components.
- [ ] **Gate 2 — Milestone 3:** Review the navigable shell and dashboard.
- [ ] **Gate 3 — Milestone 5:** Review discovery, business records, and evidence-backed opportunities.
- [ ] **Gate 4 — Milestone 8:** Approve the complete frontend before backend API and database work.

## Deferred until frontend approval

- Laravel controllers, authentication, authorization, and API endpoints.
- MySQL schema and migrations; Redis queues and schedules.
- Real provider integrations, analysis workers, and production AI calls.
- Real outreach sending and production deployment.
