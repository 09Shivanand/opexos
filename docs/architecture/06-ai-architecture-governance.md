# AI Architecture & Governance

Status: Accepted design · Build in Phase 11 · ADR-0006

## 1. Provider abstraction
```php
interface AiProvider {
    public function complete(AiRequest $request): AiResponse;   // text/JSON generation
    public function name(): string;                             // "anthropic", "openai", "azure-openai", "fake"
}
```
- Concrete drivers are selected per tenant in configuration (`ai.default_provider`, per-tenant override), so a customer that mandates a specific cloud/provider can be served without code changes.
- A `FakeAiProvider` returns deterministic fixtures for tests and demos; no network in CI.
- All calls run in the `ai` queue, never in the request thread.

## 2. Prompt management
Prompts are versioned files in `backend/resources/prompts/<capability>/<version>.md` with front-matter (capability, version, output JSON schema). The version used is stored on every interaction. Changing a prompt = new version file + changelog entry in `docs/architecture/07-ai-runtime-prompt-registry.md`.

## 3. Context builder (grounding)
AI receives only **approved, tenant-scoped, aggregated** data assembled by a `ContextBuilder` per capability (e.g. study statistics, finding list, template glossary). Raw PII (operator names) is replaced by codes. Every context item has a reference (`observation:uuid`, `metric:uuid`) so outputs can cite their evidence.

## 4. Governance rules (enforced, not just stated)
| Rule (master prompt §36) | Enforcement |
| --- | --- |
| Never invent observations/measurements | AI has no write path to observations, metrics or KPIs. Output is parsed into suggestion entities only. |
| Never modify raw data | Same as above; DB triggers protect raw observation columns. |
| Never auto-approve | AI-created findings/recommendations are inserted with `origin='ai'`, `review_status='proposed'`; only a user with `recommendations.approve` can approve. |
| No claims of validation | Output schema has no "validated" field; UI labels AI content "AI suggestion — not reviewed". |
| Show uncertainty | Output schema requires `confidence` (low/medium/high) and `assumptions[]`; numbers quoted must reference a context item, otherwise the response is rejected by the validator. |
| Traceability | `ai_interactions`: tenant_id, user_id, capability, provider, model, prompt_version, context_refs (jsonb), input_hash, output (jsonb), tokens, latency_ms, status, reviewer_id, reviewed_at, review_decision. |

## 5. Capabilities (MVP)
Study summary · observation pattern analysis · finding suggestions · recommendation suggestions · report narrative drafting. All human-in-the-loop.
