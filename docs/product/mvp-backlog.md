# MVP Backlog

> The detailed, buildable specification for each phase lives in `docs/AI/` (`MASTER_DEVELOPMENT_PROMPT.md` + `01_…` to `12_…`). This page is the summary view. Mapping: Analysis is split across `08_TIME_MOTION_STUDY` and `09_KPI_ANALYTICS` (which also holds findings, recommendations and actions); the Customer Portal is part of `10_REPORTING`; Hardening is `12_MVP_HARDENING`.

Status legend: ✅ done · 🟡 in progress · ⬜ not started. Each story is "done" only when the Definition of Done (§83) is met: migration, model, logic, API, validation, authorization, UI with loading/empty/error states, tests, audit, docs.

## Phase 1 — Foundation ✅
| Story | Status |
| --- | --- |
| Repository layout, docs skeleton, ADRs | ✅ |
| Laravel 13 API skeleton with module structure, API envelope, error renderer, request ids | ✅ |
| React + TypeScript + Vite SPA with Tailwind design tokens (light/dark), app shell, component library | ✅ |
| PostgreSQL + Redis configuration; health and readiness probes | ✅ |
| Docker images, docker-compose stack, GitHub Actions CI (backend, frontend, e2e, docker) | ✅ |

## Phase 2 — Identity ✅
| Story | Acceptance highlights | Status |
| --- | --- | --- |
| Tenants & provisioning | Platform admin provisions workspace with default roles, levels and first admin; suspend revokes all tokens | ✅ |
| Multi-tenancy | App scope + RLS; isolation & RLS test suites | ✅ |
| Authentication | Workspace login, tenant-bound expiring tokens, throttling, uniform failure messages, logout / logout-all | ✅ |
| Users | List/search/filter, create, edit, deactivate (revokes tokens), per-tenant unique emails | ✅ |
| Roles & permissions | Code-owned catalogue, tenant-editable roles, org-scoped assignments, locked Tenant Admin, last-admin protection | ✅ |
| Audit | Append-only (DB trigger), diffs, actor, IP, request id; audit log screen | ✅ |

## Phases 3–12 ✅ (delivered by 2026-10-05)
| Phase | Delivered |
| --- | --- |
| 3 Organization | Organizations, configurable hierarchy, org-unit trees; equipment, locations, teams, shifts (incl. midnight), operators (pseudonymous), batches, CSV import |
| 4 Projects & Studies | Projects (team, milestones, activity), studies with methodology, 10-step lifecycle, 9 team roles, batches, study dashboard |
| 5 Industry templates | Versioned schema-validated templates (generic, chemical, pharma, paper & pulp, automotive, healthcare), apply with provenance and customisation protection, terminology, classifications, custom fields |
| 6 Process builder | Process levels, process library tree and UI, library import, standard-time versions, swimlane process maps |
| 7 Observation engine | Stopwatch / continuous / manual / sampling / process-case capture, multi-observer, immutable raw data with corrections and voids, offline queue with idempotent replay, attachments |
| 8 Analysis | Time statistics, rating and allowance methods, sample size, cycles and control limits, value, motion and distance, delays, comparisons (Welch), work-sampling shares with intervals, process lead-time analysis, bottlenecks with basis, pattern detectors |
| 9 KPI engine | Safe formula language, 27 generic KPIs with methodology/industry applicability, thresholds, history, KPI builder UI |
| 10 Reporting | Template-driven PDF / XLSX / CSV with server-side charts, branding, versions, narratives; methodology default templates |
| 11 AI | Provider abstraction (fake, Anthropic, OpenAI-compatible), prompt registry, grounding validator, regulated-language guard, human review, activity log, budget |
| 12 Customer portal | Role dashboards (my work, programme, sites), read-only results for customer viewers from review onwards |
| Improvement loop | Findings with frozen evidence and segregation of duties, opportunities (estimates), recommendations with risk and approval, actions kanban (8 statuses, comments, evidence), benefits with verification |

## Phase 13 — Hardening ✅ (1.1.0, 2026-10-08)
| Area | Delivered |
| --- | --- |
| Acceptance | `IndustryNeutralityTest` (identical HTTP flow, three industries) and the no-industry-code architecture test |
| Security | Owner/runtime database roles, security gate on every start, STRIDE threat model, prompt- and CSV-injection defences, rate limits per workspace, ClamAV, gitleaks and ZAP in CI |
| Data protection | Retention with database-enforced minimums, workspace export, two-step deletion, DPIA template |
| Performance | 200k-observation load test; all targets met for live capture, lists, analysis and reports |
| Accessibility | axe on 30+ screens in both themes; keyboard-only capture and process map |
| Operations | JSON logs, error tracking, Prometheus metrics, platform operations view, runbooks, executed restore drill |
| Pilot | Terraform + deploy workflow, onboarding checklist, in-app help, branding and security settings screens, concurrent-study demo (§77) |

**Open, needs people or an account:** external penetration test; first real `infrastructure/` deploy; screen-reader session with assistive-technology users; the customer's DPIA.

## Phase 2 wave 1 — Methodologies ✅ (1.2.0, 2026-10-08)
| Item | Delivered |
| --- | --- |
| SMED | Changeover = cycle; internal/external classification and conversion plan (keep, externalize, eliminate, reduce %); current vs planned machine-stopped time, hours and value per year; planner with preview; KPIs; `smed_report`; demo `SMED-CMP-01` |
| Line balancing & takt | Takt from available time and demand; station loads, bottleneck, efficiency, smoothness, minimum stations; largest-candidate proposal with sequence / free / custom precedence; yamazumi (web + PDF); station editor; KPIs; `line_balance_report`; demo `LB-T1-01` |
| Templates | Generic 1.1.0 and industry 1.1.0 (study types re-mapped); new workspaces get the newest version |
| Acceptance | Both methods run in chemical, pharma, paper & pulp and automotive (`CrossIndustryTest`) |

## Phase 2 wave 2 — OEE ✅ (1.3.0, 2026-10-16)
| Item | Delivered |
| --- | --- |
| Capture | Equipment-state mode with stop reasons and good/reject counts; open segment survives a reload |
| Analysis | A × P × Q, TEEP, six big losses waterfall, stop-reason Pareto, MTTR/MTBF, per equipment and shift |
| Output | OEE tab with state timeline, 8 KPIs, `oee_report` (waterfall chart), evidence and AI context; templates 1.2.0; demo `OEE-PRS-01` |

**Next:** capacity study and VSM.

## Gate: Technical acceptance ✅
`tests/Feature/StudyEngine/CrossIndustryTest.php` runs the identical flow (process library → project → study → observations → analysis → KPIs → report) for chemical, pharma, paper & pulp, automotive and healthcare; `frontend/e2e/study-lifecycle.spec.ts` runs the Phase 1 Definition of Done through the UI.
