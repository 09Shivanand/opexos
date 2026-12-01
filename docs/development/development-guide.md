# Development Guide

## Prerequisites
PHP 8.4 (8.3 works) with `pdo_pgsql`, `redis`, `intl`, `zip`, `bcmath` · Composer 2 · Node 22 · PostgreSQL 16 · Redis 7. Or just Docker.

## First run (without Docker)
```bash
# Database: a NON-superuser role, otherwise row-level security is bypassed
sudo -u postgres psql -c "CREATE ROLE opexos LOGIN PASSWORD 'secret' NOSUPERUSER NOBYPASSRLS CREATEDB;"
sudo -u postgres psql -c "CREATE DATABASE opexos OWNER opexos;" -c "CREATE DATABASE opexos_test OWNER opexos;"

cd backend
composer install
cp .env.example .env && php artisan key:generate
php artisan migrate --seed          # five synthetic demo workspaces with scenarios A–E (≈30 s)
php artisan serve                   # http://127.0.0.1:8000
php artisan queue:work --queue=default,reports,ai,aggregation,imports,notifications

cd ../frontend
npm install
npm run dev                         # http://localhost:5173 (proxies /api to :8000)
```

## Demo workspaces
Open `http://localhost:5173/<workspace>` and sign in with password `OpExOS-Demo-2026` (override with `DEMO_PASSWORD`).

| Workspace | Scenario | Study |
| --- | --- | --- |
| `demo-chemical` | A | Batch Filtration Time Study — 3 batches, 2 shifts, 4 operators, permit delay, cloth fetch on shift B |
| `demo-pharma` | B | Tablet Compression Activity Study — randomised work sampling over two shifts |
| `demo-paper` | C | Reel Change Time Study — 10 reel changes, crane waits; completed with report and AI narrative |
| `demo-auto` | D | Assembly Station Time Study — door fitment, rack walk distance, demand 52/h |
| `demo-health` | E | Patient Registration Process Study — 20 patients across Patient / Front desk / Billing lanes |

Accounts in every workspace: `admin@`, `pm@`, `consultant@`, `observer@`, `sme@`, `viewer@` (customer viewer), `executive@` + `<workspace>.demo`. Platform administrator: `platform@opexos.demo`. `DEMO_SCENARIOS=false` seeds only organisations and people. The seeder drives the real API (`database/seeders/Demo`), so every demo record passed validation, policies and audit.

## Everyday commands
| Task | Command |
| --- | --- |
| Backend tests | `cd backend && vendor/bin/phpunit` |
| One test | `vendor/bin/phpunit --filter TenantIsolationTest` |
| Reset demo data | `php artisan migrate:fresh --seed` |
| Sync permissions after editing `config/permissions.php` | `php artisan opexos:sync-permissions` |
| Create a platform admin | `php artisan opexos:create-platform-admin you@company.com` |
| Provision a workspace | `php artisan opexos:provision-tenant acme "Acme Ltd" --admin-email=admin@acme.com` |
| Frontend checks | `npm run typecheck && npm run lint && npm test` |
| End-to-end | `npx playwright test` (API seeded and running, queue worker running) |
| Validate industry templates | `php artisan opexos:publish-templates --validate-only` |
| Regenerate industry profile docs | `python3 scripts/generate-industry-docs.py` |
| Neutrality check | `scripts/check-industry-neutrality.sh` |

## Adding a module (checklist)
1. `app/Modules/<Name>/{Models,Actions,Policies,Http/{Controllers,Requests,Resources}}`.
2. Migration: `tenant_id` + FK + `Rls::enable('<table>')`; indexes start with `tenant_id`.
3. Model: `BelongsToTenant`, `HasUuids`, `Auditable`, explicit `$fillable`; add morph alias in `AppServiceProvider`.
4. Permissions in `config/permissions.php` (catalogue + default roles) → `opexos:sync-permissions`.
5. Policy registered with `Gate::policy`; controllers call `Gate::authorize` first.
6. Validation with `TenantRule::exists()` for every foreign id.
7. Tests: feature tests; new tenant tables are picked up by `FullIsolationTest` automatically — add the new endpoints to its endpoint list.
8. Frontend: `src/features/<name>` with an `api.ts` of TanStack Query hooks; use DataTable/Dialog/Field; loading, empty and error states.
9. Docs: API table, domain model, backlog status; ADR if a major decision was made.

## Conventions
- Controllers stay thin; business rules live in Actions and raise `DomainRuleViolation` (→ 409 with a code).
- Never trust client ids or tenant claims; resolve through scoped queries.
- No industry vocabulary in core modules (CI enforces).
- Commit messages: imperative, reference the backlog story.
