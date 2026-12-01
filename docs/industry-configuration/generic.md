# Generic operations (`generic` v1.2.0)

_Generated from `backend/resources/templates/generic/1.2.0.json` by `scripts/generate-industry-docs.py` — edit the template, not this page._

Industry-neutral base applied to every workspace: hierarchy levels, process levels, classification schemes, KPI library and report templates.

- **Regulated industry:** no
- **Methodologies offered first:** `time`, `motion`, `time_motion`, `work_sampling`, `process`, `smed`, `line_balancing`, `oee`

## Terminology

| Concept | Singular | Plural |
| --- | --- | --- |
| process.process | Process | Processes |
| process.sub_process | Sub-process | Sub-processes |
| process.activity | Activity | Activities |
| process.task | Task | Tasks |
| process.step | Step | Steps |
| element | Element | Elements |
| operator | Operator | Operators |
| batch | Batch | Batches |
| cycle | Cycle | Cycles |

## Organisation hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `business_unit` | Business Unit | top level |  |
| `region` | Region | business_unit |  |
| `site` | Site | business_unit, region |  |
| `plant` | Plant | site |  |
| `building` | Building | site, plant |  |
| `department` | Department | site, plant, building |  |
| `area` | Area | plant, building, department |  |
| `line` | Line | plant, department, area |  |
| `work_center` | Work Center | department, area, line |  |

## Process hierarchy levels

| Code | Name | Placed under | Capturable |
| --- | --- | --- | --- |
| `process` | Process | top level |  |
| `sub_process` | Sub-process | process |  |
| `activity` | Activity | process, sub_process | yes |
| `task` | Task | activity | yes |
| `step` | Step | task | yes |

## Classifications

- **Value classification** (`value_class`): Value adding _(value_added)_, Business value adding _(business_value_added)_, Non-value adding _(non_value_added)_
- **Motion** (`motion`): Walk _(walking)_, Reach _(handling)_, Bend _(handling)_, Lift _(handling)_, Carry _(transport)_, Search _(searching)_, Handle _(handling)_, Inspect _(inspection)_, Adjust _(setup)_, Clean _(cleaning)_, Wait _(waiting)_, Document _(documentation)_, Communicate _(communication)_, Other _(other)_
- **Delay reason** (`delay_reason`): Waiting for material _(waiting)_, Waiting for approval _(waiting)_, Equipment problem _(delay)_, Missing information _(delay)_, Waiting for a person _(waiting)_, Other _(delay)_, Material shortage _(waiting)_, Equipment downtime _(delay)_, Quality issue _(rework)_, Changeover _(setup)_, Mechanical failure _(delay)_, Electrical or control failure _(delay)_, Jam or blockage _(delay)_, Starved — no input from upstream _(waiting)_, Blocked — downstream full _(waiting)_
- **Observation type** (`observation_type`): Work element _(work)_, Delay _(delay)_, Interruption _(delay)_, Setup _(setup)_, Cleaning _(cleaning)_, Changeover _(setup)_, Inspection _(inspection)_, Documentation _(documentation)_, Material handling _(handling)_, Walking _(walking)_, Waiting _(waiting)_
- **Work-sampling category** (`sampling_category`): Working _(work)_, Walking _(walking)_, Waiting _(waiting)_, Searching _(searching)_, Communicating _(communication)_, Documenting _(documentation)_, Idle / absent _(idle)_
- **Equipment state** (`equipment_state`): Running _(running)_, Minor stop _(minor_stop)_, Breakdown _(breakdown)_, Setup / changeover _(setup)_, Planned stop _(planned_stop)_, No demand _(no_demand)_
- **Study type** (`study_type`): Time study, Motion study, Time & motion study, Work sampling, Process study, SMED / setup reduction, Line balancing & takt, OEE study
- **Finding category** (`finding_category`): Waste, Variation, Bottleneck, Safety, Quality, Ergonomics, Standard work, Productivity, Cost, Capacity, Flow, Waiting, Material, Equipment, Workforce, Process, Compliance
- **Severity** (`severity`): Low _(low)_, Medium _(medium)_, High _(high)_, Critical _(critical)_
- **Equipment type** (`equipment_type`): Machine, Vessel, Material handling, Tool, Instrument
- **Skill level** (`skill_level`): Trainee, Qualified, Expert
- **Recommendation category** (`recommendation_category`): Eliminate, Combine, Rearrange / resequence, Simplify, Standardise, Point of use, Layout, Automate / mistake-proof, Training, Maintenance, Planning and scheduling, Setup reduction (SMED), Rebalance work, Maintenance strategy (TPM)

## KPI definitions

| Code | Name | Formula | Unit | Methodologies | Target / warning / critical |
| --- | --- | --- | --- | --- | --- |
| `avg_cycle_time` | Average cycle time | `cycle_time` | s | time, time_motion, line_balancing | — / — / — |
| `cycle_time_variation` | Cycle time variation | `ratio(stddev(cycle_times), avg(cycle_times)) * 100` | % | time, time_motion | — / 15 / 25 |
| `touch_time` | Touch time per cycle | `touch_time` | s | time, time_motion | — / — / — |
| `value_added_share` | Value-added share | `ratio(va_time, observed_time) * 100` | % | time, motion, time_motion, process | 60 / 45 / 30 |
| `non_value_added_time` | Non-value-added time | `nva_time` | s | time, motion, time_motion, process, smed | — / — / — |
| `waiting_share` | Waiting share | `ratio(wait_time, observed_time) * 100` | % | time, motion, time_motion, smed | 5 / 10 / 20 |
| `operator_utilisation` | Operator utilisation | `ratio(observed_time - wait_time - idle_time, observed_time) * 100` | % | time, motion, time_motion | 85 / 75 / 60 |
| `throughput` | Throughput | `ratio(quantity, process_duration / 3600)` | units/h | time, time_motion, process | — / — / — |
| `batch_duration` | Average batch duration | `batch_duration` | s | time, time_motion, process | — / — / — |
| `process_duration` | Observed process duration | `process_duration` | s | time, time_motion, process | — / — / — |
| `working_share` | Working share (sampling) | `working_share * 100` | % | work_sampling | 80 / 65 / 50 |
| `median_cycle_time` | Median cycle time | `median_cycle_time` | s | time, time_motion | — / — / — |
| `standard_time_total` | Standard time per cycle | `standard_time` | s | time, time_motion, line_balancing | — / — / — |
| `walking_share` | Walking and transport share | `ratio(walk_time, observed_time) * 100` | % | motion, time_motion | — / 10 / 20 |
| `searching_share` | Searching share | `ratio(search_time, observed_time) * 100` | % | motion, time_motion | — / 5 / 10 |
| `distance_per_cycle` | Distance per cycle | `distance_per_cycle` | m | motion, time_motion | — / — / — |
| `productive_share` | Productive share | `productive_share * 100` | % | work_sampling | 75 / 60 / 45 |
| `support_share` | Support share | `support_share * 100` | % | work_sampling | — / — / — |
| `idle_share` | Idle share | `idle_share * 100` | % | work_sampling | — / 10 / 20 |
| `sampled_waiting_share` | Waiting share (sampling) | `sampled_waiting_share * 100` | % | work_sampling | — / 10 / 20 |
| `sampled_utilisation` | Utilisation (sampling) | `utilisation * 100` | % | work_sampling | 85 / 70 / 55 |
| `lead_time` | Lead time | `lead_time` | s | process | — / — / — |
| `processing_time` | Processing time | `processing_time` | s | process | — / — / — |
| `process_waiting_time` | Waiting time per case | `process_waiting_time` | s | process | — / — / — |
| `handoff_count` | Handoffs per case | `handoff_count` |  | process | — / — / — |
| `rework_count` | Rework per case | `rework_count` |  | process | — / 0.5 / 1 |
| `process_efficiency` | Process efficiency | `process_efficiency * 100` | % | process | 50 / 25 / 10 |
| `changeover_time` | Changeover time | `changeover_time` | s | smed | — / — / — |
| `internal_setup_time` | Internal setup time | `internal_setup_time` | s | smed | — / — / — |
| `external_setup_time` | External setup time | `external_setup_time` | s | smed | — / — / — |
| `proposed_changeover_time` | Proposed internal setup time | `proposed_internal_setup_time` | s | smed | — / — / — |
| `changeover_reduction` | Planned internal time reduction | `internal_reduction_share * 100` | % | smed | 50 / 25 / 10 |
| `takt_time` | Takt time | `takt_time` | s | line_balancing | — / — / — |
| `line_cycle_time` | Line cycle time | `line_cycle_time` | s | line_balancing | — / — / — |
| `balance_efficiency` | Balance efficiency | `balance_efficiency * 100` | % | line_balancing | 90 / 80 / 70 |
| `station_count` | Stations | `station_count` |  | line_balancing | — / — / — |
| `theoretical_min_stations` | Theoretical minimum stations | `min_station_count` |  | line_balancing | — / — / — |
| `line_capacity_per_hour` | Line capacity | `line_capacity_per_hour` | per h | line_balancing | — / — / — |
| `oee` | OEE | `oee * 100` | % | oee | 85 / 65 / 50 |
| `availability` | Availability | `availability * 100` | % | oee | 90 / 80 / 70 |
| `performance` | Performance | `performance * 100` | % | oee | 95 / 85 / 75 |
| `quality_rate` | Quality rate | `quality_rate * 100` | % | oee | 99 / 97 / 95 |
| `teep` | TEEP | `teep * 100` | % | oee | — / — / — |
| `downtime` | Downtime | `downtime` | s | oee | — / — / — |
| `mttr` | MTTR | `mttr` | s | oee | — / — / — |
| `mtbf` | MTBF | `mtbf` | s | oee | — / — / — |

## Report templates

- **Study report** (`study_report`, study): cover → executive_summary → scope_methodology → study_team → data_collection → sample_summary → time_statistics → standard_time → motion_analysis → value_analysis → delay_analysis → bottlenecks → work_sampling → kpis → findings → recommendations → action_plan → opportunities → conclusion → appendix
- **Executive summary** (`executive_summary`, study): cover → executive_summary → kpis → findings → action_plan
- **Time study report** (`time_study_report`, study): cover → scope_methodology → sample_summary → time_statistics → standard_time → appendix
- **Motion study report** (`motion_study_report`, study): cover → scope_methodology → motion_analysis → value_analysis → delay_analysis
- **Work sampling report** (`work_sampling_report`, study): cover → scope_methodology → work_sampling → kpis
- **Observation report** (`observation_report`, study): cover → sample_summary → observation_log
- **KPI report** (`kpi_report`, study): cover → kpis
- **Findings report** (`findings_report`, study): cover → findings
- **Recommendation report** (`recommendation_report`, study): cover → findings → recommendations
- **Action plan** (`action_plan`, project): cover → project_overview → action_plan → benefits
- **Project report** (`project_report`, project): cover → executive_summary → project_overview → kpis → findings → recommendations → action_plan → opportunities → benefits
- **Process Study Report** (`process_study_report`, study): cover → executive_summary → scope_methodology → study_team → data_collection → process_flow → kpis → findings → recommendations → action_plan → opportunities → conclusion → appendix
- **SMED / changeover report** (`smed_report`, study): cover → executive_summary → scope_methodology → study_team → data_collection → changeover_analysis → time_statistics → kpis → findings → recommendations → action_plan → opportunities → conclusion → appendix
- **Line balance report** (`line_balance_report`, study): cover → executive_summary → scope_methodology → study_team → data_collection → line_balance → standard_time → kpis → findings → recommendations → action_plan → opportunities → conclusion → appendix
- **OEE report** (`oee_report`, study): cover → executive_summary → scope_methodology → study_team → data_collection → oee_analysis → delay_analysis → kpis → findings → recommendations → action_plan → opportunities → conclusion → appendix

## AI context

Industrial engineering study. Value classes: VA = value adding, BVA = business value adding, NVA = non-value adding (waste). Standard time = observed time × rating / 100 × (1 + allowance).

- **Cycle** — One repetition of the whole job (every element once).
- **Element** — A distinct, timed part of the job.
- **Changeover** — All work from the last good unit of one run to the first good unit of the next.
- **Internal setup** — Setup work that can only be done with the machine stopped.
- **External setup** — Setup work done while the machine is still running.
- **Takt time** — Available working time divided by customer demand.
- **Station load** — Sum of the task times assigned to one station; the largest load sets the line's cycle time.
- **OEE** — Availability × performance × quality; equals ideal cycle time × good units ÷ planned production time.
- **Planned production time** — Observed time minus planned stops and time with no demand.
- **Six big losses** — Breakdowns and setups (availability), minor stops and reduced speed (performance), defects and start-up rejects (quality).
