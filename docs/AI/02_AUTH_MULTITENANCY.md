# 02 — Authentication, Multi-tenancy, RBAC & Audit

**Status:** 🟢 Done, with gaps (work packages 02.1–02.3; external security validation is in 12) · **Depends on:** 01 · **Spec:** §6–9, §60–62, §70

## Goal
Every tenant's data is isolated by construction. Every user can do exactly what their role allows, and every consequential act is recorded.

## What exists (do not rebuild)
| Capability | Implementation |
| --- | --- |
| Shared-schema tenancy, enforced twice | Application scope `BelongsToTenant` / `TenantScope` (fails closed) **and** PostgreSQL row-level security with `FORCE` (`Support/Database/Rls.php`) |
| Tenant bound from the token, not client input | `Tenancy/Http/Middleware/BindTenantFromToken.php`; `X-Tenant` header and subdomain are only cross-checked (mismatch → 403 `tenant_mismatch`) |
| Workspace login | Email unique per workspace. Uniform failure messages, timing equalisation, throttling, tenant-bound expiring Sanctum tokens with the `opx_` prefix |
| Platform administration | Provision and suspend workspaces (suspension revokes all tokens). Platform admins cannot read workspace data |
| RBAC | Code-owned permission catalogue (`config/permissions.php`). Roles are tenant-owned and editable. Role assignments can be scoped to one organization. Tenant Admin is locked; the last active Tenant Admin is protected |
| Audit | Append-only (database trigger), diffs, actor, IP, request id; audit log screen |
| Tests | `tests/Feature/{Auth,Tenancy,Authorization,Audit,Platform}` — isolation and RLS suites are mandatory for every new resource |

Read `docs/architecture/02-multi-tenancy.md`, `04-authentication-authorization.md` and ADRs 0002, 0004 and 0008 before touching anything here.

## Work packages

### 02.1 Account lifecycle
Today an admin types a temporary password. Replace that with:

- **Invitations.** Admin invites by email; user sets their own password. Signed, single-use, 72-hour link.
  - Table `user_invitations`: tenant-owned, RLS, token hashed.
  - Resend and revoke.
  - Audited.
- **Password reset.** Per workspace, through the Laravel password broker with a tenant-aware token table. Same uniform responses as login, so it cannot be used to discover accounts.
- **Change own password**, plus a "Your sessions" page:
  - lists the user's tokens with device name and last used;
  - lets the user revoke one or all.
- **Mail.** Templates go through Laravel Notifications on the `notifications` queue and carry tenant branding (logo, name).

### 02.2 Hardening the token model
- **Idle timeout.** Optionally revoke tokens unused for N minutes. This is a tenant setting, default off.
- **Login notification.** Optionally email the user when they sign in from a new device. Tenant setting.
- **Tenant security settings page:**
  - password minimum length (≥ 12);
  - token lifetime (bounded by platform maximum);
  - idle timeout;
  - allowed email domains for invitations.

### 02.3 Groundwork for later phases
- Generalise `TenantAware` job middleware into `app/Support/Queue/TenantAware.php`:
  - it re-binds `TenantContext` from a `tenant_id` the job carries;
  - a job without one fails closed.
  All queued work from 05 onwards uses it.
- Add `Support/Storage/TenantStorage`:
  - every object key is prefixed `tenants/{tenant_id}/…`;
  - signed URLs are issued only after a policy check;
  - every download is audited.
  Phases 07 and 10 use it.

## Tests
- Invitation flow: accept, expired link, reused link, revoked link.
- Password reset gives no hint whether an account exists.
- Sessions list and revoke.
- `TenantAware` job without a tenant fails.
- `TenantStorage` cannot produce a key or URL for another tenant.
- The isolation suite covers `user_invitations`.

## Acceptance criteria
- [ ] Admins invite users. No passwords travel through admins.
- [ ] Users reset and change passwords and manage their sessions.
- [ ] `TenantAware` and `TenantStorage` exist, are documented in `docs/architecture/02-multi-tenancy.md` and are tested.

## Out of scope (later)
SSO (SAML/OIDC), MFA, SCIM provisioning, support impersonation. These belong to enterprise tiers after the pilot; design the user model so they can be added.
