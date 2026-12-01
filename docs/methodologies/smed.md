# SMED / Setup Reduction (`SMED`)

Times real changeovers element by element, separates the work done with the machine stopped (**internal**) from the work that can be done while it runs (**external**), and plans how to shrink the machine-stopped time: convert internal work to external, eliminate it, or make it shorter. The output is today's versus the planned changeover time and the machine hours the plan frees each year.

## Capture
- Scope the study on the setup activity in the process library (e.g. pharma `CMP-SET` *Compression machine setup*, automotive `PRS-DC` *Die change*, paper winder set change).
- **Each changeover is one cycle.** Use the stopwatch or continuous mode and time every element of the changeover; start a new cycle for the next changeover. Observations without a cycle number are left out of the changeover analysis (and listed in its notes).
- Context that pays off: equipment (which press), operator, batch/product, shift; delay reasons for interruptions.

## The SMED plan (study settings)
Recorded in the **Changeover** analysis tab — the planner saves into the study settings, which are validated on the server:

| Setting | Meaning |
| --- | --- |
| `smed_elements` | `{ "node:{id}": { type, action, reduction_pct, note } }` per element key. `type` = `internal` \| `external` \| `null` (not classified yet). `action` = `keep` \| `externalize` \| `eliminate` \| `reduce`; `reduce` needs `reduction_pct` (0–100). |
| `changeovers_per_year` | Turns the saving per changeover into machine hours per year. |
| `downtime_cost_per_hour` | Optional value of one machine hour; gives a value per year. |

**Unclassified work counts as internal** (the machine is assumed stopped until someone shows otherwise) and is listed so it gets classified. Moving external work "to external" is ignored.

## Calculations (`Analysis/Calculations/Smed.php`)
```text
time per changeover (element)  = Σ element durations in changeovers ÷ number of changeovers
internal today                 = Σ time of elements counted internal
proposed internal              = Σ per element: externalize → 0 · eliminate → 0 · reduce → t × (1 − r) · keep → t
proposed external              = externalized elements + external elements (reduced where planned)
internal reduction             = internal today − proposed internal   (also as a share)
machine hours freed per year   = internal reduction × changeovers per year ÷ 3600
```
Each element row carries its occurrences, the number of changeovers it appears in, its statistics and the saving; the run of changeovers shows each total and its machine-stopped time.

## Analyses, KPIs and report
- Analyses: `summary`, `smed`, `time`, `cycle`, `value`, `delays`, `comparison`.
- KPIs (generic template 1.1.0): changeover time, internal setup time, external setup time, proposed internal setup time, planned internal time reduction (%), plus NVA time and waiting share.
- Report template `smed_report`: section *Changeover analysis (SMED)* with today-versus-plan bars (`segments` chart), the actions that free the most machine time, the element plan table and the changeover run chart.
- Findings can cite `smed:current.internal_s`, `smed:proposed.internal_s`, `smed:internal_reduction_share`, `smed:annual.hours_freed_per_year`, `smed:elements[CODE].per_changeover_s`.

## Demo
Scenario B (pharma), study `SMED-CMP-01` *Tablet Press Changeover*: six product changeovers on press 2, every element classified in an SMED workshop — change parts moved to external work on a kitted trolley, turret segments pre-set off-line, recipe start settings; first-off IPC and QA release stay internal (GMP). About a third of the machine-stopped time is planned out.
