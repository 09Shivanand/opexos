# 03 — Organization & Operational Context

**Status:** 🟡 Partial — organizations, hierarchy levels and the org-unit tree are done; work packages 03.1–03.5 remain · **Depends on:** 02 · **Spec:** §12–13, §25–26, §63

## Goal
Model where work happens and who does it — hierarchy, equipment, teams, shifts, operators and batches. Studies (04) and observations (07) can then reference real operational context in any industry.

## What exists (do not rebuild)
- `organizations` (customers within a workspace), CRUD and archive, organization-scoped visibility.
- `org_level_types`: tenant-configurable levels with placement rules (`allows_root`, `allowed_parent_codes`).
- `org_units`: adjacency tree with materialised path. Supports moving a whole subtree, cycle prevention, level-rule enforcement, and delete only when the unit has no children.
- UI:
  - Organizations list;
  - Organization page with the hierarchy tree (level name on a teal rail);
  - Hierarchy levels settings.
- Demo hierarchies for Chemical, Pharma, Paper & Pulp and Automotive (seeded as configuration).

Reference module for every new entity in this phase: `backend/app/Modules/Organization/**`.

## Work packages

### 03.1 Equipment
Table `equipment` (tenant, RLS, soft deletes):
- **Where:** organization_id, org_unit_id.
- **Identity:** code (unique per organization), name, manufacturer (nullable), model (nullable), serial (nullable).
- **Type:** `type_value_id`, nullable until phase 05 adds classifications, then FK.
- **State:** active.
- **Extra fields:** `custom_fields` jsonb, validated once 05 adds field definitions.

Screens:
- equipment list with filters (unit, type, active);
- an Equipment tab on the org-unit side panel.

### 03.2 Teams and shifts
- **`teams`:** organization_id, org_unit_id nullable, code, name, lead_user_id nullable, active.
- **`shifts`:**
  - organization_id, code, name, active;
  - `start_time`, `end_time`, `crosses_midnight` (derived), time_zone defaulting to the tenant's.
  - Shift resolution is a pure function: given a timestamp, return the shift. Unit-test it, including night shifts that cross midnight and DST zones.

### 03.3 Operators (people observed)
Table `operators`:
- organization_id, team_id nullable, active;
- `code` (unique per organization, e.g. OP-014);
- `display_name` nullable;
- `skill_level` nullable, a configurable value from 05.

Rules:
- Operators are not users and never log in.
- Reports and AI context identify them by code (data protection, §A7.7).
- A tenant setting "Show operator names" (default on) hides names everywhere except to `operators.manage` holders.

### 03.4 Batches
Table `batches`:
- **Identity:** organization_id, org_unit_id, `batch_no` (unique per organization), product, campaign nullable, stage nullable.
- **Timing:** `planned_start`, `started_at`, `ended_at`.
- **Status:** `planned|in_progress|completed|cancelled`.
- **Extra fields:** `custom_fields` jsonb.

Rules:
- Batch duration is derived and never stored.
- Several studies may reference the same batch.
- One study may cover several batches (§26). Observations carry `batch_id`, so no join table is needed for that.

### 03.5 Bulk import
CSV import for equipment, operators and batches:
- runs as a queued `imports` job using `TenantAware`;
- upload goes through `TenantStorage`;
- dry-run preview, then commit;
- per-row error report the user can download;
- idempotent on the code / batch_no.

Screens: Settings → "Import data".

## Permissions
- `equipment.view|manage`
- `teams.view|manage` (teams and shifts)
- `operators.view|manage`
- `batches.view|manage`
- `imports.run`

Add them to the default roles following the existing matrix pattern.

## Tests
- CRUD for each entity.
- Organization scoping works for org-scoped roles.
- Codes are unique per organization.
- Shift resolution, including across midnight.
- Import: dry run, row errors, idempotent re-run.
- Isolation suite extended with every new table.

## Acceptance criteria
- [ ] Each demo workspace has equipment, teams, shifts, operators and batches that fit its industry (seeded as demo data).
- [ ] Chemical demo has Batch 101 and Batch 102 running in parallel (needed for §77).
- [ ] All screens have loading, empty and error states and work at tablet width.
