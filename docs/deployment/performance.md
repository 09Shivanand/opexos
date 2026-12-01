# Performance at scale

Status: measured 2026-10-06 · Tools: `php artisan opexos:generate-load-data`, `scripts/perf/bench.py`

## How to reproduce

```bash
cd backend
php artisan opexos:generate-load-data load-test            # 20 studies × 10,000 observations, 20 observers
# run the API with OPcache and several workers, and a queue worker on all queues
python3 ../scripts/perf/bench.py --base http://127.0.0.1:8001 --workspace load-test --json perf.json
python3 ../scripts/perf/bench.py --only capture            # one section: lists | capture | report
```

The generator refuses to run in production, writes one transaction (a failed run leaves nothing), and
inserts rows inside the tenant context, so RLS applies exactly as in use. Element times are log-normal
with an operator effect and 6 % long waits, so the analyses have realistic work to do.

## Results

Machine: **2 vCPU, 7 GB**, PostgreSQL 16 on the same host, PHP 8.3 with OPcache, 4 PHP workers, one
queue worker. Dataset: 20 studies, ~220,000 observations, ~260,000 classifications.

| Area | Measure | p50 | p95 | Target | |
| --- | --- | ---: | ---: | --- | --- |
| Lists | studies list | 170 ms | 221 ms | p95 < 300 ms | ✅ |
| | observations, page 1 / page 80 / filtered | 98 / 138 / 104 ms | 121 / 250 / 128 ms | | ✅ |
| | study progress | 122 ms | 157 ms | | ✅ |
| | findings · actions | 47 · 47 ms | 58 · 57 ms | | ✅ |
| | consultant · executive dashboard | 171 · 74 ms | 211 · 89 ms | | ✅ |
| Analysis | cached (8 kinds) | 44–78 ms | 57–93 ms | < 2 s | ✅ |
| | first computation, 10,000-observation study | 0.76 s, 50 MB | | | |
| | study KPIs | 56 ms | 67 ms | | ✅ |
| Capture | live field sync: 20 observers, 5 rows every ~10 s | 132 ms | 318 ms | p95 < 500 ms | ✅ |
| | backlog upload: 50 rows, one device | 513 ms | 612 ms | ≥ 50 rows/s | ✅ 96 rows/s |
| | burst: 20 devices × 50 rows at the same instant | 6.1 s | 6.9 s | reported | 157 rows/s, 0 errors |
| Reports | PDF of a 10,000-observation study, queued → done | 6.5 s | | < 2 min | ✅ |

**Reading the capture rows.** An observer in the field syncs a few rows at a time; that request is
what they wait on and it stays well under 500 ms. A device coming back online uploads its backlog
(up to 200 rows per call) in the background, so throughput matters there, not latency. The burst
row is a deliberate worst case: 1,000 rows arriving in the same second on 2 vCPUs queue behind each
other. Nothing is lost or duplicated (idempotent `client_uuid`); it simply takes longer.

## What was changed to get here

| Problem | Fix |
| --- | --- |
| Studies list counted submitted observations with a heap scan (128 ms SQL) | Partial index `observations_submitted_per_study_idx` → 21 ms |
| Consultant dashboard capture progress (141 ms SQL) | Partial index `observations_capture_progress_idx` → 98 ms |
| Cycle numbering scanned the observer's rows | `observations_cycle_lookup_idx`, `observations_step_cycle_lookup_idx` |
| Capture issued 13.1 queries per row | Shifts, classification values, element defaults and validation rules memoised per request; batch looks up all `client_uuid`s in one query; the cache-invalidation listener reuses the in-memory observation; batch responses skip reloading classifications → **4.4 queries per row** |
| Worker died at the 128 MB default on large recomputes | `--memory=512` and `restart: unless-stopped` (the worker exits cleanly and is restarted) |
| A device retry racing its own first upload returned a server error | The unique index violation is resolved to `existing` |

## Sizing

Capture costs about **10 ms of CPU per observation** (validation, idempotency, cycle lock, insert,
classification, cache invalidation): roughly **80 rows/s per vCPU** on the API tier.

| Deployment | API | Worker | Database | Comfortable for |
| --- | --- | --- | --- | --- |
| Pilot | 2 vCPU, 4 PHP-FPM workers | 1 | 2 vCPU, 4 GB | 1–3 customers, ≤ 50 concurrent observers, ≤ 1 M observations |
| Standard | 4 vCPU × 2 instances | 2 | 4 vCPU, 16 GB | ≤ 300 concurrent observers, ≤ 20 M observations |

Cached analysis does not grow with the number of studies; the first computation of a study grows
linearly (≈ 75 µs per observation) and studies above 20,000 observations are always computed in the
background (`AnalysisCache::INLINE_LIMIT`). Report time is dominated by PDF rendering, not data.
