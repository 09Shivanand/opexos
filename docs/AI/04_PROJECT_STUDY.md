# 04 — Projects & Studies

**Status:** 🔴 Not started · **Depends on:** 03 · **Spec:** §19–20, §26, §77, §87

## Goal
A consulting team can create an engagement (project) for a customer, plan studies within it, staff them with consultants, observers and SMEs, and track their progress. This is the frame every observation and finding hangs on.

## Work packages

### 04.1 Projects
Table `projects` (tenant, RLS, soft deletes):
- **Identity:** organization_id, code (unique per organization), name.
- **Definition:** objective, scope, `primary_org_unit_id` nullable.
- **Ownership:** `manager_id` (user).
- **Status:** `draft|active|on_hold|completed|cancelled`.
- **Dates:** starts_on, ends_on.
- **Budget:** `budget_amount numeric(18,2)` nullable, `budget_currency char(3)` defaulting to the tenant's.

Table `project_members`: user_id, role `manager|consultant|observer|sme|customer_contact`, unique (project, user).

Table `project_milestones`: name, due_on, completed_at nullable, sort_order.

Rules:
- Status transitions run through a `TransitionProject` action with guards. For example, a project cannot complete while it has studies that are `in_progress`.
- Changing the project manager is audited.

### 04.2 Studies
Table `studies` (tenant, RLS, soft deletes):
- **Identity:** project_id, code (unique per project), name.
- **Method:** enum `time|motion|time_motion|work_sampling`. This is engine behaviour and is not configurable. `process` study is deferred.
- **Scope:** org_unit_id; `process_node_id` nullable (FK added in 06); objective, scope, methodology (text).
- **Plan:** `planned_observation_count`, starts_on, ends_on.
- **Status:** `planned|in_progress|review|completed|cancelled`.
- **Settings:** `settings` jsonb, validated per method by a `StudySettings` value object, never free-form. Initial keys:
  - `rating_enabled` (bool);
  - `rating_scale` (`100_normal`);
  - `allowance_percent` (0–100);
  - `accuracy_target` (0.05);
  - `confidence` (0.95);
  - `sampling_interval_seconds` (work sampling only);
  - `randomised` (work sampling only).
- **Study type:** `study_type_value_id` is added in phase 05 (template-driven type such as "Reel Change Study").

Table `study_members`: user_id, role `lead|observer|reviewer`, unique (study, user).

Table `study_batches`: optional planned batches for the study. Observations still record the actual batch.

Rules:
- Observers only see and capture in studies they are members of (policy plus list filter).
- Status transitions run through `TransitionStudy`:
  - `planned → in_progress` requires at least one observer and a scope;
  - `in_progress → review` requires all sessions submitted (enforced once 07 exists);
  - `review → completed` requires `studies.review`.
- Several studies may run at the same time on the same plant, batch and process (§26, §77). Nothing in this phase may prevent that.

### 04.3 Screens
- **Projects list:** filters for status, organization and manager.
- **Project page:**
  - header with status and actions;
  - tabs: Overview (objective, scope, milestones timeline, budget), Studies, Team, Activity (audit feed for the project).
- **Study page:**
  - header with method, status, progress bar (captured / planned observations — 0 until phase 07);
  - tabs appear as their phases ship: Overview, Team, Observations (07), Analysis (08), Findings (09), Reports (10). No placeholder tabs.
- **"New study" wizard:**
  1. Basics (name, method)
  2. Scope (org unit; process added in 06)
  3. Team (observers, reviewers)
  4. Settings (per-method fields)
  5. Review
  
  The industry template step is added in 05.
- **Consultant dashboard (first version):**
  - "My projects";
  - "My studies" with status and dates;
  - "Studies starting this week".

### 04.4 Notifications
When a user is added to a project or study, notify them in-app and by email (queued, tenant-branded, using 02.1 infrastructure). Add a minimal in-app notification centre in the top bar (bell, unread count, mark as read).

## Permissions
- `projects.view|manage`
- `studies.view|manage`
- `studies.observe` (capture, 07)
- `studies.review` (approve review / complete)

Default roles:
- Project Manager: manage both.
- Consultant: view projects; manage studies they lead.
- Observer: view assigned studies; observe.
- SME: view assigned; review.
- Customer and Executive Viewer: view (scoped to organization).

## Tests
- Project and study CRUD.
- Transition guards.
- Observers see only assigned studies.
- Org-scoped Customer Viewer sees only their organization's projects.
- Settings validation per method.
- Two studies on the same batch can be created.
- Isolation suite extended (projects, project_members, project_milestones, studies, study_members, study_batches).
- Playwright: create project → create study with the wizard → assign an observer → the observer sees it.

## Acceptance criteria
- [ ] A Project Manager in each demo workspace can create a project and a study, and staff it, entirely in the UI.
- [ ] Chemical demo can hold Study A (Batch 101, Observer 1), Study B (Batch 102, Observer 2) and Study C (QA, Observer 3) simultaneously.
