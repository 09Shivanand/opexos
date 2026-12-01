# Threat model (STRIDE)

Status: reviewed 2026-10-06 for the pilot release · Owner: platform engineering · Review: before each external pilot and after any change to a trust boundary.

Controls are listed in [security.md](security.md); this document is *why* they exist, what remains open, and how each claim is verified.

## 1. System and trust boundaries

```text
 Observer tablet / consultant browser                    Platform operator
 ┌────────────────────────────┐                          ┌──────────────────────┐
 │ SPA (React)                │                          │ CI/CD, migrate job   │
 │ offline capture queue      │                          │ (owner DB role)      │
 └────────────┬───────────────┘                          └──────────┬───────────┘
   B1 internet│  HTTPS, bearer token (tenant-bound)                 │ B5
 ┌────────────▼───────────────────────────────────────────────────▼───────────┐
 │ nginx (SPA, headers) → PHP API (Laravel)  ── queue ──► workers (TenantAware)│
 │   BindTenantFromToken → auth → policies → actions                           │
 └──────┬──────────────────────────┬──────────────────────────┬────────────────┘
     B2 │ runtime role (DML only)  │ B3 tenant-prefixed keys  │ B4 HTTPS, API key
 ┌──────▼───────────┐       ┌──────▼──────────┐       ┌───────▼─────────────────┐
 │ PostgreSQL       │       │ Object storage  │       │ AI provider (optional)  │
 │ forced RLS,      │       │ private, signed │       │ screened context only   │
 │ append-only trig.│       │ URLs, ClamAV    │       │                         │
 └──────────────────┘       └─────────────────┘       └─────────────────────────┘
```

| Boundary | Crosses it | Trust assumption |
| --- | --- | --- |
| B1 client → API | Every request, offline replays | Nothing from the client is trusted: tenant comes from the token, never the URL or body |
| B2 API → database | All data | The database enforces isolation even if the application is wrong (RLS), and history even if the application is compromised (triggers the runtime role cannot alter) |
| B3 API → object storage | Attachments, imports, reports | Files are hostile until scanned and re-encoded |
| B4 workers → AI provider | Screened study context | The provider is a processor; its *answers* are untrusted input |
| B5 operator → schema | Migrations | Only the one-shot migrate job holds owner credentials |

**Attackers considered.** A1 an outsider on the internet; A2 a user of workspace X trying to reach workspace Y; A3 a low-privilege user (observer, customer viewer) trying to act above their role; A4 hostile *content* — a note, an import file, an attachment — written by someone who never logs in, including text aimed at the AI; A5 a compromised dependency or a leaked secret. Out of scope for the pilot: a malicious platform operator with infrastructure access, nation-state actors.

## 2. Threats

Status: **M** mitigated and tested · **P** partly mitigated (residual risk in §3) · **O** open.

### Spoofing
| ID | Threat | Controls | Verified by | |
| --- | --- | --- | --- | --- |
| S-01 | Credential stuffing / brute force on login | Per-account+IP and per-IP throttles, uniform errors, timing equalisation, breached-password check in production | `LoginTest`, `RateLimiter::for('login')` | M |
| S-02 | Stolen bearer token reused | Tokens expire (≤ 24 h, workspace-configurable), are revoked on logout, password change, deactivation, suspension; stored in `sessionStorage`; `opx_` prefix for secret scanners | `AccountLifecycleTest`, `opexos:security-check` | P |
| S-03 | Token from workspace X presented to workspace Y | Token permanently bound to one tenant; tenant derived from token, the URL/header only selects the login page | `TenantIsolationTest`, E2E `isolation.spec.ts` | M |

### Tampering
| ID | Threat | Controls | Verified by | |
| --- | --- | --- | --- | --- |
| T-01 | Writing rows into another tenant | RLS `WITH CHECK` on every tenant table; `tenant_id` never fillable | `RowLevelSecurityTest`, `FullIsolationTest`, `opexos:security-check` | M |
| T-02 | Rewriting raw observations to change a standard time | Raw columns immutable (trigger); corrections create superseding rows; every figure traces to its observations | `observations_immutable`, `StudyAnalysisTest` | M |
| T-03 | Erasing the audit trail | `audit_logs` append-only and TRUNCATE-proof (triggers) | `AuditLogTest`, security check | M |
| T-04 | Mass assignment / forged ownership | Explicit `$fillable`; ownership from context | Feature tests per module | M |
| T-05 | Duplicate or replayed capture | Idempotent `client_uuid` + payload hash; conflicting replay refused | `CaptureBatchTest` | M |
| T-06 | Malicious import file (CSV formula, zip bomb) | Extension + content MIME allow-list, size limits, rows validated before commit; exported CSV cells starting with `= + - @` are prefixed | `ImportTest` | M |
| T-08 | Erasing history through retention or workspace deletion (an insider or an injection calling the purge) | Owner-only `SECURITY DEFINER` functions with minimums in SQL; deletion requests are permanent, cannot be back-dated or marked purged except by the purge; ≥ 7-day waiting period by the database clock | `DataProtectionTest`; manual probes as the runtime role (documented in data-protection.md) | M |
| T-07 | Runtime role used to `ALTER TABLE … DISABLE ROW LEVEL SECURITY` or disable the append-only triggers (e.g. via an injection) | Two roles: schema owner only in the migrate job; runtime role has DML only, no TRUNCATE/TRIGGER/CREATE; strict check refuses to start in production otherwise | `GrantRuntimeRoleCommand`, `SecurityCheckTest`; CI e2e job runs with the split roles | M |

### Repudiation
| ID | Threat | Controls | Verified by | |
| --- | --- | --- | --- | --- |
| R-01 | "I never approved that finding" | Audit log with actor, before/after, request id; segregation of duties (authors cannot approve their own) | `ImprovementLoopTest`, `AuditLogTest` | M |
| R-02 | "The AI wrote that, not us" | Every AI call stored append-only with prompt version, context references, status, reviewer and decision | `AiCapabilitiesTest` | M |

### Information disclosure
| ID | Threat | Controls | Verified by | |
| --- | --- | --- | --- | --- |
| I-01 | Reading another tenant's data via the API | App scope that fails closed + forced RLS + foreign ids → 404 | `FullIsolationTest` (every product endpoint) | M |
| I-02 | A new table added without RLS | CI and deploy-time check: every `tenant_id` table has forced RLS and tenant-bound policies | `opexos:security-check`, `FullIsolationTest` | M |
| I-03 | Customer viewer sees work in progress | Results visible from *review* onwards; policies per action | `PermissionTest` | M |
| I-04 | Personal data sent to the AI provider | Context uses operator codes, never names or user identities; workspace switch, capability allow-list | `test_context_never_contains_operator_or_user_names` | M |
| I-05 | Prompt injection exfiltrating data through an AI answer (links, images, markup in a report) | Field text screened; answers with links, addresses or markup rejected (`rejected_policy`) | `UntrustedTextScreenTest`, `AiCapabilitiesTest` | M |
| I-06 | Stack traces / versions leaking | Generic error body with request id, `APP_DEBUG` off (checked), `expose_php` off, `server_tokens off`; headers on every response incl. 404 | `SecurityHeadersTest`, ZAP baseline | M |
| I-07 | Secrets committed | gitleaks in CI on every push with an `opx_` token rule | `.gitleaks.toml`, CI `secrets` job | M |
| I-08 | Files reachable without authorisation | Private bucket, tenant-prefixed keys, short-lived signed URLs after a policy check | `TenantStorageTest` | M |

### Denial of service
| ID | Threat | Controls | Verified by | |
| --- | --- | --- | --- | --- |
| D-01 | One workspace (or a runaway script) starving the others | Per-user and per-workspace API budgets; capture separate; bulk work (reports, exports, imports, AI) tighter per user and per workspace-hour; AI token budget per month | `RateLimitTest` | M |
| D-02 | Large analyses blocking requests | Cached snapshots; studies over 20,000 observations recomputed only in the background | `docs/deployment/performance.md` | M |
| D-03 | Burst of offline devices reconnecting | Batches ≤ 200 rows; burst of 1,000 rows/s completes without errors on 2 vCPU; workers recycle and restart | `scripts/perf/bench.py` | P |
| D-04 | Malware upload consuming scanner / storage | Size limits per category; ClamAV fails closed when unreachable | `ClamAvScannerTest` | M |

### Elevation of privilege
| ID | Threat | Controls | Verified by | |
| --- | --- | --- | --- | --- |
| E-01 | Observer or viewer calling manager endpoints | Server-side policies on every action; UI hides, server refuses | `PermissionTest`, `StationStudyTest` | M |
| E-02 | Tenant admin escalating to platform | Platform administrators are separate identities; tenant roles cannot grant platform permissions | `ProvisionTenantTest` | M |
| E-03 | Prompt injection making the AI act with the user's authority | AI output is suggestions only; nothing changes without a person's decision; instructions in field text withheld; prompts ≥ 1.2.0 treat field text as data | `AiCapabilitiesTest`, `UntrustedTextScreenTest` | M |
| E-04 | Session-level bypass of RLS (`app.bypass_tenant`) | Only set by platform code paths (`runAsPlatform`); no raw SQL takes user input; see §3 | code review, `SecurityCheckTest` | P |

## 3. Residual risks and decisions

| Risk | Why it remains | Decision / next step |
| --- | --- | --- |
| **E-04** The bypass setting is a session variable the runtime role can set. An SQL injection could set it. | Platform jobs (provisioning, template publishing) need to cross tenants without a superuser. | Accepted for the pilot: all SQL is parameterised (bindings, whitelisted sort fields). Next: move platform work to a separate `opexos_platform` role with `BYPASSRLS`, and drop the variable from the policies. |
| **S-02** A token stolen from an unlocked tablet is valid until it expires (default one shift). | Field devices are shared; shorter tokens interrupt capture. | Workspace admins can shorten the lifetime and revoke all sessions; idle timeout in the SPA. |
| **D-03** A simultaneous burst of 20 devices waits ~6 s on the smallest deployment. | Hardware sizing, not correctness: no row is lost or duplicated. | Sizing guide in `performance.md`; scale API workers horizontally. |
| Prompt-injection screening is pattern-based. | No filter catches every phrasing. | Defence in depth: the screen, the prompt rule, schema + grounding + reference checks, output link/markup ban, and — decisive — no AI output takes effect without human review. |
| Uploaded files are not scanned unless ClamAV is configured. | Optional service for local/demo use. | `opexos:security-check` fails in production when `FILES_VIRUS_SCANNER` is not `clamav`. |
| No third-party penetration test yet. | Pre-pilot. | Required before the first external pilot (see `security.md`). |

## 4. How it is checked

| When | What |
| --- | --- |
| Every push | Backend suite (tenant isolation over every product endpoint, RLS, security check, limits, AI injection), `composer audit`, `npm audit`, gitleaks |
| Every push (e2e job) | App runs as the runtime role after migrating as the owner; `opexos:security-check --strict`; Playwright incl. isolation; OWASP ZAP baseline on the SPA and API (rules in `.zap/rules.tsv`) |
| Every deploy | API container runs `opexos:security-check` on start; production treats warnings as failures and the container does not start |
| Before each external pilot | Review this document; penetration test; customer completes the DPIA (`docs/security/dpia-template.md`) |
