# ADR-0002: Shared-schema multi-tenancy enforced by PostgreSQL RLS

**Status:** Accepted · 2026-10-03

## Context
Tenant isolation is the platform's most important security property. Application-only filtering fails the first time a developer writes a raw query or forgets a scope.

## Decision
Shared database and schema with `tenant_id` on every tenant table, enforced at two independent layers:
1. **Application** — `BelongsToTenant` global scope that throws without a tenant context; `tenant_id` always taken from context on insert.
2. **Database** — PostgreSQL Row-Level Security with `FORCE ROW LEVEL SECURITY` and a policy keyed on `current_setting('app.tenant_id')`. The tenant is bound from the authenticated *token*, never from client input. The application role is `NOSUPERUSER NOBYPASSRLS`; the readiness probe verifies it.

## Consequences
- A missing scope, raw SQL, or a reporting query cannot leak data across tenants — proven by `RowLevelSecurityTest`.
- Connection poolers must use session pooling (or reset settings) — transaction-mode PgBouncer is not supported without changes.
- Platform operations use an explicit, closure-scoped bypass that is easy to audit in code review.

## Alternatives considered
Database per tenant (strongest isolation, high ops cost; kept as a future "silo" tier). Schema per tenant (migration fan-out, weak tooling). Application filtering only (rejected).
