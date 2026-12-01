# ADR-0009: One Study Engine with a Methodology Registry

**Status:** Accepted · 2026-10-05

## Context
The Phase 1 prompt requires OpExOS to be a configurable IE & OpEx study platform, not a time-study application: Time, Motion, Work Sampling and Process Study live now, with VSM, OEE, SMED, line balancing, FMEA, SPC, HAZOP, ergonomics and others later — without redesigning the core. The existing code already had one study model with a closed `method` column and behaviour spread across services.

## Decision
- Keep one Study Engine (studies, observations, analysis cache, KPI engine, improvement loop, reports, AI) and describe each methodology declaratively in `config/methodologies.php`: inputs, capture modes and fields, settings, calculations, analyses, KPIs, detectors, visualisations, recommendation framework, report template, AI instructions.
- `studies.method` keeps the existing short keys (`time`, `motion`, `time_motion`, `work_sampling`) plus `process`; the registry exposes display codes (`TIME_STUDY` …). Keeping the keys avoided rewriting stored data, analysis caches and evidence keys.
- Engines consult the registry instead of branching on the method: settings validation, analysis availability (409 when not applicable), precomputed analyses, pattern detectors, KPI applicability (each KPI definition lists its methodologies), default report template, AI context.
- Future methodologies are registered as `planned`: visible, documented, refused by the API.

## Consequences
New methodologies need calculation classes, KPI variables and a view, but no new tables, controllers or screens for studies, capture, findings, actions or reports. The registry is code (reviewed and versioned with the engine that implements it); industries still configure everything around it through templates (ADR-0005).

## Alternatives considered
- *Separate modules per methodology* (TimeStudyApp, OEEApp …): duplicates capture, approval, reporting and tenancy logic; rejected by the prompt.
- *Methodologies as tenant-editable data*: a methodology implies calculation code, so tenant editing would promise what the engine cannot do; tenants configure categories, KPIs and templates instead.
