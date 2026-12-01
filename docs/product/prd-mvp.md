# PRD — OpExOS MVP

Status: Approved scope for MVP · Owner: Product · Source: Master MVP prompt (sections referenced as §n)

## 1. Goals
| # | Goal | Measure |
| --- | --- | --- |
| G1 | Run an end-to-end OpEx engagement without spreadsheets (§87) | Pilot team completes the §87 flow in the product |
| G2 | Prove industry neutrality (§4, §89) | Chemical, Paper & Pulp and Automotive tenants pass the same automated acceptance test |
| G3 | Field capture faster than paper | Median observation capture ≤ 10 s on a tablet |
| G4 | Enterprise-grade trust | Zero cross-tenant access in automated suites; full audit trail |

## 2. Non-goals for MVP (§82)
Microservices, digital twin, computer vision, process mining, SAP/MES/SCADA/IoT integration, marketplace, predictive analytics, complex billing, autonomous AI decisions.

## 3. Personas and top jobs
| Persona | Top jobs |
| --- | --- |
| Tenant Admin | Set up the workspace, users, roles, hierarchy vocabulary |
| Project Manager | Create projects and studies, assign teams, track progress, publish reports |
| Consultant | Configure processes, analyse data, write findings and recommendations |
| Observer | Capture time, motion and sampling observations quickly in the field |
| SME | Review findings and recommendations |
| Customer / Executive Viewer | See approved progress, KPIs, findings and actions |
| Platform Super Admin | Provision and suspend workspaces |

## 4. Functional scope by phase
See `mvp-backlog.md` for epics, stories and acceptance criteria. Phase order follows §81.

## 5. Non-functional requirements
| Area | Requirement |
| --- | --- |
| Isolation | DB-enforced RLS + app scope; dedicated tests per tenant-owned resource |
| Security | OWASP ASVS L2 alignment; audit of all consequential actions; no secrets in repo |
| Performance | p95 API < 300 ms for list/detail at 1M observations per tenant; pagination everywhere |
| Availability | 99.5 % pilot target; health/readiness probes |
| Accessibility | WCAG 2.1 AA for core flows; status never by colour alone |
| i18n | Locale, currency, time zone, units per tenant (defaults en / INR / Asia/Kolkata / metric, not hard-coded) |
| Data | Raw observations immutable; derived metrics recomputable |

## 6. Release criteria
All Definition-of-Done items (§83) for every story; First Technical Acceptance Test (§89) green in CI; security review and penetration test before the first external pilot.
