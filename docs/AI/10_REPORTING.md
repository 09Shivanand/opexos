# 10 — Reporting & Customer Portal

**Status:** 🔴 Not started · **Depends on:** 09 · **Spec:** §34, §37, §73, §87 ("Customer Reviews Dashboard")

## Goal
Produce professional, customer-branded reports from approved study data in PDF, XLSX and CSV, generated asynchronously. Give customers a portal where they review progress, KPIs, findings, actions and reports for their own organization only.

## Work packages

### 10.1 Report engine
**`report_templates`** (tenant, from templates or custom):
- code, name, `scope` (`study|project`);
- `sections` jsonb — ordered list of section types with options, validated against a schema.

**`report_runs`:**
- template_id, scope_type, scope_id;
- format `pdf|xlsx|csv`, status `queued|running|done|failed`;
- `file_id`, `params` jsonb, `data_snapshot_hash`, error;
- requested_by, started_at, finished_at.

Generation:
- Jobs run on the `reports` queue via `TenantAware`.
- Output is stored through `TenantStorage` under `tenants/{id}/reports/…`.
- Downloads use short-lived signed URLs after a policy check, and every download is audited.

Section types (each a class with a data provider and renderers per format):
- cover;
- executive summary (human-written text; AI drafting arrives in 11);
- scope & methodology;
- study sample summary;
- time statistics;
- standard time;
- motion analysis;
- value analysis;
- delay analysis;
- work sampling;
- KPIs vs targets;
- findings (approved only, with evidence counts and references);
- recommendations (approved);
- action plan;
- appendix (observation summary, method notes, glossary from terminology).

Initial templates from §34:
- Executive Summary
- Time Study Report
- Motion Study Report
- Work Sampling Report
- Observation Report
- KPI Report
- Findings Report
- Recommendation Report
- Action Plan

The study report combines the relevant ones.

### 10.2 Renderers
- **PDF:**
  - server-side HTML → PDF with `dompdf/dompdf` (pure PHP, no headless browser in the image; ADR required if you choose otherwise);
  - charts rendered server-side as SVG from the same data as the ECharts views (`app/Modules/Reporting/Charts`);
  - A4/Letter by tenant setting;
  - page numbers, header and footer.
- **XLSX:** `openspout/openspout`, streaming. One sheet per section with real number formats; durations as numbers with a unit header, not text.
- **CSV:** raw observations with classifications, correction status and context. UTF-8 with BOM for Excel compatibility.
- **Architected for PowerPoint later:** section data providers are format-independent.

### 10.3 Branding (§73)
Tenant settings:
- logo (uploaded via `TenantStorage`), company name;
- primary colour (validated for contrast), header and footer text;
- confidentiality label;
- show/hide OpExOS attribution (white-label when the plan allows).

Reports never hard-code OpExOS branding when white-labelling is on.

### 10.4 Report UI
On study and project pages, a Reports tab:
- choose template and format → Generate;
- the progress state polls the run status;
- history list with download, regenerate, who and when;
- failed runs show the reason and a retry.

A report is generated only from approved findings and recommendations, and the UI says so.

### 10.5 Customer portal
Customer Viewer and Executive Viewer roles, organization-scoped. Same app, different home.

Signing in on `customer.opexos.com`-style subdomains already works through tenancy. The home view depends on role:

- **Executive view:** projects, studies, progress, headline KPIs, major approved findings, actions by status, estimated vs realised benefits.
- **Plant view:** org-unit tree → processes → studies at that unit → current problems (approved findings and open actions).
- **Study view:** progress, time and motion analysis (read-only, after the study is in `review` or `completed`), KPIs, approved findings, recommendations, actions, reports to download.

Customer-side action owners can update the status of actions assigned to them and add validation notes. This is the only write access customers have.

Navigation for viewers hides everything they cannot use, while the server still enforces every rule.

## Permissions
- `reports.view|generate`
- `reports.manage_templates`
- `branding.manage`
- `actions.update_own` (customer action owners)

## Tests
- Each format generates for a fixture study: PDF text extracted and checked, XLSX cells checked, CSV columns checked.
- Unapproved findings never appear.
- Branding applied; white-label hides attribution.
- Signed URL expiry.
- Other tenant cannot download.
- Download is audited.
- Customer Viewer sees only their organization and approved items.
- Customer action owner can update only their actions.
- Playwright: the customer viewer logs in, opens the study, downloads the report.

## Acceptance criteria
- [ ] The Reel Change Study produces a branded PDF, an XLSX workbook and a CSV.
- [ ] A Customer Viewer for Demo Paper & Pulp reviews the study dashboard, KPIs, approved findings and actions, and downloads the report — and cannot see any other organization's data.
