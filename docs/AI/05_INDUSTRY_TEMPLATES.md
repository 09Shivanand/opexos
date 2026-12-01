# 05 — Industry Templates & Configuration Engine

**Status:** 🔴 Not started — design documented in `docs/architecture/05-industry-configuration.md` · **Depends on:** 04 · **Spec:** §3–4, §14–18, §22–24, §55, ADR-0005

## Goal
Make "a new industry is configuration, not code" real. One engine; Chemical, Pharma, Paper & Pulp and Automotive differ only in versioned templates. Tenants can customise what they apply without affecting anyone else.

## Work packages

### 05.1 Classification engine
One mechanism for every categorisation the product needs.

**`classification_schemes`** (tenant, RLS):
- code (unique per tenant), name, description;
- `applies_to` (`observation|finding|equipment|operator|study|recommendation`);
- `is_multi` (one or many values per item), `is_system`;
- `template_key`, `template_version_id`, `is_customised`.

**`classification_values`:**
- scheme_id, code, label, description, sort_order, active;
- `semantic` (nullable, closed vocabulary that engines understand), colour token, icon;
- `meta` jsonb, validated per scheme (e.g. `method` for study types).

System schemes seeded into every tenant at provisioning (generic template):

| Scheme code | Values (semantic) |
| --- | --- |
| `value_class` | VA (`value_added`), BVA (`business_value_added`), NVA (`non_value_added`) |
| `motion` | Walk, Reach, Bend, Lift, Carry, Search, Handle, Inspect, Adjust, Clean, Wait (`waiting`), Document, Communicate, Other |
| `delay_reason` | Waiting for material, Waiting for approval, Equipment, Information, Other |
| `observation_type` | Work element, Delay, Interruption, Setup, Cleaning |
| `study_type` | Time study (`meta.method = time`), Motion study, Time & motion study, Work sampling |
| `finding_category` | Waste, Variation, Bottleneck, Safety, Quality, Ergonomics |
| `severity` | Low, Medium, High, Critical (ordered) |
| `equipment_type`, `skill_level` | generic starter values |

Rules:
- Engines reason only on `semantic` and `meta.method`, never on labels.
- Values used by data cannot be deleted, only deactivated.
- Multiple motion methodologies coexist as separate schemes (e.g. `motion_basic`, later `motion_mtm`); a study chooses which scheme it uses. This satisfies §22's "do not hard-code one methodology".

### 05.2 Terminology
- **`terminology`** (tenant): key, locale, singular, plural.
- Keys are a documented closed list: `org_unit.*`, `process.process|sub_process|activity|task|step`, `study`, `observation`, `finding`, `recommendation`, `action`, `operator`, `batch`, `shift`.
- `GET /api/v1/terminology` serves it. A frontend `useTerm('process.activity')` hook falls back to the English default.
- Replace hard-coded domain nouns in the UI with `useTerm` (navigation, page titles, buttons, empty states). For example, an automotive tenant sees "Operation" where pharma sees "Activity".

### 05.3 Configurable forms (custom fields)
**`custom_field_definitions`** (tenant):
- entity (`org_unit|equipment|batch|study|observation|operator`), key, label, help;
- type: `text|long_text|number|decimal|integer|boolean|date|datetime|select|multi_select|unit_value`;
- `options` (select types), `unit`, `required`, `min`, `max`, `regex`, sort_order, active, template provenance.

Rules:
- A `CustomFieldValidator` builds Laravel rules from the definitions. Every request that accepts `custom_fields` uses it. Remove the temporary "no custom fields" rule in `OrgUnitRequest`.
- The frontend `CustomFieldsForm` renders definitions with the existing `Field` components.
- Values stay in the entity's `custom_fields` jsonb. Changing a definition type is blocked once values exist; definitions are deactivated instead.

### 05.4 Template engine
Tables:
- **`industry_templates`** (global, platform-owned): code, name, description, status.
- **`template_versions`** (global): template_id, semver `version`, `definition` jsonb, `checksum`, status `draft|published|retired`, published_at. Immutable after publish (database trigger).
- **`tenant_template_applications`** (tenant): version_id, organization_id nullable, applied_by, applied_at, `summary` jsonb.

Definition format:
- JSON Schema at `backend/resources/schemas/industry-template.schema.json`.
- Sections: terminology, org_levels, process_levels, classification_schemes, process_library, custom_fields, kpis (consumed in 09), report_templates (consumed in 10), ai_context (consumed in 11).
- Template sources live in `backend/resources/templates/<code>/<version>.json`.
- `php artisan opexos:publish-templates` validates and publishes them (platform only).

`ApplyIndustryTemplate` action (tenant admin, `configuration.manage`):
- Materialises the definition into tenant tables with `template_key` and `template_version_id` on every row.
- Idempotent: re-applying the same version changes nothing.
- Never overwrites rows where `is_customised = true`. Any edit through the UI sets that flag.
- Keys are namespaced by template, so several templates can coexist (a conglomerate).
- Process library items are not inserted directly; they become available to import in 06.

Upgrading to a newer version shows a diff (added / changed / removed). The admin accepts per section, and customised rows are flagged rather than overwritten.

### 05.5 The four industry templates (v1.0.0)
Author real content from spec §16–18 plus the generic template:

| Template | Highlights |
| --- | --- |
| `generic` | Default levels, system classification schemes, base KPI library |
| `chemical` | Site › Plant › Department › Section. Batch-centric processes: charging, reaction, sampling, filtration, drying, milling, packing, cleaning, changeover. Study types such as "Filter change study". Delay reasons include "Waiting for QC result" |
| `pharma` | Site › Plant › Block › Room. Dispensing, granulation, blending, compression, coating, packaging, line clearance, documentation, QA/QC. Study type "Machine setup study". Custom fields: product strength, batch size |
| `pulp_paper` | Site › Mill › Process area / Machine › Machine section. Full §17 process library. Study type "Reel change study". Motion scheme per §17. Custom fields: grammage (g/m²), reel diameter |
| `automotive` | Plant › Shop › Line › Station. Press, body, paint, assembly, inspection operations. Study type "Station cycle study". Terminology Activity → "Operation", Task → "Element" |

The neutrality script must still pass. All industry words live in these JSON files and seed data only.

### 05.6 Wire templates into existing phases
- Migration adds `studies.study_type_value_id`.
- The study wizard (04) gains the "Industry template" step. If the study's organization has no template applied, offer to apply one (Tenant Admin) or ask an admin. Then pick the study type from the applied template; the type sets the method.
- Organization gets `template_version_id` provenance via `tenant_template_applications`.
- Equipment and operator type/skill fields become classification-backed.

### 05.7 Screens
Settings section:
- **Industry templates:** available templates, applied versions, apply, upgrade diff.
- **Classifications:** schemes and values; reorder, deactivate, colour and icon from tokens.
- **Terminology:** editable table.
- **Custom fields:** per entity.

All edits are audited and set `is_customised`.

## Permissions
`configuration.manage` (exists) covers all of this phase. Templates are published by platform admins only.

## Tests
- Template JSON validates against the schema (all five files in CI).
- Apply is idempotent.
- Customised rows survive re-apply and upgrade.
- Two tenants with different templates see different vocabularies through the same endpoints.
- `CustomFieldValidator` handles every type.
- Engines never read labels: a test renames every label and asserts behaviour is unchanged.
- Isolation suite extended for all tenant tables.

## Acceptance criteria
- [ ] Each demo workspace has its industry template applied.
- [ ] The UI speaks its vocabulary: the automotive study wizard says "Operation" where pharma says "Activity", with identical code.
- [ ] A Tenant Admin can add a motion category or a custom batch field and see it immediately in forms, with no deployment.
