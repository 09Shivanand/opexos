# Study Engine & Methodology Registry

Status: Implemented (Phase 1) · Code: `app/Modules/Methodology`, `config/methodologies.php`, `app/Modules/Engagement`, `app/Modules/Analysis`

OpExOS is not a time-study application. It is one **Study Engine** that runs many **methodologies**. A methodology is a declaration, not a separate application: the same tables, capture API, analysis cache, KPI engine, improvement loop, report engine and AI gateway serve every methodology. Time Study, Motion Study, Time & Motion, Work Sampling and Process Study were the first five live (Phase 1); SMED and Line Balancing & Takt followed in Phase 2 wave 1, OEE in wave 2.

```text
Study ── methodology (registry key) ── settings (validated per methodology)
  │
  ├── scope ........ org unit (where) + process node (what) or a process map (how it flows)
  ├── team ......... 9 roles (project manager, lead, IE, observer, analyst, SME, customer rep, reviewer, approver)
  ├── context ...... batches · shifts · teams · operators · equipment · locations
  ├── observations . immutable facts, one generic model for every methodology
  ├── analyses ..... the methodology's list (time, cycle, value, motion, delays, sampling, process, bottleneck …)
  ├── KPIs ......... definitions that declare which methodologies they apply to
  ├── patterns ..... deterministic detectors chosen by the methodology; AI explains them
  ├── findings → opportunities → recommendations → actions → benefits
  └── reports ...... the methodology's report template by default
```

## 1. The registry

`config/methodologies.php` has two lists:

- **live** — selectable when creating a study.
- **planned** — visible in the methodology picker with a "Planned" label but refused by the API (`409 methodology_not_available`). Phase 1 registered 27; after Phase 2 (SMED, line balancing and OEE live, takt folded into line balancing) 23 remain: VSM, spaghetti, process mining, capacity, TPM, MTBF/MTTR, campaign optimisation, FMEA, SPC, capability, yield/FPY, RULA, REBA, manual handling, cognitive ergonomics, PHA, HAZOP, material flow, inventory ABC/XYZ, warehouse, cost, energy/water/waste/carbon, scheduling.

Each live entry declares:

| Key | Used by |
| --- | --- |
| `code`, `name`, `category`, `description` | Picker, API (`GET /methodologies`), reports |
| `industries`, `process_types` | Picker hints (`*` = any industry) |
| `inputs.required` / `inputs.optional` | Documentation of the observation schema for this methodology |
| `capture.modes`, `capture.fields` | Exposed on each study (`method_info`) and documented; the capture screen picks its mode from the methodology (timed elements, sampling snapshots or process cases) |
| `measurements`, `calculations` | Documentation; calculations live in `Analysis/Calculations` (pure, unit-tested) |
| `analyses` | `AnalysisController` refuses others with `409 analysis_not_applicable`; `AnalysisCache` precomputes these |
| `kpis` | Recommended KPI codes; the KPI engine filters definitions by their own `methodologies` field |
| `detectors` | `PatternDetector` only runs these |
| `visualizations`, `recommendation_framework` | Declared for documentation and future use (not yet read by the engine) |
| `report_template` | Default template when a study report is generated without one |
| `ai_instructions` | Sent in the AI context (`study.methodology.instructions`); prompts ≥ 1.1.0 tell the model to follow them |
| `settings` | `StudySettings::validate()` rejects any other setting key |

`MethodologyRegistry` offers `all`, `liveKeys`, `get` (by key) and `find` (by key or code, e.g. `TIME_STUDY`). `Study::methodology()` returns the `Methodology` value object.

## 2. Study lifecycle

```text
draft → planned → scheduled → in_progress → data_collection_complete → analysis → review → report_generation → completed → archived
   └──────────── cancelled (from draft, planned, scheduled, in progress)
```

Planned may go straight to in progress. Back-steps are allowed where work genuinely reopens: planned → draft, scheduled → planned, data collection complete → in progress, analysis → in progress, review → analysis, report generation → review, completed → review, archived → completed. The server (`TransitionStudy`) enforces:

| Move | Rule |
| --- | --- |
| → scheduled | start date and at least one team member |
| planned/scheduled → in_progress | an observer on the team; a process scope (non-process studies) or a **published** process map (process studies); the project becomes active |
| → data_collection_complete | no open capture sessions |
| → report_generation, completed, archived, or out of completed/archived | review authority: the `studies.review` permission (tenant admin, corporate admin, project manager and SME roles by default) |
| everything else | update authority: project managers, or lead / PM / IE / analyst on the study team |

Capture is open in planned, scheduled and in progress. Customers (viewers) see results from **review** onwards. A study can be deleted only in draft or planned and only while it has no observations.

## 3. One observation model

Every methodology writes to `observations` (OEE included: state segments are timed observations, production counts are observations with `quantity` and `reject_quantity`). The element observed is exactly one of a process node, a study element (discovered in the field) or a process-map step. Context columns (operator, team, shift, batch, equipment, location, distance, material, case reference, sampling slot) are optional and methodology-dependent. Raw columns are immutable after submission (database trigger); corrections create superseding rows. `client_uuid` makes offline replays idempotent, and the batch endpoint accepts up to 200 observations per call.

## 4. Calculations are configuration-driven

- **Rating**: `rating_method` = `per_observation` (each observation's rating), `study_level` (one rating for the study) or `none`.
- **Allowance**: `allowance_method` = `percent` (of normal time), `fixed_seconds` (added per cycle element) or `none`; per-element overrides via `element_allowances`.
- Normal time = observed × rating; standard time = normal + allowance. The time analysis returns every intermediate figure (observed, rating, normal, allowance, standard, n) so each standard time is traceable to its observations.
- **Waiting** means the semantics `waiting` and `delay` everywhere (motion analysis, KPIs, work sampling); `idle` is reported separately.
- **Work sampling**: category semantics map to productive / support / waiting / idle groups; utilisation = productive + support; every share comes with a Wilson confidence interval and the sample size still needed.
- **Process study**: per case (case reference, else batch, else observer cycle) lead time, processing time, waiting (wait steps + untracked gaps), handoffs (lane changes), rework (rework-step observations + repeated visits to any non-decision step), efficiency.
- **SMED**: each changeover is one cycle; time per changeover per element; the analyst's internal/external classification and plan (keep / externalize / eliminate / reduce %) in `smed_elements`; unclassified work counts as internal; current versus proposed internal time and machine hours freed per year. See [methodologies/smed.md](../methodologies/smed.md).
- **Line balancing**: takt = available time ÷ demand; task time = standard time × occurrences per cycle; station loads, line cycle time, efficiency, smoothness, minimum stations; a largest-candidate proposal that respects the chosen precedence. See [methodologies/line-balancing.md](../methodologies/line-balancing.md).
- **OEE**: state segments (equipment-state semantics `running`, `minor_stop`, `breakdown`, `setup`, `planned_stop`, `no_demand`) and production counts (`quantity` good, `reject_quantity` rejected); availability, performance, quality, the six big losses, stop reasons, MTTR/MTBF, per equipment and shift. See [methodologies/oee.md](../methodologies/oee.md).
- **Bottlenecks** carry an explicit basis: *measured* (≥ 85 % utilised at the stated demand, or the slowest of separate stations), *potential* (large share, long waiting, high variation), *AI-suggested* (pattern explanations, labelled "not confirmed").

## 5. Adding a methodology

1. Move the entry from `planned` to `live` and fill the keys above.
2. Add calculation classes under `Analysis/Calculations` (pure functions + unit tests) and, if the payload is new, an analysis kind in `StudyAnalysisService::KINDS`.
3. Add KPI variables to `FormulaParser::VARIABLES` and compute them in `KpiInputs`; add KPI definitions to the generic template with `methodologies: [<key>]`.
4. Add detectors (optional), a report template (generic template `report_templates`, as a new template version), report sections in `Reporting/Sections` (registered in `SectionRegistry`) and an analysis view in `frontend/src/features/analysis/` (`views.tsx`, or `planners.tsx` when the analyst edits a plan in the view).
   Settings the methodology needs are declared in its `settings` list and validated in `StudySettings`; maps keyed by element use the analysis keys `node:{id}` / `element:{id}`.
5. Extend the cross-industry acceptance test.

No table, controller or screen needs to be duplicated: studies, capture, findings, actions and reports work unchanged.
