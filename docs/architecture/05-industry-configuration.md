# Industry Template & Configuration Engine

Status: Accepted design · Build in Phase 5 · ADR-0005
This is the component that makes the **Mandatory Industry-Neutrality Test** (master prompt §4) pass.

## 1. Principle
> If supporting a new industry requires editing PHP or TypeScript, the design has failed.

## 2. Template structure
A template is a **versioned, schema-validated JSON document** owned by the platform. Versions are immutable once published.

```text
industry_templates        (code: generic, chemical, pharma, pulp_paper, automotive, healthcare)
└── template_versions     (version: 1.0.0, status: draft|published|retired, definition jsonb, checksum)
```

`definition` (validated against `backend/resources/schemas/industry-template.schema.json`):

```jsonc
{
  "regulated":          true,                       // AI may not state safety / GMP / release / medical verdicts
  "methodologies":      ["time", "work_sampling"],  // offered first in the study wizard
  "terminology":        { "org_unit.site": {"one": "Site", "other": "Sites"}, "process.activity": {...} },
  "org_levels":         [ {"code": "site"}, {"code": "mill", "parents": ["site"]}, {"code": "machine", "parents": ["mill"]} ],
  "process_levels":     [ {"code": "process"}, {"code": "operation"}, {"code": "step"} ],
  "classification_schemes": [
    { "code": "motion", "name": "Motion category", "values": [ {"code": "walking", "label": "Walking", "semantic": "non_value_added"} ] },
    { "code": "value_class", "values": [ {"code": "va", "semantic": "value_added"}, {"code": "bva", "semantic": "business_value_added"}, {"code": "nva", "semantic": "non_value_added"} ] },
    { "code": "study_type", "values": [ {"code": "reel_change", "label": "Reel Change Study", "method": "time_motion"} ] }
  ],
  "process_library":    [ {"key": "pm.reel_change", "level": "operation", "name": "Reel change", "children": [...] } ],
  "custom_fields":      [ {"entity": "batch", "key": "grammage_gsm", "type": "decimal", "unit": "g/m2"} ],
  "kpis":               [ {"code": "avg_cycle_time", "formula": "cycle_time", "unit": "s", "direction": "lower_is_better",
                          "methodologies": ["time", "time_motion"], "industries": [], "data_source": "observations"} ],
  "report_templates":   [ ... ],
  "dashboards":         [ ... ],
  "ai_context":         { "glossary": [...], "domain_notes": "..." }
}
```

## 3. Apply = copy-on-write materialisation
Applying a template version to a tenant (or organization) **materialises** it into the tenant's configuration tables (`terminology`, `org_level_types`, `process_level_types`, `classification_schemes/values`, `process_nodes`, `custom_field_definitions`, `kpi_definitions`, `report_templates`). Every materialised row carries `template_key` and `template_version_id` provenance.

- Tenants then edit their copies freely; the template is untouched.
- Upgrading to a newer template version produces a **diff** (added / changed / removed keys); the admin chooses what to accept. Customised rows (where `is_customised = true`) are never overwritten silently.
- A tenant may apply several templates (a conglomerate with chemical and paper divisions) — keys are namespaced by template.

## 4. Safe formulas (KPI builder)
Formulas are parsed by a small expression parser into an AST — **never `eval`**. Allowed: numbers, variable references from a whitelist (`duration`, `count`, `quantity`, `va_time`, `nva_time`, `planned_time`, …), operators `+ - * /`, parentheses, and aggregate functions `sum avg min max count stddev percentile(x, p) ratio(a, b)`. Division by zero yields null, not an error. Every formula is validated on save and unit-tested with fixtures.

## 5. Neutrality acceptance tests (automated)
- `backend/tests/Feature/StudyEngine/CrossIndustryTest.php` provisions a workspace from each of the Chemical, Pharma, Paper & Pulp, Automotive and Healthcare templates and runs the **same** sequence on each: import the process library → create project and study → capture observations → time and cycle analysis → KPIs → report. It also checks that the template's `regulated` flag reaches the AI context.
- `backend/tests/Feature/Demo/DemoScenariosTest.php` seeds the five demo scenarios A–E through the public API.
- `scripts/check-industry-neutrality.sh` fails CI if industry vocabulary (`reel`, `tablet`, `filtration`, `paint shop` …) appears in `app/Modules` or `app/Support`.

## 6. Industry profiles
One page per template, generated from the JSON: [docs/industry-configuration](../industry-configuration/README.md).
