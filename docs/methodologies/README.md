# Methodologies

Every study runs one methodology from the **Methodology Registry** (`backend/config/methodologies.php`). The registry is the single place that says what a methodology captures, calculates, analyses, measures (KPIs), detects, recommends and reports. How the engine uses it is described in [architecture/08-study-engine.md](../architecture/08-study-engine.md).

| Code | Key | Status | Page |
| --- | --- | --- | --- |
| TIME_STUDY | `time` | Live | [time-study.md](time-study.md) |
| MOTION_STUDY | `motion` | Live | [motion-study.md](motion-study.md) |
| TIME_AND_MOTION | `time_motion` | Live | [time-study.md](time-study.md) + [motion-study.md](motion-study.md) in one capture pass |
| WORK_SAMPLING | `work_sampling` | Live | [work-sampling.md](work-sampling.md) |
| PROCESS_STUDY | `process` | Live | [process-study.md](process-study.md) |
| SMED | `smed` | Live (Phase 2) | [smed.md](smed.md) |
| LINE_BALANCING | `line_balancing` | Live (Phase 2) — includes takt | [line-balancing.md](line-balancing.md) |
| OEE | `oee` | Live (Phase 2) — includes MTTR / MTBF figures | [oee.md](oee.md) |
| 23 others | — | Planned | [planned.md](planned.md) |

## What is common to all methodologies

- **Observations** — one immutable model; corrections supersede, voids keep the row. Context (operator, team, shift, batch, equipment, location, case) is optional and recorded only when it matters.
- **Classifications** — every category list is configuration (`classification_schemes`); engines read a value's *semantic* (`waiting`, `walking`, `work`, `value_added` …), never its label, so tenants can rename freely.
- **Traceability** — every analysis result carries the observation count and input hash; finding evidence freezes the metric value and the observations behind it; KPIs keep their inputs.
- **Data quality** — observations outside the timing tolerance are flagged *suspect*; outliers use Tukey fences (`outlier_k`, default 1.5) and are shown, not silently dropped.
- **Improvement loop** — findings (reviewed by someone other than the author) → opportunities (estimates) → recommendations (approved) → actions → benefits (verified with evidence).
