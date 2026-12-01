# Domain Model

Status: Implemented (Phase 1 Study Engine) · Last reviewed 2026-10-05 against the migrations

The model is organised in five layers. Upper layers depend on lower layers, never the reverse.

```text
5  Intelligence   ai_interactions · kpi_values · metric_snapshots · study_patterns · report_runs · report_narratives
4  Improvement    findings · finding_evidence · opportunities · recommendations · actions · action_comments · benefits
3  Measurement    observation_sessions · observations · observation_classifications · observation_attachments ·
                  sampling_plans/slots · standard_time_versions
2  Engagement     projects · project_members · project_milestones · studies (methodology) · study_members ·
                  study_batches · study_elements · process_maps (lanes · steps · flows)
1  Context        organizations · org_units · locations · equipment · operators · teams · shifts · batches · process_nodes
0  Configuration  methodology registry (code) · terminology · org_level_types · process_level_types ·
                  classification_schemes/values · custom_field_definitions · kpi_definitions · report_templates ·
                  industry templates
—  Platform       tenants · users · roles · permissions · audit_logs · files
```

## 1. Key modelling decisions

### 1.1 Generic trees instead of one table per level
The master prompt lists Organization → Business Unit → Region → Site → Plant → Building → Department → Area → Line → Work Center. Creating ten tables would hard-code one industry's shape. Instead:

- **`org_units`** — one adjacency-list tree per organization. Each node references an **`org_level_types`** row (tenant-configurable: code, singular/plural label, allowed child levels, sort order). A paper mill can be `Site → Mill → Machine → Section`; a pharma plant `Site → Plant → Block → Room`; customers may skip levels.
- **`process_nodes`** — same pattern for Process → Sub-process → Activity → Task → Step, with **`process_level_types`** providing the labels ("Operation", "Step", etc.).
- Materialised `path` (`/uuid/uuid/…`) + `depth` give fast subtree queries without recursive CTEs on hot paths.

Equipment, operators, teams and shifts **are** separate tables because they have distinct attributes and lifecycles.

### 1.2 One classification mechanism for many concepts
Motion categories, value classification (VA/BVA/NVA), delay reasons, study types, observation types, work-sampling categories, finding categories, severities — all are `classification_schemes` (code, name, `is_multi`, `applies_to`) with ordered `classification_values` (code, label, colour token, icon, `semantic` hint such as `value_added`/`non_value_added`). The engines reason about *semantic hints*, never about labels. Templates seed them; tenants edit them.

### 1.3 Methodology (engine) vs study type (configuration)
`studies.method` holds a key of the **Methodology Registry** (`config/methodologies.php`, see [08-study-engine.md](08-study-engine.md)): live keys `time`, `motion`, `time_motion`, `work_sampling`, `process`, each with a display code (`TIME_STUDY` …). The registry declares, per methodology, its inputs, capture modes, settings, analyses, KPIs, detectors, report template and AI instructions; 27 future methodologies are registered as *planned* (visible, not selectable). `studies.study_type_value_id` points to the tenant's configurable study-type catalogue ("Reel change study", "Line clearance study"), each mapped to one methodology. Industries add study types; engineers add methodologies.

### 1.3a Process maps vs process library
`process_nodes` is the reusable **library** (what work exists). `process_maps` is a **flow** (how a case moves): swimlanes, typed steps (start, end, activity, decision, handoff, wait, approval, rework, loop) and flows (normal, rework, loop, exception). A Process Study observes the steps of its published map; observations reference `process_map_step_id` and a `case_ref`. The same structure is meant for future VSM, workflow and process-mining methodologies.

### 1.4 Observations are immutable facts
- Raw columns (`started_at`, `ended_at`, `duration_ms`, `quantity`, context ids) are write-once after status `submitted`. A DB trigger blocks updates to them.
- Corrections create a **new row** with `supersedes_id` and `correction_reason`; the old row becomes `superseded`. Analysis reads only `status = 'submitted' AND superseded_at IS NULL`.
- `client_uuid` (unique per tenant) makes offline submission idempotent.
- Durations stored as integer milliseconds — no floating-point time.
- Derived statistics live in `metric_snapshots` / `kpi_values` and are recomputable from raw data at any time.

### 1.5 Evidence chain
`observations → finding_evidence → findings → recommendations → actions → benefits`. Every recommendation can be traced to the observations that justify it; AI-suggested items carry `origin = 'ai'` and `ai_interaction_id`, and stay `proposed` until a human approves.

### 1.6 Users vs operators
**Users** log in. **Operators** are the people being observed and usually never log in. Operators are recorded by code (e.g. `OP-014`) with optional display name, supporting pseudonymous studies where works councils require it.

## 2. Entity relationship diagram

```mermaid
erDiagram
    TENANTS ||--o{ USERS : "employs"
    TENANTS ||--o{ ROLES : "defines"
    ROLES }o--o{ PERMISSIONS : "role_permissions"
    USERS }o--o{ ROLES : "user_roles (optional org scope)"
    TENANTS ||--o{ AUDIT_LOGS : "records"

    TENANTS ||--o{ ORGANIZATIONS : "serves"
    TENANTS ||--o{ ORG_LEVEL_TYPES : "configures"
    ORGANIZATIONS ||--o{ ORG_UNITS : "contains"
    ORG_UNITS ||--o{ ORG_UNITS : "parent_of"
    ORG_LEVEL_TYPES ||--o{ ORG_UNITS : "typed_as"
    ORG_UNITS ||--o{ EQUIPMENT : "houses"
    ORGANIZATIONS ||--o{ OPERATORS : "employs"
    ORGANIZATIONS ||--o{ TEAMS : "has"
    ORGANIZATIONS ||--o{ SHIFTS : "runs"

    TENANTS ||--o{ PROCESS_LEVEL_TYPES : "configures"
    ORGANIZATIONS ||--o{ PROCESS_NODES : "owns"
    PROCESS_NODES ||--o{ PROCESS_NODES : "parent_of"

    TENANTS ||--o{ CLASSIFICATION_SCHEMES : "configures"
    CLASSIFICATION_SCHEMES ||--o{ CLASSIFICATION_VALUES : "contains"
    INDUSTRY_TEMPLATES ||--o{ TEMPLATE_VERSIONS : "versioned_as"
    TEMPLATE_VERSIONS ||--o{ TENANT_TEMPLATE_APPLICATIONS : "applied_via"

    ORGANIZATIONS ||--o{ PROJECTS : "engages"
    PROJECTS ||--o{ PROJECT_MEMBERS : "staffed_by"
    PROJECTS ||--o{ STUDIES : "contains"
    STUDIES ||--o{ STUDY_MEMBERS : "observed_by"
    ORGANIZATIONS ||--o{ BATCHES : "produces"
    ORGANIZATIONS ||--o{ LOCATIONS : "has"
    STUDIES ||--o| PROCESS_MAPS : "maps"
    PROCESS_MAPS ||--o{ PROCESS_MAP_LANES : "swimlanes"
    PROCESS_MAPS ||--o{ PROCESS_MAP_STEPS : "steps"
    PROCESS_MAP_STEPS ||--o{ PROCESS_MAP_FLOWS : "flows_to"

    STUDIES ||--o{ OBSERVATION_SESSIONS : "captured_in"
    STUDIES ||--o{ OBSERVATIONS : "measures"
    OBSERVATION_SESSIONS ||--o{ OBSERVATIONS : "groups"
    OBSERVATIONS ||--o{ OBSERVATION_CLASSIFICATIONS : "classified_as"
    OBSERVATIONS ||--o| OBSERVATIONS : "supersedes"
    STUDIES ||--o| SAMPLING_PLANS : "samples_by"
    SAMPLING_PLANS ||--o{ SAMPLING_SLOTS : "schedules"

    STUDIES ||--o{ FINDINGS : "yields"
    FINDINGS ||--o{ FINDING_EVIDENCE : "supported_by"
    FINDING_EVIDENCE }o--|| OBSERVATIONS : "cites"
    FINDINGS ||--o{ RECOMMENDATIONS : "addressed_by"
    FINDINGS ||--o{ OPPORTUNITIES : "estimated_as"
    RECOMMENDATIONS ||--o{ ACTIONS : "implemented_by"
    ACTIONS ||--o{ ACTION_COMMENTS : "discussed_in"
    ACTIONS ||--o{ BENEFITS : "delivers"
    OBSERVATIONS }o--o| PROCESS_MAP_STEPS : "times"
    OBSERVATIONS }o--o| LOCATIONS : "at"

    TENANTS ||--o{ KPI_DEFINITIONS : "configures"
    KPI_DEFINITIONS ||--o{ KPI_VALUES : "computed_as"
    TENANTS ||--o{ REPORT_TEMPLATES : "configures"
    REPORT_TEMPLATES ||--o{ REPORT_RUNS : "rendered_as"
    TENANTS ||--o{ AI_INTERACTIONS : "logs"
    TENANTS ||--o{ FILES : "stores"
    FILES ||--o{ FILE_LINKS : "attached_via"
```

## 3. Entity catalogue (all implemented)

### Platform & identity
| Entity | Purpose | Notable columns |
| --- | --- | --- |
| tenants | Workspace (`opexos.app/{slug}`) | slug (unique), name, status, locale, timezone, currency, unit_system, branding, settings, is_demo |
| users | People who log in | tenant_id (null = platform admin), email (unique per tenant), status, known_devices, last_login_at |
| permissions · roles · role_permissions · user_roles | RBAC | user_roles.organization_id scopes a role to one customer |
| personal_access_tokens | Bearer tokens | tenant_id, expires_at, device_hash |
| audit_logs | Append-only trail | event, actor, subject, old/new values, ip, user agent, request_id |
| user_invitations · user_notifications · files | Onboarding, in-app notices, tenant-scoped file store | files.path is always under `tenants/{id}/` |

### Configuration
| Entity | Notable columns |
| --- | --- |
| industry_templates · template_versions | Platform-owned, versioned JSON validated against `industry-template.schema.json` |
| tenant_template_applications | Which version was applied to which organization, with a change summary |
| terminology | key → singular/plural per locale ("Batch" → "Patient visit") |
| org_level_types · process_level_types | Configurable hierarchy levels; process levels flag `capturable` |
| classification_schemes · classification_values | Every category list; values carry a `semantic` the engines reason on |
| custom_field_definitions | Extra typed fields per entity (batch grade, vehicle model …) |
| kpi_definitions | formula (safe language), unit, direction, target/warning/critical, `methodologies`, `industries`, `data_source` |
| report_templates | Ordered section list per scope (study / project) |

### Context
| Entity | Notable columns |
| --- | --- |
| organizations | The customer; code, name, industry_code |
| org_units | Tree per organization (path, depth); sites, plants, departments … as configured |
| locations | Workstations, storage, rooms (tree, optional org unit) — motion distance and capture context |
| equipment · teams · shifts · operators · batches | Master data; shifts may cross midnight; operators are pseudonymous codes |
| process_nodes | Process library tree; default value class, published standard time |

### Engagement
| Entity | Notable columns |
| --- | --- |
| projects · project_members · project_milestones | Customer engagement, team and dates |
| studies | method (registry key), status (10-step lifecycle + cancelled), org_unit_id, process_node_id, settings (validated per methodology), archived_at |
| study_members | 9 roles: project_manager, lead, industrial_engineer, observer, analyst, sme, customer_representative, reviewer, approver |
| study_batches · study_elements | Planned batches; elements discovered in the field (promotable to the library) |
| process_maps · process_map_lanes · process_map_steps · process_map_flows | Versioned swimlane maps (one per study, or reusable per organization) |

### Measurement
| Entity | Notable columns |
| --- | --- |
| observation_sessions | One observer's capture run (device, mode) |
| observations | Immutable raw facts: element (node / study element / map step), case_ref, operator, team, shift, batch, equipment, location, distance_m, material, timestamps, duration_ms, rating, quantity (good units for OEE counts), reject_quantity, client_uuid, status, supersedes_id, data_quality |
| observation_classifications · observation_attachments | Categories (human, default or AI with review status); photos and files |
| sampling_plans · sampling_slots | Work-sampling schedule (fixed or random) and its snapshots |
| standard_time_versions | Published standard times with the study and inputs they came from |

### Improvement
| Entity | Notable columns |
| --- | --- |
| findings · finding_evidence | Severity, category, confidence, root_cause_status, review status; evidence frozen as snapshots of metrics/observations |
| opportunities | Estimated value from a formula (labour, capacity, time, custom) with its basis — never a realised saving |
| recommendations | Rationale, effort, priority, risk, category, origin (human/ai), approval |
| actions · action_comments | Owner, due date, priority, 8 statuses (open … closed), blocked reason, validation; append-only comments with evidence |
| benefits | Baseline / target / realised, annual value, evidence and verification |

### Intelligence
| Entity | Notable columns |
| --- | --- |
| metric_snapshots | Cached analysis results keyed by input hash |
| kpi_values | Per scope and definition, with inputs and status |
| study_patterns | Deterministic detector output; AI explanations stored separately and labelled |
| ai_interactions | Append-only log of every AI call: prompt version, context refs, output, status (incl. rejected_grounding / rejected_policy), review |
| report_runs · report_narratives | Generated files with data snapshot hash; reviewed narrative text |

## 4. Simultaneous studies (master prompt §26/§77)
Concurrency safety comes from the model, not locks:
- Observations are append-only rows keyed by UUIDv7 → no update contention between observers.
- `cycle_no` is assigned per `(study_id, observer_id, element)` sequence, so two observers never collide.
- Process-study cases are keyed by `case_ref`; several patients, batches or orders can be followed at once.
- Batches are first-class rows referenced by id, so Study A (Batch 101) and Study B (Batch 102) on the same plant are independent.
- `client_uuid` uniqueness turns retried submissions into no-ops.
