# 07 — Observation Engine

**Status:** 🔴 Not started · **Depends on:** 06 · **Spec:** §21, §22, §23, §25–28, §52–54, §63, §77

## Goal
Field observers capture trustworthy observations fast on a tablet, from one screen, in every mode. Raw data can never be silently altered, and several observers can work on the same plant, batch or study at once without collisions. This phase is the heart of the MVP.

## Work packages

### 07.1 Data model (tenant, RLS on every table)

**`observation_sessions`:**
- study_id, observer_id;
- mode `stopwatch|continuous|manual|sampling`;
- device_label, `client_uuid` (unique per tenant);
- started_at, ended_at, status `open|submitted`, notes.

**`observations`:**
- **Links:** study_id, session_id, observer_id.
- **What:** `process_node_id` nullable, `study_element_id` nullable (exactly one of the two is set; CHECK constraint).
- **Context:** operator_id, team_id, shift_id (resolved from time via 03 when not given), batch_id, equipment_id (all nullable).
- **Sequence:** `cycle_no` (server-assigned).
- **Timing:** `started_at`, `ended_at`, `duration_ms bigint not null`.
- **Rating:** `performance_rating smallint` nullable (when the study enables rating).
- **Quantity:** `quantity numeric(18,6)` nullable, `unit` nullable.
- **Notes:** notes, tags text[], `custom_fields`.
- **Idempotency:** `client_uuid` (unique per tenant).
- **Lifecycle:** status `draft|submitted|superseded|voided`; `supersedes_id`, `correction_reason`, `voided_reason`.
- **Quality:** `data_quality` `ok|suspect|excluded`, `data_quality_reason`.
- **Timestamps:** captured_at, submitted_at.

**`observation_classifications`:**
- observation_id, scheme_id, value_id;
- `source` `human|ai`, `confidence` nullable, `ai_interaction_id` nullable (used in 11);
- `accepted_by` nullable (for AI-sourced rows).

**`sampling_plans`:** study_id, `interval_seconds`, `randomised`, `seed`, window_start, window_end, categories scheme_id.

**`sampling_slots`:** plan_id, planned_at, observation_id nullable, status `due|captured|missed`.

**`observation_attachments`:**
- observation_id, file_id;
- kind `photo|video|audio|document`;
- uses phase 02 `TenantStorage`; table `files` holds metadata, checksum, size, mime and version.

### 07.2 Integrity rules (enforced in the database and the action layer)
- **Immutable once submitted.**
  - A trigger rejects UPDATE of timing, context, rating, quantity and classification columns when `status = 'submitted'`. Only status transitions to `superseded` or `voided` are allowed.
  - Classifications of submitted observations are append-only. A changed classification is a correction.
- **Corrections.**
  - A `CorrectObservation` action creates a new row with `supersedes_id` and a required reason. The old row becomes `superseded`.
  - The chain is visible in the UI and the audit log.
- **Voiding.** Requires `studies.review` and a reason. Voided rows stay in the database and are excluded from analysis.
- **Idempotency.**
  - Submitting the same `client_uuid` again returns the existing row (200) and never creates a duplicate.
  - A different payload under an existing `client_uuid` returns 409 `idempotency_conflict`.
- **Concurrency.**
  - `cycle_no` is assigned inside a transaction with a per-(study, observer, element) advisory lock.
  - A test fires parallel requests from two observers and asserts no duplicates or gaps (§26, §77).
- **Timing.**
  - The client measures with a monotonic clock (`performance.now()`) and sends `duration_ms` plus wall-clock `started_at` / `ended_at`.
  - The server checks that they agree within a tolerance (study setting, default 2 s). On disagreement it stores the row as `suspect` with a reason; it never rejects field data.
- **Authorization.**
  - Only study members with `studies.observe` can capture.
  - Observers edit only their own drafts.
  - Capturing in a `completed` or `cancelled` study is blocked.

### 07.3 API
| Endpoint | Purpose |
| --- | --- |
| `POST /studies/{id}/sessions` | Open a session |
| `PATCH` session | Close or submit it |
| `POST /studies/{id}/observations` | Capture a single observation |
| `POST /studies/{id}/observations:batch` | Up to 200 items with a per-item result; used by the sync queue |
| `GET /studies/{id}/observations` | Filters for element, observer, operator, batch, shift, status, quality, date; CSV export of the current filter |
| `POST /observations/{id}:correct` | Correct a submitted observation |
| `POST /observations/{id}:void` | Void an observation |
| `POST /observations/{id}/attachments` | Signed upload |
| `GET /studies/{id}/progress` | Captured vs planned, per observer, per element, last activity — powers live progress |

### 07.4 Capture UI (tablet-first, one screen)
Route: `/capture/{studyId}`. It is full-screen, with no app chrome during capture.

- **Timer.** Large display (≥ 48 px tabular, `mm:ss.cc`). Start / Lap (next element) / Stop / Pause-as-delay buttons, ≥ 56 px. Keyboard shortcuts: Space start/stop, Enter lap, 1–9 pick element, D mark delay.
- **Element picker.** Elements from the study scope plus study-local ones. Recent and favourites first; search; "add element" for something new.
- **Classification chips.** From the study's configured motion, value-class and delay schemes. One tap. Multi-select where the scheme allows.
- **Sticky context.** Operator, batch, shift (auto) and equipment stay set until changed.
- **Rating.** When enabled: a quick numeric pad (e.g. 70–130 in steps of 5).
- **Evidence.** Notes and photo from the device camera, optionally voice memo, uploaded in the background.

Modes:
- **Continuous:** Lap closes the current element and starts the next with zero gap.
- **Manual:** enter a duration or a start/end time.
- **Work sampling:** shows the next due slot with a countdown; one-tap category; missed slots marked automatically.

Offline-tolerant queue:
- Every capture is written first to IndexedDB, keyed by `client_uuid`.
- A sync worker posts batches with exponential backoff.
- The header shows "N waiting to sync" with icon and text. Nothing is lost on refresh or network loss.
- Full offline app shell (service worker) is out of scope.

Session review:
- List of captured items;
- edit drafts;
- submit session (confirmation names the count);
- correct submitted items (reason dialog).

Accessibility: everything operable one-handed and by keyboard; high-contrast in both themes; screen-reader labels on every control.

### 07.5 Study page additions
- **Observations tab:** DataTable with filters, correction chain indicator, quality badges, export.
- **Live progress** on the study page and the consultant dashboard (07.3 progress endpoint, polled every 30 s): per observer, per element, against plan.

## Permissions
- `studies.observe` (capture)
- `studies.review` (void, mark excluded, complete)
- `observations.export`

## Tests
- Immutability trigger, by direct SQL attempt.
- Correction chain.
- Void excluded from queries used by 08.
- Idempotent replay; idempotency conflict.
- Parallel capture by two observers (no collisions).
- Suspect-timing flag.
- Non-member cannot capture.
- Attachments via signed URL only, other tenant denied.
- Isolation suite extended.
- Vitest: timer accuracy using fake timers; sync queue retry and deduplication.
- Playwright (tablet project): a full stopwatch session — 10 laps, two classifications, a correction, submit — survives a mid-session page reload.

## Acceptance criteria
- [ ] An observer completes a 30-cycle reel-change capture on a tablet without leaving the capture screen.
- [ ] Two observers capture in Studies A and B at once (Chemical demo) and see live progress on the project page.
- [ ] No submitted value can be changed except through a recorded correction.
