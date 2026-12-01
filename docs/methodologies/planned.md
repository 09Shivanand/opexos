# Planned methodologies

SMED and Line Balancing (with takt) went live in Phase 2 wave 1 and OEE in wave 2 — see [smed.md](smed.md), [line-balancing.md](line-balancing.md) and [oee.md](oee.md).

These are registered in the Methodology Registry with status `planned`: the study wizard shows them (greyed, labelled *Planned*), and the API refuses to create studies with them (`409 methodology_not_available`). Nothing in the schema or the engine needs to change to make one live — see *Adding a methodology* in [architecture/08-study-engine.md](../architecture/08-study-engine.md#5-adding-a-methodology).

## Process & Flow

| Code | Name | Scope |
| --- | --- | --- |
| `VSM` | Value Stream Mapping | End-to-end material and information flow with lead-time ladder. |
| `SPAGHETTI` | Spaghetti Diagram | Movement paths on a layout. |
| `PROCESS_MINING` | Process Mining | Process discovery from system event logs. |

## Capacity & Productivity

| Code | Name | Scope |
| --- | --- | --- |
| `CAPACITY` | Capacity Study | Available versus required capacity. |

## Equipment

| Code | Name | Scope |
| --- | --- | --- |
| `TPM` | Total Productive Maintenance | Maintenance effectiveness programme. |
| `MTBF_MTTR` | MTBF / MTTR | Reliability and repair time. |

## Changeover

| Code | Name | Scope |
| --- | --- | --- |
| `CAMPAIGN_OPTIMISATION` | Campaign Optimisation | Sequencing and campaign length. |

## Quality

| Code | Name | Scope |
| --- | --- | --- |
| `FMEA` | FMEA | Failure modes, effects and risk priority. |
| `SPC` | Statistical Process Control | Control charts on process measurements. |
| `CAPABILITY` | Process Capability (Cp, Cpk, Pp, Ppk) | Capability against specification limits. |
| `YIELD` | Yield / First Pass Yield | Good output share at each step. |

## Human Factors

| Code | Name | Scope |
| --- | --- | --- |
| `RULA` | RULA | Rapid upper-limb assessment. |
| `REBA` | REBA | Rapid entire-body assessment. |
| `MANUAL_HANDLING` | Manual Handling | Load handling risk assessment. |
| `COGNITIVE_ERGONOMICS` | Cognitive Ergonomics | Mental workload and error traps. |

## Safety

| Code | Name | Scope |
| --- | --- | --- |
| `PHA` | Process Hazard Analysis | Structured hazard review. |
| `HAZOP` | HAZOP | Guideword-based deviation study. |

## Supply Chain

| Code | Name | Scope |
| --- | --- | --- |
| `MATERIAL_FLOW` | Material Flow | Flow of materials through the site. |
| `INVENTORY_ABC_XYZ` | Inventory ABC / XYZ | Value and variability classification. |
| `WAREHOUSE` | Warehouse Study | Picking, storage and travel analysis. |

## Cost & Sustainability

| Code | Name | Scope |
| --- | --- | --- |
| `COST_ANALYSIS` | Cost Analysis | Activity-based cost of the process. |
| `ENERGY` | Energy / Water / Waste / Carbon | Resource intensity per unit. |

## Planning

| Code | Name | Scope |
| --- | --- | --- |
| `SCHEDULING` | Scheduling & Resource Planning | Schedule adherence and resource loading. |

## What already exists for them

- **VSM, process mining, material flow**: process maps (lanes, typed steps, typed flows) and case-based timing.
- **Spaghetti diagrams**: locations with distances on observations; step coordinates on maps.
- **Line balancing, takt, capacity**: element standard times, `demand_per_hour`, bottleneck capacity and utilisation.
- **SMED / changeover**: internal vs external work can be a classification scheme; time study captures the elements.
- **SPC / capability**: the control-chart calculation (individuals and moving range) is already used for cycle times.
- **Ergonomics, safety**: classifications, findings with severity and root-cause status, the regulated-language guard for AI.
- **Cost and sustainability**: opportunity formulas (labour, capacity, time, custom) and benefits with verification.
