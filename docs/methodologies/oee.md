# Overall Equipment Effectiveness (`OEE`)

Follows one or more pieces of equipment and records what each is doing over time, why it stops, and how many good and rejected units it makes. From that: **availability × performance × quality**, the **six big losses**, stop reasons, and breakdown reliability (MTTR, MTBF) — per equipment and per shift.

## Capture (equipment-state mode)
The capture screen shows one large button per **equipment state** (classification scheme `equipment_state`, generic template 1.2.0):

| State | Semantic | Counts as |
| --- | --- | --- |
| Running | `running` | run time |
| Minor stop | `minor_stop` | performance loss (jams, blocked, starved, small adjustments) |
| Breakdown | `breakdown` | availability loss |
| Setup / changeover | `setup` | availability loss |
| Planned stop | `planned_stop` | outside planned production time (breaks, planned maintenance) |
| No demand | `no_demand` | outside planned production time |

- Tapping a state closes the running segment and opens the next; each segment is an observation (duration + state, and for stops an optional **delay reason**). The running segment, with its equipment, is kept on the device, so a reload or a flat battery does not lose when it started. Keys 1–6 pick states, space ends.
- **Production counts** are separate observations: `quantity` = good units, `reject_quantity` = rejected units (scrap and rework), with a unit (e.g. *panels*). Enter the units made since the last count.
- Pick the equipment before starting; everything is also cut by shift (resolved from the start time).

## Settings
| Setting | Meaning |
| --- | --- |
| `ideal_rate_per_hour` | Rated (nameplate) speed — the basis of performance. |
| `ideal_cycle_time_s` | Alternative: ideal seconds per unit (used when both are set). |
| `oee_target` | Target as a fraction (default 0.85). |

## Calculations (`Analysis/Calculations/Oee.php`)
```text
planned production time (PPT) = observed time − planned stops − no demand
run time                      = PPT − breakdowns − setups
availability                  = run time ÷ PPT
performance                   = ideal cycle time × (good + rejected) ÷ run time
quality                       = good ÷ (good + rejected)
OEE                           = A × P × Q  = ideal cycle time × good ÷ PPT
TEEP                          = OEE × PPT ÷ observed time
MTTR = mean breakdown duration · MTBF = run time ÷ breakdowns
```
Loss waterfall (adds back to observed time): planned stops · breakdowns · setups · minor stops · reduced speed (run time − minor stops − ideal time of the output) · defects (ideal time of the rejects) · fully productive time. Time with no state is shown and counted as running. A rated speed slower than reality gives performance above 100 % and is reported, not clamped. Without a rated speed, availability and quality are still given; performance and OEE are left empty rather than guessed.

## Analyses, KPIs and report
- Analyses: `summary`, `oee`, `delays`.
- KPIs (generic template 1.2.0): OEE, availability, performance, quality rate, TEEP, downtime, MTTR, MTBF.
- Report template `oee_report`: section *Overall equipment effectiveness* with the loss waterfall (`waterfall` chart), time per state, stop-reason Pareto and per-equipment and per-shift tables.
- Findings can cite `oee:oee`, `oee:availability`, `oee:performance`, `oee:quality`, `oee:losses.minor_stops_s`, `oee:reliability.mttr_s`, `oee:stop_reasons[Jam or blockage].time_s`.
- Industry templates 1.2.0 add OEE study types: automotive *Press line OEE*, pharma *Tablet press OEE*, paper *Paper machine OEE*, chemical *Packing line OEE*.

## Demo
Scenario D (automotive), study `OEE-PRS-01` *Press Line OEE Baseline*: press lines 1 and 2 over shifts A and B (32 hours), rated 600 panels per hour. OEE ≈ 69 % against a 75 % target; line 2 is weaker, and its jams, starved and blocked stops cost more time than its breakdown — the finding behind an autonomous-maintenance action.
