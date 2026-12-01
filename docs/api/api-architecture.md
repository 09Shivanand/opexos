# API Architecture

Base path: `/api/v1` · Format: JSON · Auth: Bearer token · Spec: `docs/api/openapi.yaml` (OpenAPI 3.1)

## 1. Headers
| Header | Direction | Purpose |
| --- | --- | --- |
| `Authorization: Bearer <token>` | request | authentication |
| `X-Tenant: <slug>` | request | requested workspace (required for login; cross-checked afterwards). Optional when the host is `<slug>.<TENANCY_BASE_DOMAIN>` |
| `Accept: application/json` | request | (forced server-side anyway) |
| `X-Request-Id` | both | correlation id; generated if absent, echoed back, written to logs and audit |
| `Idempotency-Key` | request | (Phase 7) for observation submission |

## 2. Response envelope
Success:
```json
{ "data": { }, "meta": { }, "message": null }
```
Collections add pagination in `meta`:
```json
{ "data": [ ], "meta": { "page": 1, "per_page": 25, "total": 112, "last_page": 5 }, "message": null }
```

Errors (always the same shape):
```json
{
  "data": null,
  "message": "The given data was invalid.",
  "error": {
    "code": "validation_failed",
    "status": 422,
    "details": { "email": ["The email field is required."] },
    "request_id": "01J…"
  }
}
```

| HTTP | `error.code` | When |
| --- | --- | --- |
| 400 | `bad_request` / `tenant_required` | malformed request, workspace missing at login |
| 401 | `unauthenticated` | missing/invalid/expired token |
| 403 | `forbidden`, `tenant_mismatch`, `tenant_suspended`, `account_inactive` | authenticated but not allowed |
| 404 | `not_found` | resource absent **or belongs to another tenant** |
| 405 | `method_not_allowed` | |
| 409 | `conflict` | state conflict (e.g. deleting an org unit with children) |
| 422 | `validation_failed`, `invalid_credentials` | validation |
| 429 | `too_many_requests` | throttling (`Retry-After` header set) |
| 500 | `server_error` | message is generic; details only in logs with `request_id` |

Stack traces are never returned when `APP_DEBUG=false`.

## 3. Conventions
- Resources are plural nouns: `/org-units`, `/organizations`.
- Pagination: `?page=&per_page=` (max 100). Sorting: `?sort=name` / `?sort=-created_at` against a per-endpoint whitelist. Filtering: `?filter[status]=active`. Search: `?q=`.
- IDs are UUID strings. Timestamps ISO-8601 UTC.
- Partial updates use `PATCH`.
- Field names snake_case.
- Versioning: breaking changes go to `/api/v2`; additive changes stay in v1.

## 4. Implemented endpoints (Foundation)
| Method | Path | Permission |
| --- | --- | --- |
| GET | `/health` | public (liveness) |
| GET | `/health/ready` | public (readiness: db, cache, redis, RLS role check) |
| POST | `/api/v1/auth/login` | public, throttled |
| POST | `/api/v1/auth/logout` | authenticated |
| POST | `/api/v1/auth/logout-all` | authenticated |
| GET | `/api/v1/auth/me` | authenticated |
| GET | `/api/v1/workspace` | authenticated (tenant profile, settings, branding) |
| GET | `/api/v1/organizations` | `organizations.view` |
| POST | `/api/v1/organizations` | `organizations.manage` |
| GET/PATCH/DELETE | `/api/v1/organizations/{id}` | view / manage |
| GET | `/api/v1/org-level-types` | `org_units.view` |
| POST | `/api/v1/org-level-types` | `configuration.manage` |
| PATCH/DELETE | `/api/v1/org-level-types/{id}` | `configuration.manage` |
| GET | `/api/v1/org-units` | `org_units.view` (`filter[organization_id]`, `filter[parent_id]`, `q`) |
| GET | `/api/v1/org-units/tree?organization_id=` | `org_units.view` |
| POST | `/api/v1/org-units` | `org_units.manage` |
| GET/PATCH/DELETE | `/api/v1/org-units/{id}` | view / manage |
| GET | `/api/v1/users` | `users.view` |
| POST | `/api/v1/users` | `users.manage` |
| GET/PATCH | `/api/v1/users/{id}` | view / manage |
| PUT | `/api/v1/users/{id}/roles` | `roles.assign` |
| GET | `/api/v1/roles` | `roles.view` |
| GET | `/api/v1/permissions` | `roles.view` |
| PUT | `/api/v1/roles/{id}/permissions` | `roles.manage` |
| GET | `/api/v1/audit-logs` | `audit.view` |
| GET | `/api/v1/platform/tenants` | platform admin |
| POST | `/api/v1/platform/tenants` | platform admin (provisions tenant + roles + admin user) |
| PATCH | `/api/v1/platform/tenants/{id}` | platform admin (status/suspend) |
