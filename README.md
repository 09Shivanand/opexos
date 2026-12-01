# OpExOS — Operational Excellence Operating System

A multi-tenant SaaS platform for industrial-engineering and operational-excellence studies. It is
**not a time-study app**: it is one configurable **Study Engine** with a **Methodology Registry**.
Time Study, Motion Study, Time & Motion, Work Sampling, Process Study / Process Mapping, SMED, Line Balancing & Takt
and OEE are live; 23 further methodologies (VSM, capacity, TPM, FMEA, SPC, HAZOP …) are registered for later.
Industries — chemical, pharma, paper & pulp, automotive, healthcare and others — are configuration only.

> **Status: 1.3.0 — Phase 2 wave 2 (2026-10-16): OEE is live** — equipment-state capture, counts, the six big losses,
> stop reasons and reliability.
>
> **1.2.0 — Phase 2 wave 1 (2026-10-08): SMED and Line Balancing & Takt are live** on the same engine, with
> planners, yamazumi, KPIs, reports and demo studies; see [CHANGELOG.md](CHANGELOG.md).
>
> **1.1.0 — MVP hardened and pilot-ready (2026-10-08).** Security gate, data protection, observability,
> performance at 200k observations, accessibility and pilot infrastructure are in place; see [CHANGELOG.md](CHANGELOG.md).
> What remains before the first external pilot needs people or an AWS account: a penetration test, a real deploy of
> `infrastructure/`, and the customer's DPIA.
>
> **Phase 1 complete (2026-10-05).** A consultant can sign in, select a customer and site,
> create a project and a study, choose and configure a methodology, define processes and activities,
> assign the team, define shifts and batches, capture observations (stopwatch, continuous, sampling or
> process cases, offline-safe), analyse them, view KPIs, write evidence-backed findings, estimate
> opportunities, approve recommendations, run actions and generate the study report — and the customer
> reviews the results. The same flow runs for all five demo industries. See
> [docs/product/phase-1-gap-analysis.md](docs/product/phase-1-gap-analysis.md) for the audit and what was built.

## Repository
```text
opexos/
├── backend/          Laravel 13 API (PHP 8.3+) — modular monolith, app/Modules/*
├── frontend/         React 19 + TypeScript + Vite SPA — Tailwind semantic tokens, TanStack Query
├── docs/
│   ├── AI/                     development prompts (master, phases 01–12, Phase 1 Study Engine prompt)
│   ├── product/                vision, PRD, backlog, Phase 1 gap analysis, demo scenarios
│   ├── architecture/           overview, multi-tenancy, domain model + ERD, auth, industry configuration,
│   │                           AI governance, prompt registry, Study Engine & Methodology Registry
│   ├── methodologies/          one page per live methodology + the planned registry
│   ├── industry-configuration/ one page per industry profile (generated from the templates)
│   ├── database/               conventions, RLS, immutability, schema
│   ├── api/                    API architecture, endpoint reference, OpenAPI 3.1
│   ├── security/ · ux/ · decisions/ · development/ · deployment/
├── docker/           API (php-fpm), web (nginx + SPA), Postgres init
├── infrastructure/   Terraform for the pilot environment (AWS) — deployed by .github/workflows/deploy-pilot.yml
├── scripts/          CI helpers, perf benchmark, backup/restore drill
└── .github/workflows CI (backend, frontend, e2e + ZAP, secrets, docker), deploy-pilot
```

## Quick start (Docker)
```bash
cp .env.example .env            # set APP_KEY: php -r "echo 'base64:'.base64_encode(random_bytes(32));"
docker compose up -d --build
docker compose exec api php artisan db:seed --force     # five demo workspaces, scenarios A–E (runs as the runtime role)
# open http://localhost:8080/demo-paper and sign in as pm@demo-paper.demo
```
Without Docker: [docs/development/development-guide.md](docs/development/development-guide.md).
Free public demo on one VM (Oracle Cloud Always Free + Cloudflare Tunnel): [docs/deployment/oracle-free-demo.md](docs/deployment/oracle-free-demo.md).
Free public demo with no card (Render + Supabase): [docs/deployment/render-supabase-free-demo.md](docs/deployment/render-supabase-free-demo.md).

## Demo workspaces (synthetic data)
All demo data is fictional and flagged as synthetic in the UI. Password for every demo account:
`OpExOS-Demo-2026` (override with `DEMO_PASSWORD` before seeding). Each workspace lives at `/<workspace>`.

| Workspace | Scenario | Study | Methodology |
| --- | --- | --- | --- |
| `demo-chemical` | A | Batch Filtration Time Study — 3 batches, 2 shifts, 4 operators | Time Study |
| `demo-pharma` | B | Tablet Compression Activity Study — randomised snapshots over two shifts | Work Sampling |
| `demo-pharma` | B2 | Tablet Press Changeover — 6 changeovers, internal/external plan | SMED |
| `demo-paper` | C | Reel Change Time Study — crane waits; completed with report | Time & Motion |
| `demo-auto` | D | Assembly Station Time Study — door fitment, walking distance, demand 52/h | Time & Motion |
| `demo-auto` | D2 | Trim Line 1 Balance — stations 05–06 against a 60 s takt, yamazumi, proposal | Line Balancing |
| `demo-auto` | D3 | Press Line OEE Baseline — two lines, two shifts, stop reasons, six big losses | OEE |
| `demo-health` | E | Patient Registration Process Study — swimlanes, handoffs, rework | Process Study |

Accounts in each workspace (`<slug>` = workspace): `admin@<slug>.demo` (Tenant Admin), `pm@`, `consultant@`,
`observer@`, `sme@`, `viewer@` (customer viewer), `executive@`. Platform administrator: `platform@opexos.demo`.

## Quality gates
| Check | Command |
| --- | --- |
| Backend (267 tests incl. MVP acceptance, real PostgreSQL with forced RLS) | `cd backend && vendor/bin/phpunit` |
| Frontend type-check (app and e2e), lint, unit tests (34), build | `cd frontend && npm run typecheck && npm run lint && npm test && npm run build` |
| End-to-end (34 Playwright tests incl. the Definition-of-Done flow and axe scans) | `cd frontend && npx playwright test` |
| Security gate (role, RLS, triggers, production settings) | `cd backend && php artisan opexos:security-check --strict` |
| Performance at 200k observations | `php artisan opexos:generate-load-data` then `python3 scripts/perf/bench.py` |
| Backup and restore drill | `scripts/ops/backup-restore-drill.sh` |
| Industry templates valid | `cd backend && php artisan opexos:publish-templates --validate-only` |
| Industry-neutral core | `scripts/check-industry-neutrality.sh` |

## Operating it
Deployment and database roles: [deployment-guide.md](docs/deployment/deployment-guide.md) · logs, errors, metrics, alerts:
[observability.md](docs/deployment/observability.md) · incidents and restores: [runbooks.md](docs/deployment/runbooks.md) ·
security: [threat-model.md](docs/security/threat-model.md), [data-protection.md](docs/security/data-protection.md) ·
running a pilot: [pilot-onboarding-checklist.md](docs/product/pilot-onboarding-checklist.md).

## Key design decisions
Modular monolith (ADR-0001) · shared schema + PostgreSQL RLS (ADR-0002) · Laravel 13 (ADR-0003) ·
tenant-bound bearer tokens (ADR-0004) · industries as configuration (ADR-0005) · governed AI abstraction
(ADR-0006) · generic hierarchy trees (ADR-0007) · tenant = workspace, organization = customer (ADR-0008) ·
Study Engine with a Methodology Registry (ADR-0009) · process maps as reusable flow model (ADR-0010) ·
path-based workspace addresses (ADR-0011).
