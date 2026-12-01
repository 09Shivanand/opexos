# ADR-0007: Generic trees for organisational and process hierarchies

**Status:** Accepted · 2026-10-03

## Context
Hierarchy depth and names differ by industry and customer (Site → Mill → Machine; Plant → Shop → Line → Station), and customers skip levels.

## Decision
One adjacency-list table per hierarchy (`org_units`, later `process_nodes`) whose nodes reference a tenant-configurable level type. Placement rules (`allows_root`, `allowed_parent_codes`) are configuration. A materialised path (`/id/id/`) and `depth` make subtree queries and moves cheap; moves rewrite descendants' paths in one statement.

## Consequences
No schema change for a new hierarchy shape. Level-specific attributes go into validated custom fields; entities with genuinely different attributes (equipment, operators) keep their own tables.
