# Phase 1 — Audit and Gap Analysis

**Date:** 2026-10-05 · **Input:** `docs/AI/PHASE_1_MASTER_PROMPT.md` (the "Configurable IE & OpEx Study Platform" prompt) · **Baseline:** repository at commit `eff7a2b` (foundation v0.1.1 + phases 02–11).

The uploaded `opexos-foundation-v0.1.1.zip` is byte-identical to commit `43b467c` of this repository (only build caches and two empty folders differ). Everything below is measured against the current repository, which already contains that foundation plus the work built since.

---

## 1. Current architecture

- **Backend:** Laravel 13 modular monolith (`app/Modules/*`), REST under `/api/v1`, one response envelope, policies per model, organization-scoped permissions.
- **Tenancy:** shared schema; tenant bound from the bearer token; `TenantScope` fails closed; PostgreSQL row-level security **forced** on every tenant table; jobs re-bind the tenant (`TenantAware`); files under `tenants/{id}/…` with signed, audited URLs.
- **Configuration over code:** versioned industry templates (JSON, schema-validated) materialise org levels, process levels, classification schemes (with *semantics* the engines reason on), terminology, custom fields, KPIs and report templates. Generic, Chemical, Pharma, Pulp & Paper and Automotive templates exist.
- **Engines:** observation engine (immutable raw data, corrections supersede, idempotent offline-safe capture), analysis engine (pure calculation classes + cached snapshots), KPI formula language (parser → AST → evaluator, no `eval`), improvement loop, report engine (dompdf/OpenSpout), governed AI (provider abstraction, grounding validator, human review).
- **Frontend:** React 19 + TypeScript + Vite + Tailwind 4 shell (auth, organizations, users, roles, audit). **No product screens beyond the foundation.**

## 2. Feature inventory

| Area | State |
| --- | --- |
| Auth, sessions, invitations, password reset, RBAC (9 roles, 50 permissions) | ✅ |
| Tenancy + RLS + cross-tenant suite over every table and endpoint | ✅ |
| Organizations, configurable org hierarchy | ✅ |
| Equipment, teams, shifts (incl. midnight-crossing), operators (privacy), batches, CSV import | ✅ |
| Industry templates + library import, terminology, classifications, custom fields | ✅ |
| Process builder (configurable levels, library) | ✅ |
| Projects, studies, members, batches, study elements | ✅ |
| Observation engine (stopwatch/continuous/manual/sampling, multi-observer, sessions, corrections, voids, quality flags, attachments) | ✅ |
| Time study analysis (stats, outliers, rating, allowance, standard time, sample size, cycles, control limits) | ✅ |
| Motion / value / delay analysis, group comparisons (Welch) | ✅ |
| Work sampling (plans, random slots, Wilson intervals) | ✅ |
| KPI engine + builder + history | ✅ |
| Findings (frozen evidence) → recommendations → actions → benefits | ✅ |
| Dashboards (executive, consultant, project, study) | ✅ API |
| Reports PDF / XLSX / CSV, branding, white-label | ✅ |
| AI (5 capabilities, fake + 2 real drivers, grounding, review, audit) | ✅ |
| Product UI (capture, analysis, findings, reports, portal) | ❌ |

## 3. Gap analysis against the Phase 1 prompt

| § | Requirement | Gap | Decision |
| --- | --- | --- | --- |
| 5–6 | Study Engine with a **Methodology Registry** | Method is a closed column (`time/motion/time_motion/work_sampling`); behaviour is spread across services. | Add `App\Modules\Methodology` registry: each methodology declares category, inputs, observation schema, calculations, KPIs, visualisations, finding rules, report template, AI instructions, industries. Live: Time Study, Motion Study, Time & Motion, Work Sampling, **Process Study**. 30 future methodologies registered as *planned* (visible, not selectable). Studies store the methodology code. |
| 8 | Study status lifecycle (Draft … Archived) | 5 statuses. | Ten statuses + cancelled, with guarded transitions; capture open in planned/scheduled/in progress; results visible to customers from *review*. |
| 9 | Study team roles | 3 roles. | Nine roles (PM, lead, IE, observer, analyst, SME, customer representative, reviewer, approver). |
| 10, 16 | Observation context incl. **location** | No locations entity. | `locations` master data (tree under an org unit); `location_id` on observations; analysis dimension. |
| 12 | Configurable rating and **allowance methods** (fixed or %) | Percentage only. | `allowance_method` = percent / fixed_seconds / none, per-element overrides; rating method = per_observation / study_level / none. Calculation shown step by step. |
| 13 | Motion: distance, object/material, workstation | Missing. | `distance_m`, `material` on observations; workstation = location. Distance totals in motion analysis. |
| 14 | Work sampling: utilisation, idle %, support % | Working share only. | Category semantics drive productive / support / idle / waiting shares + KPIs. |
| 15 | **Process Study / mapping** with swimlanes, step types, handoffs, rework | Missing. | `process_maps`, `process_map_lanes`, `process_map_steps` (start, end, activity, decision, handoff, wait, approval, rework, loop), `process_map_flows`. Process-study observations reference map steps; analysis computes lead time, processing time, waiting, handoffs, rework per case. Reusable for future VSM / process mining. |
| 18 | KPI: applicable methodology / industry; process KPIs | Missing fields and variables. | Columns + new formula variables (median cycle time, utilisation, productive/idle/support %, lead time, processing time, handoff count, rework count). |
| 19 | Bottlenecks: measured vs potential vs AI-suggested | One detector, unlabeled. | `bottleneck` analysis with explicit `basis` per candidate; AI suggestions shown separately. |
| 20 | Finding confidence, root-cause status | Missing. | Columns added. |
| 21 | Recommendation risk, human-approved flag | Missing. | `risk`; `human_approved` derived from approval. |
| 22 | Actions: Assigned, Blocked, Closed, priority, comments, evidence | Different statuses. | Statuses migrated (done→completed, verified→validated) + assigned/blocked/closed, priority, comments with attachments. |
| 23 | Opportunity engine (estimated / target / realised / validated) | Benefits only. | `opportunities` with formula types (labour, capacity, custom) computed on the server; benefits keep target / realised / validated. |
| 25 | Regulated-industry AI language | Not enforced. | Templates flag `regulated`; AI output asserting compliance/safety verdicts is rejected; prompts instruct "potential observation for review". |
| 26–27 | Healthcare profile + Scenario E | Missing. | Healthcare template (departments, patient journey, staff roles) + process-study demo. |
| 29 | Site dashboard | Missing. | Added. |
| 31 | `domain.com/customer-company` routing | Subdomain + header only. | Path-based workspace routes in the web app (`/w/{slug}/…`) mapping to the existing tenant resolution. |
| 36 | Report: study team, data collection, version, analyst | Partly. | Sections added; every report carries version and data source. |
| 40 | Frontend + E2E | Product UI missing. | Build all product screens; Vitest + Playwright E2E for the Definition-of-Done flow. |
| 46 | Five demo scenarios | Seeder covers foundation only. | Demo seeder for all five scenarios through the production actions. |
| 48 | docs/methodologies, docs/industry-configuration | Missing folders. | Added. |

## 4. Database / domain-model gaps
New tables: `locations`, `process_maps`, `process_map_lanes`, `process_map_steps`, `process_map_flows`, `opportunities`, `action_comments`. Changed: `studies` (methodology code, statuses), `study_members` (roles), `observations` (location, distance, material, map step), `kpi_definitions` (methodologies, industries), `findings` (confidence, root-cause status), `recommendations` (risk), `actions` (statuses, priority). All new tenant tables get forced RLS and join the isolation suite.

## 5. Frontend gaps
Everything after the foundation: workspace path routing, study wizard with methodology picker, capture UI (timer, large targets, keyboard, offline queue), process-map editor with swimlanes, analysis/KPI/patterns views, findings/recommendations/actions/board, reports, AI review queues, dashboards (consultant, executive, site, study), customer portal, settings (templates, classifications, KPIs, branding, AI).

## 6. Backend / API gaps
Methodology registry API, process maps API, locations API, opportunities API, action comments, site dashboard, bottleneck analysis, process-study analysis.

## 7. Security gaps
None open in existing code (RLS forced everywhere, isolation suite green). New tables must follow the same pattern; regulated AI language guard is new.

## 8. Testing gaps
Frontend product tests and Playwright E2E; process-study calculations; methodology registry; cross-industry acceptance test over five industries.

## 9. Documentation gaps
`docs/methodologies/`, `docs/industry-configuration/`, Study Engine and Methodology Registry architecture, updated domain model and API.

## 10. Implementation sequence
1. Methodology registry + study lifecycle + team roles (domain refactor, migrations, tests).
2. Locations + observation context (location, distance, material).
3. Time-study calculation configuration (rating / allowance methods).
4. Process Study: maps, lanes, steps, flows, capture, analysis, KPIs.
5. Work-sampling shares; bottleneck basis; KPI metadata and variables.
6. Improvement lifecycle changes (finding/recommendation fields, action statuses, comments, opportunities).
7. Healthcare profile, regulated-language guard, site dashboard, report sections.
8. Cross-industry acceptance test (five industries, same engine).
9. Demo seeder (scenarios A–E).
10. Frontend product UI, Vitest, Playwright E2E.
11. Documentation, CI, packaging.

## 11. Outcome (2026-10-05)

Every gap in §3 is closed; the sequence in §10 was followed. Notes on decisions taken along the way:

| Gap | Result |
| --- | --- |
| Methodology Registry | `config/methodologies.php` (5 live, 27 planned) drives settings, analyses, detectors, KPI applicability, default report template and AI context — ADR-0009, [architecture/08-study-engine.md](../architecture/08-study-engine.md). Method keys kept (`time` …) with display codes (`TIME_STUDY` …) to avoid rewriting stored data. |
| Lifecycle, team roles | 10 statuses + cancelled with server-side guards; 9 team roles; analysts and IEs on the team may manage the study; reviewers sign off. |
| Locations, motion context | `locations` master data; `location_id`, `distance_m`, `material` on observations; distance in motion analysis and KPIs. |
| Rating / allowance methods | per-observation, study-level or none; percent, fixed seconds or none, with per-element overrides; every intermediate figure returned. |
| Work sampling | productive / support / waiting / idle shares and utilisation with Wilson intervals; KPIs. |
| Process Study | Swimlane maps with typed steps and flows, graph validation, publish/versioning, case capture, lead/processing/waiting/handoff/rework analysis — ADR-0010. Decision re-passes are not counted as rework. |
| KPI metadata | `methodologies`, `industries`, `data_source`; 16 new KPIs incl. process KPIs. |
| Bottlenecks | Measured / potential / AI-suggested, never mixed. |
| Findings, recommendations, actions | Confidence, root-cause status, risk, AI/human-approved flags, 8 action statuses with comments and evidence, priority. |
| Opportunities | Labour, capacity, time and custom formulas with their basis, always labelled as estimates; separate from realised/verified benefits. |
| Regulated AI language | `regulated` templates + prompt rule + `RegulatedLanguageGuard` (`rejected_policy`). |
| Healthcare profile, scenario E | Healthcare template; Patient Registration Process Study demo. |
| Site dashboard | `GET /dashboards/sites/{orgUnit}` + UI (studies by methodology, KPI highlights, findings, actions, estimated opportunities vs realised benefits). |
| Customer URLs | `/{workspace}/…` — ADR-0011. |
| Reports | Study team, data collection, process flow, bottlenecks and opportunities sections; analyst and version on the cover; methodology default templates. |
| Frontend + E2E | All product screens; 30 Vitest and 14 Playwright tests incl. the Definition-of-Done flow, onboarding and four industries. |
| Demo data | Scenarios A–E seeded through the public API. |
| Docs | `methodologies/`, `industry-configuration/` (generated), Study Engine architecture, ADR-0009–0011, API endpoint reference + OpenAPI (generated, validated), updated domain model, database, security, UX, testing, deployment and development docs. |

Bugs found and fixed while closing the gaps: `studies.status` column too short for the new statuses; process-map client keys hitting UUID lookups; analysis label cache leaking across tenants in long-running processes; progress endpoint ambiguous column; long pattern fingerprints overflowing; methodology report template unused; UI offering status moves the server would refuse; KPI cards duplicating units.

Not done in this environment (needs external parties or infrastructure): third-party penetration test, load test at production scale, real AI provider runs (drivers are implemented and tested against mocked HTTP), CI execution on GitHub (workflow committed).
