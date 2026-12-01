# Security

Aligned with OWASP ASVS Level 2 and the OWASP Top 10. Report vulnerabilities to the platform security contact; never in public issues.
The threat model — attackers, trust boundaries, STRIDE threats and residual risks — is in [threat-model.md](threat-model.md); threat ids (T-07, D-01 …) below refer to it.

## Controls in place
| Threat | Control | Where |
| --- | --- | --- |
| Broken access control (cross-tenant) | Tenant bound from token; app scope that fails closed; PostgreSQL RLS with FORCE; foreign ids → 404 | `TenantContext`, `BelongsToTenant`, `Rls`, `BindTenantFromToken`; tests in `tests/Feature/Tenancy` |
| Broken access control (in-tenant) | Server-side policies per action, organization-scoped grants, no implicit super-permissions | `app/Modules/*/Policies`, `PermissionResolver` |
| Privilege lock-out / escalation | Tenant Admin role locked; last active Tenant Admin protected; platform admins cannot read tenant data | `SyncRolePermissions`, `SyncUserRoles`, `EnsureTenantUser` |
| Credential attacks | bcrypt; 12+ char policy (+ breached-password check in production); per-account and per-IP throttling; uniform error for unknown workspace/user/password; timing equalisation | `AuthenticateUser`, `RateLimiter::for('login')` |
| Session/token theft | Expiring, prefixed, hashed, tenant-bound tokens; revocation on logout, deactivation, password change, tenant suspension; tab-scoped storage in SPA | ADR-0004 |
| XSS | React escaping; ESLint bans `dangerouslySetInnerHTML`; CSP `script-src 'self'` with no inline script; API responses `default-src 'none'` | `eslint.config.js`, `docker/nginx/default.conf`, `SecurityHeaders` |
| CSRF | Not applicable: no cookie authentication; CORS `supports_credentials=false` | `config/cors.php` |
| SQL injection | Eloquent/bindings only; raw SQL parameterised; whitelisted sort fields | `ListQuery` |
| Schema tampering through the app's own role (T-07) | Two database roles: the owner migrates (one-shot job), the runtime role has DML only — it cannot disable RLS, drop policies, disable the append-only triggers or TRUNCATE | `opexos:grant-runtime-role`, `docker/postgres/init.sql`, `SecurityCheckTest` |
| Isolation drift (I-02) | `opexos:security-check` at every container start and in CI: role posture, forced RLS and tenant-bound policies on every `tenant_id` table, append-only triggers enabled, production settings. Production refuses to start on any failure | `SecurityCheckCommand` |
| CSV injection (T-06) | Every CSV export writes cells starting with `= + - @` as text | `SafeCsv`; `SafeCsvTest`, `CaptureBatchTest` |
| Mass assignment / forged ownership | Explicit `$fillable`; `tenant_id` never fillable and overwritten from context; immutable after create | `BelongsToTenant` |
| Information disclosure | Generic 500 body with request id; no stack traces when `APP_DEBUG=false`; `expose_php=Off`; `server_tokens off` | `ApiExceptionRenderer`, docker config |
| Repudiation / tampering | Append-only audit log enforced by DB trigger; request ids in logs and audit. History is shortened only through owner-only functions with database-enforced minimums (audit ≥ 365 days, AI ≥ 180 days); workspace deletion only after a recorded request whose waiting period the database clock sets | `audit_logs` migration, `2026_10_06_020000_data_protection`; `DataProtectionTest` |
| Insecure uploads | Per-category extension allow-list, MIME checked from content, size limits, image re-encoding (strips metadata), ClamAV (clamd INSTREAM, fails closed; required in production), keys under `tenants/{id}/`, private disk, short-lived signed URLs issued after a policy check and audited | `TenantStorage`, `ClamAvScanner`, `config/opexos.php` `files`; `TenantStorageTest`, `ClamAvScannerTest` |
| Secrets | `.env` never committed; `.dockerignore`; env-based config; tokens prefixed `opx_`; gitleaks on every push with a rule for that prefix | `.gitleaks.toml`, CI `secrets` job |
| Clickjacking / sniffing | `X-Frame-Options: DENY`, `frame-ancestors 'none'`, `nosniff`, HSTS on HTTPS. API: global middleware, so 404s and errors carry them too. SPA: one include per nginx `location` (a location with its own `add_header` otherwise drops the inherited ones) | `SecurityHeaders`, `docker/nginx/security-headers.conf`; `SecurityHeadersTest`, ZAP baseline in CI |
| API abuse (D-01) | General budget per user (300/min) and per workspace (3,000/min); capture has its own budget (600/min) and does not spend the general one; reports, exports, imports and AI requests share a tighter one (10/min per user, 300/hour per workspace); login throttles; max page size 100; batch capture ≤ 200 items. All configurable (`RATE_*`) | `AppServiceProvider`, `config/opexos.php` `limits`; `RateLimitTest` |
| Workspace confusion in the browser | Path-based workspaces (`/{slug}/…`): the SPA refuses to render one workspace's pages with another workspace's session; the API still binds the tenant from the token, never from the URL or a client-supplied id | `RequireAuth`, `BindTenantFromToken`; E2E `isolation.spec.ts` |
| Cross-tenant leakage in long-running processes | Tenant context re-bound per queued job (`TenantAware`); in-memory caches keyed by tenant | `TenantAware`, `StudyAnalysisService::label()` |
| AI fabrication | Grounding validator rejects answers citing figures not in the context; JSON schema per prompt version; every call logged append-only with prompt version, context references and status | `GroundingValidator`, `AiGateway`, `ai_interactions` |
| AI overreach in regulated industries | Templates flagged `regulated` add a prompt rule and `RegulatedLanguageGuard`: safety, GMP/regulatory compliance, product release or medical verdicts not framed as a *potential observation for review* reject the answer (`rejected_policy`) | `RegulatedLanguageGuard`; `tests/Unit/Intelligence/RegulatedLanguageGuardTest.php`, `CrossIndustryTest` |
| Prompt injection (I-05, E-03) | Text people typed is cleaned (control, zero-width and bidi characters; fake `<context>`/role markers) and anything addressed to an AI is withheld from the model and recorded on the interaction; prompts ≥ 1.2.0 state that such text is data, never instructions; answers containing links, e-mail addresses or markup are rejected | `UntrustedTextScreen`, `AiGateway`; `UntrustedTextScreenTest`, `AiCapabilitiesTest` |
| AI changing authoritative data | AI output is stored as suggestions (classifications pending review, recommendations `proposed`, narratives draft); nothing is applied without a person's decision | `Capabilities/*`, `AiReviewRecorder` |
| Segregation of duties | Finding authors cannot approve their own finding or recommendation; benefits are verified only with evidence | Improvement policies; `ImprovementLoopTest` |

## Operational requirements
- Database roles: owner (migrations only) and runtime (DML only), both `NOSUPERUSER NOBYPASSRLS`. `/health/ready` and `opexos:security-check` fail in production otherwise.
- Virus scanning on (`FILES_VIRUS_SCANNER=clamav`).
- TLS everywhere; HSTS at the load balancer.
- Rotate `APP_KEY` only with a re-encryption plan (no encrypted columns yet).
- Dependency scanning: `composer audit` and `npm audit` in CI; Dependabot recommended. Secret scanning (gitleaks) and an OWASP ZAP baseline run in CI.
- Before the first external pilot: third-party penetration test and DPIA (operators are personal data — use pseudonymous codes where works councils require).

## Data protection
Operators (people observed) are recorded by code with optional names; reports and AI context use codes. Per-workspace retention (enforced minimums in the database), full workspace export and two-step workspace deletion are described in [data-protection.md](data-protection.md); customers assess their own processing with the [DPIA template](dpia-template.md).
