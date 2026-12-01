# 01 — Foundation

**Status:** 🟢 Done, with small gaps (work packages 01.1–01.3) · **Depends on:** — · **Spec:** §10, §11, §38–59, §64–72, §78–80, §88

## Goal
A repository, stack, design system, application shell and delivery pipeline that every later phase builds on, so feature work never has to stop for infrastructure.

## What exists (do not rebuild)
| Area | Where |
| --- | --- |
| Laravel 13 API, modular monolith | `backend/app/Modules/*`, kernel in `backend/app/Support/*` |
| API envelope, error renderer, request ids, security headers | `Support/Http/*`, `Support/Exceptions/ApiExceptionRenderer.php` |
| Health probes | `GET /health`, `GET /health/ready` (database, RLS-safe role, cache, Redis) |
| React 19 + TS strict + Vite SPA | `frontend/src` |
| Design tokens (light + dark), Inter, component library | `frontend/src/styles/globals.css`, `frontend/src/components/ui/*`, `docs/ux/design-system.md` |
| App shell (collapsible rail, mobile drawer, account menu, theme switch, error boundary, code-split routes) | `frontend/src/components/layout/*`, `frontend/src/App.tsx` |
| Docker images and compose stack (Postgres, Redis, MinIO, api, worker, scheduler, web) | `docker/`, `docker-compose.yml` |
| CI: backend, frontend, e2e, docker build | `.github/workflows/ci.yml` |
| Docs: architecture, ADRs, database, API + OpenAPI, security, design system, dev/testing/deployment guides | `docs/` |

## Work packages

### 01.1 Make the pipeline real
- Run `composer install` against Packagist and commit `backend/composer.lock`. The foundation shipped without it because the build sandbox could not reach Packagist.
- Push to GitHub and get all four CI jobs green.
- Build both Docker images and run `docker compose up`. Fix anything the first real build reveals: PHP extensions, `package:discover` in the vendor stage, file permissions.
- Add Dependabot (composer, npm, GitHub Actions, Docker).

### 01.2 Charting foundation
Add `echarts` and a `ChartContainer` component in `components/ui`:
- Reads colours from the CSS variables, so charts follow light and dark themes.
- Resizes with its container.
- Has a loading and an empty state.
- Takes a required `title` (the business question the chart answers) and an `aria-label`.
- Can render a visually hidden data table as a screen-reader fallback.
- Can export the chart as PNG and SVG.

ECharts is the only charting library. Document the component in `docs/ux/design-system.md`.

### 01.3 Missing core components
Build each of these when the first phase needs it, never speculatively:

| Component | First needed in |
| --- | --- |
| Tabs | 04 |
| Combobox (searchable select, async options) | 04 |
| DatePicker | 04 |
| Timeline / ActivityFeed | 04 |
| TimePicker | 07 |
| FileUploader (S3 signed upload) | 07 |
| Timer | 07 |

Every component must be keyboard-accessible, token-based and covered by a component test.

## Acceptance criteria
- [ ] `composer.lock` committed.
- [ ] CI green on GitHub.
- [ ] `docker compose up` serves the seeded demo at `http://localhost:8080`.
- [ ] `ChartContainer` exists with tests and documentation.

## Out of scope
Kubernetes manifests and Terraform (phase 12 / pilot environment).
