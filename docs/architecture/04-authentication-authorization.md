# Authentication & Authorization

Status: Accepted · Implemented · ADR-0004

## 1. Authentication

**Laravel Sanctum personal access tokens (Bearer).**

| Concern | Decision |
| --- | --- |
| Token transport | `Authorization: Bearer <token>` |
| Token lifetime | `SANCTUM_TOKEN_TTL_MINUTES` (default 480 = one shift); stored `expires_at` |
| Token storage (SPA) | `sessionStorage` (tab-scoped, cleared on close) + in-memory; never `localStorage` |
| Token binding | `personal_access_tokens.tenant_id` — a token is permanently bound to one tenant |
| Hashing | Sanctum stores SHA-256 of the token; plaintext shown once |
| Passwords | bcrypt (`BCRYPT_ROUNDS=12`), min 12 chars, mixed case + number, checked against `Password::uncompromised()` in production |
| Brute force | `throttle:login` — 5 attempts / minute per (workspace, email, IP) + 30 / minute per IP |
| Logout | revokes the current token; "log out everywhere" revokes all |
| Inactive/suspended | inactive user or suspended tenant cannot log in and existing tokens are rejected |

**Why bearer tokens rather than Sanctum cookie SPA mode:** observers capture data on tablets that may be offline and sync later; the same API serves future native/mobile clients and integrations; tenant subdomains make cookie domain/CSRF configuration fragile. The XSS exposure of a JS-readable token is mitigated with a strict Content-Security-Policy, no `dangerouslySetInnerHTML`, short TTL and tab-scoped storage. Revisit if a BFF is introduced (ADR-0004).

### Login flow
```text
POST /api/v1/auth/login   X-Tenant: acme
{ email, password, device_name }
  → resolve tenant by slug (active?)          404/403 generic
  → bind TenantContext(acme) → RLS active
  → find user by email within tenant          (same generic 422 on any failure)
  → verify password, user active
  → create token (tenant-bound, expires_at)
  → audit 'auth.login' ; failed attempts audited as 'auth.login_failed'
  ← { data: { token, expires_at, user, tenant, permissions } }
```

Platform admins log in **without** `X-Tenant`; only users with `tenant_id IS NULL AND is_platform_admin` match.

## 2. Authorization

Every request answers four questions on the server (master prompt §61):

1. **Identity** — `auth:sanctum`
2. **Tenant** — `BindTenantContext` (token tenant = requested tenant) + RLS
3. **Resource access** — scoped route-model binding (foreign id ⇒ 404) and Policy tenant check
4. **Permission** — Policy → `$user->hasPermission('org_units.manage')`

### Permission model
- `permissions` is a **code-owned catalogue** (seeded from `config/permissions.php`); keys are `<resource>.<verb>`.
- `roles` are **tenant-owned**. On tenant provisioning the default role set is copied into the tenant, so each tenant can edit its roles without affecting others.
- `user_roles.organization_id` (nullable) scopes a role to one customer — e.g. a Customer Viewer at "Demo Paper & Pulp" sees only that organization. Organization scoping is enforced by `PermissionResolver::allows($user, $permission, $organizationId)` in policies and `organizationScope()` filters on list queries.
- Effective permissions are cached per user in Redis (`perm:{tenant}:{user}`) and invalidated on role/permission change.
- `Gate::before` grants nothing implicitly — not even to Tenant Admin. Tenant Admin simply holds every tenant permission. Platform admins hold no tenant permissions.

### Default roles (seeded per tenant)
| Role key | Intended for | Highlights |
| --- | --- | --- |
| tenant_admin | Customer IT/admin | everything in tenant incl. users/roles/audit |
| corporate_admin | Corporate OpEx lead | org, projects, studies, reports; no user admin |
| site_admin | Site/plant manager | org units, projects within scope |
| project_manager | Engagement manager | projects, studies, findings, actions, reports |
| consultant | Analyst | studies, observations, analysis, findings, recommendations |
| observer | Field observer | view assigned studies, capture observations |
| sme | Subject matter expert | review findings/recommendations |
| customer_viewer | Client stakeholder | read approved project data |
| executive_viewer | Executive | dashboards, KPIs, reports |

The full role × permission matrix lives in `backend/config/permissions.php` (single source of truth) and is rendered in the Roles screen.

## 3. Audit
Login/logout/failed login, every create/update/delete on audited models, permission and role changes, exports, report and AI generation, approvals. `audit_logs` is append-only: a PostgreSQL trigger rejects `UPDATE` and `DELETE`, and no API exists to modify it. Tenant admins can read their tenant's log; nobody can edit it.
