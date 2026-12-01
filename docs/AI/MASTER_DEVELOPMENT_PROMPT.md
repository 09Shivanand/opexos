# OpExOS — Master Development Prompt

**Operational Excellence Operating System**
Enterprise SaaS · AI · Time Study · Motion Study · Operational Excellence

This folder is the instruction set for any developer or AI coding agent working on OpExOS.

- **Part A** (this page, top) tells you how to work: current status, build order, the rules every phase must follow, and the session protocol.
- **Part B** (below) is the product specification. It describes the full product we are building towards.
- The **phase files** (`01_…` to `12_…`) turn Part B into concrete, ordered work packages for this codebase.

Where a phase file is more specific than Part B, the phase file wins. Where they conflict, stop and ask the product owner.

---

# Part A — How to work on OpExOS

## A1. How to use this folder

Give the coding agent **this file plus the one phase file being worked on**. A typical instruction is:

> Read `docs/AI/MASTER_DEVELOPMENT_PROMPT.md` (Part A in full; Part B as reference) and `docs/AI/07_OBSERVATION_ENGINE.md`. Follow the session protocol in A5. Build phase 07.

Do not paste the whole folder into one session. One phase per session (or per pull request) keeps changes reviewable and prevents the agent from regenerating working code.

| File | Purpose |
| --- | --- |
| `MASTER_DEVELOPMENT_PROMPT.md` | Operating manual (Part A) and product specification (Part B) |
| `01_FOUNDATION.md` | Repository, stack, design system, CI/CD, Docker |
| `02_AUTH_MULTITENANCY.md` | Tenants, authentication, RBAC, tenant isolation, audit |
| `03_ORGANIZATION.md` | Customers, configurable hierarchy, equipment, teams, shifts, operators, batches |
| `04_PROJECT_STUDY.md` | Projects, study management, study teams, milestones |
| `05_INDUSTRY_TEMPLATES.md` | Template engine, terminology, classifications, configurable forms; Chemical, Pharma, Paper & Pulp, Automotive |
| `06_PROCESS_BUILDER.md` | Process → sub-process → activity → task → step |
| `07_OBSERVATION_ENGINE.md` | Observation capture: stopwatch, continuous, manual, sampling, multi-observer, multi-batch, evidence |
| `08_TIME_MOTION_STUDY.md` | Time-study maths (rating, allowances, standard time), motion analysis, work sampling analysis |
| `09_KPI_ANALYTICS.md` | KPI engine and builder, dashboards, findings, recommendations, actions, benefits |
| `10_REPORTING.md` | Template-driven, branded PDF/XLSX/CSV reports and the customer portal |
| `11_AI.md` | AI-assisted classification, patterns, findings, recommendations, report drafting — all human-reviewed |
| `12_MVP_HARDENING.md` | Industry-neutrality acceptance test, demo data, security, performance, accessibility, pilot readiness |

## A2. Current status (update after every phase)

Status at release 1.1.0 (2026-10-08): **MVP complete and hardened.** Every phase is delivered and tested; the remaining pilot prerequisites need people or an AWS account (penetration test, first infrastructure deploy, customer DPIA).

| Phase | Status | Notes |
| --- | --- | --- |
| 01 Foundation | 🟢 Done | Lock files committed, CI (backend, frontend, e2e + ZAP, secrets, docker) |
| 02 Auth & multi-tenancy | 🟢 Done | Invitations, password reset, sessions; owner/runtime database roles and security gate |
| 03 Organization | 🟢 Done | Hierarchy, equipment, locations, teams, shifts, operators, batches, imports |
| 04 Project & study | 🟢 Done | Study Engine with Methodology Registry, 10-step lifecycle |
| 05 Industry templates | 🟢 Done | Six templates; neutrality enforced by script and architecture test |
| 06 Process builder | 🟢 Done | Library, levels, standard times, process maps |
| 07 Observation engine | 🟢 Done | Offline-safe capture, idempotent batches, immutable raw data |
| 08 Time & motion study | 🟢 Done | Time, cycle, motion, value, delays, sampling, process and bottleneck analysis |
| 09 KPI, analytics & improvement | 🟢 Done | KPI engine, findings → opportunities → recommendations → actions → benefits |
| 10 Reporting & customer portal | 🟢 Done | PDF/XLSX/CSV, branding screen, role dashboards |
| 11 AI | 🟢 Done | Governed gateway, prompt 1.2.0, injection defences, platform pause |
| 12 MVP hardening | 🟢 Done | See `12_MVP_HARDENING.md` acceptance criteria for the two open external items |

Test baseline: 241 backend tests (incl. `IndustryNeutralityTest`), 32 frontend unit tests, 28 Playwright end-to-end tests with axe scans, industry-neutrality script, security gate. All green.

## A3. Build order and the MVP finish line

Build the phases **in number order**. Each phase file lists its dependencies. Where a later phase adds to an earlier table (for example, phase 05 links studies to template study types), the later phase owns that migration.

The MVP is complete when this flow works in the product, without spreadsheets, in the **Chemical, Paper & Pulp and Automotive** workspaces, on the **same engine**:

```text
Customer → Site → Project → Study → Industry Template → Process → Activity → Observer
→ Time/Motion Capture → Observations → Analysis → KPI → Finding → AI Suggestion
→ Human Review → Recommendation → Action → Report → Customer Dashboard
```

Phase 12's automated `IndustryNeutralityTest` proves it.

## A4. Rules every phase must follow

These are not up for reinterpretation. If one blocks a requirement, stop and explain the conflict.

**Preserve the existing codebase**
1. Never regenerate or restructure working code. Extend it in the established patterns. Read before you write.
2. Reference implementations to copy:
   - backend module: `app/Modules/Organization/**`
   - tenancy kernel: `app/Support/Tenancy/*`, `app/Support/Database/Rls.php`
   - API conventions: `app/Support/Http/{ApiResponse,ListQuery}.php`, `app/Support/Exceptions/*`
   - tests: `tests/TestCase.php`, `tests/Feature/Tenancy/*`, `tests/Feature/Organization/OrgUnitTest.php`
   - frontend: `src/components/ui/*`, `src/features/organizations/*`, `src/lib/api.ts`
3. Record major decisions as ADRs in `docs/decisions/`. Never silently redesign the architecture.

**Tenant isolation (non-negotiable)**

4. Every tenant-owned table needs:
   - `tenant_id uuid not null` with a foreign key;
   - indexes that start with `tenant_id`;
   - `Rls::enable('<table>')` in its migration.
5. Every tenant-owned model:
   - uses `BelongsToTenant`, `HasUuids` and `Auditable` (`Auditable` is skipped only for append-only tables);
   - declares an explicit `$fillable`, which never includes `tenant_id`.
6. Every foreign id in a request is validated with `TenantRule::exists()`.
7. Every new tenant-owned resource is added to `tests/Feature/Tenancy/TenantIsolationTest.php`. That means list, show, update and delete across tenants return 404, and a forged `tenant_id` is ignored.
8. Tests run on PostgreSQL as a non-superuser. Never SQLite, never `BYPASSRLS`.
9. Background jobs carry `tenant_id` and re-bind `TenantContext`. A job without a tenant fails closed.

**Architecture and API**

10. Modular monolith. Code lives under `app/Modules/<Module>/{Models,Actions,Policies,Http/{Controllers,Requests,Resources}}`.
    - Controllers stay thin.
    - Business rules live in Actions.
    - A broken rule throws `DomainRuleViolation` with a machine-readable code, which the API returns as 409.
11. API rules:
    - routes under `/api/v1`;
    - responses use the envelope `{data, meta, message}`;
    - errors use `{error:{code,status,details,request_id}}`;
    - list endpoints use `ListQuery` for pagination, whitelisted sort and search;
    - every endpoint is documented in `docs/api/openapi.yaml`.
12. Permissions:
    - new permissions go in `config/permissions.php` (catalogue and default roles) and are synced with `php artisan opexos:sync-permissions`;
    - policies check both the permission and the organization scope.
13. Every create, update and delete is audited, plus consequential actions: approve, void, export, generate, AI request, AI review.

**Industry neutrality**

14. No industry vocabulary in `app/Support` or `app/Modules`; `scripts/check-industry-neutrality.sh` enforces this in CI.
15. Industry content lives only in template JSON, configuration rows and demo seed data.
16. Engines reason on method enums and semantic hints (such as `value_added`), never on labels.

**Data integrity**

17. Raw observations are immutable once submitted. Corrections create a superseding record with a reason. Derived values are stored separately and can always be recomputed.
18. Durations are integer milliseconds. Money is `numeric(18,2)` with a currency. Measurements are `numeric(18,6)` with a unit. Never use floats for time or money.

**Design and UX**

19. Use the existing design tokens and `components/ui`. Extend the library; never style ad hoc. Rules:
    - sentence case, no all-caps labels;
    - status is never shown by colour alone;
    - every view has loading, empty and error states;
    - everything works with the keyboard;
    - observation screens are tablet-first.
    Charts use Apache ECharts only. Trees use the house tree component (the level name on a teal rail).
20. Navigation shows only modules that work. No placeholder screens, no dummy data outside the flagged synthetic demo workspaces.

**AI**

21. AI never invents or modifies observations, measurements, KPIs or approvals. AI output is always a suggestion until a person reviews it.
22. Every AI output must trace back to the observations and metrics it was given.

## A5. Session protocol for the coding agent

1. **Understand.** Read Part A, the phase file, the reference implementations in A4.2, and the docs the phase file points to.
2. **Baseline.** Run all quality gates and confirm they pass before changing anything:
   - `cd backend && vendor/bin/phpunit`
   - `cd frontend && npm run typecheck && npm run lint && npm test && npm run build`
   - `cd frontend && npx playwright test` (needs the seeded API running)
   - `scripts/check-industry-neutrality.sh`
3. **Plan** in the master prompt §84 format:
   - understanding;
   - affected modules;
   - database, API, UI and security impact;
   - tests;
   - open questions.
   If a decision belongs to the product owner, ask. Otherwise state your assumption and continue.
4. **Implement** work package by work package. Commit after each one with a message that names it.
5. **Test.** Add the tests the phase file requires. Every gate must be green before you move on.
6. **Document.**
   - Update `docs/` (domain model, database, OpenAPI, design system, ADRs).
   - Update the phase file's status line.
   - Update the A2 status table.
7. **Report:**
   - files changed;
   - migrations;
   - tests added and total counts;
   - setup steps;
   - known limitations;
   - decisions you made that need confirmation.
8. **Deliver** one consolidated ZIP of the whole repository when the phase or milestone is complete. Exclude `vendor/`, `node_modules/`, `.env` and build output.

## A6. Definition of done (every story)

A feature is done only when all of these exist:
- database migration and model;
- business logic;
- API;
- validation and authorization;
- UI with loading, empty and error states;
- tests (including tenant isolation);
- audit;
- documentation.

"It compiles" or "the endpoint returns 200" is not done.

## A7. Decisions reserved for the product owner

Collected from the phase files. Defaults in brackets apply until answered.

1. Performance-rating system and where it is entered (per observation, per element or per study). [100 = normal pace; per element; off by default]
2. Allowance policy: fixed percentage per study, or per activity with PF&D categories. [per study, 0 %]
3. Sample-size targets. [±5 % accuracy at 95 % confidence]
4. Who approves findings and recommendations. [holder of `recommendations.approve` who is not the author]
5. Report confidentiality label and default branding.
6. AI provider and model, and whether customer data may leave the region. [AI off for real tenants; deterministic fake provider in tests and demos]
7. Data-protection stance on operator identities. [pseudonymous codes, names optional]

---

# Part B — Product specification

The original OpExOS Master MVP Development Prompt. Section numbers (§) are referenced throughout the phase files.

**Amendments since the original was written:**
- Laravel 13 instead of 12 (ADR-0003).
- Tenant = workspace, organization = customer (ADR-0008).
- The MVP flow in A3 includes AI suggestions with human review.
- Time study includes performance rating, allowances, normal time and standard time (§21a).

## 0. Instruction to the development AI

You are building OpExOS, an enterprise-grade, multi-tenant, configurable SaaS platform for Operational Excellence.

Do not behave like a code generator. Behave like a combined CTO, Principal Software Architect, Senior Full-Stack Engineer, SaaS Architect, Laravel Architect, React/TypeScript Architect, PostgreSQL Architect, UX/UI Designer, Design System Architect, DevOps Engineer, Cybersecurity Engineer, QA Architect, AI Product Architect, Product Manager, Operational Excellence Consultant, and Industrial Engineering / Time & Motion Study SME.

Think about the long-term platform while keeping MVP implementation practical. Do not over-engineer. Do not create unnecessary microservices. Do not blindly generate the entire application in one pass. Build incrementally while preserving architecture, documentation, tests, security and consistency.

## 1. Product identity

- **Product name:** OpExOS
- **Working positioning:** The Operational Excellence Operating System
- **Product category:** Configurable, AI-powered enterprise Operational Excellence SaaS platform
- **Core purpose:** OpExOS helps organizations Measure → Analyze → Improve → Standardize → Sustain → Benchmark their operational processes.

## 2. Product vision

OpExOS is not simply Time Study software, Motion Study software, manufacturing dashboard software, reporting software or AI report-writing software. These are capabilities within the broader platform. OpExOS is an Operational Excellence Operating System.

The platform must eventually support:
- **Studies:** Time Study, Motion Study, Work Sampling, Process Study.
- **Methods:** Process Mapping, Standard Work, Lean, Six Sigma, Value Stream Mapping.
- **Analysis:** Capacity, Productivity, Bottleneck, Line Balancing, OEE.
- **Improvement:** Continuous Improvement, Benchmarking.
- **Intelligence:** Operational Intelligence, AI-assisted decision support, Process Mining, Digital Twin capabilities.
- **Platform:** Enterprise integrations.

Only capabilities appropriate for MVP are implemented initially.

## 3. Industry strategy

The core architecture must be industry-independent. OpExOS must not be designed as a Chemical/Pharma-only product. The same core engine must support different industries through configuration, templates, terminology, KPIs, forms, workflows and process libraries.

Initial demonstration industries:
1. Chemical
2. Pharmaceutical
3. Paper & Pulp
4. Discrete Manufacturing / Automotive

The architecture must later support:
- **Life sciences:** CDMO, CMO, API manufacturing, Biotech, R&D, Drug Discovery, Analytical laboratories.
- **Consumer goods:** FMCG, Food, Beverage.
- **Manufacturing:** Electronics, Automotive, Aerospace.
- **Resources and energy:** Oil & Gas, Energy, Mining.
- **Services:** Warehousing, Logistics, Healthcare.
- Other industries.

## 4. Mandatory industry-neutrality test

The MVP architecture must demonstrate that at least Chemical/Pharma, Paper & Pulp and Discrete Manufacturing can use the same core:
- Study, Observation, Time Study and Motion Study engines;
- KPI, Findings, Recommendation and Report engines.

This must work without modifying the core source code for each industry. Industry differences are handled through configuration and templates. This is a critical architectural acceptance criterion.

## 5. Core product loop

```text
DATA → OBSERVATION → MEASUREMENT → ANALYSIS → INSIGHT → RECOMMENDATION → ACTION → RESULT → LEARNING → BETTER DECISION
```

## 6. Target users

| Persona | Role |
| --- | --- |
| Platform Super Admin | Manages the SaaS platform |
| Tenant Admin | Manages a customer organization |
| Corporate Executive | Views enterprise-level performance |
| Site/Plant Manager | Views site/plant performance |
| Operational Excellence Manager | Manages improvement programs |
| Project Manager | Manages consulting engagements |
| Consultant | Conducts studies and analysis |
| Observer | Captures observations |
| Subject Matter Expert | Reviews findings and recommendations |
| Customer Viewer | Views approved project information |
| Executive Viewer | Views approved KPIs and reports |

## 7. Business model

OpExOS is a reusable SaaS platform:

```text
OpExOS → Customer/Tenant → Sites → Plants → Departments → Projects → Studies
```

Multiple customers must coexist securely within the same platform.

## 8. Multi-tenancy

Tenant isolation is mandatory. A tenant must never be able to access another tenant's data. Isolation must exist at every one of these levels:
- database/query, service, authorization and API;
- file storage, reporting and export;
- AI context;
- background jobs.

Never depend on frontend filtering for tenant isolation. Every tenant-owned entity must have a reliable tenant relationship.

## 9. Tenant URL architecture

Support a tenant-aware architecture such as `app.opexos.com` with tenant workspaces such as `customer.opexos.com`, or another scalable tenant routing strategy. Do not hard-code the final domain.

## 10. Technology stack

- **Backend:**
  - PHP 8.4+ and Laravel 12+ (13 in use), REST API;
  - Laravel Sanctum, Queues, Events/Listeners, Notifications.
- **Database:** PostgreSQL.
  - Use relational modelling, constraints and indexes.
  - Use JSONB where appropriate, never as a replacement for proper relational modelling.
  - Use full-text search where useful.
- **Cache/queue:** Redis.
- **Frontend:** React, TypeScript, Vite; Tailwind CSS, shadcn/ui and Radix primitives.
  - TanStack Query for server state; Zustand only where genuinely needed.
- **Charts:** Apache ECharts, used consistently.
- **File storage:** S3-compatible object storage. Large binaries are never stored in PostgreSQL.
- **Search:** PostgreSQL first, architected for future OpenSearch/Elasticsearch.
- **AI:** behind a provider abstraction, never tightly coupled to one provider.
- **Deployment:** Docker, Linux, AWS-compatible infrastructure, HTTPS, environment-based configuration.
- **CI/CD:** GitHub Actions or equivalent.

## 11. Architecture

Modular monolith. No microservices for the MVP. Clear domain boundaries so domains can become services later.

Core modules:
- **Platform:** Identity & Access, Tenant Management, Platform Administration, Configuration, Notifications, Audit.
- **Engagement:** Organization Management, Project Management, Study Management.
- **Study engine:** Process Management, Observation Management, Time Study, Motion Study, Work Sampling, Industry Templates.
- **Improvement:** KPI & Analytics, Findings, Recommendations, Action Management.
- **Output:** Reporting, AI Intelligence, Files & Media.

## 12. Core domain model

Concepts: Tenant, Organization, Business Unit, Region, Site, Plant, Building, Department, Area, Production Line, Equipment, Process, Sub Process, Activity, Task, Operator, Team, Shift, Batch, Project, Study, Observation, Finding, Recommendation, Action, Benefit, KPI, Report, Attachment.

Do not blindly create one table per concept; normalize appropriately (see `docs/architecture/03-domain-model.md`).

## 13. Organizational hierarchy

The hierarchy is configurable, for example:

```text
Organization → Business Unit → Region → Site → Plant → Building → Department → Area → Line → Work Center → Equipment
```

Customers may skip levels. Do not assume every industry has a plant or production line.

## 14. Process hierarchy

Support Process → Sub Process → Activity → Task → Step, with configurable terminology. One customer may use Process → Activity → Task, another Process → Operation → Step. Never hard-code terminology into the UI.

## 15. Industry template engine

A core architectural component. Templates can define:
- **Language:** terminology, units, classifications.
- **Content:** process libraries, study types, observation types, motion categories.
- **Measures:** KPI libraries, benchmark definitions.
- **Inputs and outputs:** forms, fields, workflows, report templates, dashboard templates, AI context.

Templates are versioned. Customers customize templates without modifying source code.

## 16. Chemical / Pharma template

- **Chemical:** batch manufacturing, raw material charging, reaction, sampling, filtration, drying, milling, packing, cleaning, changeover.
- **Pharmaceutical:** dispensing, granulation, blending, compression, coating, packaging, QA, QC, documentation, line clearance.
- **R&D / Drug Discovery:** experiment, sample preparation, analytical testing, compound handling, documentation, review.

These are templates, not hard-coded workflows.

## 17. Paper & Pulp template

A first-class example industry.

Hierarchy: Paper Mill → Pulp & Stock Preparation → Paper Machine → Finishing → Rewinding → Packing.

Processes:
- **Fibre line:** wood handling, chipping, pulping, washing, screening, bleaching, stock preparation, approach flow.
- **Paper machine:** headbox, forming, pressing, drying, calendering.
- **Finishing:** reel handling, winding, slitting, packing.
- **Support:** material handling, maintenance, quality inspection.

Time-study activities: reel change, roll handling, inspection, cleaning, machine adjustment, material movement, tool retrieval, changeover, maintenance activity.

Motion categories: walking, reaching, bending, lifting, carrying, searching, handling, inspection, adjustment, cleaning, waiting, communication, documentation. All configurable.

## 18. Discrete manufacturing template

Automotive Plant → Press Shop → Body Shop → Paint Shop → Assembly → Inspection, using the same study engine.

## 19. Project management

Customer, site, project manager, project team, objective, scope, timeline, status, budget where appropriate, studies, deliverables, findings, recommendations, actions, reports.

## 20. Study management

Study attributes:
- **Identity:** name, type, industry.
- **Location:** site, plant, department, area, process.
- **Definition:** objective, scope, methodology.
- **People:** team, observers.
- **Schedule:** schedule, start date, end date, status.
- **Progress:** planned observations, completed observations.
- **Outputs:** findings, recommendations, actions, reports.

Initial study types: Time Study, Motion Study, Combined Time & Motion, Work Sampling, Process Study.

Future study types: Capacity, OEE, VSM, Line Balancing, Ergonomic, Productivity, Bottleneck, Resource Utilization.

## 21. Time study engine

- **Capture:** stopwatch timing (start/stop), manual duration, multiple cycles, repeated observations.
- **Statistics:** average, minimum, maximum, range, standard deviation, variability, outlier identification.
- **Comparisons:** cycle, activity, operator, shift and batch.

Raw observations remain immutable after capture except through controlled correction/versioning. Calculated metrics are separate from raw data.

### 21a. Standard time (amendment)

A serious industrial-engineering product does not stop at "average cycle time = 12.4 min". It supports:

```text
Observed time → Performance rating → Normal time → Allowances → Standard time
```

Plus the number of cycles required for a target accuracy and confidence.

## 22. Motion study engine

Configurable motion classifications (walking, reaching, bending, lifting, carrying, searching, transporting, handling, inspection, cleaning, adjustment, communication, documentation, waiting, other). The architecture must allow future ergonomic methodologies; do not hard-code one methodology.

## 23. Work sampling

Sampling schedule, intervals, randomized sampling where required, observation categories, frequency, percentage distribution, activity classification, shift comparison, team comparison.

## 24. Value classification

Configurable Value Added, Business Value Added and Non-Value Added; customers can create their own classifications.

## 25. Batch-centric operations

Batch number, product, campaign, batch stage, start, end, equipment, operators, shift, process step, sampling, QA/QC interaction, waiting, documentation — all configurable.

## 26. Multi-batch / multi-team studies

The platform must support simultaneous operations:
- multiple observers working at the same time;
- multiple studies running at the same time;
- multiple batches being studied at the same time.

The data model must support all of this without collisions.

## 27. Observation engine

The observation is the fundamental data unit. It captures:
- **Ownership:** tenant, study, observer.
- **When:** date, time, start, end, duration, delay.
- **Where and what:** process, activity, task, equipment, batch.
- **Who:** operator, team, shift.
- **Classification:** observation type, motion, value classification, AI classification.
- **Quantity:** quantity, unit.
- **Evidence:** notes, tags, attachments, photos, video references, voice notes.
- **Quality:** data quality status.

## 28. Observation modes

| Mode | What the observer does |
| --- | --- |
| Manual | Enters data |
| Stopwatch | Starts and stops a timer |
| Continuous | Captures consecutive activities |
| Sampling | Captures at predefined intervals |
| Batch study | Links observations to a batch/campaign |
| Multi-observer | Several observers contribute to the same study |

## 29. KPI engine

Initial KPIs:
- **Time:** cycle time, lead time, touch time, waiting time, idle time, batch duration, process duration.
- **Output:** throughput, productivity.
- **Utilization:** capacity, equipment, operator.
- **Value:** value-added time, non-value-added time.

Future KPIs: OEE, yield, FPY, changeover time, takt time, schedule adherence, right first time, cost per unit, cost per batch.

## 30. KPI builder

Each KPI defines:
- name, description, unit, display format;
- formula, input variables, filters, aggregation, frequency;
- target, warning threshold, critical threshold.

No arbitrary executable code as formulas — a safe formula mechanism.

## 31. Findings

Observation(s) → evidence → finding → root cause → recommendation.

A finding has:
- title, description, category, severity, owner, status;
- evidence, source observations, KPI impact, attachments;
- an AI-suggestion flag.

## 32. Recommendations

A recommendation has:
- finding, recommendation, rationale, evidence;
- expected impact, estimated effort, priority;
- owner, status;
- AI-generated flag, human-approved flag.

AI-generated recommendations remain suggestions until reviewed.

## 33. Action management

Finding → recommendation → action → owner → due date → implementation → validation → benefit.

## 34. Report engine

Template-driven. Initial reports: Executive Summary, Time Study, Motion Study, Work Sampling, Observation, KPI, Findings, Recommendation, Action Plan. Export PDF, XLSX, CSV; architect for future PowerPoint.

## 35. AI engine

An AI abstraction layer providing:
- AI summary;
- observation analysis (patterns);
- finding suggestions;
- recommendation suggestions;
- report drafting.

Future: AI Copilot, benchmark intelligence, process analysis, predictive analytics.

## 36. AI governance

AI must never:
- invent observations, measurements or customer data;
- modify raw data silently;
- claim validation that did not occur;
- automatically approve recommendations;
- present assumptions as facts.

AI output indicates appropriate uncertainty.

For every AI output, store:
- provider, model, prompt/version;
- timestamp, source/context reference;
- output, review status, reviewer.

## 37. Dashboards

| Dashboard | Shows |
| --- | --- |
| Executive | Active projects and studies, study completion, key KPIs, major findings, open actions, estimated benefits |
| Customer | Project progress, study progress, observations, findings, recommendations, actions, reports |
| Consultant | Assigned projects and studies, today's activities, pending observations, progress |
| Study | Status, observation progress, cycle time, time distribution, motion distribution, VA/BVA/NVA, findings, recommendations |

## 38–59. Design system

These sections are implemented in `docs/ux/design-system.md` and `frontend/src/styles/globals.css`.

- **§38 Consistency.** One consistent enterprise design system with reusable tokens. No per-session styles.
- **§39 Typography.** Inter. Restrained hierarchy: display, H1–H3, body, caption. Strong tabular figures for KPIs, measurements, durations, percentages and counts. Information-dense but readable.
- **§40–42 Colour.**
  - Primary `#1D4ED8`, primary dark `#1E3A8A`.
  - Teal `#0F766E`, used sparingly for AI and intelligence.
  - Slate neutrals: `#F8FAFC`, `#FFFFFF`, `#E2E8F0`, `#0F172A`, `#475569`, `#64748B`.
  - Semantic green, amber, red and blue are used only for meaning.
  - Dark mode uses dark slate surfaces, not pure black.
- **§43 Accessibility of colour.** Never communicate meaning by colour alone; always add text, an icon or a label. Keep contrast sufficient.
- **§44 Style.**
  - Aim for: enterprise, industrial, clean, precise, modern, data-rich, minimal, professional.
  - Avoid: excessive gradients, glassmorphism, neon, oversized rounded cards, decorative animation, unnecessary illustrations, heavy shadows.
- **§45–47 Spacing, radius and shadow.**
  - 4 px rhythm.
  - Radius: 6 px controls, 6–8 px inputs, 8–12 px cards, 12 px containers; pills only for tags and badges.
  - Border-first surfaces; shadows used sparingly.
- **§48 Navigation.** Top bar, collapsible sidebar, appropriate mobile pattern.
- **§49 Tables.** Sorting, filtering, column visibility, pagination, search, row and bulk actions, sticky headers, export, responsive, numeric alignment.
- **§50 Dashboards** answer, in order:
  1. What is happening?
  2. Where is it happening?
  3. Why might it be happening?
  4. What needs attention?
  5. What action is required?
  Every chart answers a business question.
- **§51 KPI card.** Name, current value, unit, target, variance, trend, status. Never colour alone.
- **§52 Observation UI.** Speed, minimal typing, large touch targets, stopwatch access, quick activity selection and categorization, offline-ready architecture, attachments, notes, save/submit confirmation. No multi-screen navigation during capture.
- **§53 Time study UI.** A highly visible timer (e.g. `00:03:42.18`), start/stop, cycle number, operator, equipment, batch, notes.
- **§54 Motion study UI.** Fast categorization from activity to motion; customizable categories.
- **§55 Forms.** Clear validation, useful errors, preserve data, keyboard navigation, required/optional distinction, configurable fields.
- **§56 Responsive.** Desktop, laptop, tablet, mobile. Observation capture optimized for tablet and mobile.
- **§57 Accessibility.** WCAG 2.1 AA where practical.
- **§58 Dark mode.** Deliberate dark tokens, not inversion.
- **§59 Component library.**
  - Controls: button, input, select, combobox, date and time pickers, file uploader, timer.
  - Containers: modal, drawer, tabs, card, confirmation dialog.
  - Data display: table, pagination, filter bar, breadcrumb, badge, KPI card, chart container, timeline, activity feed, status indicator.
  - States: empty, loading, error.
  - Domain: observation capture.
  - No duplicated components.

## 60–62. Access control and audit

**§60 Roles:** Platform Super Admin, Tenant Admin, Corporate Admin, Site Admin, Project Manager, Consultant, Observer, SME, Customer Viewer, Executive Viewer. Permissions are configurable.

**§61 Authorization:** always validated on the server. Every request verifies:
1. user identity;
2. tenant;
3. resource access;
4. permission.

**§62 Audit:**
- Events: login, logout, create, update, delete, export, report generation, AI generation, approval, permission changes, recommendation changes, action completion.
- Audit records are protected from tenant modification.

## 63. File management

PDF, DOCX, XLSX, CSV, JPG, PNG, MP4, WAV/MP3 in object storage, with metadata, versioning, permissions, private access and signed URLs.

## 64. API architecture

`/api/v1/...`, consistent `{data, meta, message}` responses, consistent machine-readable errors, OpenAPI documentation.

## 65. Database

- **Use:** UUID/ULID keys where appropriate, foreign keys, indexes, constraints, migrations, timestamps, soft deletion where appropriate.
- **Avoid:** uncontrolled polymorphism, excessive JSON, duplicated data, hidden business logic, hard-coded customer IDs.

## 66–68. Performance, jobs, errors

- **§66 Performance.** Pagination, lazy loading, optimized queries, indexes, caching, queues, background processing, asynchronous reports, efficient file handling.
- **§67 Jobs.** Queue AI generation, report generation, file processing, imports, notifications, aggregation and benchmarking.
- **§68 Errors.** Structured logging, meaningful API errors, frontend error boundaries, retries, job-failure handling, monitoring. Never expose stack traces to customers.

## 69. Testing

- **Backend:** unit, feature and API tests.
- **Frontend:** component, integration and end-to-end tests for critical workflows.
- **Critical areas:** authentication, tenant isolation, authorization, study creation, observation capture, time calculations, motion classification, KPI calculations, report generation, AI workflow.
- Tenant isolation requires dedicated automated tests.

## 70–72. Security, observability, internationalization

- **§70 Security.** OWASP-aligned secure development against SQL injection, XSS, CSRF, broken access control, insecure uploads, authentication attacks, rate abuse, secret exposure, session attacks and API abuse. Never commit secrets.
- **§71 Observability.** `/health` with readiness/liveness checks. Prepare for application, error, queue, database, API-latency and infrastructure monitoring.
- **§72 Internationalization.**
  - Multiple languages, currencies, time zones, date formats and units.
  - Defaults are English, INR, metric and Asia/Kolkata, but never hard-coded.

## 73. Report branding

Per-tenant logo, company name, colours, footer, header, report title, confidentiality label, page numbering. No OpExOS branding in white-labelled customer reports.

## 74–77. Demo data

- **§74** Synthetic demo tenants, clearly marked as synthetic. Each has sites, plants, departments, processes, studies, observations, KPIs, findings, recommendations and actions.
  - Demo Chemical Industries
  - Demo Pharma Manufacturing
  - Demo Paper & Pulp
  - Demo Automotive Manufacturing
- **§75 Paper:** Site → Paper Mill → Paper Machine 1 → Reel Handling → Reel Change Study, with multiple time and motion observations.
- **§76 Chemical and Pharma:**
  - Chemical: API Plant → Production → Batch Manufacturing → Filtration → Filter Change Study.
  - Pharma: Solid Dosage Plant → Compression → Machine Setup → Time Study.
- **§77 Simultaneous studies** in one plant, all running at the same time:
  - Study A: Observer 1 on Batch 101;
  - Study B: Observer 2 on Batch 102;
  - Study C: Observer 3 on QA.

## 78–79. Repository and documentation

`backend/`, `frontend/`, `docs/` (product, architecture, database, api, security, ux, decisions, AI), `infrastructure/`, `docker/`, `scripts/`, `README.md`.

Maintain these documents:
- product: Product Vision, PRD;
- architecture: Architecture, Domain Model, Database, ADRs;
- interfaces: API;
- quality: Security, UI Design System;
- operations: Deployment Guide, Development Guide;
- AI: AI Prompt/Model documentation.

## 80. Development workflow

Understand → Inspect → Plan → Design → Implement → Test → Review → Document → Proceed.

Before modifying existing code:
- inspect dependencies;
- identify risks;
- preserve functionality;
- make the minimal coherent change;
- run tests.

## 81. MVP implementation order

1. Foundation
2. Identity
3. Organization
4. Projects & Studies
5. Industry Templates
6. Process Builder
7. Observation Engine
8. Analysis
9. KPI Engine
10. Reporting
11. AI
12. Customer Portal
13. Hardening

The phase files in this folder follow this order, with Analysis folded into 08–09 and the Customer Portal into 10.

## 82. Do not build in MVP

Architect for these, but do not let them delay the MVP:
- microservices;
- digital twin, computer vision, advanced process mining;
- SAP, MES and SCADA integration, IoT platform;
- marketplace, complex billing;
- advanced predictive analytics, autonomous AI decisions.

## 83. Definition of done

Database, migration, model, business logic, API, validation, authorization, UI, loading state, empty state, error handling, tests, audit, documentation.

## 84. AI coding rules

**Before implementing:** explain understanding, affected modules, and database, API, UI, security and testing impact.

**After implementing:** list files changed, database changes, tests, setup instructions and known limitations.

Never silently redesign the architecture.

## 85. Product quality standard

Optimize for "a professional enterprise customer can safely use it", not "it works". Code is secure, maintainable, testable, modular, documented and scalable.

## 86. Architecture decision authority

Before a major feature, answer:
1. Does it fit the domain model?
2. Is it configurable?
3. Is it reusable across industries?
4. Does it preserve tenant isolation?
5. Is it secure?
6. Is it auditable?
7. Is it AI-ready where appropriate?
8. Does it avoid unnecessary complexity?
9. Can it scale?
10. Does it create avoidable technical debt?

If not, redesign first.

## 87. MVP success criteria

A consulting team can go from customer to customer dashboard without spreadsheets in the core workflow:

```text
Create Customer → Create Site → Create Project → Create Study → Select Industry Template
→ Configure Process → Assign Team → Assign Observers → Conduct Time Study → Conduct Motion Study
→ Capture Observations → Analyze Data → Generate KPIs → Create Findings → Generate Recommendations
→ Create Actions → Generate Report → Customer Reviews Dashboard
```

## 88. First development milestone (done)

Repository, architecture documentation, domain model, ERD, multi-tenancy strategy, database architecture, API architecture, module boundaries, design system, UI shell, authentication architecture, testing strategy, CI/CD foundation, MVP backlog.

## 89. First technical acceptance test

Three tenants on the same core engine: Tenant A (Chemical), Tenant B (Paper & Pulp), Tenant C (Automotive).

Each must be able to:
- create a project and a study;
- select/configure a process and create activities;
- capture observations, conduct a time study and a motion study;
- generate basic KPIs.

Terminology and process structures come from templates and configuration. Automated in phase 12.

## 90. Long-term architecture

| Pillar | Capabilities |
| --- | --- |
| Study Engine | Time Study, Motion Study, Work Sampling, Process Study |
| Intelligence | AI Copilot, AI Analyst, AI Reporter, Benchmarking |
| Platform | Multi-tenant, Security, Integrations, Configuration |

All three pillars converge on Operational Excellence Intelligence.

## 91. Final product principle

OpExOS must become more configurable, more intelligent and more reusable with every version — not more hard-coded and customer-specific. Build around Measure → Understand → Improve → Sustain, and use AI to accelerate the process while keeping humans in control of consequential decisions.

## 92. Continuity

Maintain throughout:
- architectural consistency, design consistency;
- documentation, testing;
- security, tenant isolation, industry neutrality, AI governance.

The final MVP must be capable of supporting real Operational Excellence engagements across Chemical, Pharma, Paper & Pulp, Automotive and other industries on one common configurable platform.
