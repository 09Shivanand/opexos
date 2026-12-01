# Testing Strategy

| Layer | Tool | Scope | Runs |
| --- | --- | --- | --- |
| Backend unit | PHPUnit | Pure rules (level placement, slug resolution, formula parser later) | every push |
| Backend feature/API | PHPUnit + real PostgreSQL | Every endpoint: happy path, validation, authorization, domain rules, audit | every push |
| Tenant isolation | PHPUnit | Mandatory per tenant-owned resource: list, show, update, delete, references, forged `tenant_id`, header/subdomain mismatch | every push |
| Database security | PHPUnit | RLS without the app scope, writes into another tenant, no-context = no rows, append-only audit | every push |
| Frontend unit/component | Vitest + Testing Library | API client, hooks, helpers, components, page flows with mocked fetch | every push |
| End-to-end | Playwright (desktop + tablet) | Critical workflows against a seeded API | every PR |
| Static | `tsc --strict`, ESLint (XSS rule), neutrality script, `composer audit`, `npm audit` | | every push |

Tests run against **PostgreSQL as a non-superuser**, never SQLite: RLS, triggers, partial unique indexes and JSONB behaviour are part of what is being tested.

## Current suites
Run on 2026-10-05 (all green):

- **Backend — 179 PHPUnit tests.** Unit: calculations (descriptive stats, outliers, standard time with every rating/allowance method, sample size, Wilson intervals, control limits, Welch test, opportunity formulas), KPI formula parser, grounding validator, regulated-language guard, AI architecture rules. Feature: auth, permissions, org units, operations and CSV import, files, audit, study analysis, KPIs, improvement loop, reporting (PDF/XLSX/CSV contents), AI capabilities with the fake and HTTP-mocked providers, and the **Study Engine** suite:
  - `StudyEngine/ProcessStudyTest` — methodology registry and planned-methodology refusal, settings per methodology, process map validation/publish, case capture, lead/processing/waiting/handoffs/rework figures checked by hand, process KPIs, lifecycle to archive, default report template.
  - `StudyEngine/StationStudyTest` — study-level rating + fixed allowance, locations/distance/material, measured vs potential bottlenecks against demand, opportunities and the site dashboard, team-role authority.
  - `StudyEngine/WorkSamplingTest` — sampling plan, slot capture, productive/support/waiting/idle shares and utilisation, KPIs.
  - `StudyEngine/CrossIndustryTest` — the same engine across chemical, pharma, paper, automotive and healthcare templates; regulated AI guard end to end.
  - `Demo/DemoScenariosTest` — seeds scenarios A–E through the public API.
  - `Tenancy/FullIsolationTest` — every tenant table (discovered) and every product endpoint, including the Study Engine ones, across two tenants.
- **Frontend — 30 Vitest tests**: API client, login, permissions hook, hierarchy helpers, workspace paths, workspace vocabulary, labels/formatting, capture queue (idempotent replay), process-map graph rules, UI components.
- **End-to-end — 14 Playwright tests** (desktop, plus tablet for the hierarchy flow):
  - `study-lifecycle.spec.ts` — the Phase 1 Definition of Done with three people: project manager plans a project and a time study (methodology picker, settings, team), observer captures cycles on the capture screen, consultant analyses and writes a finding with frozen evidence, project manager approves (the author cannot), consultant recommends, project manager approves and assigns an action, the study goes to review and a report is generated and downloadable.
  - `onboarding.spec.ts` — new customer → site → processes imported from the industry library + an activity added by hand → project → study.
  - `results-and-industries.spec.ts` — the customer reviews signed-off results read-only; healthcare process study (swimlanes, cases, bottlenecks, map); pharma work sampling; automotive measured bottleneck and walking distance.
  - `isolation.spec.ts`, `hierarchy.spec.ts` — workspace isolation, workspace addresses, viewer read-only, sign-out.

### Running the E2E suite locally
```bash
cd backend && php artisan migrate:fresh --seed && php artisan serve &
php artisan queue:work --queue=default,reports,ai,aggregation,imports,notifications &
cd ../frontend && npx playwright test          # starts Vite on :5173 if it is not running
```

## Hardening suites (1.1.0)
| Suite | What it proves |
| --- | --- |
| `tests/Feature/Acceptance/IndustryNeutralityTest` | Identical 40-step HTTP flow and status codes for three industries; no industry code in engine code |
| `tests/Feature/Security/*` | Security gate catches a table without RLS, a permissive policy, a disabled trigger, debug mode; headers on every response; rate limits per user and workspace |
| `tests/Feature/Tenancy/DataProtectionTest` | Retention removes only what is due; database refuses short history; export holds no secrets and no other workspace; deletion closes, waits, purges every table and file |
| `tests/Feature/System/*` | JSON log context and redaction; error events without personal data or SQL values; Prometheus exposition |
| `tests/Unit/Intelligence/UntrustedTextScreenTest` | Injection phrasing withheld, ordinary shop-floor notes untouched |
| `frontend/e2e/a11y.spec.ts` | axe WCAG 2.1 AA on 30+ screens, light and dark; `A11Y_REPORT=file` writes every violation |
| `scripts/perf/bench.py` | Latency and throughput at 200k observations (run against `opexos:generate-load-data`) |
| `scripts/ops/backup-restore-drill.sh` | A backup restores completely and passes the security gate as the runtime role |

Run backend and end-to-end suites one after the other on small machines: both load the CPU, and end-to-end timeouts under contention are not product failures.
