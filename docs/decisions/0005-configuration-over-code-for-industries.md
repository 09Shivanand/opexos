# ADR-0005: Industries are configuration, never code

**Status:** Accepted · 2026-10-03

## Context
OpExOS must serve chemical, pharma, paper & pulp, automotive and later many more industries from one core (master prompt §3–4).

## Decision
Industry differences live only in data: terminology, hierarchy levels, classification schemes, process libraries, custom fields, KPI definitions and report templates, delivered as **versioned industry templates** that are materialised (copy-on-write) into a tenant. Core engine code never branches on industry. `scripts/check-industry-neutrality.sh` fails CI if industry vocabulary appears in core modules.

## Consequences
New industries ship as template versions. Engines reason about semantic hints (e.g. `value_added`) rather than labels. Some features need a generic design up front (e.g. classification schemes instead of a `motion_type` enum).
