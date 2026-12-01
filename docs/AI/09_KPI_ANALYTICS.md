# 09 — KPIs, Analytics Dashboards & Improvement Loop

**Status:** 🔴 Not started · **Depends on:** 08 · **Spec:** §29–33, §37, §50–51

## Goal
Measure what matters with configurable, safely computed KPIs. Then close the loop: evidence-backed **findings**, approved **recommendations**, owned **actions**, and verified **benefits**, visible on role-specific dashboards.

## Work packages

### 09.1 KPI definitions and the safe formula language
**`kpi_definitions`** (tenant, RLS):
- code, name, description, unit, display_format;
- `formula`, `aggregation` (`study|project|org_unit`), `frequency` (`on_change|daily|weekly`);
- `direction` (`lower_is_better|higher_is_better|target_band`), target, warning, critical;
- `filters` jsonb (validated: element, value class, motion…);
- active, template provenance.

**`kpi_values`:**
- definition_id, scope_type, scope_id, period_start, period_end;
- value (`numeric(18,6)`, nullable when not computable);
- status `ok|warning|critical|no_data`;
- `inputs_hash`, computed_at.

Formula language: `app/Modules/Kpi/Formula/{Lexer,Parser,Evaluator}`.
- **Allowed:** numbers, parentheses, `+ − × ÷`, comparison inside `if(cond, a, b)`, functions `sum avg min max count stddev median percentile(x,p) ratio(a,b) round(x,n)`.
- **Variables** are a whitelist sourced from the 08 analysis service: `cycle_time`, `touch_time`, `waiting_time`, `idle_time`, `va_time`, `bva_time`, `nva_time`, `observed_time`, `delay_time`, `quantity`, `batch_duration`, `process_duration`, `planned_minutes`, `operator_count`, `equipment_count`.
- **Never:** `eval`, dynamic calls, string execution. Division by zero gives null, shown as "No data", never an error.
- Validated on save with precise error positions ("unknown variable `wait` at column 12").
- Property-based / fuzz tests: random token strings never execute code or crash the evaluator.

Initial library, in the generic template (05), only KPIs the captured data supports:
- cycle time, touch time, waiting time, idle time;
- value-added %, non-value-added time;
- throughput (units/hour from quantity);
- operator utilisation (working / observed time);
- equipment utilisation (from sampling categories);
- batch duration, process duration.

Industry templates may add or adjust KPIs. Future KPIs (OEE, FPY, takt…) are not shown until their data exists.

### 09.2 KPI builder screen
Settings → KPIs: list, create and edit with:
- a formula editor (variable autocomplete, live validation);
- a "test on study" preview showing the value and the inputs used;
- target and threshold inputs;
- direction.

Changes are audited and recompute affected values.

### 09.3 Findings
**`findings`:**
- study_id, project_id;
- title, description, category value, severity value, root_cause;
- `kpi_impact` (text plus optional kpi_definition_id);
- owner_id, status `draft|in_review|approved|rejected|closed`;
- `origin` `human|ai`, ai_interaction_id nullable (used in 11);
- approved_by, approved_at.

**`finding_evidence`:**
- finding_id;
- `type` `observation|metric|attachment|kpi_value`, reference id, note.
- Metric evidence stores a frozen copy of the value shown, so the evidence never changes after the fact.

Rules:
- A finding cannot be submitted for review without at least one piece of evidence.
- The approver cannot be the author.
- "Create finding from this" in 08 views opens the form with evidence pre-linked.

### 09.4 Recommendations, actions, benefits
**`recommendations`:**
- finding_id, title, rationale, expected_impact (text plus optional estimated value/unit/currency);
- effort `S|M|L`, priority `1–4`, owner_id;
- status `proposed|accepted|rejected|approved|implemented`;
- `origin` `human|ai`, ai_interaction_id, `review_note`, reviewed_by;
- approved_by, approved_at.
- Approval needs `recommendations.approve` and cannot be done by the author.

**`actions`:**
- recommendation_id, title, description, owner_id (user) or owner_name (customer staff without an account), due_on;
- status `open|in_progress|done|verified|cancelled`;
- validation_note, verified_by.
- Overdue is derived and shown with icon and text.

**`benefits`:**
- action_id, kpi_definition_id nullable;
- baseline, target, realised, unit or currency, period;
- verified_by, verified_at.
- Realised benefit needs evidence: a follow-up study or a note plus attachment.

### 09.5 Dashboards (§37, §50 — every chart answers a stated question)
- **Study dashboard:**
  - header KPIs (KpiCard: value, unit, target, variance, trend, status);
  - progress;
  - 08 analysis highlights;
  - open findings;
  - recommendations by status.
- **Project dashboard:** study progress, KPI rollup, findings by severity, action burndown.
- **Executive dashboard** (replaces the basic workspace dashboard):
  - active projects and studies;
  - completion;
  - key KPIs across projects;
  - major findings;
  - open and overdue actions;
  - estimated vs realised benefits.
  - Filter by organization and site.
- **Consultant dashboard:** my studies, today's capture progress (live from 07), items awaiting my review, my actions.
- **Action board:** columns by status, filters for owner, due date and project; "My actions" view.

## Permissions
- `kpis.view|manage`
- `findings.view|manage|approve`
- `recommendations.view|manage|approve`
- `actions.view|manage`
- `benefits.verify`

Customer and Executive Viewers see approved items only.

## Tests
- Parser and evaluator (unit plus fuzz).
- Formula validation errors.
- KPI recompute after an observation correction.
- Status thresholds by direction.
- Evidence required for review.
- Author cannot approve.
- Viewers see approved items only.
- Overdue derivation.
- Isolation suite extended for all tables.
- Playwright: finding from a chart → recommendation → approve → action → mark done → verify.

## Acceptance criteria
- [ ] In each demo study, KPIs compute from captured data with targets and statuses.
- [ ] At least one finding with evidence leads through an approved recommendation to an action with an owner and due date.
- [ ] Dashboards show it.
