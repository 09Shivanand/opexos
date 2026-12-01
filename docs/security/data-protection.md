# Data protection

Status: implemented 2026-10-06 · Code: `RetentionService`, `WorkspaceExporter`, `WorkspaceDeletion`, migration `2026_10_06_020000_data_protection` · Tests: `DataProtectionTest`, E2E `data-protection.spec.ts`

OpExOS measures work, and work is done by people. Two groups of people appear in a workspace:

| Who | What is stored | Where |
| --- | --- | --- |
| **Users** (consultants, observers, customer staff) | name, e-mail, job title, sign-in devices, what they did (audit log, with IP and browser) | `users`, `audit_logs`, `study_members` |
| **Operators** (people observed at work) | a code, optionally a display name, team, skill level; every observation they appear in (times, performance rating, notes) | `operators`, `observations` |

Operators are the sensitive group: performance ratings and element times are linked to them. By default analysis, reports and AI context use the **code**, never the name; names are shown only when the workspace turns on *Show operator names*. The customer decides — as controller — whether names are recorded at all. The [DPIA template](dpia-template.md) helps them make and record that decision.

## Retention

*Settings › Security & data › Retention* (tenant admin, `workspace.manage`). Applied every night at 02:15 by `opexos:apply-retention`; every run that removes something writes `workspace.retention_applied` to the audit log with the counts.

| Setting | Default | Minimum | What happens |
| --- | --- | --- | --- |
| Audit log | 7 years | 1 year | Entries older than the period are deleted |
| AI activity | 2 years | 6 months | AI requests, answers and review decisions older than the period are deleted; findings and recommendations that came from them stay (their link is cleared) |
| Notifications | 180 days | 30 days, or keep | In-app messages deleted |
| Generated report files | keep | 30 days | The file is deleted; the report history row stays, marked *expired*; it can be generated again |
| Operator names | keep | 30 days | Names of operators not observed for the period are removed; codes and every measurement stay |

Always: password-reset links older than a day are deleted; workspace exports are deleted after 7 days (`WORKSPACE_EXPORT_EXPIRE_DAYS`).

Raw observations, studies, findings, recommendations and actions are kept for as long as the workspace exists — they are the evidence for every standard time and every claimed saving. Removing them means deleting the workspace.

**The minimums are enforced by the database.** The audit log and AI interactions are append-only (triggers). They can only be shortened through `opexos_purge_history(table, before)`, a function owned by the schema owner that refuses any other table, refuses to run outside a workspace, and never removes audit entries younger than 365 days or AI interactions younger than 180 days, whatever date it is given. The runtime role cannot delete these rows any other way (threat model T-03, T-07).

## Workspace export (data portability)

*Settings › Security & data › Export everything* → a ZIP prepared on the `reports` queue; the requester is notified; download through a 10-minute signed link; available for 7 days.

```text
workspace.json    name, locale, branding, settings
manifest.json     generated_at, schema migration, rows per table, file count, what was excluded
data/<table>.jsonl  one JSON object per line, every column as stored, UTC times, UUID ids
files/<category>/<file id>-<original name>   attachments, imports, generated reports
README.txt        how to read it, how to reproduce the analysis from raw observations
```

Never exported: passwords, sign-in tokens, password-reset links, invitation tokens. The export runs under the workspace's tenant context, so row-level security limits it to that workspace (tested: another workspace's rows never appear). Requesting and downloading are audited (`workspace.export_requested`, `workspace.export_built`, `workspace.export_downloaded`).

## Workspace deletion

Platform administrators only (*Workspaces › Delete workspace…*). Two steps:

1. **Request** — type the workspace address and give a reason. At once: status *pending deletion*, every session revoked, nobody can sign in, the workspace disappears from sign-in. A permanent record is written to `tenant_deletions` (who, when, why). The database sets the earliest purge date from its own clock: `WORKSPACE_DELETION_GRACE_DAYS` (default 30), never less than 7 days — a request cannot be back-dated.
2. **Purge** — every night at 03:10, `opexos:purge-deleted-workspaces` handles requests whose date has passed. `opexos_purge_tenant(id)` (owner-only function) deletes every row of the workspace in every table, then the workspace itself, and records the row counts; the job then deletes every file under `tenants/{id}/` and records the file count. A platform audit entry `platform.workspace_purged` remains.

Until the purge the request can be cancelled; the workspace returns **suspended**, so reactivating it is a separate, deliberate step. Deletion records cannot be edited or deleted, cannot be marked purged except by the purge, and a cancelled request stays cancelled (database triggers).

**Before deleting a customer workspace** offer the customer an export, and confirm in writing that they have it. Backups: database backups are kept 35 days (point-in-time recovery); a purged workspace disappears from backups when they age out. State this in the customer contract.

## Requests from individuals

| Request | How |
| --- | --- |
| Access (user) | Export, filter `data/users.jsonl`, `data/audit_logs.jsonl` by the user's id |
| Access (operator) | Export, filter `data/observations.jsonl` by `operator_id` |
| Rectification | Edit the user or operator; observations are corrected by superseding rows (the original stays, as evidence) |
| Erasure (operator) | Remove the operator's name (edit, or let *Operator names* retention do it); measurements stay linked to the code only. Full erasure of measurements needs the study to be re-baselined — a decision for the customer |
| Erasure (user) | Deactivate the user; their name stays in the audit log for the audit-log retention period (legal obligation / legitimate interest), then is removed with the entries |
