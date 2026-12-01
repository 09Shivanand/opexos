# 08 — Time & Motion Study Analysis

**Status:** 🔴 Not started · **Depends on:** 07 · **Spec:** §21, §21a, §22–24, §37 (study dashboard), §50

## Goal
Turn raw observations into the analysis an industrial engineer trusts:
- cycle statistics with outliers and variation;
- the full time-study chain from observed time to standard time;
- the number of cycles still needed;
- motion and value-added breakdowns;
- work-sampling proportions with confidence intervals.

Every analysis must be reproducible from raw data.

## Work packages

### 08.1 Calculation core (pure, no database)
`app/Modules/Analysis/Calculations/*` holds pure PHP classes with exhaustive unit tests against hand-calculated fixtures.

**`DescriptiveStats`**
- n, sum, mean, median, min, max, range;
- sample standard deviation, coefficient of variation, P10/P85/P90.

**`OutlierDetector`**
- Tukey IQR with configurable k (default 1.5).
- Optionally z-score.
- Returns flags and the reason. Outliers are never removed silently.

**`StandardTime`**
- observed mean;
- performance rating → normal time = observed × (rating / 100);
- allowances → standard time = normal × (1 + allowance %);
- supports per-element allowance overrides;
- returns every intermediate value and the inputs used.

**`SampleSize`**
- cycles required for accuracy ±a at confidence c: n′ = (z·s / (a·x̄))².
- Reports cycles still needed.

**`ProportionStats`** (work sampling)
- p per category;
- Wilson confidence interval;
- observations needed for a target absolute error.

**`TimeSeries`**
- run-chart series and moving range;
- simple control limits (x̄ ± 3σ from the moving range) for the variation view.

Edge cases must be covered by tests: n = 0, n = 1, all values identical, rating missing on some rows, extreme outliers, mixed units.

### 08.2 Analysis service
`StudyAnalysisService` reads only valid data: `status = submitted`, not superseded, not voided, `data_quality ≠ excluded`.

**Time analysis** per element, and optionally by operator, shift, batch, observer, equipment or cycle range:
- statistics;
- outliers;
- normal and standard time (when the study enables rating and allowances);
- sample-size status: "enough" / "N more cycles needed".

**Cycle analysis** (time and time & motion studies): total cycle time, element contribution (Pareto), cycle-to-cycle variation.

**Motion analysis:**
- time and count per motion category;
- share of waiting, walking and searching;
- per element and per operator.

**Value analysis:** VA / BVA / NVA split in time and percentage, using classification **semantics**, never labels.

**Delay analysis:** time lost per delay reason; frequency per cycle.

**Comparisons:**
- operator vs operator, shift vs shift, batch vs batch;
- each with significance indicated plainly (e.g. Welch's t-test p-value and a sentence such as "difference likely real / could be chance");
- unsuitable comparisons (n < 5 per group) are flagged.

**Caching.**
- Results are cached in `metric_snapshots` (tenant, RLS): study_id, `scope_key`, `metric` jsonb, `input_hash` (ids plus updated timestamps of the inputs), computed_at.
- An observation submit, correction or void marks snapshots stale. Recomputation runs on the `aggregation` queue through `TenantAware`.
- `GET` endpoints serve the cached result plus a `stale` flag. They never block on a long recompute.

### 08.3 Adopting standards
Consultants can propose a standard time for a process element from the analysis. With `processes.manage` they publish it to `process_nodes.standard_time_ms`, with provenance (study, date, method, inputs). Audited. History is kept in `standard_time_versions`.

### 08.4 Study dashboard (Analysis tab)
Every chart states the question it answers (§50). All charts use `ChartContainer` (ECharts).

| Question | Visual |
| --- | --- |
| How long does each element take, and how consistent is it? | Statistics table plus a box plot per element (outliers marked) |
| Is the process stable over time? | Run chart of cycle time with mean and control limits; outliers and suspect points marked |
| Where does the cycle time go? | Pareto of element contribution |
| How much is value-adding? | VA / BVA / NVA stacked bar (time and %) |
| Which motions waste time? | Motion Pareto (waiting, walking, searching highlighted by icon and label, not colour alone) |
| What delays recur? | Delay reasons by time and frequency |
| Do operators, shifts or batches differ? | Grouped comparison with a plain-language significance note |
| Do we have enough data? | Sample-size status per element ("12 more cycles needed for ±5 % at 95 %") |
| What is the standard time? | Observed → rated → normal → allowance → standard, shown step by step with inputs |
| Work sampling distribution | Category proportions with confidence-interval whiskers |

Filters: element, operator, shift, batch, date range, include/exclude outliers (default: include, flagged).

"Create finding from this" on any chart or row pre-links the evidence. This is used in 09.

## API
- `GET /studies/{id}/analysis/{time|cycle|motion|value|delays|comparison|sampling|sample-size}` — filters as query parameters.
- `POST /studies/{id}/analysis:recompute`
- `POST /process-nodes/{id}/standard-times`

## Permissions
- `analysis.view` — study members, consultants, PMs; viewers only after the study is in `review` or `completed`.
- `processes.manage` — publish standards.

## Tests
- Every calculation class against fixtures.
- Service excludes superseded, voided and excluded rows.
- VA split survives label renaming.
- Snapshot invalidation on correction.
- Comparison guard at small n.
- Standard-time provenance recorded.
- Performance: a study with 50,000 observations analyses in under 2 s from cache and recomputes in under 30 s in the queue.

## Acceptance criteria
- [ ] For the paper Reel Change demo study, the Analysis tab shows statistics, outliers, standard time with rating and allowance, sample-size status, motion Pareto and VA/BVA/NVA.
- [ ] Every number can be traced to the observations it came from.
