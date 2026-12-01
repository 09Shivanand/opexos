# Industry configuration

Industries are **configuration, not code**. An industry profile is a versioned template (`backend/resources/templates/<code>/<version>.json`, validated by `backend/resources/schemas/industry-template.schema.json`) that sets:

| Part | What it changes | Where people edit it afterwards |
| --- | --- | --- |
| Terminology | Words on screens and reports ("Batch" → "Clinic session") | Configuration API `PUT /terminology` |
| Organisation levels | Shape of the site hierarchy (Site → Mill → Machine …) | *Workspace settings → Hierarchy levels* |
| Process levels | Process → Sub-process → Activity …, and which levels observers time | Process level types |
| Classifications | Motion, value class, delay reasons, study types, sampling categories, finding and recommendation categories, severities | Classifications API |
| Custom fields | Extra fields on batches, observations, org units … | Custom fields API |
| KPI definitions | Formulas, units, thresholds, which methodologies and industries they apply to | *Configuration → KPI definitions* |
| Report templates | Section order per report | Report templates API |
| Process library | Ready-made processes and activities | *Configuration → Process library → Import* |
| AI context | Domain notes and glossary sent with every AI request; `regulated` switches on the regulated-language guard | Template |
| Methodologies | Which methodologies the wizard suggests first | Template |

Applying a template (*Configuration → Industry templates*) copies it into the workspace or one organization; rows the customer has edited (`is_customised`) are never overwritten on re-apply or upgrade. Every apply is audited with a summary of what changed. Onboarding a new customer or a new industry needs no code change — see the onboarding E2E test (`frontend/e2e/onboarding.spec.ts`).

## Profiles

| Template | Regulated | Typical studies |
| --- | --- | --- |
| [Generic operations](generic.md) | no | Base for every industry: all methodologies, 27 KPIs, all report templates |
| [Chemical manufacturing](chemical.md) | yes | Batch filtration, charging, drying, changeover — batches, reactors, campaigns |
| [Pharmaceutical manufacturing](pharma.md) | yes | Compression setup, line clearance, dispensing — batch, product, line, QA/QC |
| [Paper & pulp](pulp_paper.md) | no | Reel change, winder set change — machine, reel, grade, production run |
| [Automotive / discrete](automotive.md) | no | Assembly stations, die change — line, station, model, variant |
| [Healthcare](healthcare.md) | yes | Patient registration and consultation journeys — department, service, staff role |

## Regulated industries

For templates with `"regulated": true` (chemical, pharma, healthcare; biopharma, CDMO and CMO profiles should set it too):

- AI prompts instruct the model never to state verdicts on safety, GMP or regulatory compliance, product release or medical matters, and to write *"potential observation for review"* naming who should review it.
- `RegulatedLanguageGuard` checks every AI answer; a verdict that is not framed for review rejects the whole answer (`rejected_policy`), and the attempt stays in the AI activity log.
- Findings and recommendations from AI are always drafts until a person reviews them; consequential recommendations need approval by someone other than the author.

## Adding an industry

1. Copy `generic/1.0.0.json` to `<code>/1.0.0.json` and keep only what differs (it is applied on top of generic).
2. Validate: `php artisan opexos:publish-templates --validate-only`.
3. Publish: `php artisan opexos:publish-templates`.
4. Regenerate these pages: `python3 scripts/generate-industry-docs.py`.
5. Add the industry to `CrossIndustryTest::industries()`.
