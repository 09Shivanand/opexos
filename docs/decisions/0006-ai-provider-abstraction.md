# ADR-0006: AI behind a provider abstraction with human approval

**Status:** Accepted (design) · Implementation in Phase 11 · 2026-10-03

## Decision
An `AiProvider` interface with swappable drivers chosen per tenant; versioned prompt files; a context builder that only reads approved, tenant-scoped data; every call logged in `ai_interactions`; AI output can only create *proposed* suggestions that a human approves. AI has no write path to observations, measurements or KPIs. Details: `docs/architecture/06-ai-architecture-governance.md`.

## Consequences
Customers can mandate a provider; tests use a deterministic fake; every AI statement is traceable to its inputs and reviewer.
