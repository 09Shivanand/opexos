# Database Architecture

Engine: PostgreSQL 16+ · Access: Eloquent + query builder · Migrations: Laravel, forward-only in production

## 1. Conventions
| Topic | Rule |
| --- | --- |
| Primary keys | `uuid` (UUIDv7 via Laravel `HasUuids`) — time-ordered, no enumeration |
| Tenant column | `tenant_id uuid NOT NULL REFERENCES tenants(id) ON DELETE RESTRICT` on every tenant table, first column of every composite index |
| Naming | snake_case plural tables; FK `<entity>_id`; pivot tables named for both sides |
| Timestamps | `timestamptz` (`created_at`, `updated_at`) — stored UTC, rendered in tenant/user TZ |
| Soft deletes | `deleted_at` on master data (organizations, org units, projects, studies, findings…) — **never** on observations (they are superseded, not deleted) or audit logs |
| Money | `numeric(18,2)` + `currency char(3)` |
| Durations | `bigint` milliseconds |
| Measurements | `numeric(18,6)` + `unit` code |
| Enums | `varchar` + `CHECK` constraint (easy to extend via migration, readable in SQL) |
| JSONB | only for: custom field values (validated against definitions), template definitions, audit diffs, AI context refs, tenant branding/settings |
| Polymorphism | only through an explicit morph map (`Relation::enforceMorphMap`) — no class names stored in the DB |
| Uniqueness | business keys unique **per tenant** (`unique(tenant_id, code)`), case-insensitive where human-entered (`lower(email)`) |

## 2. Row-Level Security
See `docs/architecture/02-multi-tenancy.md`. Migration helper:

```php
Rls::enable('org_units');               // standard tenant policy
Rls::enable('users', allowPlatformRows: true);
```

## 3. Immutability guarantees
| Table | Guarantee | Mechanism |
| --- | --- | --- |
| audit_logs | no UPDATE / DELETE | trigger `audit_logs_append_only` raises exception |
| observations (Phase 7) | raw columns immutable after submit | trigger `observations_protect_raw` |

## 4. Indexing strategy
- Every FK indexed (Postgres does not auto-index FKs).
- `(tenant_id, …)` composite indexes for list screens, matching default sort.
- Trees: `(tenant_id, path text_pattern_ops)` for subtree `LIKE 'prefix%'` queries.
- Observations (Phase 7): `(tenant_id, study_id, started_at)`, `(tenant_id, study_id, process_node_id)`, partial index `WHERE status = 'submitted' AND superseded_at IS NULL`.
- Full-text: generated `tsvector` columns on findings/recommendations (Phase 8) with GIN index; search is behind a `SearchIndex` interface so OpenSearch can replace it.

## 5. Implemented schema

Every tenant table has `tenant_id` and **forced** row-level security (the table owner is subject to it too). The cross-tenant suite (`tests/Feature/Tenancy/FullIsolationTest.php`) discovers these tables from `information_schema` and fails if a new one is missing a policy.

| Area | Tables (forced RLS) |
| --- | --- |
| Identity | users, roles, role_permissions, user_roles, user_invitations, user_notifications, password_reset_tokens, audit_logs, files |
| Configuration | terminology, org_level_types, process_level_types, classification_schemes, classification_values, custom_field_definitions, kpi_definitions, report_templates, tenant_template_applications |
| Context | organizations, org_units, locations, equipment, teams, shifts, operators, batches, process_nodes, data_imports |
| Engagement | projects, project_members, project_milestones, studies, study_members, study_batches, study_elements, process_maps, process_map_lanes, process_map_steps, process_map_flows |
| Measurement | observation_sessions, observations, observation_classifications, observation_attachments, sampling_plans, sampling_slots, standard_time_versions |
| Improvement | findings, finding_evidence, opportunities, recommendations, actions, action_comments, benefits |
| Intelligence | metric_snapshots, kpi_values, study_patterns, ai_interactions, report_runs, report_narratives |

Global tables (no RLS): `tenants`, `permissions`, `industry_templates`, `template_versions` (platform-owned, read-only to workspaces), `personal_access_tokens` (looked up by hash before a tenant is known; never exposed by the API) and the framework tables (`cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `migrations`).

Database-enforced rules beyond RLS:
- `observations` raw columns are immutable once submitted (`observations_immutable` trigger, function in `migrations/sql/observations_protect_raw_v2.sql`, covering location, distance, material, map step and case too); an observation references exactly one of process node, study element or map step.
- `audit_logs`, `ai_interactions`, `action_comments`, `observation_attachments` and `observation_classifications` are protected by triggers (append-only, or only review fields may change); published `template_versions` cannot be edited.
- Finding evidence is frozen by the application: a snapshot of the metric value, the observations and the settings is stored when evidence is added, so later corrections do not rewrite an approved finding.
- Status columns are checked constraints: studies (10 statuses + cancelled), study member roles (9), actions (8), opportunities, AI interaction statuses (incl. `rejected_policy`).
- One process map per study (unique), unique codes per organization for master data and process nodes, unique `client_uuid` per tenant for idempotent capture.

Run `php artisan db:show` / `db:table <name>` for live column detail; the entity catalogue is in [architecture/03-domain-model.md](../architecture/03-domain-model.md).

## 6. Backup, retention, migrations
- PITR-enabled managed Postgres; daily snapshots retained 35 days.
- Migrations must be backwards compatible with the previous app version (expand → migrate → contract) so deploys are zero-downtime.
- Destructive migrations require an ADR and a tested rollback/restore plan.
