# Deployment Guide

## Images
| Image | Dockerfile | Runs |
| --- | --- | --- |
| `opexos/api` | `docker/php/Dockerfile` | `php-fpm` (API) · `php artisan queue:work` (workers) · `php artisan schedule:work` (scheduler) |
| `opexos/web` | `docker/nginx/Dockerfile` | nginx: SPA + `/api` and `/health` → PHP-FPM, security headers |

Workers must listen on every queue: `php artisan queue:work --queue=default,reports,ai,aggregation,imports,notifications` (as in `docker-compose.yml`). Analysis recomputation runs on `aggregation`, report rendering on `reports`, AI calls on `ai`; a worker on `default` only leaves reports queued.

## Local stack
```bash
cp .env.example .env
php -r "echo 'base64:'.base64_encode(random_bytes(32)).PHP_EOL;"   # put into APP_KEY
docker compose up -d --build
docker compose exec api php artisan db:seed --force                 # five synthetic demo workspaces, scenarios A–E
open http://localhost:8080/demo-paper                                # sign in as pm@demo-paper.demo
```

## Reference AWS topology (production)
```text
Route 53 (opexos.example, optional *.opexos.example)  →  ALB (TLS, HSTS, WAF)  →  ECS Fargate: web (nginx) → api (php-fpm)
                                                         ECS Fargate: worker × N, scheduler × 1
RDS PostgreSQL 16 (Multi-AZ, PITR; owner + runtime roles, both NOSUPERUSER NOBYPASSRLS)
ElastiCache Redis 7 (cache + queues) · S3 (private bucket, SSE-KMS) · Secrets Manager · CloudWatch
```
Any equivalent (Azure, GCP, on-prem Kubernetes) works: nothing is AWS-specific in code.

## Customer addresses
Two equivalent ways to reach a workspace, both without code changes when a customer is onboarded:
- **Path** (default): `https://opexos.example/<workspace>/…`. nginx serves `index.html` for any non-API path (`try_files $uri /index.html`), and the SPA reads the workspace from the first path segment. Reserved segments: `login`, `platform`, `api`, `health`, `assets`, `w`, `invite`, `reset-password`.
- **Subdomain**: `https://<workspace>.opexos.example` when `TENANCY_BASE_DOMAIN` / `VITE_TENANCY_BASE_DOMAIN` are set (wildcard DNS and certificate).

In both cases the API binds the tenant from the bearer token; the URL only selects which sign-in screen and workspace pages are shown. Branding (name, logo, colours, report footer) is workspace configuration (`/workspace/branding`).

## Configuration
All configuration is environment-based (`backend/.env.example` lists every variable). Required in production: `APP_KEY`, `APP_ENV=production`, `APP_DEBUG=false`, DB/Redis/S3 credentials (runtime role for services, owner role for the migrate task only), `FILES_VIRUS_SCANNER=clamav` with `CLAMAV_HOST`, `TENANCY_BASE_DOMAIN` (e.g. `opexos.example`), `FRONTEND_URLS`, `TRUSTED_PROXIES`. Build the web image with `--build-arg VITE_TENANCY_BASE_DOMAIN=opexos.example` so users on `acme.opexos.example` do not need to type their workspace.

## Database roles
Two roles, created once (`docker/postgres/init.sql` does it for the local stack):

| Role | Used by | Rights |
| --- | --- | --- |
| `opexos_owner` | the one-shot **migrate** task only | owns the database and every table, function and sequence |
| `opexos_app` | api, worker, scheduler | `SELECT/INSERT/UPDATE/DELETE`, sequences, `EXECUTE` — no DDL, no `TRUNCATE`, no `TRIGGER` |

The migrate task runs with `DB_USERNAME=opexos_owner`, `DB_RUNTIME_USERNAME=opexos_app` and `RUN_MIGRATIONS=true`; after migrating it runs `php artisan opexos:grant-runtime-role`. Everything else connects as `opexos_app` and never sees the owner password. Why: an owner can `ALTER TABLE … DISABLE ROW LEVEL SECURITY` or disable the append-only triggers that protect the audit log and raw observations, so the role that serves requests must not be one (threat model T-07). For an existing single-role database: create `opexos_owner`, `ALTER DATABASE … OWNER TO opexos_owner`, change the owner of every table, sequence and function in `public` to it, then run the grant command as the owner.

## Security gate
Every api container runs `php artisan opexos:security-check` on start (`SECURITY_CHECK=true`). It verifies the runtime role (not superuser, cannot bypass RLS, owns no table), forced RLS with tenant-bound policies on every tenant table, the append-only triggers, and production settings (debug off, key set, tokens expire within a day, explicit CORS origins, HTTPS URL, virus scanning on). In production any finding is a failure and the container stops; `--json` gives machine-readable output for monitoring.

## Release procedure
1. CI green (backend, frontend, e2e, docker).
2. Build and push images tagged with the commit SHA.
3. Run the one-off migrate task as the owner role (`RUN_MIGRATIONS=true`; it migrates, grants the runtime role and syncs permissions). Migrations are expand/contract so the previous version keeps working.
4. Roll api, worker, scheduler, web.
5. Watch `/health/ready`, error rate and queue depth; roll back by redeploying the previous tag.

## Probes and monitoring
`GET /health` (liveness, no dependencies) · `GET /health/ready` (database, RLS-safe role, cache, Redis, release) — 503 when not ready. JSON logs, error tracking, Prometheus metrics and alert rules: [observability.md](observability.md). What to do when an alert fires: [runbooks.md](runbooks.md).

## Connection pooling
If PgBouncer is used it must run in **session** mode (tenant context is a session setting). Transaction pooling requires moving tenant binding to `SET LOCAL` inside transactions — see ADR-0002.

## Backups
RDS automated backups + PITR (35 days); S3 versioning with lifecycle rules. Quarterly restore drill with `scripts/ops/backup-restore-drill.sh` (dump, restore to a scratch database, compare every table and the raw observations, run the security gate as the runtime role); latest report: [backup-restore-drill-2026-10-06.md](backup-restore-drill-2026-10-06.md). Restore procedure: [runbooks.md § Restore from backup](runbooks.md#restore-from-backup).
