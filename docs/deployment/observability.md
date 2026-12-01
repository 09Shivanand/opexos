# Observability

Status: implemented 2026-10-06 · Release 1.1.0 · Runbooks: [runbooks.md](runbooks.md)

Four signals, none of which carries workspace content or personal data:

| Signal | Where | Contains |
| --- | --- | --- |
| Logs | stderr, one JSON object per line (`LOG_CHANNEL=json`) | message, level, `extra.request_id`, `extra.tenant_id`, `extra.user_id`, `extra.release`, job name for queued work |
| Errors | any Sentry-compatible service (`ERROR_TRACKING_DSN`) | exception chain and stack, tags `tenant_id`, `request_id`, `route`, `queue_job`, user id |
| Metrics | `GET /metrics`, Prometheus text (`METRICS_TOKEN`) | request latency histograms, queue depth, failures, AI and report figures — counts only |
| Health | `GET /health` (liveness), `GET /health/ready` (readiness + release) | database, row-level-security role, cache, Redis |

Platform administrators see the same figures, plus failed jobs with retry and discard, on **Platform status** in the app.

## Logs

```json
{"message":"workspace export failed","context":{"export":"01a1…","exception":{"class":"RuntimeException","message":"…","file":"…:42","trace":["#0 …"]}},
 "level":400,"level_name":"ERROR","channel":"production","datetime":"2026-10-06T07:20:36.415+00:00",
 "extra":{"request_id":"01M47…","tenant_id":"01a10fc0-…","user_id":"01a10fc1-…","release":"1.1.0"}}
```

- **Correlation.** Every response carries `X-Request-Id` (the client's, if it sent a valid one). The id is on every log line of the request *and of the jobs it queued* (Laravel Context travels with the job), on audit entries and in error events. Customers quote it from error messages.
- **No secrets, no personal data.** Context keys that look like secrets (`password`, `token`, `authorization`, `api_key`, `secret`, `cookie`, `dsn`, `credential`) are replaced by `[redacted]`, at any depth. Database errors are logged as SQLSTATE + parameterised SQL: the values bound to a query (which may be e-mail addresses or notes) never reach a log. Names and e-mail addresses are not logged; ids are.
- Code: `App\Support\Logging\ContextProcessor`, attached to every channel by the `AddContext` tap. Tests: `LoggingTest`.

## Error tracking

Set `ERROR_TRACKING_DSN` to a Sentry DSN (or GlitchTip, or any service accepting Sentry envelopes). Unhandled exceptions are sent after the response has gone out, with a 2-second ceiling; tracking failures are swallowed. Not sent: validation errors, 404s, authentication failures, domain refusals (`DomainRuleViolation`, `AiRejected`). Sent without: request bodies, headers, query strings, names, e-mail addresses (replaced by `[email]` in messages), bound SQL values (also stripped from the driver's own message). Release `opexos@<version>` and environment are set, so regressions are tied to deployments. `ERROR_TRACKING_SAMPLE_RATE` (0–1) thins a noisy incident. Code: `App\Support\Errors\ErrorTracker`; tests: `ErrorTrackingTest`.

## Metrics

Off until `METRICS_TOKEN` is set; then `GET /metrics` with `Authorization: Bearer <token>` (nginx forwards `/metrics` to the API; restrict it to the monitoring network as well where possible).

```yaml
# prometheus.yml
scrape_configs:
  - job_name: opexos
    scrape_interval: 30s
    metrics_path: /metrics
    authorization: { credentials_file: /etc/prometheus/opexos-token }
    static_configs: [{ targets: ['opexos.example:443'] }]
    scheme: https
```

| Metric | Type | Labels |
| --- | --- | --- |
| `opexos_build_info` | gauge | `version`, `environment` |
| `opexos_http_request_duration_seconds` | histogram | `group` (capture, analysis, reports, ai, auth, read, write, health), `status` (2xx…5xx) |
| `opexos_queue_depth` | gauge | `queue` |
| `opexos_failed_jobs` | gauge | `window` (all, 24h) |
| `opexos_workspaces` | gauge | `status` |
| `opexos_observations_captured_last_hour` | gauge | |
| `opexos_ai_requests_24h` | gauge | `status` (succeeded, failed, rejected_*) |
| `opexos_ai_tokens_month`, `opexos_ai_cost_month`, `opexos_ai_latency_p95_ms_24h` | gauge | |
| `opexos_report_runs_24h` | gauge | `status` |
| `opexos_report_duration_seconds_24h` | gauge | `quantile` (0.5, 0.95) |
| `opexos_workspace_deletions_pending` | gauge | |

Request series are counted in the shared cache (Redis in production) after each response, so all PHP workers add to the same numbers; the dimensions are a fixed set, so cardinality is bounded (8 groups × 4 status classes). `METRICS_ENABLED=false` stops the counting.

### Alerts (starting points)

```yaml
groups:
  - name: opexos
    rules:
      - alert: OpexosApiErrors
        expr: sum(rate(opexos_http_request_duration_seconds_count{status="5xx"}[5m])) / sum(rate(opexos_http_request_duration_seconds_count[5m])) > 0.02
        for: 10m
        labels: { severity: page }
        annotations: { summary: "More than 2 % of API requests fail", runbook: "runbooks.md#api-errors" }
      - alert: OpexosCaptureSlow
        expr: histogram_quantile(0.95, sum by (le) (rate(opexos_http_request_duration_seconds_bucket{group="capture"}[10m]))) > 1
        for: 15m
        labels: { severity: warn }
        annotations: { summary: "Capture p95 above 1 s (target 0.5 s)", runbook: "runbooks.md#slow-capture" }
      - alert: OpexosQueueBacklog
        expr: sum(opexos_queue_depth) > 200
        for: 15m
        labels: { severity: warn }
        annotations: { runbook: "runbooks.md#queue-backlog" }
      - alert: OpexosJobsFailing
        expr: opexos_failed_jobs{window="24h"} > 5
        labels: { severity: warn }
        annotations: { runbook: "runbooks.md#failed-jobs" }
      - alert: OpexosAiFailing
        expr: sum(opexos_ai_requests_24h{status="failed"}) / clamp_min(sum(opexos_ai_requests_24h), 1) > 0.5
        for: 30m
        labels: { severity: warn }
        annotations: { runbook: "runbooks.md#ai-provider-outage" }
      - alert: OpexosReportsSlow
        expr: opexos_report_duration_seconds_24h{quantile="0.95"} > 120
        labels: { severity: warn }
        annotations: { summary: "Report p95 above the 2-minute target", runbook: "runbooks.md#queue-backlog" }
      - alert: OpexosNotReady
        expr: probe_success{job="opexos-ready"} == 0     # blackbox probe of /health/ready
        for: 3m
        labels: { severity: page }
        annotations: { runbook: "runbooks.md#not-ready" }
```
