# ADR-0008: Tenant = workspace; Organization = customer

**Status:** Accepted · 2026-10-03

## Context
The master prompt describes both an enterprise buying OpExOS for itself (tenant = customer) and a consulting team creating customers inside the platform (§87 "Create Customer → Create Site").

## Decision
A **tenant** is a workspace (consulting firm or enterprise). Inside it, **organizations** are customers (a consulting workspace has many; an enterprise usually one). Role assignments may be scoped to one organization, so a client stakeholder sees only their own data.

## Consequences
Both go-to-market motions use one model. Consultants work across their clients in one workspace; client data remains isolated from other workspaces by tenancy and from other clients by organization scoping.
