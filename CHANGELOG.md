# Changelog

All notable changes. Dates are UTC.

## [1.3.0] — 2026-10-16 · Phase 2 wave 2: OEE

### Overall Equipment Effectiveness (`OEE`)
- New capture mode: one button per equipment state (running, minor stop, breakdown, setup, planned stop, no demand); each tap closes the running segment. Stop reasons on breakdowns, setups and minor stops; production counts of good and rejected units. The open segment and its equipment survive a reload.
- Availability, performance, quality, OEE and TEEP; the six big losses as a waterfall that adds back to observed time; stop-reason Pareto; MTTR and MTBF; all per equipment and per shift. Missing rated speed or counts leave figures empty instead of guessing; a rated speed slower than reality is reported.
- OEE tab with the state timeline (recorded time, breaks between periods marked), KPIs (OEE, availability, performance, quality rate, TEEP, downtime, MTTR, MTBF), `oee_report` with a waterfall chart (web and PDF), finding evidence and AI context.

### Data model
- `observations.reject_quantity` (non-negative, immutable once submitted like every raw column; in CSV, revisions and exports). Classification semantics gain `running`, `minor_stop`, `breakdown`, `planned_stop`, `no_demand`.

### Templates and demo
- Generic template 1.2.0: *Equipment state* scheme, five stop reasons (mechanical, electrical, jam, starved, blocked), OEE KPIs and report, study type, recommendation category *maintenance strategy*. Industry templates 1.2.0 add press, paper machine and packing-line OEE study types.
- Demo: `OEE-PRS-01` press line OEE baseline (automotive, two lines × two shifts, OEE ≈ 69 % vs 75 % target, finding, action, opportunity).

### Quality
- Unit tests for the calculation; OEE feature test (capture validation, analysis, losses, KPIs, evidence, AI context, PDF/XLSX/CSV); cross-industry OEE acceptance in four industries; e2e for the OEE view and the capture flow including a reload. Backend 267 tests, frontend 34 unit tests, 34 e2e tests.
- Fixed: a capture state segment opened before a reload lost its equipment; the waterfall chart drew black in PDFs (no pattern support in dompdf).

## [1.2.0] — 2026-10-08 · Phase 2 wave 1: SMED and Line Balancing & Takt

Two new study methodologies on the same Study Engine — no new tables beyond a widened method constraint, and no industry code. Both reuse the existing capture (timed elements in cycles).

### SMED / Setup Reduction (`SMED`)
- Each changeover is one cycle; time per changeover per element; the analyst classifies each element internal (machine stopped) or external and plans keep / move to external / eliminate / reduce by %. Unclassified work counts as internal and is listed.
- Today versus planned machine-stopped time, reduction by action, machine hours and value freed per year (`changeovers_per_year`, `downtime_cost_per_hour`).
- Changeover tab with a planner that previews the plan before saving; KPIs (changeover time, internal / external / proposed internal time, planned reduction); `smed_report` with a today-versus-plan chart; finding evidence and AI context for the new figures.

### Line Balancing & Takt (`LINE_BALANCING`)
- Takt from available time and demand (or demand per hour); task time = standard (or observed) time × occurrences per cycle; station loads, line cycle time, bottleneck, balance efficiency, smoothness index, theoretical minimum stations, capacity.
- Proposed balance by the largest-candidate rule respecting task order, free order or custom predecessors (loops refused); tasks longer than takt flagged.
- Line balance tab with stations, task assignment, live preview and "use the proposal as the layout"; yamazumi chart (web and PDF) with the takt line; KPIs; `line_balance_report`. Takt is no longer a separate planned methodology.

### Templates and demo
- Generic template 1.1.0 (11 KPIs, two report templates, study types, recommendation categories *setup reduction* and *rebalance*); chemical, pharma, paper & pulp and automotive 1.1.0 map their changeover / die change / winder set change / line balance study types to the new methods. New workspaces get the newest bundled version; existing ones see the upgrade under Settings › Templates. Until then a study report falls back to the general study report.
- Demo: `SMED-CMP-01` tablet-press changeover (pharma, 6 changeovers, SMED plan, finding, actions, opportunity) and `LB-T1-01` trim line balance (automotive, takt 60 s, proposal with three stations).

### Quality
- Unit tests for both calculations; feature tests for each methodology (analysis, settings validation, KPIs, evidence, AI context, PDF/XLSX); cross-industry acceptance for both methods in four industries; e2e for both planners and axe scans of both views. Backend 257 tests, frontend 34 unit tests, 32 e2e tests.
- Fixed: the organization-unit dialog could submit without a level when the levels loaded after it opened.

## [1.1.0] — 2026-10-08 · MVP hardening and pilot readiness

Applies `docs/AI/12_MVP_HARDENING.md`. Everything below is covered by automated tests except the pilot infrastructure, which is format-checked only until its first real deploy.

### Acceptance
- `IndustryNeutralityTest`: chemical, paper & pulp and automotive run the identical 40-step HTTP flow (two concurrent observers → analysis → approved finding → AI review → action → PDF/XLSX/CSV → customer read); the status-code traces must match. Architecture test: no industry code outside the template engine.

### Security
- Two database roles: the owner migrates (one-off task), the runtime role has data access only and can no longer disable RLS, drop policies, disable append-only triggers or TRUNCATE.
- `opexos:security-check` gate on every API start (role posture, forced tenant-bound RLS on every tenant table, append-only triggers, production settings); strict in CI and production. `opexos:grant-runtime-role`, `opexos:db-bootstrap` for managed PostgreSQL.
- Prompt injection: field text cleaned, instructions addressed to an AI withheld and recorded, prompt version 1.2.0 treats field text as data, answers with links or markup rejected.
- CSV injection neutralised in every export; security headers on every response including 404s; the SPA's `index.html` regains its CSP (nginx `add_header` inheritance bug).
- Rate limits per user and per workspace; capture separate; reports, exports, imports and AI tighter.
- ClamAV protocol tests and compose profile; gitleaks and OWASP ZAP baseline in CI.
- STRIDE threat model with residual risks (`docs/security/threat-model.md`).

### Data protection
- Per-workspace retention (audit log, AI activity, notifications, report files, operator names), applied nightly; minimum periods enforced by the database.
- Full workspace export (JSON lines per table + files + README; no credentials).
- Two-step workspace deletion: closes at once, purges after a waiting period the database clock sets; permanent deletion record.
- DPIA template for customers; data-protection guide.

### Performance
- 200,000-observation load generator and benchmark. Indexes for submitted counts, capture progress and cycle numbering; capture from 13.1 to 4.4 queries per row. Lists p95 ≤ 250 ms, live capture p95 318 ms, cached analysis < 100 ms, 10k-observation PDF in 6.5 s (`docs/deployment/performance.md`).

### Observability and operations
- JSON logs with request, tenant and user ids (request id follows queued jobs); secrets and SQL values never logged.
- Sentry-compatible error tracking without an SDK; ids only, no personal data.
- `/metrics` for Prometheus (latency histograms, queues, failures, AI, reports); alert rules.
- Platform status: queues, failed jobs with retry/discard, AI pause switch. `opexos:ai pause|resume`, `opexos:revoke-sessions`.
- Backup/restore drill script, executed (72 tables, 509,971 rows, checksum and security gate on the restored copy). Runbooks.
- Pilot environment as code (Terraform, AWS) and a deploy workflow with one-off bootstrap/migrate tasks and a readiness smoke test — not yet applied to an AWS account.

### Product
- Settings › Security & data (sign-in rules, retention, export), Settings › Branding with live report-cover preview.
- In-app help (four task-based guides) and a "Getting started" checklist computed from workspace data.
- Demo chemical: Study A (Batch 101, Observer 1), B (Batch 102, Observer 2) and C (QA release, Observer 3) running at the same time.

### Accessibility
- axe (WCAG 2.1 AA) on 30+ screens in light and dark themes: no violations of any impact. Muted text contrast raised; keyboard-only capture; process-map steps movable with arrow keys.

### Fixed
- Logo preview would have been blocked by the SPA's CSP with S3 storage (now served as a data URI).
- Field validation messages now appear under the field on the new settings forms.
- A device retry racing its own first upload now returns the existing row instead of a server error.
- Frontend type-check now also covers end-to-end tests.

## [1.0.0-phase-1] — 2026-10-05 · Study Engine

Applies the *Phase 1 Master Development Prompt* (`docs/AI/PHASE_1_MASTER_PROMPT.md`) to the existing codebase; audit and decisions in `docs/product/phase-1-gap-analysis.md`.

### Added
- **Study Engine with a Methodology Registry** — Time Study, Motion Study, Time & Motion, Work Sampling and Process Study live; 27 future methodologies registered as planned (ADR-0009).
- **Process Study / Process Mapping** — swimlane maps with typed steps and flows, graph validation, publishing and versions, case capture, lead time / processing / waiting / handoffs / rework analysis and KPIs (ADR-0010).
- Study lifecycle with 10 statuses and server-side guards; 9 study-team roles.
- Locations master data; distance and material on observations; distance in motion analysis.
- Configurable rating (per observation, study level, none) and allowance (percent, fixed seconds, none, per-element overrides) methods.
- Work-sampling productive / support / waiting / idle shares and utilisation with confidence intervals.
- Bottleneck analysis labelled measured / potential / AI-suggested; demand per hour.
- KPI applicability by methodology and industry; 16 new KPIs including process KPIs.
- Opportunity engine (labour, capacity, time, custom) kept separate from realised and verified benefits.
- Finding confidence and root-cause status; recommendation risk and AI / human-approved flags; action statuses open → assigned → in progress → blocked → completed → validated → closed, priority, comments with evidence.
- Healthcare industry profile; `regulated` flag with prompt rule and `RegulatedLanguageGuard` for chemical, pharma and healthcare.
- Site dashboard; report sections for study team, data collection, process flow, bottlenecks and opportunities; analyst and version on report covers; methodology default report templates.
- Path-based workspace addresses `/{workspace}/…` (ADR-0011).
- **Product UI**: dashboards (my work, programme, sites), projects, study wizard with the methodology picker, study detail (lifecycle, team, observations, analysis, KPIs, patterns & AI, findings, reports), tablet-first capture with offline queue, swimlane map editor, process library with industry-library import, findings with evidence and opportunities, actions kanban, reports, AI review, master data, templates, KPI builder, AI settings; navy semantic tokens; workspace vocabulary (`useTerms`).
- Demo scenarios A–E seeded through the public API (chemical, pharma, paper, automotive, healthcare).
- Tests: Study Engine suite, five-industry acceptance test, demo seeding test, extended cross-tenant suite; Vitest units; Playwright E2E for the Definition-of-Done workflow, onboarding, customer review and four industries.
- Docs: `docs/methodologies/`, `docs/industry-configuration/` (generated), Study Engine architecture, API endpoint reference and OpenAPI (generated and validated), ADR-0009 to 0011, demo scenarios.

### Fixed
- No `composer.lock` in the repository: now committed (114 packages pinned to the exact tags and commits in use) so Docker and CI builds are reproducible.
- `studies.status` too short for the new statuses; process-map client keys hitting UUID lookups; analysis label cache shared across tenants within one process; progress endpoint failing on an ambiguous column; long pattern fingerprints overflowing; malformed descriptions in the hand-written OpenAPI responses.

### Changed
- Action statuses migrated (`done` → `completed`, `verified` → `validated`).
- Analysts and industrial engineers on a study team may manage the study; SMEs may update actions they own.

## [0.11.0] — 2026-10-04 · Governed AI
Provider abstraction (fake, Anthropic, OpenAI-compatible), versioned prompts, grounding validator, pattern detectors, AI capabilities with human review, activity log and budget.

## [0.10.0] — 2026-10-04 · Reporting
Report engine (PDF, XLSX, CSV), server-side charts, narratives with approval, branding.

## [0.9.0] — 2026-10-04 · KPIs and improvement loop
KPI formula language and builder, findings with frozen evidence, recommendations, actions, benefits, dashboards.

## [0.8.0] — 2026-10-04 · Analysis engine
Time statistics, standard time, sample size, cycles, motion, value, delays, comparisons, work sampling, metric cache.

## [0.7.0] — 2026-10-04 · Operations to observations
Account lifecycle, operations master data, configuration engine and industry templates, process library, projects and studies, observation engine.

## [0.1.1] — 2026-10-03 · Foundation
Multi-tenancy with forced RLS, authentication, RBAC, organizations and hierarchy, audit, design system and app shell.
