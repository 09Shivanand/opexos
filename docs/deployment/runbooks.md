# Runbooks

For the people operating the platform. Each runbook: what you see → what it means → what to do → how to confirm. Commands run in an API container (`docker compose exec api …` locally; `aws ecs execute-command … api` on the reference topology). Every privileged command writes to the audit log.

General rules: find the `request_id` first (from the customer's error message, an error event or a log line) and follow it through logs and error tracking; filter logs by `extra.tenant_id` to see whether one workspace or all are affected; never read workspace content to debug — the ids, timings and error classes are enough.

## Incident

1. **Declare.** Open an incident channel, name an incident lead, note the start time.
2. **Size it.** One workspace (`extra.tenant_id` constant) or everyone? Which group (`opexos_http_request_duration_seconds{status="5xx"}` by `group`)? Since which release (`opexos_build_info`, error events' `release`)?
3. **Stop the harm** — pick the smallest lever that works:

   | Situation | Lever |
   | --- | --- |
   | Bad release | Redeploy the previous image tag (migrations are expand/contract, so the previous version runs on the new schema) |
   | AI provider misbehaving or down | `php artisan opexos:ai pause --reason="…"` or **Platform status › Pause AI** |
   | One workspace abusing or compromised | Suspend it (**Workspaces › Suspend**): sessions revoked, sign-in refused, no data deleted |
   | Suspected token leak | `php artisan opexos:revoke-sessions --workspace=<slug>` (or `--all`) — see *Rotate secrets* |
   | Runaway load | Lower `RATE_*` budgets and redeploy, or scale API containers |

4. **Tell customers** within 1 hour for anything affecting them; within 24 hours for any suspected personal-data breach, so they can meet their own notification duty (72 hours under GDPR).
5. **Recover and confirm** — `/health/ready` is 200, error rate back to baseline, `opexos:security-check` passes.
6. **Post-mortem** within 5 working days: timeline, cause, what detected it, what will prevent it. Blameless.

## API errors
*5xx rate above 2 %.* Open error tracking, group by exception; check whether all share one `route` or `tenant_id`. Database errors arrive as `SQLSTATE[…] <parameterised SQL>`. Code bug from a release → roll back. Dependency → see *Not ready*.

## Not ready
`/health/ready` returns 503 with the failing check:

| Check | Meaning | Do |
| --- | --- | --- |
| `database` | PostgreSQL unreachable | Check the RDS instance / failover status, security groups, connection limits (`max_connections`; PgBouncer in **session** mode only) |
| `rls_role` | The runtime role became a superuser or can bypass RLS | **Stop traffic.** Tenant isolation is off. Fix the role (`ALTER ROLE opexos_app NOSUPERUSER NOBYPASSRLS`), then run `opexos:security-check`. Treat as a security incident |
| `cache` / `redis` | Redis unreachable | Restart / fail over ElastiCache. Queues pause meanwhile; capture keeps working (offline-first clients retry) |

## Security gate failed on deploy
The API container stops when `opexos:security-check` fails in production. Run it with `--json` and fix the finding — never bypass it:

| Finding | Fix |
| --- | --- |
| Runtime role owns tables | Migrations ran as the runtime role. Re-run the migrate task as `opexos_owner`, then `opexos:grant-runtime-role` (see deployment guide § Database roles) |
| Table without forced RLS / policy not tenant-bound | A migration forgot `Rls::enable()` or added a policy. Fix the migration; do not deploy |
| Trigger missing or disabled | Someone ran `ALTER TABLE … DISABLE TRIGGER`. Re-enable it and find out who (database logs) |
| Debug on / no HTTPS URL / tokens > 24 h / CORS `*` / virus scanning off | Fix the environment variable |

## Slow capture
Capture p95 above 1 s. Check `opexos_queue_depth` (analysis recompute storms run on workers, not in the request), database CPU and locks (`pg_stat_activity` waiting on `pg_advisory_xact_lock` = many devices syncing one observer's cycles at once — normal after an outage, clears itself). Scale API containers; capacity is about 80 observations/s per vCPU (performance.md).

## Queue backlog
`opexos_queue_depth` high. Which queue? `reports` (report or export runs), `ai`, `aggregation` (analysis recompute), `imports`, `notifications`.
1. Workers alive? They recycle at 512 MB / 1 h and are restarted by the orchestrator; check restart loops in container logs (`Memory limit exceeded` repeatedly = a job that needs more; raise `--memory` for that queue's worker).
2. Scale workers for that queue.
3. One workspace flooding? Group recent jobs by `extra.tenant_id` in logs; the `heavy` rate limit caps a workspace at 300 bulk jobs/hour.

## Failed jobs
**Platform status › Failed jobs** lists the most recent with the first line of the error. Fix the cause, then **Retry** (or `php artisan queue:retry <uuid>`); **Discard** jobs that must not run again (e.g. for a deleted workspace). Jobs for suspended or deleted workspaces drop themselves and do not fail.

## AI provider outage
`opexos_ai_requests_24h{status="failed"}` rising, provider status page red. Nothing else is affected: AI calls run on the `ai` queue, retry with back-off, and fail as *failed* interactions without touching data.
1. `php artisan opexos:ai pause --reason="Provider outage"` — users get a clear "paused for maintenance" message instead of failed requests. Workspace settings are kept.
2. When the provider recovers: `php artisan opexos:ai resume`. Users re-run what they need; nothing is replayed automatically.
3. Switching provider (`AI_PROVIDER`, `AI_MODEL`, `AI_API_KEY`) is a configuration change and needs a redeploy; tell customers if data residency changes (`AI_DATA_RESIDENCY_NOTE`).

## Suspend or reactivate a workspace
**Workspaces › ⋯ › Suspend workspace**: all sessions revoked at once; sign-in refused; queued jobs for it drop; data untouched. Reactivate from the same menu. Both are audited on the platform and in the workspace.

## Delete a workspace
Follow [data-protection.md](../security/data-protection.md#workspace-deletion): offer an export first; **Workspaces › Delete workspace…** (typed address + reason); purge after the waiting period by the nightly job. If the purge job reports an error, the workspace stays closed and the request open; fix the cause and run `php artisan opexos:purge-deleted-workspaces`.

## Rotate secrets

| Secret | How | Effect on users |
| --- | --- | --- |
| `APP_KEY` | Set the new key and keep the old one in `APP_PREVIOUS_KEYS` (comma-separated); redeploy; drop the old key after a day | None: signed URLs and encrypted values made with the old key still verify |
| Sign-in tokens (leak suspected) | `php artisan opexos:revoke-sessions --workspace=<slug>` or `--all` | Everyone affected signs in again |
| Database passwords | `ALTER ROLE opexos_app PASSWORD '…'` (and `opexos_owner`); update Secrets Manager; redeploy services (runtime) / next migrate task (owner) | None if rolled |
| `AI_API_KEY` | Create a new key at the provider, update, redeploy, revoke the old key | AI requests in flight may fail once |
| `METRICS_TOKEN` | Update Prometheus' credentials file and the environment together | Gap in metrics during the switch |
| `ERROR_TRACKING_DSN` | Rotate the client key in the tracking service, update, redeploy | None |
| S3 credentials | Prefer instance roles (no static keys). Otherwise create, update, redeploy, delete old | None |

Record every rotation (who, when, why) in the operations log.

## Restore from backup
Backups: RDS automated snapshots + point-in-time recovery (35 days); S3 versioning for files. The drill (`scripts/ops/backup-restore-drill.sh`, last run: [backup-restore-drill-2026-10-06.md](backup-restore-drill-2026-10-06.md)) is the rehearsal of this procedure; run it quarterly.

1. **Decide the point in time** (just before the incident) and whether to restore everything or extract one workspace.
2. Restore to a **new** RDS instance (`restore-db-instance-to-point-in-time`); never overwrite the live one.
3. Verify the restored instance: `DB_HOST=<new> php artisan opexos:security-check` as the runtime role; spot-check row counts against expectations.
4. **Everything**: put the platform in maintenance (scale API to 0), point `DB_HOST` to the new instance, scale back up, confirm `/health/ready`. **One workspace**: export it from the restored instance (`WorkspaceExporter` under that tenant) and give it to the customer, or re-import with support — never copy rows between live databases by hand.
5. Files: restore object versions under `tenants/<id>/` from S3 versioning to the same keys.
6. Tell the affected customers what was restored and which window of data, if any, was lost (RPO: minutes with PITR).
