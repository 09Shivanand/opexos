# ADR-0004: Bearer-token authentication (Sanctum) for the SPA

**Status:** Accepted · 2026-10-03

## Context
Clients: a browser SPA on tenant subdomains, tablets used for field observation that may work offline, and future integrations/mobile apps.

## Decision
Sanctum personal access tokens sent as `Authorization: Bearer`. Tokens are bound to a tenant (`personal_access_tokens.tenant_id`), expire (`SANCTUM_TOKEN_TTL_MINUTES`, default one shift), carry a recognisable prefix (`opx_`) for secret scanning, and are revoked on logout, password change, deactivation and tenant suspension. The SPA stores the token in `sessionStorage`, never `localStorage`. Sanctum's cookie/CSRF mode and its `/sanctum/csrf-cookie` route are disabled.

## Consequences
- One auth model for browser, tablet and integrations; CSRF is not applicable (no ambient credentials).
- XSS would expose a token, so: strict CSP with no inline script, a lint rule banning `dangerouslySetInnerHTML`, React escaping, short TTL. Revisit with a BFF/HttpOnly-cookie pattern if risk assessment requires.
