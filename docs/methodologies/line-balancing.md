# Line Balancing & Takt (`LINE_BALANCING`)

Times each task of a line, sets **takt** from available time and demand, loads the stations (yamazumi), finds the bottleneck station and proposes a balance that reaches takt with as few, as even stations as the task order allows. Takt is part of this methodology rather than a methodology of its own.

## Capture
- Scope the study on the line (or the part of it being balanced), e.g. automotive `ASM` with stations 05 (door fitment) and 06 (wiring harness). The tasks are the capturable elements under it; headings above timed tasks are ignored.
- Time complete cycles (one unit through all tasks). Rating and allowance work as in a time study, so task times are standard times by default.

## Settings
| Setting | Meaning |
| --- | --- |
| `available_minutes_per_period`, `demand_per_period` | takt = available time ÷ demand (e.g. 450 min ÷ 450 units = 60 s). `demand_per_hour` is used when these are not set. |
| `stations` | `[{ code, name }]` in line order (unique codes: letters, digits, `.` `_` `-`). |
| `element_stations` | `{ "node:{id}": "ST05" }` — today's assignment; the codes must exist in `stations`. |
| `precedence_mode` | `sequence` (keep the element order — the safe default), `free` (any order), `custom`. |
| `precedence` | For `custom`: `{ task key: [predecessor keys] }`; a loop is refused. |
| `time_basis` | `standard` (rated, with allowance) or `observed` (mean). |
| rating / allowance settings | As for a time study. |

Stations and assignment are edited in the **Line balance** analysis tab, which previews loads before saving and can adopt the proposed balance as the layout.

## Calculations (`Analysis/Calculations/LineBalance.php`)
```text
task time            = standard time (or observed mean) × occurrences per cycle
station load         = Σ task times assigned to the station
line cycle time      = largest station load (the bottleneck)
balance efficiency   = Σ loads ÷ (stations used × line cycle time);  balance delay = 1 − efficiency
smoothness index     = √ Σ (line cycle time − load)²
minimum stations     = ⌈ work content ÷ takt ⌉
capacity per hour    = 3600 ÷ line cycle time
```
**Proposed balance — largest-candidate rule:** open a station; repeatedly add the longest task whose predecessors are already placed and that still fits under takt; when nothing fits, open the next station. A task longer than takt is placed alone and flagged (split it, add a parallel station or reduce it). Tasks caught in a precedence loop are reported, never looped on.

## Analyses, KPIs and report
- Analyses: `summary`, `line-balance`, `time`, `cycle`, `value`, `comparison`, `sample-size`.
- KPIs (generic template 1.1.0): takt time, line cycle time, balance efficiency, stations, theoretical minimum stations, line capacity per hour, plus standard time per cycle and average cycle time.
- Report template `line_balance_report`: section *Line balance and takt* with today's and the proposed yamazumi (`yamazumi` chart: stacked task blocks per station, dashed takt line, stations above takt outlined and marked ▲), station and task tables.
- Findings can cite `line-balance:takt_s`, `line-balance:current.cycle_time_s`, `line-balance:current.efficiency`, `line-balance:min_stations`, `line-balance:stations[ST05].load_s`.

## Demo
Scenario D (automotive), study `LB-T1-01` *Trim Line 1 Balance (stations 05–06)*: 12 timed cycles, takt 60 s from 450 minutes and 450 vehicles a shift. Both stations run above takt today; keeping the task order, the proposal reaches takt with three stations.
