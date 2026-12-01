# OpExOS — Architecture Overview

Status: Accepted (Foundation milestone) · Owner: Platform Architecture · Last updated: 2026-10-03

## 1. Architectural style

OpExOS is a **modular monolith**: one deployable Laravel API, one React SPA, one PostgreSQL database, Redis for cache/queues, S3-compatible object storage.

Why not microservices: the MVP has one team, one release cadence and heavy cross-domain reads (an observation is read by analysis, KPIs, findings, reports and AI). Network boundaries would add latency, distributed transactions and operational cost without a scaling need. Instead we enforce **module boundaries in code** so any module can later be extracted (see ADR-0001).

```text
                    ┌───────────────────────────────┐
  Browser / Tablet  │  React SPA (Vite, TS)          │
  ───────────────►  │  design system · TanStack Query│
                    └──────────────┬────────────────┘
                                   │ HTTPS  /api/v1  (Bearer token, X-Tenant)
                    ┌──────────────▼────────────────┐
                    │  Laravel API (modular monolith)│
                    │  ┌──────── Http layer ───────┐ │
                    │  │ middleware: tenant, auth, │ │
                    │  │ throttle, audit context   │ │
                    │  └──────────┬────────────────┘ │
                    │  Modules (Domain + App + Http) │
                    │  Identity · Tenancy · Org ·    │
                    │  Config · Projects · Studies · │
                    │  Observation · Analysis · KPI ·│
                    │  Findings · Actions · Reports ·│
                    │  AI · Files · Audit · Platform │
                    └──┬──────────┬──────────┬───────┘
                       │          │          │
                 PostgreSQL     Redis      S3-compatible
                 (RLS on        (cache,    object storage
                 tenant tables) queues)    (files, reports)
                                   │
                           Queue workers (reports, AI,
                           aggregation, imports, mail)
```

## 2. Module layout (backend)

```text
backend/app/
├── Support/            Cross-cutting kernel: API envelope, tenancy context, base traits, exceptions.
└── Modules/
    ├── Tenancy/        Tenant model, tenant resolution, RLS session binding
    ├── Identity/       Users, auth (Sanctum), roles, permissions, invitations
    ├── Audit/          Append-only audit log, Auditable trait
    ├── Files/          Tenant-scoped storage, upload checks, signed downloads
    ├── Notifications/  In-app and e-mail notices
    ├── Organization/   Organizations (customers), configurable org hierarchy
    ├── Operations/     Locations, equipment, teams, shifts, operators, batches, CSV import
    ├── Configuration/  Industry templates, terminology, classifications, custom fields
    ├── Methodology/    Methodology Registry (config/methodologies.php) — see 08-study-engine.md
    ├── Process/        Process library (nodes, levels, standard times), process maps (lanes, steps, flows)
    ├── Engagement/     Projects, studies (lifecycle, team, settings per methodology)
    ├── Observation/    Capture (sessions, batch/offline), corrections, sampling plans, attachments
    ├── Analysis/       Pure calculations, study analyses (time … process, bottleneck), pattern detectors
    ├── Kpi/            Safe formula language, KPI definitions and values
    ├── Improvement/    Findings & evidence, opportunities, recommendations, actions & comments, benefits
    ├── Dashboard/      Consultant, executive, site, project and study dashboards
    ├── Reporting/      Report templates and sections, PDF / XLSX / CSV renderers, narratives, branding
    ├── Intelligence/   Governed AI: providers, prompts, grounding, regulated-language guard, review
    ├── Platform/       Platform-admin operations (tenant provisioning, template publishing)
    └── System/         Health/readiness
```

Each module owns: `Models/`, `Actions/` (application services — one use case per class), `Http/Controllers`, `Http/Requests`, `Http/Resources`, `Policies/`, `routes.php`, and its own migrations under `database/migrations`.

### Boundary rules

1. A module may read another module's models **only through that model's public API** (relations/scopes); it never writes another module's tables directly — it calls that module's Action.
2. Cross-module side-effects go through **domain events** (e.g. `StudyCompleted` → KPI recalculation listener).
3. `Support/` must not depend on any module.
4. Controllers are thin: validate (FormRequest) → authorize (Policy) → call Action → return Resource.
5. Business rules live in Actions/domain services, never in controllers or React.

Planned modules (not yet built) follow the same template: `Configuration` (industry templates, terminology, classifications, custom fields), `Process`, `Project`, `Study`, `Observation`, `Analysis`, `Kpi`, `Finding`, `Action`, `Reporting`, `Intelligence` (AI), `Files`, `Notification`.

## 3. Request lifecycle

1. `ForceJsonResponse` — every `/api/*` response is JSON.
2. `ResolveTenantFromRequest` — reads `X-Tenant` header or subdomain to identify the *requested* workspace (used for login and to cross-check).
3. `auth:sanctum` — authenticates the bearer token.
4. `BindTenantContext` — the **authenticated user's tenant is authoritative**. If a requested workspace was supplied and differs, the request is rejected (403). The tenant id is placed in `TenantContext` and pushed into PostgreSQL with `set_config('app.tenant_id', …)` so Row-Level Security applies.
5. Policy / permission check (server-side, always).
6. Action executes inside a DB transaction where it mutates state; audit records written in the same transaction.
7. Response wrapped in the standard envelope (`data`, `meta`, `message`).
8. `TenantContext` is cleared at request end (important for long-lived workers).

## 4. Industry neutrality — the core principle

The core engines (study, observation, time, motion, KPI, findings, reports) **know nothing about industries**. Everything industry-shaped is data:

| Industry difference | Where it lives |
| --- | --- |
| Words ("Plant" vs "Mill", "Activity" vs "Operation") | `terminology` per tenant |
| Hierarchy depth and level names | `org_level_types`, `process_level_types` |
| Process libraries (Filtration, Reel change, Body shop) | template → `process_nodes` |
| Motion categories, VA/BVA/NVA, delay reasons, study types | generic `classification_schemes` / `classification_values` |
| Extra fields (Batch campaign, Grammage, Shift pattern) | `custom_field_definitions` + validated `custom_fields` JSONB |
| KPIs | `kpi_definitions` with a safe formula DSL |
| Reports and dashboards | template rows, not code |

A new industry is onboarded by **publishing a template version**, never by a code change. The First Technical Acceptance Test (Chemical / Paper & Pulp / Automotive on the same engine) is the gate that proves this. See `05-industry-configuration.md`.

## 5. Frontend architecture

- React 19 + TypeScript (strict) + Vite; Tailwind CSS driven by CSS-variable design tokens (navy primary, deliberate dark theme), components owned in `src/components/ui` on Radix primitives.
- Path-based workspaces: every page is `/{workspace}/…` (ADR-0011); `WsLink` / `useWsNavigate` keep links workspace-relative; `RequireAuth` refuses a session from another workspace.
- TanStack Query owns server state (`useApi`, `useApiMutation`); Zustand only for the session, theme and sidebar.
- Feature folders mirror backend modules: `src/features/<module>` (studies, capture, process-map, analysis, kpis, findings, actions, reports, ai, dashboard, settings …).
- Workspace vocabulary via `useTerms()` (`/terminology`): "Batch" is "Clinic session" in a hospital without code changes.
- Charts are small dependency-free SVG components (`src/components/charts`) — enough for run charts, Pareto bars, stacked shares and sparklines without a charting library.
- Capture is offline-first: observations queue locally with client UUIDs and replay through the idempotent batch endpoint (`features/capture/queue.ts`).

## 6. Data & storage

- PostgreSQL 16+, UUIDv7 primary keys (time-ordered, index-friendly, non-enumerable).
- Every tenant-owned table has `tenant_id uuid not null` + FK + RLS policy.
- JSONB only for: validated custom fields, versioned template definitions, audit diffs, AI context references.
- Binary files in S3-compatible storage; DB holds metadata only.
- Derived values (statistics, KPIs) are stored separately from raw observations and are always recomputable.

## 7. Asynchronous work

Redis queues with named queues: `default`, `reports`, `ai`, `aggregation`, `imports`, `notifications` — workers must listen on all of them. Every job carries `tenant_id` and re-binds `TenantContext` via the `TenantAware` job middleware; a job without tenant context fails closed. Analysis recomputation is debounced per study (`aggregation`), so a burst of captured observations triggers one recomputation.

## 8. Deployment topology

Docker images: `api` (php-fpm + nginx), `worker` (same image, `queue:work`), `scheduler`, `web` (static SPA via nginx). Postgres and Redis managed services in production (RDS / ElastiCache or equivalent). See `docs/deployment/deployment-guide.md`.

## 9. Architecture decision process

Major decisions are recorded as ADRs in `docs/decisions`. Before any major feature, the 10-question evaluation in the master prompt §86 is answered in the PR description.
