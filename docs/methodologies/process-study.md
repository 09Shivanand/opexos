# Process Study / Process Mapping (`PROCESS_STUDY`)

Maps a process across swimlanes and times real cases (a patient, a batch, an order) through it, to measure lead time, processing time, waiting, handoffs and rework.

## The map
- **Lanes**: departments, roles, systems, external parties or the customer (e.g. Patient · Front desk · Billing).
- **Steps** typed as `start`, `end`, `activity`, `decision`, `handoff`, `wait`, `approval`, `rework`, `loop`. Start and end are not timed; all other types can be.
- **Flows** between steps, typed `normal`, `rework`, `loop`, `exception`; decisions have labelled branches.
- Saving validates the graph: exactly one start, at least one end, decisions with two or more branches, every step reachable from the start, no flow out of an end. Steps that already have observations cannot be removed or change type.
- A map must be **published** before the study can start; saving changes to a published map increments its version. Maps can be copied from an organization-level reference map.
- The same tables are designed to carry future VSM, workflow and process-mining methodologies.

## Capture
The capture screen lists the timed steps by lane. The observer enters or picks a **case reference** and taps steps as the case moves; gaps between steps are kept (they become untracked waiting).

## Calculations (per case)
```text
lead time        = end of last step − start of first step
processing time  = Σ durations of activity, decision, approval, handoff, rework and loop steps
waiting time     = Σ wait-step durations + untracked gaps between consecutive steps
handoffs         = changes of lane between consecutive steps (handoff steps when the map has no lanes)
rework           = observations on rework steps + repeated visits to any step except a decision
efficiency       = processing ÷ lead time
```
Study level: mean / median / range of each, efficiency over all cases, per-step mean and share of lead time, time per lane, the case list (up to 500 cases; each lists its observation ids).

## Analyses and KPIs
Analyses: `summary`, `process`, `value`, `delays`, `bottleneck`. KPIs: lead time, processing time, waiting time, handoff count, rework count, process efficiency (+ healthcare template: registration lead time, patient waiting share).

## Demo
Scenario E (healthcare, Patient Registration Process Study): 20 walk-in patients over two mornings across Patient, Front desk and Billing lanes; every 4th patient of a morning loops back to collect missing documents.
