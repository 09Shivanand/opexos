# 12 — MVP Hardening, Acceptance & Pilot Readiness

**Status:** 🟢 Done in 1.1.0 (2026-10-08) — open items need people or an AWS account (see acceptance criteria) · **Depends on:** 11 · **Spec:** §4, §66–71, §74–77, §83, §85, §89

## Goal
Prove the MVP:
- one engine, three industries, the full flow;
- secure enough for a professional enterprise customer;
- fast enough with real data volumes;
- accessible;
- deployable;
- demonstrable with credible synthetic engagements.

## Work packages

### 12.1 Industry-neutrality acceptance test (§4, §89)
`tests/Feature/Acceptance/IndustryNeutralityTest.php`:
1. Provisions three tenants and applies the Chemical, Paper & Pulp and Automotive templates.
2. Runs the **identical** API sequence on each:
   - customer → site/plant → project → study (template study type) → process import and scope;
   - two observers capturing time + motion observations concurrently;
   - analysis → KPIs → finding with evidence;
   - AI suggestions (fake provider) → human review → recommendation → action;
   - report (PDF, XLSX, CSV) → customer-viewer dashboard read.
3. Asserts identical engine behaviour and status codes, with industry labels coming only from configuration.

Also:
- Extend `scripts/check-industry-neutrality.sh` with the new modules' vocabulary.
- Add an architecture test: no `if (industry …)` style branching in core modules (no references to template codes outside the template engine).

### 12.2 Demo engagements (§74–77, synthetic and flagged)
Deterministic seeded generators produce realistic distributions: log-normal element times, configurable delay probabilities, operator effects. The data is plausible and reproducible.

| Workspace | Engagement |
| --- | --- |
| Paper & Pulp | Reel Change Study on Paper Machine 1 › Reel Handling: ≥ 30 cycles, two observers, motion-classified, rating and allowance, findings (waiting for crane, searching for tools), actions, report |
| Chemical | Filter Change Study on Filtration with **Study A (Batch 101, Observer 1), Study B (Batch 102, Observer 2), Study C (QA, Observer 3) running simultaneously** (§77) |
| Pharma | Compression machine-setup time study (changeover elements, documentation and line-clearance delays) |
| Automotive | Trim Line 1 Station 05 cycle time & motion study (walking and reaching waste, line-balance finding) |

Every demo workspace shows the full loop: studies, observations, analysis, KPIs, findings, recommendations, actions, benefits, report, customer view.

### 12.3 Security validation
- **Threat model** (STRIDE) for tenancy, auth, uploads, reports and AI; stored in `docs/security/threat-model.md`.
- **Automated:**
  - OWASP ZAP baseline scan in CI against the docker stack;
  - `composer audit` and `npm audit` gates;
  - a secret-scanning gate;
  - an RLS coverage test that fails when any table with `tenant_id` lacks the `tenant_isolation` policy (query `pg_policies`).
- **Upload hardening:** MIME and extension allow-list, size limits, image re-encoding, AV scanning hook (ClamAV container in compose).
- **Rate limits** reviewed per endpoint class (capture batch, reports, AI).
- **External penetration test** before the first pilot, focused on cross-tenant access, IDOR, token handling and AI prompt injection through observation notes. Findings are fixed and re-tested.
- **Data protection:**
  - retention settings per tenant;
  - workspace data export;
  - workspace deletion procedure (soft → hard with confirmation and audit);
  - DPIA template for customers (operators are personal data).

### 12.4 Performance and resilience
- **Load profile:** 200,000 observations per tenant, 20 concurrent observers syncing, 5 concurrent report runs.
- **Targets:**
  - list endpoints p95 < 300 ms;
  - capture/batch p95 < 500 ms;
  - cached analysis < 2 s;
  - report < 2 min.
- Query review with `EXPLAIN ANALYZE`; indexes from `docs/database/database-architecture.md` §4; N+1 detection in tests (`Model::preventLazyLoading`).
- Queue resilience: retries, dead-letter (`failed_jobs`) monitoring, idempotent jobs.
- Backup and restore drill documented and executed once.

### 12.5 Accessibility and UX polish
- Axe automated checks in Playwright for every main route, in both themes.
- Manual keyboard and screen-reader pass on the capture screen, analysis and the customer portal.
- Copy review: sentence case, verbs on buttons, error messages that say what to do.
- Tablet testing on a real device class (10–11″) for the capture flow.

### 12.6 Observability and operations
- Structured JSON logs with request id and tenant id (never PII).
- Error tracking integration (Sentry or equivalent) behind config.
- Metrics: request latency, queue depth, job failures, AI usage, report durations.
- Queue dashboard (Horizon or equivalent) for operators.
- Runbooks in `docs/deployment/`: incident, restore, rotate keys, suspend tenant, AI provider outage (graceful: AI features disabled, everything else works).

### 12.7 Pilot readiness
- Pilot environment via Terraform in `infrastructure/` (reference AWS topology from the deployment guide).
- Onboarding checklist for a pilot customer: provision workspace, apply template, invite users, import operators/equipment, first study.
- In-app help links to short guides for observers (capture) and customers (portal).
- Release notes and versioning (semver, CHANGELOG).

## Acceptance criteria — the MVP is done when
- [x] `IndustryNeutralityTest` is green, and all other suites are green (241 backend, 32 unit, 28 end-to-end).
- [x] A reviewer can walk the full flow (master prompt §A3) in each demo workspace in the UI — `study-lifecycle`, `results-and-industries` and `onboarding` E2E specs walk it.
- [ ] Pen-test findings of high or critical severity are fixed and re-tested. **Open:** needs an external tester; threat model and automated scans (ZAP, gitleaks, security gate) are in place.
- [x] Performance targets are met at the load profile — lists, live capture, cached analysis and reports (`docs/deployment/performance.md`); a simultaneous burst of 20 × 50 rows is reported, not gated.
- [x] Axe reports no serious accessibility violations on main routes — none of any impact, both themes.
- [ ] The pilot environment is deployed from CI. **Ready, not run:** `infrastructure/terraform` and `deploy-pilot.yml` exist; the first run needs an AWS account and repository secrets.
- [x] The A2 status table in `MASTER_DEVELOPMENT_PROMPT.md` shows every phase green.
- [x] One consolidated ZIP of the repository with release notes is delivered (`opexos-v1.1.0.zip`, CHANGELOG 1.1.0).
