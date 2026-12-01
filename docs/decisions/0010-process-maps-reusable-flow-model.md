# ADR-0010: Process maps as the reusable flow model

**Status:** Accepted · 2026-10-05

## Context
Process Study needs swimlanes, typed steps (start, end, activity, decision, handoff, wait, approval, rework, loop) and flows, and the same model must later serve VSM, workflow analysis and process mining. The existing `process_nodes` tree describes *what work exists* (a library), not *how a case flows*.

## Decision
Add `process_maps` (one per study, or organization-level reference maps that can be copied), `process_map_lanes`, `process_map_steps` and `process_map_flows`, all tenant-scoped with forced RLS. Steps may link to a library node. A map is edited as a whole graph and validated on save (one start, at least one end, branching decisions, every step reachable, observed steps cannot be removed or retyped); it must be published before a process study starts, and publishing a changed map increments its version. Process-study observations reference `process_map_step_id` and a `case_ref`; analysis derives lead time, processing, waiting, handoffs (lane changes) and rework per case.

## Consequences
Time studies keep using the library; process studies use maps; both share the observation model. VSM can add inventory/queue steps and information flows to the same tables; process mining can create maps from event logs and reuse the case analysis.

## Alternatives considered
Storing flows on `process_nodes` (a tree cannot express loops, rework and handoffs) or as a JSON blob on the study (no referential integrity for observations, no RLS per row).
