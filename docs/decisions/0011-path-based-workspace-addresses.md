# ADR-0011: Path-based workspace addresses

**Status:** Accepted · 2026-10-05

## Context
The Phase 1 prompt asks for customer addresses like `domain.com/customer-company`. The platform already resolved the workspace from a subdomain or an `X-Tenant` header at sign-in, and bound the tenant from the token afterwards (ADR-0004).

## Decision
The SPA serves every workspace page under `/{workspace}/…` and its sign-in under `/{workspace}/login`. The workspace slug in the URL chooses which sign-in screen and pages are shown; the API keeps binding the tenant from the bearer token and never trusts the URL on its own. If the signed-in workspace differs from the URL, the SPA shows a switch screen instead of the page. Subdomain addresses keep working when a base domain is configured. Reserved first segments: `login`, `platform`, `api`, `health`, `assets`, `w`, `invite`, `reset-password`. API calls carry the workspace as `X-Tenant`, which the server cross-checks against the token.

## Consequences
One certificate and DNS name are enough; links to a study can be shared inside a customer; onboarding a customer needs no DNS or code change. All in-app links are workspace-relative (`WsLink`, `useWsNavigate`).

## Alternatives considered
Subdomain only (needs wildcard DNS and certificates, awkward for on-prem) and slug-free URLs (shared links would not say which workspace they belong to).
