# Time Study (`TIME_STUDY`)

Times each work element over repeated cycles to establish observed, normal and standard time, variation, and how many more cycles are needed. **Time & Motion** (`TIME_AND_MOTION`) is the same capture with motion classification, distance and material added.

## Capture
- Modes: **stopwatch** (one element at a time), **continuous** (tapping the next element closes the previous one — no gaps), **manual** entry.
- Per observation: element (process node or a study element discovered in the field), start/end, duration (ms), observer; optional cycle, operator, team, shift, batch, equipment, location, performance rating, quantity, classifications, notes, attachments.
- Cycle numbers are assigned per observer and element, so several observers can time the same operation simultaneously.

## Settings (validated per study)
| Setting | Meaning |
| --- | --- |
| `rating_method` | `per_observation` · `study_level` (with `study_rating`) · `none` |
| `allowance_method` | `percent` (`allowance_percent`) · `fixed_seconds` (`allowance_seconds`) · `none`; `element_allowances` override per element |
| `accuracy_target`, `confidence` | Relative error and confidence for the sample-size check (defaults ±5 %, 95 %) |
| `timing_tolerance_seconds` | Start/end vs duration mismatch beyond which an observation is flagged suspect |
| `outlier_k` | Tukey fence multiplier |
| `demand_per_hour` | Customer demand; enables measured bottlenecks against takt |
| `schemes` | Which classification schemes the capture screen offers |

## Calculations
```text
observed time  = mean of valid observation durations (per element)
normal time    = observed × rating / 100            (per observation, or one study rating)
allowance      = normal × allowance % / 100   or   fixed seconds per element
standard time  = normal + allowance
cycle time     = sum of element times within one cycle (complete cycles only)
sample size    n' = (z · s / (e · x̄))²            (z from confidence, e = accuracy target)
control limits = x̄ ± 2.66 · MR̄                   (individuals chart of cycle times)
```
Statistics per element: n, mean, median, min, max, range, standard deviation, coefficient of variation, P10/P85/P90, box-plot quartiles, outliers. Every figure in the time analysis lists the rating and allowance method used, so the standard time can be re-derived by hand.

## Analyses
`summary`, `time`, `cycle`, `value` (VA / BVA / NVA split), `delays` (by delay reason, cycles affected), `comparison` (operator, shift, batch, team, location — Welch's t-test, groups below 5 observations marked not comparable), `sample-size`, `bottleneck`.

## KPIs
Average and median cycle time, cycle-time variation, standard time per cycle, touch time, value-added share, non-value-added time, waiting share, operator utilisation, throughput, batch duration, process duration (and for Time & Motion also walking share and distance per cycle).

## Pattern detectors
High waiting, recurring delay, unusual variation, bottleneck, group difference, outlier cluster (+ excess movement for Time & Motion).

## Report
`time_study_report` (Time & Motion uses `study_report`): cover with analyst and version, scope and methodology (rating and allowance method stated), study team, data collection (period, observers, batches, shifts), element table with standard times, cycle chart, value split, delays, bottlenecks, findings, recommendations, actions, opportunities, appendix.
