# Pilot onboarding checklist

For the platform team and the consultant who runs a customer pilot. The in-app **Getting started** card (dashboard, workspace administrators) tracks the workspace part of this list automatically; this document adds what happens outside the app.

Owner per line: **P** platform team · **C** consultant / engagement lead · **K** customer.

## Before the pilot

| | Step | Who | Done when |
| --- | --- | --- | --- |
| ☐ | Pilot agreement signed: scope, sites, duration, success criteria, data processing terms (OpExOS as processor) | C, K | Signed copy filed |
| ☐ | Customer completes the [DPIA](../security/dpia-template.md) with their DPO and, where one exists, the works council: purpose, whether operator names are recorded, retention, who sees results | K | DPIA approved; decisions noted below |
| ☐ | Decide AI: on or off; if on, which provider and region (`AI_DATA_RESIDENCY_NOTE`) | K, P | Decision recorded in the workspace's AI settings |
| ☐ | Environment ready: release ≥ 1.1.0, `opexos:security-check` passes in production mode, virus scanning on, backups and PITR verified, monitoring and alerts active ([observability.md](../deployment/observability.md)) | P | Security gate output and last drill report attached |
| ☐ | External penetration test done and findings fixed (first external pilot only) | P | Report filed |

## Day 1 — workspace

| | Step | Who | In the app |
| --- | --- | --- | --- |
| ☐ | Provision the workspace with the customer's address (slug) and first administrator | P | Platform › Workspaces › Provision workspace |
| ☐ | Apply the industry template | C | Industry templates — *Getting started* ticks it |
| ☐ | Organization, sites, plants, areas | C | Organizations |
| ☐ | Invite people with the least role they need: observers only *Observer*; customer managers *Customer viewer* scoped to their organization | C | Users |
| ☐ | Sign-in rules: session length, inactivity sign-out for shared tablets, allowed e-mail domains | K | Security & data › Sign-in |
| ☐ | Retention as decided in the DPIA, especially *Operator names* | K | Security & data › Retention |
| ☐ | Operator names shown or codes only, as decided in the DPIA | K | Security & data › *Show operator names* |
| ☐ | Branding: logo, colour, footer, confidentiality label | K | Branding |
| ☐ | Operators (codes), shifts, batches, equipment, locations — import from spreadsheet templates | C, K | Master data, Imports |
| ☐ | Processes to study: import from the library, add site-specific activities | C | Process library |

## Week 1 — first study

| | Step | Who |
| --- | --- | --- |
| ☐ | Brief the people who will be observed (purpose, what is recorded, who sees results, contact) — per DPIA §6 | K, C |
| ☐ | Observer training, 30 minutes on a tablet: the *Capturing observations* guide (Help in the top bar), offline capture, corrections | C |
| ☐ | Create the project and first study; check the team includes an observer and a reviewer | C |
| ☐ | Pilot capture on one shift; check the analysis looks plausible before full data collection | C |
| ☐ | Customer reviewers walk through the *Reviewing results* guide on the first study in review | K |

## During the pilot

- Weekly: open findings and actions, study progress per observer, AI suggestions waiting for review.
- Platform team watches the alerts and **Platform status** (queues, failed jobs, AI); incidents follow [runbooks.md](../deployment/runbooks.md).
- Collect feedback in one place; tag with the request id from any error message.

## End of the pilot

| | Step | Who |
| --- | --- | --- |
| ☐ | Final report generated and reviewed | C, K |
| ☐ | Success criteria assessed with the customer | C, K |
| ☐ | Decide: continue (convert to contract) or close | K |
| ☐ | If closing: customer downloads the workspace export (Security & data › Export everything) and confirms in writing that they have it | K |
| ☐ | Platform administrator schedules deletion with the customer's written request as the reason; deletion is final after the waiting period | P |
| ☐ | Deletion record (Platform › Workspaces › Deletion requests) shows *Deleted* with rows and files removed; send the confirmation to the customer | P |

## Decisions recorded for this pilot

| Decision | Value |
| --- | --- |
| Operator names recorded | yes / no |
| Operator names retention | … days |
| AI | off / on — provider, region |
| Audit log retention | … days |
| Pilot end date | … |
