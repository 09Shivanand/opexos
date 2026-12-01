# ADR-0001: Modular monolith, not microservices

**Status:** Accepted · 2026-10-03

## Context
The MVP is built by one team, the domains read each other heavily (observations feed analysis, KPIs, findings, reports and AI), and there is no independent scaling requirement yet. The master prompt forbids microservices for the MVP but requires boundaries that allow later extraction.

## Decision
One Laravel application with modules under `app/Modules/<Module>`. Modules own their models, actions, HTTP layer, policies and migrations. Cross-module writes go through the owning module's Actions; side-effects through domain events. `app/Support` is a dependency-free kernel.

## Consequences
- One deploy, one database transaction across modules when needed, simple local setup.
- Discipline is enforced by review and (Phase 13) an architecture test that forbids illegal namespace dependencies.
- A module can later become a service: its tables, actions and events are already its public contract.

## Alternatives considered
Microservices (rejected: operational cost, distributed transactions, no scaling need). Unstructured monolith (rejected: becomes impossible to extract or reason about).
