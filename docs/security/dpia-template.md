# Data protection impact assessment — work measurement with OpExOS

*Template for customers (the controller). Fill in the bracketed parts, delete what does not apply, and keep the result with your records of processing. OpExOS (the processor) has pre-filled what the platform does. This is not legal advice; involve your data protection officer and, where one exists, the works council or employee representatives.*

| | |
| --- | --- |
| Organisation | [customer name] |
| Site(s) / process(es) studied | [e.g. Dahej site, filtration and drying] |
| Study type(s) | [Time study / Motion study / Time & motion / Work sampling / Process study] |
| Owner of this assessment | [name, role] |
| Data protection officer consulted | [name, date] |
| Employee representatives consulted | [body, date, outcome] |
| Version / date | [1.0, date] |

## 1. Why the processing is needed

**Purpose.** [e.g. Establish standard times for filter changes to plan staffing; find waiting and walking waste; verify the effect of improvements.]

**Why it cannot be done without personal data.** Work is performed by people; observing it necessarily records who was observed, when and how long tasks took. [State whether you need to tell operators apart at all. If only the process matters, record observations without an operator — OpExOS does not require one.]

**Legal basis.** [e.g. legitimate interest in efficient and safe operations (balancing test in §5) / collective agreement / other]. Studies are **not** used for [individual performance appraisal, discipline, pay decisions] — [state your commitment, or state and justify the opposite].

## 2. What is processed

| Data | About | Source | Needed? |
| --- | --- | --- | --- |
| Operator code | operator | assigned by you | [yes / no] |
| Operator name | operator | entered by you | [**decide**: names are optional; with *Show operator names* off, analysis, reports and AI only ever use codes] |
| Team, shift, skill level | operator | entered by you | [yes / no] |
| Element start, end, duration | the work, linked to operator if recorded | observer, on a tablet | yes |
| Performance rating (%) | operator | observer's judgement | [only for time studies with rating] |
| Notes and tags | the work; may mention people | observer | [instruct observers not to write personal remarks] |
| Location, walking distance | the work | observer | [motion studies] |
| User name, e-mail, job title | consultants, observers, your staff | invitation | yes (sign-in) |
| Audit trail (actions, IP address, browser) | users | the platform | yes (security, accountability) |

Not processed: video, audio, biometrics, location tracking of devices or people, health data. [If you attach photos to observations, say so here and whether people are visible.]

## 3. Who sees it

| Role | Sees |
| --- | --- |
| [Consultant firm] consultants and analysts | studies they are assigned to, operator codes (names only if enabled) |
| Observers | the studies they capture; their own observations |
| [Customer] managers (viewer role) | results from the *review* stage onwards: analysis, findings, reports |
| [Customer] executives | dashboards across studies |
| Platform operator (OpExOS) | nothing inside the workspace; manages the workspace's existence only |
| AI provider (if AI is switched on) | study figures and element names; operator **codes**, never names or user identities; observer notes, after text addressed to an AI is filtered out. [Name the provider and region, or state that AI is off] |

## 4. How long

Set in *Settings › Security & data › Retention* — record your choices:

| Data | Your period | Reason |
| --- | --- | --- |
| Operator names | [e.g. 90 days after last observation] | [names not needed once the study is reported] |
| Raw observations and studies | life of the engagement + [n] months | evidence for standard times and savings |
| Audit log | [≥ 1 year] | security, accountability |
| AI activity | [≥ 6 months] | review of AI suggestions |
| Report files | [keep / n days] | |

At the end of the engagement: [export the workspace, then ask for deletion; deletion is final after the waiting period].

## 5. Risks and measures

| Risk to the people observed | Likelihood / severity before | Measures | Residual |
| --- | --- | --- | --- |
| Results used to judge or discipline individuals | [ ] | Codes instead of names; names optional and time-limited; purpose limited in writing (§1); results aggregated per element and per shift; comparisons between operators need ≥ 2 people per group and show significance, never rankings | [ ] |
| Observation feels like surveillance | [ ] | Operators informed before the study (§6); observation is visible, by a person, during agreed times; no video or tracking | [ ] |
| Inaccurate ratings or times recorded against someone | [ ] | Raw data immutable with visible corrections; data-quality flags; ratings explained in the study method; findings reviewed before customers see them | [ ] |
| Disclosure to another customer of the consultant | [ ] | Separate workspace per consulting firm; database-enforced isolation tested on every release | low |
| Disclosure through AI | [ ] | AI off unless enabled; codes only; filtering of free text; AI output is a suggestion reviewed by a person | [ ] |
| Breach of the platform | [ ] | Encryption in transit and at rest, signed short-lived file links, rate limits, malware scanning, security checks on every deployment, penetration test before pilot | [ ] |
| Kept longer than needed | [ ] | Retention settings (§4), applied nightly and recorded in the audit log | [ ] |

## 6. Informing the people concerned

[Describe how and when operators are told: briefing before the study, notice at the line, information sheet. Include: purpose, what is recorded, that names are [not] recorded, how long it is kept, who sees results, whom to contact, their rights.]

## 7. Decision

| | |
| --- | --- |
| Residual risk acceptable? | [yes / no / yes with conditions] |
| Conditions | [ ] |
| Approved by | [name, role, date] |
| Review date | [before the next study, or within 12 months] |
