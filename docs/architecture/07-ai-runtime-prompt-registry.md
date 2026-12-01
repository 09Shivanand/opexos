# AI Runtime Prompt & Model Registry

> Prompts the *product* sends to AI providers at runtime. Not to be confused with `docs/AI/`, which holds the prompts used to *develop* OpExOS.

Every prompt used in production is a versioned file in `backend/resources/prompts/<capability>/<version>.md`. This registry records what changed and why. The highest version of a capability is used unless one is pinned; every `ai_interactions` row stores the version it used.

| Capability | Version | Provider/model tested | Output schema | Change summary | Approved by | Date |
| --- | --- | --- | --- | --- | --- | --- |
| classification | 1.0.0 | fake-1; Anthropic & OpenAI-compatible drivers against mocked HTTP | `classification/1.0.0.schema.json` | First version: grounded JSON, causes as hypotheses, limitations | Platform (Phase 11) | 2026-10-04 |
| classification | 1.1.0 | same | unchanged | Follow the methodology's instructions from the registry; regulated industries: no safety / GMP / compliance / release / medical verdicts — *potential observation for review* (enforced by `RegulatedLanguageGuard`) | Platform (Phase 1 Study Engine) | 2026-10-05 |
| patterns | 1.0.0 | fake-1; Anthropic & OpenAI-compatible drivers against mocked HTTP | `patterns/1.0.0.schema.json` | First version: grounded JSON, causes as hypotheses, limitations | Platform (Phase 11) | 2026-10-04 |
| patterns | 1.1.0 | same | unchanged | Follow the methodology's instructions from the registry; regulated industries: no safety / GMP / compliance / release / medical verdicts — *potential observation for review* (enforced by `RegulatedLanguageGuard`) | Platform (Phase 1 Study Engine) | 2026-10-05 |
| findings | 1.0.0 | fake-1; Anthropic & OpenAI-compatible drivers against mocked HTTP | `findings/1.0.0.schema.json` | First version: grounded JSON, causes as hypotheses, limitations | Platform (Phase 11) | 2026-10-04 |
| findings | 1.1.0 | same | unchanged | Follow the methodology's instructions from the registry; regulated industries: no safety / GMP / compliance / release / medical verdicts — *potential observation for review* (enforced by `RegulatedLanguageGuard`) | Platform (Phase 1 Study Engine) | 2026-10-05 |
| recommendations | 1.0.0 | fake-1; Anthropic & OpenAI-compatible drivers against mocked HTTP | `recommendations/1.0.0.schema.json` | First version: grounded JSON, causes as hypotheses, limitations | Platform (Phase 11) | 2026-10-04 |
| recommendations | 1.1.0 | same | unchanged | Follow the methodology's instructions from the registry; regulated industries: no safety / GMP / compliance / release / medical verdicts — *potential observation for review* (enforced by `RegulatedLanguageGuard`) | Platform (Phase 1 Study Engine) | 2026-10-05 |
| report_drafting | 1.0.0 | fake-1; Anthropic & OpenAI-compatible drivers against mocked HTTP | `report_drafting/1.0.0.schema.json` | First version: grounded JSON, causes as hypotheses, limitations | Platform (Phase 11) | 2026-10-04 |
| report_drafting | 1.1.0 | same | unchanged | Follow the methodology's instructions from the registry; regulated industries: no safety / GMP / compliance / release / medical verdicts — *potential observation for review* (enforced by `RegulatedLanguageGuard`) | Platform (Phase 1 Study Engine) | 2026-10-05 |

## Rules
- A prompt change is a new version file; old versions stay for traceability of past `ai_interactions`.
- Each version must pass `tests/Feature/Intelligence/AiCapabilitiesTest.php` and `tests/Feature/StudyEngine/CrossIndustryTest.php` (schema, grounding — every number must exist in the context —, policy rejection, review flow). Before switching a tenant to a real model, run the same requests against it and record the result here.
- Model changes are recorded even when the prompt is unchanged.
